<?php
/**
 * Falhen Productions - Raenest Global Payment Webhook Handler
 * Security: POST-only + strict fail-closed HMAC-SHA256 signature verification.
 */
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$gatewaySettings = getPaymentGatewaysSettings();
$raenestConfig = $gatewaySettings['raenest'] ?? [];
$webhookSecret = trim((string)($raenestConfig['webhook_secret'] ?? (getenv('RAENEST_WEBHOOK_SECRET') ?: '')));

// Fail closed when webhook secret is not configured
if ($webhookSecret === '') {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Webhook secret not configured.']);
    exit;
}

$rawPayload = file_get_contents('php://input');
$signature = trim((string)($_SERVER['HTTP_X_RAENEST_SIGNATURE'] ?? ($_SERVER['HTTP_SIGNATURE'] ?? '')));

if ($rawPayload === '' || $rawPayload === false) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Empty webhook payload.']);
    exit;
}

// Mandatory HMAC-SHA256 verification (fail closed if signature header is missing or invalid)
$expectedSignature = hash_hmac('sha256', $rawPayload, $webhookSecret);
if ($signature === '' || !hash_equals($expectedSignature, $signature)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Invalid or missing webhook signature.']);
    exit;
}

$eventData = json_decode($rawPayload, true);
if (!is_array($eventData)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Malformed JSON payload.']);
    exit;
}

$eventType = preg_replace('/[^a-zA-Z0-9._-]/', '', (string)($eventData['event'] ?? ($eventData['type'] ?? 'payment.success')));
$txData = is_array($eventData['data'] ?? null) ? $eventData['data'] : $eventData;
$txReference = substr(preg_replace('/[^a-zA-Z0-9._-]/', '', (string)($txData['reference'] ?? ($txData['tx_ref'] ?? ('RAE-' . time())))), 0, 80);
$amount = is_numeric($txData['amount'] ?? null) ? (float)$txData['amount'] : 0;
$currency = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', (string)($txData['currency'] ?? 'USD')), 0, 6));
$customerEmail = filter_var(trim((string)($txData['customer']['email'] ?? ($txData['email'] ?? ''))), FILTER_VALIDATE_EMAIL) ?: 'unknown';

// Log to audit trail
logDatabaseAudit(
    'system_webhook',
    'raenest_payment_received',
    'payment',
    $txReference,
    "Raenest {$eventType}: {$currency} {$amount} from {$customerEmail} (Ref: {$txReference})"
);

http_response_code(200);
echo json_encode([
    'status'    => 'success',
    'message'   => 'Webhook received and processed successfully.',
    'reference' => $txReference
]);
