<?php
/**
 * Falhen Productions Database Sync & Maintenance Worker (CLI Only)
 * Synchronizes staff accounts (JSON <-> MySQL admin_users) and prunes expired tokens/logs.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Forbidden: CLI execution only.\n");
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getDBConnection();

if (!$pdo) {
    echo "[" . date('Y-m-d H:i:s') . "] DB Sync Aborted: MySQL connection offline." . PHP_EOL;
    exit(0);
}

echo "[" . date('Y-m-d H:i:s') . "] Starting Falhen Productions Database Sync & Maintenance Worker..." . PHP_EOL;

// 1. Canonical Team & Staff Sync across settings.json and MySQL admin_users
if (function_exists('syncTeamAndStaffAccounts')) {
    $syncReport = syncTeamAndStaffAccounts();
    echo "  [OK] Staff accounts synchronized (added: " . (int)($syncReport['added'] ?? 0)
        . ", updated: " . (int)($syncReport['updated'] ?? 0)
        . ", total: " . (int)($syncReport['total'] ?? 0) . ")." . PHP_EOL;
}

// 2. Database Hygiene: Prune expired download tokens (>30d past expiry) & old audit logs (>180d)
try {
    $prunedTokens = $pdo->exec("DELETE FROM `client_download_tokens` WHERE `expires_at` > 0 AND `expires_at` < UNIX_TIMESTAMP() - 2592000 LIMIT 5000");
    echo "  [OK] Pruned expired download tokens: " . (int)$prunedTokens . PHP_EOL;
} catch (Throwable $e) {
    error_log("cron/sync_db token prune error: " . $e->getMessage());
}

try {
    $prunedAudits = $pdo->exec("DELETE FROM `audit_logs` WHERE `created_at` < NOW() - INTERVAL 180 DAY LIMIT 5000");
    echo "  [OK] Pruned stale audit logs (>180d): " . (int)$prunedAudits . PHP_EOL;
} catch (Throwable $e) {
    error_log("cron/sync_db audit prune error: " . $e->getMessage());
}

// 3. Prune stale cached gallery ZIP archives (>7 days old) in storage/archives/
$archiveDir = __DIR__ . '/../storage/archives';
$prunedZips = 0;
if (is_dir($archiveDir)) {
    $cutoff = time() - (7 * 86400);
    foreach (glob($archiveDir . '/*.zip') ?: [] as $zipFile) {
        if (is_file($zipFile) && @filemtime($zipFile) < $cutoff) {
            if (@unlink($zipFile)) {
                $prunedZips++;
            }
        }
    }
}
echo "  [OK] Pruned cached ZIP archives (>7d): {$prunedZips}" . PHP_EOL;

logDatabaseAudit('System Cron Worker', 'DB_SYNC_COMPLETED', 'system', null, 'Automated DB sync and retention pruning completed.');
echo "[" . date('Y-m-d H:i:s') . "] Database Synchronization & Maintenance Completed." . PHP_EOL;
