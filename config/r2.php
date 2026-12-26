<?php
/**
 * Cloudflare R2 (S3-Compatible) Storage Configuration
 * Falhen Productions — Zero-Downtime Cloudinary -> R2 Media Layer
 */

if (function_exists('falhenLoadEnv')) {
    falhenLoadEnv();
} elseif (file_exists(dirname(__DIR__) . '/config/db.php')) {
    require_once dirname(__DIR__) . '/config/db.php';
}

$__r2Env = static function (string $key, string $default = ''): string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return trim((string) $val);
    }
    if (!empty($_ENV[$key])) {
        return trim((string) $_ENV[$key]);
    }
    if (!empty($_SERVER[$key])) {
        return trim((string) $_SERVER[$key]);
    }
    return $default;
};

if (!defined('R2_ACCOUNT_ID')) {
    define('R2_ACCOUNT_ID', $__r2Env('R2_ACCOUNT_ID', ''));
}
if (!defined('R2_ACCESS_KEY_ID')) {
    define('R2_ACCESS_KEY_ID', $__r2Env('R2_ACCESS_KEY_ID', ''));
}
if (!defined('R2_SECRET_ACCESS_KEY')) {
    define('R2_SECRET_ACCESS_KEY', $__r2Env('R2_SECRET_ACCESS_KEY', ''));
}
if (!defined('R2_BUCKET_NAME')) {
    define('R2_BUCKET_NAME', $__r2Env('R2_BUCKET_NAME', ''));
}
if (!defined('R2_PUBLIC_BASE_URL')) {
    define('R2_PUBLIC_BASE_URL', rtrim($__r2Env('R2_PUBLIC_BASE_URL', ''), '/'));
}
if (!defined('USE_R2_UPLOADS')) {
    $rawFlag = strtolower($__r2Env('USE_R2_UPLOADS', 'false'));
    define('USE_R2_UPLOADS', in_array($rawFlag, ['true', '1', 'yes', 'on'], true));
}
if (!defined('USE_R2_DOWNLOADS')) {
    // Enabled by default ('true') so once R2_* credentials exist, single-photo & bulk .ZIP downloads serve from Cloudflare R2 edge
    $rawDlFlag = strtolower($__r2Env('USE_R2_DOWNLOADS', 'true'));
    define('USE_R2_DOWNLOADS', !in_array($rawDlFlag, ['false', '0', 'no', 'off'], true));
}
if (!defined('R2_WORKER_DOWNLOAD_SECRET')) {
    define('R2_WORKER_DOWNLOAD_SECRET', $__r2Env('R2_WORKER_DOWNLOAD_SECRET', ''));
}
if (!defined('R2_ENABLE_CF_IMAGE_RESIZING')) {
    $rawResize = strtolower($__r2Env('R2_ENABLE_CF_IMAGE_RESIZING', 'false'));
    define('R2_ENABLE_CF_IMAGE_RESIZING', in_array($rawResize, ['true', '1', 'yes', 'on'], true));
}
