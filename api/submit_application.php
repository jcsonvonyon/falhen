<?php
// api/submit_application.php - Hardened Candidate Job Application Handler
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/anti_spam.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    sendJSONResponse(false, 'Invalid request method.');
}

$spamCheck = falhenVerifyFormSubmission('careers', $_POST, [
    'email' => (string)($_POST['email'] ?? ''),
    'body'  => (string)($_POST['cover_note'] ?? '')
]);
if (empty($spamCheck['ok'])) {
    if (!empty($spamCheck['silent_drop'])) {
        sendJSONResponse(true, 'Your application has been submitted successfully.');
    }
    http_response_code(400);
    sendJSONResponse(false, $spamCheck['message']);
}

// Sliding-window rate limit (max 5 applications per 10 minutes per IP)
if (function_exists('falhenRateLimitCheck') && !falhenRateLimitCheck('job_application', 5, 600)) {
    http_response_code(429);
    sendJSONResponse(false, 'Too many submissions. Please wait a few minutes before retrying.');
}

// Data Autocleaning (clean raw UTF-8 + strict http/https URL validation)
$jobId = (int) ($_POST['job_id'] ?? 0);
$jobTitle = cleanTextInput($_POST['job_title'] ?? '', 150, false);
$fullName = cleanTextInput($_POST['full_name'] ?? '', 150, false);
$email = cleanEmailInput($_POST['email'] ?? '');
$phone = cleanPhoneInput($_POST['phone'] ?? '', 40);
$portfolioUrl = cleanUrlInput($_POST['portfolio_url'] ?? '', 500);
$linkedinUrl = cleanUrlInput($_POST['linkedin_url'] ?? '', 500);
$coverNote = cleanTextInput($_POST['cover_note'] ?? '', 3000, true);

if ($fullName === '' || $email === '') {
    sendJSONResponse(false, 'Please fill in your Full Name and a valid Email Address.');
}

$currentSettings = getSiteSettings();
$applications = $currentSettings['job_applications'] ?? [];
if (!is_array($applications)) {
    $applications = [];
}

// Short-window deduplication (same email + job_id within 24 hours)
$cutoff = time() - 86400;
foreach ($applications as $existing) {
    if (
        strtolower((string) ($existing['email'] ?? '')) === $email &&
        (int) ($existing['job_id'] ?? 0) === $jobId &&
        strtotime((string) ($existing['applied_at'] ?? '')) >= $cutoff
    ) {
        sendJSONResponse(true, 'Your application for this role is already on file. Our talent team will reach out soon.', [
            'application_id' => (int) ($existing['id'] ?? 0),
            'duplicate' => true
        ]);
    }
}

$maxId = 0;
foreach ($applications as $app) {
    $id = (int) ($app['id'] ?? 0);
    if ($id > $maxId) {
        $maxId = $id;
    }
}
$newAppId = $maxId + 1;

$applications[] = [
    'id' => $newAppId,
    'job_id' => $jobId,
    'job_title' => $jobTitle !== '' ? $jobTitle : 'General Application',
    'full_name' => $fullName,
    'email' => $email,
    'phone' => $phone,
    'portfolio_url' => $portfolioUrl,
    'linkedin_url' => $linkedinUrl,
    'cover_note' => $coverNote,
    'status' => 'new',
    'applied_at' => date('Y-m-d H:i:s')
];

saveSiteSettings(['job_applications' => $applications]);

sendJSONResponse(true, 'Your application has been submitted successfully! Our talent team will review your application and contact you soon.', [
    'application_id' => $newAppId
]);
