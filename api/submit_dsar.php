<?php
/**
 * API Endpoint: Data Subject Access Request (DSAR) Submission
 * Validates, stores in `dsar_requests`, and notifies privacy@falhen.com.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (function_exists('falhenRateLimitCheck') && !falhenRateLimitCheck('dsar_submit', 5, 600)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests. Please wait a few minutes and try again.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
if (!is_array($payload)) {
    $payload = $_POST;
}

// Honeypot check
if (!empty($payload['website_url']) || !empty($payload['company_fax'])) {
    echo json_encode(['success' => true, 'message' => 'Request received.']);
    exit;
}

$requestType      = trim((string)($payload['request_type'] ?? ''));
$fullName         = trim((string)($payload['name'] ?? ''));
$email            = trim((string)($payload['email'] ?? ''));
$verificationInfo = trim((string)($payload['verification_info'] ?? ''));
$details          = substr(trim((string)($payload['details'] ?? '')), 0, 1000);

if ($requestType === '' || $fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $verificationInfo === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please complete all required fields with a valid email address.']);
    exit;
}

$requestType      = substr($requestType, 0, 120);
$fullName         = substr($fullName, 0, 150);
$email            = substr($email, 0, 190);
$verificationInfo = substr($verificationInfo, 0, 1000);

$clientIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''))));
$ipHash   = hash('sha256', $clientIp . '|falhen_dsar|' . gmdate('Y-m-d'));

$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Service temporarily unavailable. Please email privacy@falhen.com directly.']);
    exit;
}

try {
    $stmt = $pdo->prepare(
        "INSERT INTO `dsar_requests` (`request_type`, `full_name`, `email`, `verification_info`, `details`, `ip_hash`, `status`) VALUES (?, ?, ?, ?, ?, ?, 'pending')"
    );
    $stmt->execute([$requestType, $fullName, $email, $verificationInfo, $details, $ipHash]);
    $refId = (int)$pdo->lastInsertId();

    // Best-effort notification email to Privacy Desk
    $smtpFile = __DIR__ . '/../includes/smtp_mailer.php';
    if (file_exists($smtpFile)) {
        require_once $smtpFile;
    }
    $subject = "[DSAR #{$refId}] {$requestType} — {$fullName}";
    $bodyHtml = "<p><strong>New Data Subject Request (#{$refId})</strong></p>"
        . "<p><strong>Type:</strong> " . htmlspecialchars($requestType) . "<br>"
        . "<strong>Name:</strong> " . htmlspecialchars($fullName) . "<br>"
        . "<strong>Email:</strong> " . htmlspecialchars($email) . "<br>"
        . "<strong>Verification Info:</strong> " . nl2br(htmlspecialchars($verificationInfo)) . "<br>"
        . "<strong>Details:</strong> " . nl2br(htmlspecialchars($details !== '' ? $details : 'None provided')) . "</p>";

    if (function_exists('sendEmailViaSMTP')) {
        @sendEmailViaSMTP('privacy@falhen.com', $subject, $bodyHtml, $email, $fullName);
    }

    echo json_encode([
        'success' => true,
        'reference_id' => $refId,
        'message' => "Request #DSAR-{$refId} received. Our Privacy Team will respond within 30 days."
    ]);
} catch (Throwable $e) {
    error_log('DSAR submission error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to submit request right now. Please try again shortly.']);
}
