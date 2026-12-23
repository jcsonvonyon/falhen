<?php
/**
 * Database Configuration & Connection Management
 * Falhen Productions PHP Application
 */

// Auto-load .env configuration if present
if (!function_exists('falhenLoadEnv')) {
    function falhenLoadEnv($envFile = null)
    {
        if ($envFile === null) {
            $envFile = dirname(__DIR__) . '/.env';
        }
        if (!file_exists($envFile) || !is_readable($envFile)) {
            return;
        }
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $key = trim($key);
                $val = trim($val);
                if (
                    (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                    (str_starts_with($val, "'") && str_ends_with($val, "'"))
                ) {
                    $val = substr($val, 1, -1);
                }
                if (!array_key_exists($key, $_SERVER) && !array_key_exists($key, $_ENV) && getenv($key) === false) {
                    putenv("{$key}={$val}");
                    $_ENV[$key] = $val;
                    $_SERVER[$key] = $val;
                }
            }
        }
    }
}
falhenLoadEnv();

// Load custom DB credentials override if present
$dbCredsFile = __DIR__ . '/db_credentials.json';
$customDBCreds = file_exists($dbCredsFile) ? json_decode(@file_get_contents($dbCredsFile), true) : null;

$isCpanel = (strpos(__DIR__, 'henadinnovate') !== false || file_exists('/home/henadinnovate'));

if (is_array($customDBCreds) && !empty($customDBCreds['user'])) {
    $resolvedDbHost = $customDBCreds['host'] ?? ($isCpanel ? 'localhost' : '127.0.0.1');
    $resolvedDbPort = $customDBCreds['port'] ?? '3306';
    $resolvedDbName = $customDBCreds['name'] ?? ($isCpanel ? 'henadinnovate_falhen' : 'falhen_db');
    $resolvedDbUser = $customDBCreds['user'] ?? ($isCpanel ? 'henadinnovate_falhen' : 'root');
    $resolvedDbPass = $customDBCreds['pass'] ?? '';
} else {
    $defaultDbName = $isCpanel ? 'henadinnovate_falhen' : 'falhen_db';
    $defaultDbUser = $isCpanel ? 'henadinnovate_falhen' : 'root';
    $defaultDbPass = $isCpanel ? 'FalhenMedia2026!#' : 'Oluwatosin25#';
    $defaultDbHost = $isCpanel ? 'localhost' : '127.0.0.1';

    $resolvedDbHost = getenv('DB_HOST') ?: $defaultDbHost;
    $resolvedDbPort = getenv('DB_PORT') ?: '3306';
    $resolvedDbName = getenv('DB_NAME') ?: $defaultDbName;
    $resolvedDbUser = getenv('DB_USER') ?: $defaultDbUser;
    $resolvedDbPass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : $defaultDbPass;
}

if (!defined('DB_HOST'))
    define('DB_HOST', $resolvedDbHost);
if (!defined('DB_PORT'))
    define('DB_PORT', $resolvedDbPort);
if (!defined('DB_NAME'))
    define('DB_NAME', $resolvedDbName);
if (!defined('DB_USER'))
    define('DB_USER', $resolvedDbUser);
if (!defined('DB_PASS'))
    define('DB_PASS', $resolvedDbPass);

function getDBConnection($forceNew = false)
{
    static $pdo = null;
    if ($pdo !== null && !$forceNew) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 4,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ];

    // Priority connection candidates (socket first on cPanel, then TCP)
    $dsnCandidates = [];
    $envHost = getenv('DB_HOST');
    if (!empty($envHost)) {
        $dsnCandidates[] = "mysql:host={$envHost};port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    }

    // Unix sockets common in cPanel/Linux
    $cpanelSockets = [
        '/var/lib/mysql/mysql.sock',
        '/tmp/mysql.sock',
        '/var/run/mysqld/mysqld.sock'
    ];
    foreach ($cpanelSockets as $sock) {
        if (@file_exists($sock)) {
            $dsnCandidates[] = "mysql:unix_socket={$sock};dbname=" . DB_NAME . ";charset=utf8mb4";
        }
    }

    // Standard localhost socket resolution (matches cPanel 'username'@'localhost')
    $dsnCandidates[] = "mysql:host=localhost;dbname=" . DB_NAME . ";charset=utf8mb4";
    // TCP loopback
    $dsnCandidates[] = "mysql:host=127.0.0.1;port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";

    $dsnCandidates = array_values(array_unique($dsnCandidates));
    $lastException = null;

    foreach ($dsnCandidates as $dsn) {
        try {
            $conn = new PDO($dsn, DB_USER, DB_PASS, $options);
            if ($conn) {
                $pdo = $conn;
                $GLOBALS['falhen_db_active_dsn'] = $dsn;
                initDatabaseSchema($pdo, false);
                return $pdo;
            }
        } catch (PDOException $e) {
            $lastException = $e;
        }
    }

    $errMsg = $lastException ? $lastException->getMessage() : 'All MySQL connection transports exhausted';
    $GLOBALS['falhen_db_last_error'] = $errMsg;
    error_log("Database Connection Error: " . $errMsg);
    return false;
}

function initDatabaseSchema($pdo = null, $force = false)
{
    if (!$pdo) {
        $pdo = getDBConnection();
    }
    if (!$pdo)
        return;
    static $initialized = false;
    if ($initialized && !$force)
        return;

    // Skip expensive DDL/SHOW COLUMNS on hot web requests once current schema version is applied
    $schemaVersion = 'v20261223_dl_opt1';
    $markerDir = dirname(__DIR__) . '/storage';
    $markerFile = $markerDir . '/.schema_' . $schemaVersion;
    if (!$force && file_exists($markerFile)) {
        $initialized = true;
        return;
    }

    try {
        // 1. Ensure admin_users table exists with complete indexed schema
        $pdo->exec("CREATE TABLE IF NOT EXISTS `admin_users` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL UNIQUE,
            `email` VARCHAR(150) NOT NULL UNIQUE,
            `alt_email` VARCHAR(150) DEFAULT NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `full_name` VARCHAR(150) NOT NULL DEFAULT 'Staff Member',
            `role` VARCHAR(50) DEFAULT 'Staff',
            `avatar` VARCHAR(500) DEFAULT NULL,
            `is_owner` TINYINT(1) DEFAULT 0,
            `status` ENUM('active', 'pending_activation', 'suspended') DEFAULT 'active',
            `reset_otp` VARCHAR(64) DEFAULT NULL,
            `reset_token` VARCHAR(255) DEFAULT NULL,
            `reset_expires` DATETIME DEFAULT NULL,
            `remember_token` VARCHAR(255) DEFAULT NULL,
            `last_login_at` DATETIME DEFAULT NULL,
            `last_login_ip` VARCHAR(45) DEFAULT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_admin_users_email_status` (`email`, `status`),
            INDEX `idx_admin_users_username_status` (`username`, `status`),
            INDEX `idx_admin_users_alt_email` (`alt_email`),
            INDEX `idx_admin_users_remember_token` (`remember_token`),
            INDEX `idx_admin_users_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 2. Non-destructive column migrations for existing installations
        $columns = [];
        try {
            $colStmt = $pdo->query("SHOW COLUMNS FROM `admin_users`");
            $columns = $colStmt ? $colStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        } catch (Exception $e) {
        }

        if (!in_array('alt_email', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `alt_email` VARCHAR(150) DEFAULT NULL AFTER `email`");
        }
        if (!in_array('full_name', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `full_name` VARCHAR(150) NOT NULL DEFAULT 'Staff Member' AFTER `password_hash`");
        }
        if (!in_array('avatar', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `avatar` VARCHAR(500) DEFAULT NULL AFTER `role`");
        }
        if (!in_array('is_owner', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `is_owner` TINYINT(1) DEFAULT 0 AFTER `role`");
        }
        if (!in_array('status', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `status` ENUM('active', 'pending_activation', 'suspended') DEFAULT 'active' AFTER `is_owner`");
        }
        if (!in_array('reset_otp', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `reset_otp` VARCHAR(64) DEFAULT NULL AFTER `status`");
        }
        if (!in_array('last_login_at', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `last_login_at` DATETIME DEFAULT NULL AFTER `remember_token`");
        }
        if (!in_array('last_login_ip', $columns)) {
            @$pdo->exec("ALTER TABLE `admin_users` ADD COLUMN `last_login_ip` VARCHAR(45) DEFAULT NULL AFTER `last_login_at`");
        }

        // 3. Ensure site_settings, client_download_logs, client_download_tokens, system_backups, audit_logs exist
        $pdo->exec("CREATE TABLE IF NOT EXISTS `site_settings` (
            `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
            `setting_value` LONGTEXT NOT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `client_download_logs` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `client_name` VARCHAR(150) NOT NULL DEFAULT 'Client',
            `client_email` VARCHAR(150) NOT NULL DEFAULT '',
            `client_phone` VARCHAR(60) DEFAULT NULL,
            `organization` VARCHAR(150) DEFAULT NULL,
            `download_reason` VARCHAR(255) DEFAULT NULL,
            `access_tier` VARCHAR(50) NOT NULL DEFAULT 'authorized_client',
            `email_sent` TINYINT(1) NOT NULL DEFAULT 0,
            `batch_id` VARCHAR(100) DEFAULT NULL,
            `album_id` INT NOT NULL DEFAULT 0,
            `album_title` VARCHAR(255) NOT NULL DEFAULT '',
            `download_type` VARCHAR(100) NOT NULL DEFAULT 'ZIP Archive',
            `ip_address` VARCHAR(45) DEFAULT NULL,
            `user_agent` TEXT DEFAULT NULL,
            `downloaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_dl_email` (`client_email`),
            INDEX `idx_dl_album_tier_id` (`album_id`, `access_tier`, `id`),
            INDEX `idx_dl_tier_id` (`access_tier`, `id`),
            INDEX `idx_dl_date` (`downloaded_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `client_download_tokens` (
            `token` VARCHAR(64) NOT NULL PRIMARY KEY,
            `album_id` INT NOT NULL DEFAULT 0,
            `email` VARCHAR(255) NOT NULL DEFAULT '',
            `name` VARCHAR(255) DEFAULT 'Client',
            `phone` VARCHAR(64) DEFAULT NULL,
            `access_tier` VARCHAR(64) DEFAULT 'authorized_client',
            `created_at` INT NOT NULL DEFAULT 0,
            `expires_at` INT NOT NULL DEFAULT 0,
            INDEX `idx_expires` (`expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $dlColumns = [];
        try {
            $colStmt = $pdo->query("SHOW COLUMNS FROM `client_download_logs`");
            $dlColumns = $colStmt ? $colStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        } catch (Exception $e) {
        }

        if (!in_array('organization', $dlColumns)) {
            @$pdo->exec("ALTER TABLE `client_download_logs` ADD COLUMN `organization` VARCHAR(150) DEFAULT NULL AFTER `client_phone`");
        }
        if (!in_array('download_reason', $dlColumns)) {
            @$pdo->exec("ALTER TABLE `client_download_logs` ADD COLUMN `download_reason` VARCHAR(255) DEFAULT NULL AFTER `organization`");
        }
        if (!in_array('access_tier', $dlColumns)) {
            @$pdo->exec("ALTER TABLE `client_download_logs` ADD COLUMN `access_tier` VARCHAR(50) NOT NULL DEFAULT 'authorized_client' AFTER `download_reason`");
        }
        if (!in_array('email_sent', $dlColumns)) {
            @$pdo->exec("ALTER TABLE `client_download_logs` ADD COLUMN `email_sent` TINYINT(1) NOT NULL DEFAULT 0 AFTER `access_tier`");
        }
        if (!in_array('batch_id', $dlColumns)) {
            @$pdo->exec("ALTER TABLE `client_download_logs` ADD COLUMN `batch_id` VARCHAR(100) DEFAULT NULL AFTER `email_sent`");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS `system_backups` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `backup_type` VARCHAR(50) NOT NULL DEFAULT 'auto_deploy',
            `filename` VARCHAR(255) NOT NULL,
            `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `items_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `notes` TEXT DEFAULT NULL,
            `created_by` VARCHAR(80) NOT NULL DEFAULT 'System',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_backup_type` (`backup_type`),
            INDEX `idx_backup_date` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `audit_logs` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `actor_username` VARCHAR(150) NOT NULL DEFAULT 'system',
            `action_type` VARCHAR(100) NOT NULL,
            `entity_type` VARCHAR(100) NOT NULL DEFAULT 'system',
            `entity_id` VARCHAR(100) DEFAULT NULL,
            `details` TEXT DEFAULT NULL,
            `ip_address` VARCHAR(45) DEFAULT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_audit_actor` (`actor_username`),
            INDEX `idx_audit_action_created` (`action_type`, `created_at`),
            INDEX `idx_audit_entity` (`entity_type`, `entity_id`),
            INDEX `idx_audit_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `cookie_consent_logs` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `decision` VARCHAR(24) NOT NULL DEFAULT 'accepted',
            `analytics_granted` TINYINT(1) NOT NULL DEFAULT 0,
            `functional_granted` TINYINT(1) NOT NULL DEFAULT 1,
            `marketing_granted` TINYINT(1) NOT NULL DEFAULT 0,
            `page_path` VARCHAR(255) DEFAULT '/',
            `device_type` VARCHAR(20) DEFAULT 'desktop',
            `ip_hash` CHAR(64) DEFAULT NULL,
            `user_agent` VARCHAR(180) DEFAULT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_cookie_decision_created` (`decision`, `created_at`),
            INDEX `idx_cookie_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `dsar_requests` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `request_type` VARCHAR(120) NOT NULL,
            `full_name` VARCHAR(150) NOT NULL,
            `email` VARCHAR(190) NOT NULL,
            `verification_info` TEXT NOT NULL,
            `details` TEXT DEFAULT NULL,
            `ip_hash` CHAR(64) DEFAULT NULL,
            `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_dsar_status_created` (`status`, `created_at`),
            INDEX `idx_dsar_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 4. Run additional project DDL (clean statements without CREATE DATABASE/USE)
        $schemaFile = dirname(__DIR__) . '/database/schema.sql';
        if (file_exists($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            if (!empty($sql)) {
                $statements = array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $sql)));
                foreach ($statements as $stmtSql) {
                    if ($stmtSql === '' || strpos($stmtSql, '--') === 0)
                        continue;
                    try {
                        $pdo->exec($stmtSql);
                    } catch (Exception $e) {
                    }
                }
            }
        }

        // 5. Idempotent Index Optimization (add missing composite indexes & drop redundant indexes)
        $indexCheck = $pdo->prepare("SELECT COUNT(1) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?");
        $ensureIndex = function ($table, $indexName, $ddl) use ($pdo, $indexCheck) {
            try {
                $indexCheck->execute([$table, $indexName]);
                if ((int) $indexCheck->fetchColumn() === 0) {
                    $pdo->exec($ddl);
                }
            } catch (Exception $e) {
            }
        };
        $dropIndexIfExists = function ($table, $indexName) use ($pdo, $indexCheck) {
            try {
                $indexCheck->execute([$table, $indexName]);
                if ((int) $indexCheck->fetchColumn() > 0) {
                    $pdo->exec("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
                }
            } catch (Exception $e) {
            }
        };

        $ensureIndex('admin_users', 'idx_admin_users_remember_token', "ALTER TABLE `admin_users` ADD INDEX `idx_admin_users_remember_token` (`remember_token`)");
        $ensureIndex('admin_users', 'idx_admin_users_alt_email', "ALTER TABLE `admin_users` ADD INDEX `idx_admin_users_alt_email` (`alt_email`)");
        $ensureIndex('admin_users', 'idx_admin_users_status', "ALTER TABLE `admin_users` ADD INDEX `idx_admin_users_status` (`status`)");
        $ensureIndex('inquiries', 'idx_inquiries_status_created', "ALTER TABLE `inquiries` ADD INDEX `idx_inquiries_status_created` (`status`, `created_at`)");
        $ensureIndex('inquiries', 'idx_inquiries_email_created', "ALTER TABLE `inquiries` ADD INDEX `idx_inquiries_email_created` (`email`, `created_at`)");

        // 5b. Non-destructive schema evolution for `inquiries` & `inquiry_assignments`
        $inqColumns = [];
        try {
            $inqColStmt = $pdo->query("SHOW COLUMNS FROM `inquiries`");
            $inqColumns = $inqColStmt ? $inqColStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        } catch (Exception $e) {
        }
        if (!empty($inqColumns)) {
            @$pdo->exec("ALTER TABLE `inquiries` MODIFY COLUMN `status` VARCHAR(32) NOT NULL DEFAULT 'new'");
            if (!in_array('company', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `company` VARCHAR(150) DEFAULT NULL AFTER `phone`");
            }
            if (!in_array('source_page', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `source_page` VARCHAR(255) DEFAULT NULL AFTER `project_details`");
            }
            if (!in_array('assigned_to_username', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `assigned_to_username` VARCHAR(100) DEFAULT NULL AFTER `status`");
            }
            if (!in_array('assigned_to_name', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `assigned_to_name` VARCHAR(150) DEFAULT NULL AFTER `assigned_to_username`");
            }
            if (!in_array('assigned_to_email', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `assigned_to_email` VARCHAR(150) DEFAULT NULL AFTER `assigned_to_name`");
            }
            if (!in_array('assigned_by', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `assigned_by` VARCHAR(100) DEFAULT NULL AFTER `assigned_to_email`");
            }
            if (!in_array('assigned_at', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `assigned_at` DATETIME DEFAULT NULL AFTER `assigned_by`");
            }
            if (!in_array('assignment_note', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `assignment_note` TEXT DEFAULT NULL AFTER `assigned_at`");
            }
            if (!in_array('internal_notes', $inqColumns, true)) {
                @$pdo->exec("ALTER TABLE `inquiries` ADD COLUMN `internal_notes` TEXT DEFAULT NULL AFTER `assignment_note`");
            }
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS `inquiry_assignments` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `inquiry_id` INT NOT NULL,
            `assigned_to_username` VARCHAR(100) NOT NULL,
            `assigned_to_name` VARCHAR(150) NOT NULL,
            `assigned_to_email` VARCHAR(150) NOT NULL,
            `assigned_by_username` VARCHAR(100) NOT NULL,
            `assigned_by_name` VARCHAR(150) NOT NULL DEFAULT '',
            `note` TEXT DEFAULT NULL,
            `email_sent` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_inq_assign_inquiry` (`inquiry_id`, `created_at`),
            INDEX `idx_inq_assign_user` (`assigned_to_username`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $ensureIndex('inquiries', 'idx_inquiries_assignee_status_created', "ALTER TABLE `inquiries` ADD INDEX `idx_inquiries_assignee_status_created` (`assigned_to_username`, `status`, `created_at`)");
        $ensureIndex('inquiries', 'idx_inquiries_assignee_email', "ALTER TABLE `inquiries` ADD INDEX `idx_inquiries_assignee_email` (`assigned_to_email`, `created_at`)");
        $ensureIndex('client_download_logs', 'idx_dl_album_tier_id', "ALTER TABLE `client_download_logs` ADD INDEX `idx_dl_album_tier_id` (`album_id`, `access_tier`, `id`)");
        $ensureIndex('client_download_logs', 'idx_dl_tier_id', "ALTER TABLE `client_download_logs` ADD INDEX `idx_dl_tier_id` (`access_tier`, `id`)");
        $ensureIndex('client_download_logs', 'idx_dl_email_album_date', "ALTER TABLE `client_download_logs` ADD INDEX `idx_dl_email_album_date` (`client_email`, `album_id`, `downloaded_at`)");
        $ensureIndex('client_download_logs', 'idx_dl_album_date_id', "ALTER TABLE `client_download_logs` ADD INDEX `idx_dl_album_date_id` (`album_id`, `downloaded_at`, `id`)");
        $ensureIndex('audit_logs', 'idx_audit_action_created', "ALTER TABLE `audit_logs` ADD INDEX `idx_audit_action_created` (`action_type`, `created_at`)");

        // Drop redundant indexes that duplicate PRIMARY KEY or composite prefixes
        $dropIndexIfExists('site_settings', 'idx_site_settings_key');
        $dropIndexIfExists('client_download_tokens', 'idx_token_album');
        $dropIndexIfExists('client_download_logs', 'idx_dl_email');

        // Prune expired download tokens during schema version bump
        @$pdo->exec("DELETE FROM `client_download_tokens` WHERE `expires_at` > 0 AND `expires_at` < (UNIX_TIMESTAMP() - 86400) LIMIT 1000");

        // Persist schema version marker so subsequent web requests skip DDL completely
        if (!is_dir($markerDir)) {
            @mkdir($markerDir, 0755, true);
        }
        @file_put_contents($markerFile, date('c'));
        $initialized = true;
    } catch (Exception $e) {
        error_log("Schema Init Warning: " . $e->getMessage());
    }
}

/**
 * Test custom DB connection parameters live
 */
function testCustomDBConnection($host, $port, $name, $user, $pass)
{
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 4,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
    ];
    $candidates = [
        "mysql:host={$host};dbname={$name};charset=utf8mb4",
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
    ];
    if (in_array($host, ['localhost', '127.0.0.1'], true)) {
        foreach (['/var/lib/mysql/mysql.sock', '/tmp/mysql.sock', '/var/run/mysqld/mysqld.sock'] as $sock) {
            if (@file_exists($sock)) {
                $candidates[] = "mysql:unix_socket={$sock};dbname={$name};charset=utf8mb4";
            }
        }
    }
    $candidates = array_values(array_unique($candidates));
    $start = microtime(true);
    $lastErr = null;
    foreach ($candidates as $dsn) {
        try {
            $conn = new PDO($dsn, $user, $pass, $options);
            if ($conn) {
                $lat = round((microtime(true) - $start) * 1000, 2);
                $stmt = $conn->query("SELECT VERSION() as v");
                $ver = $stmt ? $stmt->fetchColumn() : 'Unknown';
                return [
                    'success' => true,
                    'latency_ms' => $lat,
                    'dsn' => $dsn,
                    'version' => $ver
                ];
            }
        } catch (PDOException $e) {
            $lastErr = $e->getMessage();
        }
    }
    return [
        'success' => false,
        'error' => $lastErr ?: 'Failed to connect with provided credentials'
    ];
}

/**
 * Persist custom DB credentials to config/db_credentials.json
 */
function saveDBCredentials($host, $port, $name, $user, $pass)
{
    $creds = [
        'host' => trim($host),
        'port' => trim($port) ?: '3306',
        'name' => trim($name),
        'user' => trim($user),
        'pass' => (string) $pass,
        'updated_at' => date('Y-m-d H:i:s'),
        'updated_by' => $_SESSION['admin_username'] ?? 'Admin'
    ];
    $filePath = __DIR__ . '/db_credentials.json';
    $res = @file_put_contents($filePath, json_encode($creds, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    if ($res !== false) {
        @chmod($filePath, 0600);
        return true;
    }
    return false;
}
