<?php
/**
 * api/submit_vendor_onboarding.php - Handle Vendor / Contractor Onboarding Submission
 * Falhen Productions
 */
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/anti_spam.php';
require_once __DIR__ . '/../includes/smtp_mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    sendJSONResponse(false, 'Invalid request method. Only POST allowed.');
}

// Sliding-window rate limit (max 5 onboarding submissions per 15 minutes per IP)
if (function_exists('falhenRateLimitCheck') && !falhenRateLimitCheck('vendor_onboarding', 5, 900)) {
    http_response_code(429);
    sendJSONResponse(false, 'Too many requests. Please wait a few minutes and try again.');
}

// Support JSON or Form POST
$input = $_POST;
if (empty($input)) {
    $raw = file_get_contents('php://input');
    if (!empty($raw)) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $input = $json;
        }
    }
}

// Honeypot check
if (trim((string)($input['website_url'] ?? '')) !== '') {
    sendJSONResponse(true, 'Vendor onboarding submitted successfully.');
}

// 1. Role Validation
$role = trim($input['role'] ?? 'photographer_videographer');
$validRoles = ['photographer_videographer', 'contractor', 'intern', 'volunteer'];
if (!in_array($role, $validRoles, true)) {
    $role = 'photographer_videographer';
}

// 2. Personal & Contact Details (Data Autocleaning)
$fullName      = cleanTextInput($input['full_name'] ?? '', 150, false);
$email         = cleanEmailInput($input['email'] ?? '');
$phone         = cleanPhoneInput($input['phone'] ?? '', 40);
$streetAddress = cleanTextInput($input['address'] ?? '', 200, false);
$city          = cleanTextInput($input['city'] ?? '', 100, false);
$state         = cleanTextInput($input['state'] ?? '', 80, false);
$zip           = cleanTextInput($input['zip'] ?? '', 25, false);

$addrParts = array_filter([$streetAddress, $city, ($state && $zip) ? "$state $zip" : ($state ?: $zip)]);
$address = !empty($addrParts) ? implode(', ', $addrParts) : $streetAddress;

if ($fullName === '') {
    sendJSONResponse(false, 'Please enter your Full Legal Name.');
}

if ($email === '') {
    sendJSONResponse(false, 'Please provide a valid email address.');
}

if ($phone === '') {
    sendJSONResponse(false, 'Please provide a contact phone number.');
}

// 3. Identification & Tax
$idType          = cleanTextInput($input['id_type'] ?? 'W-9', 60, false);
$taxFormType     = cleanTextInput($input['tax_form_type'] ?? 'W-9', 60, false);
$taxId           = cleanTextInput($input['tax_id'] ?? '', 60, false);
$additionalNotes = cleanTextInput($input['additional_notes'] ?? '', 2000, true);
$idDocUrl        = '';

// Handle File Upload securely (max 10MB, real finfo MIME check, cryptographically random filename)
if (!empty($_FILES['id_document']['tmp_name']) && is_uploaded_file($_FILES['id_document']['tmp_name'])) {
    $fileSize = (int)($_FILES['id_document']['size'] ?? 0);
    if ($fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
        sendJSONResponse(false, 'ID document must be under 10MB.');
    }

    $ext = strtolower(pathinfo((string)($_FILES['id_document']['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'pdf', 'webp'];
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
    $detectedMime = $finfo ? (string)finfo_file($finfo, $_FILES['id_document']['tmp_name']) : '';
    if ($finfo) finfo_close($finfo);

    if (!in_array($ext, $allowedExts, true) || ($detectedMime !== '' && !in_array($detectedMime, $allowedMimes, true))) {
        sendJSONResponse(false, 'Invalid ID document format. Please upload JPG, PNG, WebP, or PDF.');
    }

    $uploadDir = __DIR__ . '/../uploads/vendors/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0750, true);
    }

    $fileName = 'id_' . date('Ymd_His') . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    $dest = $uploadDir . $fileName;
    if (move_uploaded_file($_FILES['id_document']['tmp_name'], $dest)) {
        $idDocUrl = '/uploads/vendors/' . $fileName;
    }
} else if (!empty($input['id_document_url'])) {
    $idDocUrl = cleanUrlInput($input['id_document_url'], 500);
}

// 4. Remuneration & Bank Details (for contractors & interns)
$currency      = cleanTextInput($input['currency'] ?? 'NGN', 12, false);
$bankName      = cleanTextInput($input['bank_name'] ?? '', 120, false);
$accountNumber = cleanTextInput($input['account_number'] ?? '', 60, false);
$accountName   = cleanTextInput($input['account_name'] ?? '', 150, false);

// 5. Emergency Contact
$emergencyName  = cleanTextInput($input['emergency_name'] ?? '', 150, false);
$emergencyRel   = cleanTextInput($input['emergency_relationship'] ?? '', 80, false);
$emergencyPhone = cleanPhoneInput($input['emergency_phone'] ?? '', 40);

// 6. Policy & Agreement Acknowledgements
$workplacePolicyAgreed = !empty($input['workplace_policy_agreed']);
$ndaAgreed = !empty($input['nda_agreed']) || !empty($input['legal_agreements_agreed']);
$msaAgreed = !empty($input['msa_agreed']) || !empty($input['legal_agreements_agreed']);
$signatureType = in_array(trim((string)($input['signature_type'] ?? 'typed')), ['typed', 'drawn'], true)
    ? trim((string)$input['signature_type'])
    : 'typed';
$rawSigData = trim((string)($input['signature_data'] ?? ''));
if ($signatureType === 'drawn') {
    // Allow strictly validated image data URI under 200KB
    if (strlen($rawSigData) > 204800 || !preg_match('/^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+\/=]+$/', $rawSigData)) {
        $rawSigData = '';
    }
} else {
    $rawSigData = cleanTextInput($rawSigData, 200, false);
}
$signatureData = $rawSigData;
$signatureName = cleanTextInput($input['signature_name'] ?? $fullName, 150, false);
$signatureDate = cleanTextInput($input['signature_date'] ?? date('Y-m-d'), 20, false);

if (!$workplacePolicyAgreed) {
    sendJSONResponse(false, 'You must review and agree to the Falhen Productions Workplace Policies to proceed.');
}

if (!$ndaAgreed || !$msaAgreed) {
    sendJSONResponse(false, 'You must review and sign the Legal Agreements & NDA to finalize onboarding.');
}

if (empty($signatureName)) {
    sendJSONResponse(false, 'Please provide your legal digital signature.');
}

// 7. Assemble Record & Persist
$vendorData = [
    'role'                    => $role,
    'full_name'               => $fullName,
    'email'                   => $email,
    'phone'                   => $phone,
    'address'                 => $address,
    'street_address'          => $streetAddress,
    'city'                    => $city,
    'state'                   => $state,
    'zip'                     => $zip,
    'id_type'                 => $idType,
    'tax_form_type'           => $taxFormType,
    'tax_id'                  => $taxId,
    'additional_notes'        => $additionalNotes,
    'id_document_url'         => $idDocUrl,
    'currency'                => $currency,
    'bank_name'               => $bankName,
    'account_number'          => $accountNumber,
    'account_name'            => $accountName,
    'emergency_name'          => $emergencyName,
    'emergency_relationship'  => $emergencyRel,
    'emergency_phone'         => $emergencyPhone,
    'workplace_policy_agreed' => 1,
    'nda_agreed'              => 1,
    'msa_agreed'              => 1,
    'signature_type'          => $signatureType,
    'signature_data'          => $signatureData,
    'signature_name'          => $signatureName,
    'signature_date'          => $signatureDate,
    'status'                  => 'active'
];

$saved = saveVendorRecord($vendorData);

$refCode = $saved['reference_code'] ?? '';
$roleLabel = $saved['role_label'] ?? 'Vendor';
$downloadUrl = '/download_vendor_agreement.php?ref=' . urlencode($refCode);

// Dispatch Vendor Onboarding Confirmation Email via Resend / SMTP
try {
    sendVendorOnboardingConfirmationEmail($email, $fullName, $roleLabel, $refCode, $downloadUrl);
} catch (Exception $e) {
    error_log("Failed to dispatch vendor onboarding email to {$email}: " . $e->getMessage());
}

sendJSONResponse(true, 'Vendor onboarding submitted successfully! Welcome to the Falhen Productions team.', [
    'reference_code' => $refCode,
    'role_label'     => $saved['role_label'] ?? 'Vendor',
    'full_name'      => $fullName,
    'email'          => $email,
    'download_url'   => $downloadUrl,
    'created_at'     => $saved['created_at'] ?? date('Y-m-d H:i:s'),
    'data'           => [
        'reference_code' => $refCode,
        'role_label'     => $saved['role_label'] ?? 'Vendor',
        'full_name'      => $fullName,
        'email'          => $email,
        'download_url'   => $downloadUrl,
        'created_at'     => $saved['created_at'] ?? date('Y-m-d H:i:s')
    ]
]);
