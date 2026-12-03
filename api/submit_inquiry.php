<?php
/**
 * API Endpoint: Submit Discovery Call / Project Inquiry
 *
 * Delivery Pipeline:
 *  1. Validates input + honeypot spam protection
 *  2. Saves inquiry to MySQL `inquiries` table
 *  3. Routes submission to Google Forms API (`formResponse`) or Google Apps Script Web App webhook (when configured in Admin -> Discovery Call)
 *  4. Sends immediate formatted email copy to `mail@falhen.com` (plus any custom studio alert recipient) via FalhenSMTPMailer (MXroute -> Resend -> mail())
 *  5. Sends confirmation email to the client with `mail@falhen.com` contact details
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/anti_spam.php';
require_once __DIR__ . '/../includes/smtp_mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJSONResponse(false, 'Invalid request method.');
}

// Release PHP session lock immediately before external HTTP / SMTP calls
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$verifyScope = trim((string)($_POST['_fp_scope'] ?? 'discovery'));
if (!in_array($verifyScope, ['discovery', 'contact', 'about'], true)) {
    $verifyScope = 'discovery';
}
$rawBodyPre = (string)($_POST['project_details'] ?? ($_POST['project_desc'] ?? ($_POST['about_project'] ?? '')));
$spamCheck = falhenVerifyFormSubmission($verifyScope, $_POST, [
    'email' => (string)($_POST['email'] ?? ''),
    'body'  => $rawBodyPre
]);
if (empty($spamCheck['ok'])) {
    if (!empty($spamCheck['silent_drop'])) {
        sendJSONResponse(true, $spamCheck['message']);
    }
    http_response_code(400);
    sendJSONResponse(false, $spamCheck['message']);
}

// Per-IP rate limit: max 6 inquiries per 10 minutes
if (function_exists('falhenRateLimitCheck') && !falhenRateLimitCheck('discovery_inquiry', 6, 600)) {
    http_response_code(429);
    sendJSONResponse(false, 'Too many requests. Please wait a few minutes before submitting again.');
}

// Extract and clean raw input data (store clean plain text; escape only on HTML output)
$fullName       = function_exists('cleanTextInput') ? cleanTextInput($_POST['full_name'] ?? '', 150) : sanitizeInput($_POST['full_name'] ?? '');
$email          = function_exists('cleanEmailInput') ? cleanEmailInput($_POST['email'] ?? '') : filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
$phone          = function_exists('cleanPhoneInput') ? cleanPhoneInput($_POST['phone'] ?? '') : sanitizeInput($_POST['phone'] ?? '');
$company        = function_exists('cleanTextInput') ? cleanTextInput($_POST['company'] ?? '', 150) : sanitizeInput($_POST['company'] ?? '');
$serviceType    = function_exists('cleanTextInput') ? cleanTextInput($_POST['service_type'] ?? '', 120) : sanitizeInput($_POST['service_type'] ?? '');
$budgetRange    = function_exists('cleanTextInput') ? cleanTextInput($_POST['budget_range'] ?? '', 100) : sanitizeInput($_POST['budget_range'] ?? '');
$rawDetails     = $_POST['project_details'] ?? ($_POST['project_desc'] ?? ($_POST['about_project'] ?? ''));
$projectDetails = function_exists('cleanTextInput')
    ? cleanTextInput($rawDetails, 3000, true)
    : sanitizeInput($rawDetails);

if ($fullName === '') {
    sendJSONResponse(false, 'Please enter your full name.');
}

if (!$email) {
    sendJSONResponse(false, 'Please provide a valid email address.');
}

if ($serviceType === '') {
    sendJSONResponse(false, 'Please select a service.');
}

$cleanDetails = $projectDetails !== '' ? $projectDetails : 'No additional project notes provided.';
$submittedAt  = gmdate('Y-m-d H:i:s') . ' UTC';
$sourcePage   = trim((string)($_SERVER['HTTP_REFERER'] ?? 'https://www.falhen.com/#lets-talk'));
$clientIp     = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''))));

$settings = function_exists('getSiteSettings') ? getSiteSettings() : [];

// 1. Persist to MySQL `inquiries` table (non-blocking if DB temporarily unavailable)
$dbSaved = false;
$inquiryId = null;
$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if ($pdo) {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO `inquiries` (`full_name`, `email`, `phone`, `company`, `service_type`, `budget_range`, `project_details`, `source_page`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$fullName, $email, $phone, $company !== '' ? $company : null, $serviceType, $budgetRange, $cleanDetails, $sourcePage !== '' ? substr($sourcePage, 0, 255) : null]);
        $inquiryId = (int)$pdo->lastInsertId();
        $dbSaved = true;
    } catch (PDOException $e) {
        // Graceful fallback if table migration has not completed yet
        try {
            $fallbackDetails = ($company !== '' ? ("Company: {$company}\n" . $cleanDetails) : $cleanDetails);
            $stmt = $pdo->prepare(
                "INSERT INTO `inquiries` (`full_name`, `email`, `phone`, `service_type`, `budget_range`, `project_details`) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$fullName, $email, $phone, $serviceType, $budgetRange, $fallbackDetails]);
            $inquiryId = (int)$pdo->lastInsertId();
            $dbSaved = true;
        } catch (PDOException $e2) {
            error_log("Insert Inquiry Error: " . $e2->getMessage());
        }
    }
}

// 2. Route through Google Forms API (`formResponse`) or Google Apps Script Web App Webhook
$googleFormStatus = 'not_configured';
$googleFormUrl = trim((string)($settings['discovery_google_form_url'] ?? (getenv('DISCOVERY_GOOGLE_FORM_URL') ?: '')));

if ($googleFormUrl !== '' && preg_match('/^https:\/\//i', $googleFormUrl) && function_exists('curl_init')) {
    $isAppsScript = (stripos($googleFormUrl, 'script.google.com') !== false);

    if ($isAppsScript) {
        // Google Apps Script Web App JSON Bridge (can write directly to Google Forms/Sheets + Drive)
        $payload = json_encode([
            'inquiry_id'      => $inquiryId,
            'full_name'       => $fullName,
            'email'           => $email,
            'phone'           => $phone,
            'service_type'    => $serviceType,
            'budget_range'    => $budgetRange,
            'project_details' => $cleanDetails,
            'submitted_at'    => $submittedAt,
            'source_url'      => $sourcePage,
            'notify_copy'     => 'mail@falhen.com',
        ]);

        $ch = curl_init($googleFormUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr === '' && $httpCode >= 200 && $httpCode < 400) {
            $googleFormStatus = 'delivered_apps_script';
        } else {
            $googleFormStatus = 'failed_apps_script';
            error_log("Discovery Google Apps Script error (HTTP {$httpCode}): {$curlErr}");
        }
    } elseif (stripos($googleFormUrl, 'docs.google.com/forms') !== false) {
        // Direct Google Forms `formResponse` endpoint
        $endpoint = preg_replace('/\/(viewform|edit)(\?.*)?$/i', '/formResponse', $googleFormUrl);
        if (stripos($endpoint, '/formResponse') === false) {
            $endpoint = rtrim($endpoint, '/') . '/formResponse';
        }

        $normalizeEntryKey = function ($rawKey) {
            $k = trim((string)$rawKey);
            if ($k === '') return '';
            if (stripos($k, 'entry.') === 0) return $k;
            if (ctype_digit($k)) return 'entry.' . $k;
            return $k;
        };

        $entryName    = $normalizeEntryKey($settings['discovery_gform_entry_name'] ?? '');
        $entryEmail   = $normalizeEntryKey($settings['discovery_gform_entry_email'] ?? '');
        $entryService = $normalizeEntryKey($settings['discovery_gform_entry_service'] ?? '');
        $entryDetails = $normalizeEntryKey($settings['discovery_gform_entry_details'] ?? '');

        $postFields = [];
        if ($entryName !== '')    $postFields[$entryName]    = $fullName;
        if ($entryEmail !== '')   $postFields[$entryEmail]   = $email;
        if ($entryService !== '') $postFields[$entryService] = $serviceType;
        if ($entryDetails !== '') $postFields[$entryDetails] = $cleanDetails;

        if (!empty($postFields)) {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query($postFields),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
            ]);
            curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if ($curlErr === '' && $httpCode >= 200 && $httpCode < 400) {
                $googleFormStatus = 'delivered_google_form';
            } else {
                $googleFormStatus = 'failed_google_form';
                error_log("Discovery Google Form POST error (HTTP {$httpCode}): {$curlErr}");
            }
        } else {
            $googleFormStatus = 'missing_entry_ids';
        }
    }
}

// 3. Send Guaranteed Studio Copy to mail@falhen.com (plus any extra configured studio address)
$studioRecipients = ['mail@falhen.com'];
$configuredNotify = trim((string)($settings['discovery_notify_email'] ?? ''));
if ($configuredNotify !== '' && filter_var($configuredNotify, FILTER_VALIDATE_EMAIL) && strtolower($configuredNotify) !== 'mail@falhen.com') {
    $studioRecipients[] = $configuredNotify;
}

$safeName    = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
$safeEmail   = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
$safeCompany = htmlspecialchars($company, ENT_QUOTES, 'UTF-8');
$safeService = htmlspecialchars($serviceType, ENT_QUOTES, 'UTF-8');
$safeDetails = nl2br(htmlspecialchars($cleanDetails, ENT_QUOTES, 'UTF-8'));
$safePhone   = htmlspecialchars($phone, ENT_QUOTES, 'UTF-8');
$safeBudget  = htmlspecialchars($budgetRange, ENT_QUOTES, 'UTF-8');
$refLabel    = $inquiryId ? ('#INQ-' . $inquiryId) : ('#INQ-' . strtoupper(substr(md5($email . microtime(true)), 0, 6)));

$studioSubject = "New Discovery Call Request: {$fullName} — {$serviceType} ({$refLabel})";
$studioHtml = '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#09090b;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#f8fafc;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#09090b;padding:28px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#111318;border:1px solid #27272a;border-top:3px solid #dc2626;border-radius:12px;overflow:hidden;">
          <tr>
            <td style="padding:24px 28px 16px 28px;border-bottom:1px solid #27272a;">
              <div style="font-size:11px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#ef4444;margin-bottom:6px;">Falhen Productions · Discovery Call</div>
              <h1 style="margin:0;font-size:20px;line-height:1.3;color:#ffffff;">New Consultation Request ' . htmlspecialchars($refLabel) . '</h1>
            </td>
          </tr>
          <tr>
            <td style="padding:22px 28px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;">
                <tr>
                  <td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#a1a1aa;font-size:12px;font-weight:700;text-transform:uppercase;width:130px;">Client</td>
                  <td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#f8fafc;font-size:14px;font-weight:600;">' . $safeName . '</td>
                </tr>' .
                ($safeCompany !== '' ? '<tr><td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#a1a1aa;font-size:12px;font-weight:700;text-transform:uppercase;">Company</td><td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#f8fafc;font-size:14px;">' . $safeCompany . '</td></tr>' : '') . '
                <tr>
                  <td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#a1a1aa;font-size:12px;font-weight:700;text-transform:uppercase;">Email</td>
                  <td style="padding:10px 0;border-bottom:1px solid #1f2229;font-size:14px;"><a href="mailto:' . $safeEmail . '" style="color:#f87171;text-decoration:none;font-weight:600;">' . $safeEmail . '</a></td>
                </tr>' .
                ($safePhone !== '' ? '<tr><td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#a1a1aa;font-size:12px;font-weight:700;text-transform:uppercase;">Phone</td><td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#f8fafc;font-size:14px;">' . $safePhone . '</td></tr>' : '') . '
                <tr>
                  <td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#a1a1aa;font-size:12px;font-weight:700;text-transform:uppercase;">Service</td>
                  <td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#f8fafc;font-size:14px;font-weight:600;">' . $safeService . '</td>
                </tr>' .
                ($safeBudget !== '' ? '<tr><td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#a1a1aa;font-size:12px;font-weight:700;text-transform:uppercase;">Budget</td><td style="padding:10px 0;border-bottom:1px solid #1f2229;color:#f8fafc;font-size:14px;">' . $safeBudget . '</td></tr>' : '') . '
                <tr>
                  <td style="padding:14px 0 6px 0;color:#a1a1aa;font-size:12px;font-weight:700;text-transform:uppercase;vertical-align:top;">Project Brief</td>
                  <td style="padding:14px 0 6px 0;color:#e4e4e7;font-size:14px;line-height:1.6;">' . $safeDetails . '</td>
                </tr>
              </table>

              <div style="margin-top:22px;padding:12px 14px;background:#181a21;border:1px solid #27272a;border-radius:8px;font-size:12px;color:#a1a1aa;line-height:1.5;">
                <strong style="color:#f8fafc;">Submitted:</strong> ' . htmlspecialchars($submittedAt) . '<br>
                <strong style="color:#f8fafc;">Google Form Sync:</strong> ' . htmlspecialchars($googleFormStatus) . '<br>
                <strong style="color:#f8fafc;">Admin Inbox:</strong> <a href="https://www.falhen.com/admin/inquiries' . ($inquiryId ? '?view=' . (int)$inquiryId : '') . '" style="color:#f87171;">Open &amp; Assign Inquiry in Admin</a>
              </div>

              <div style="margin-top:20px;">
                <a href="mailto:' . $safeEmail . '?subject=' . rawurlencode('Re: Your Falhen Discovery Call — ' . $serviceType) . '" style="display:inline-block;background:#dc2626;color:#ffffff;text-decoration:none;font-weight:700;font-size:13px;padding:11px 20px;border-radius:8px;">Reply to ' . $safeName . '</a>
              </div>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';

$studioText = "New Discovery Call Request ({$refLabel})\n"
    . "----------------------------------------\n"
    . "Client: {$fullName}\n"
    . ($company !== '' ? "Company: {$company}\n" : '')
    . "Email: {$email}\n"
    . ($phone !== '' ? "Phone: {$phone}\n" : '')
    . "Service: {$serviceType}\n"
    . ($budgetRange !== '' ? "Budget: {$budgetRange}\n" : '')
    . "Project Brief:\n{$cleanDetails}\n\n"
    . "Submitted: {$submittedAt}\n"
    . "Google Form Sync: {$googleFormStatus}\n"
    . "Admin: https://www.falhen.com/admin/inquiries\n";

$studioEmailSent = false;
foreach ($studioRecipients as $recipientAddr) {
    try {
        $sent = sendFalhenEmail($recipientAddr, $studioSubject, $studioHtml, 'Falhen Studio Desk', $studioText, true);
        if ($sent) {
            $studioEmailSent = true;
        }
    } catch (Throwable $mailErr) {
        error_log("Discovery mail error ({$recipientAddr}): " . $mailErr->getMessage());
    }
}

// 4. Send Client Confirmation Receipt
$clientSubject = "We received your Discovery Call request ({$refLabel}) — Falhen Productions";
$clientHtml = '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#09090b;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#f8fafc;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#09090b;padding:28px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#111318;border:1px solid #27272a;border-top:3px solid #dc2626;border-radius:12px;overflow:hidden;">
          <tr>
            <td style="padding:26px 28px;">
              <div style="font-size:11px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;color:#ef4444;margin-bottom:8px;">Falhen Productions</div>
              <h1 style="margin:0 0 12px 0;font-size:21px;line-height:1.3;color:#ffffff;">Thanks, ' . $safeName . ' — your request is in.</h1>
              <p style="margin:0 0 18px 0;font-size:14px;line-height:1.6;color:#d4d4d8;">
                Our creative producer desk has received your consultation request for <strong style="color:#ffffff;">' . $safeService . '</strong> and will confirm your slot within 2 hours.
              </p>
              <div style="padding:14px 16px;background:#181a21;border:1px solid #27272a;border-radius:8px;font-size:13px;color:#d4d4d8;line-height:1.6;margin-bottom:18px;">
                <strong style="color:#ffffff;">Reference:</strong> ' . htmlspecialchars($refLabel) . '<br>
                <strong style="color:#ffffff;">Service:</strong> ' . $safeService . '<br>
                <strong style="color:#ffffff;">Notes:</strong> ' . $safeDetails . '
              </div>
              <p style="margin:0;font-size:13px;color:#a1a1aa;line-height:1.5;">
                Need to add files or timing details? Email us directly at <a href="mailto:mail@falhen.com" style="color:#f87171;text-decoration:none;font-weight:600;">mail@falhen.com</a>.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';

$clientText = "Hi {$fullName},\n\n"
    . "Thanks for reaching out to Falhen Productions. We received your Discovery Call request for {$serviceType} ({$refLabel}) and our producers will confirm your slot within 2 hours.\n\n"
    . "Your notes:\n{$cleanDetails}\n\n"
    . "Need to add details? Reply or email mail@falhen.com.\n";

if (!function_exists('falhenShouldSendAutoReply') || falhenShouldSendAutoReply($email, 2)) {
    try {
        sendFalhenEmail($email, $clientSubject, $clientHtml, $fullName, $clientText, false);
    } catch (Throwable $clientMailErr) {
        error_log("Discovery client receipt error: " . $clientMailErr->getMessage());
    }
}

if ($dbSaved || $studioEmailSent || strpos($googleFormStatus, 'delivered_') === 0) {
    sendJSONResponse(
        true,
        'Request received. Our creative producer desk will confirm your slot within 2 hours.',
        [
            'reference'   => $refLabel,
            'email_sent'  => $studioEmailSent,
            'google_form' => $googleFormStatus,
            'db_saved'    => $dbSaved,
        ]
    );
}

sendJSONResponse(false, 'Unable to process your request right now. Please try again in a few minutes.');
