<?php
/**
 * Falhen Productions Automated Scheduled Backup Utility (CLI Only)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Forbidden: CLI execution only.\n");
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$res = createFullSystemBackup('SCHEDULED_CRON', 'Automated Scheduled System Backup (Codebase + DB + Pipeline)');

echo "[" . date('Y-m-d H:i:s') . "] CRON SUCCESS: Full System Backup Generated.\n";
echo "  - Codebase ZIP:  " . ($res['codebase_zip'] ?? 'N/A') . "\n";
echo "  - Database SQL:  " . ($res['database_sql'] ?? 'N/A') . "\n";
echo "  - Manifest JSON: " . ($res['manifest_json'] ?? 'N/A') . "\n";
echo "  - Telemetry CSV: " . ($res['dl_csv'] ?? 'N/A') . "\n";
echo "  - Backups CSV:   " . ($res['bk_csv'] ?? 'N/A') . "\n";
