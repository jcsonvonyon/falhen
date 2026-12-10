<?php
/**
 * API Endpoint: Privacy-Preserving Cookie Consent & Rejection Telemetry
 * Records visitor cookie banner decisions (Accepted / Rejected / Custom) to MySQL
 * without storing raw visitor IP addresses.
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

if (function_exists('falhenRateLimitCheck') && !falhenRateLimitCheck('cookie_consent_log', 20, 300)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Rate limited']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
if (!is_array($payload)) {
    $payload = $_POST;
}

$decision = strtolower(trim((string)($payload['decision'] ?? '')));
if (!in_array($decision, ['accepted', 'rejected', 'custom'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid decision']);
    exit;
}

$analytics  = ($decision === 'accepted') ? 1 : (($decision === 'rejected') ? 0 : (!empty($payload['analytics']) ? 1 : 0));
$functional = ($decision === 'rejected') ? 0 : (!isset($payload['functional']) || !empty($payload['functional']) ? 1 : 0);
$marketing  = ($decision === 'accepted') ? 1 : (($decision === 'rejected') ? 0 : (!empty($payload['marketing']) ? 1 : 0));

$pagePath = trim((string)($payload['page_path'] ?? '/'));
$pagePath = preg_replace('/[^\x20-\x7E]/', '', $pagePath);
if ($pagePath === '' || $pagePath[0] !== '/') {
    $pagePath = '/';
}
$pagePath = substr($pagePath, 0, 250);

$deviceType = strtolower(trim((string)($payload['device_type'] ?? 'desktop')));
if (!in_array($deviceType, ['desktop', 'mobile', 'tablet'], true)) {
    $deviceType = 'desktop';
}

$clientIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''))));
$ipHash   = hash('sha256', $clientIp . '|falhen_cookie|' . gmdate('Y-m-d'));
$ua       = substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 180);

$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) {
    echo json_encode(['success' => false, 'message' => 'Database unavailable']);
    exit;
}

try {
    $stmt = $pdo->prepare(
        "INSERT INTO `cookie_consent_logs` (`decision`, `analytics_granted`, `functional_granted`, `marketing_granted`, `page_path`, `device_type`, `ip_hash`, `user_agent`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$decision, $analytics, $functional, $marketing, $pagePath, $deviceType, $ipHash, $ua]);
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log('Cookie consent log error: ' . $e->getMessage());
    echo json_encode(['success' => false]);
}
