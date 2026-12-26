<?php
/**
 * includes/r2_helper.php
 * Cloudflare R2 S3-Compatible Storage Client (AWS Signature V4) & Dual-Read Media URL Helper
 * Falhen Productions — Zero-Downtime Cloudinary -> R2 Architecture
 *
 * Features:
 * - Zero external Composer dependencies (native PHP cURL + hash_hmac AWS4-HMAC-SHA256)
 * - 1:1 client folder preservation via buildMediaKey(clientFolder, filename)
 * - Exact Content-Type detection & header enforcement on R2 PutObject
 * - Dual-read media URL resolution supporting legacy Cloudinary URLs + Cloudflare R2 URLs
 * - Force-download SigV4 presigned GetObject URLs with response-content-disposition=attachment
 * - Presigned PutObject URLs for direct browser PC-folder uploads when USE_R2_UPLOADS=true
 */

require_once __DIR__ . '/../config/r2.php';

/**
 * Check whether R2 S3 API credentials & bucket are configured.
 */
function isR2Configured(): bool
{
    return defined('R2_ACCOUNT_ID') && R2_ACCOUNT_ID !== ''
        && defined('R2_ACCESS_KEY_ID') && R2_ACCESS_KEY_ID !== ''
        && defined('R2_SECRET_ACCESS_KEY') && R2_SECRET_ACCESS_KEY !== ''
        && defined('R2_BUCKET_NAME') && R2_BUCKET_NAME !== ''
        && defined('R2_PUBLIC_BASE_URL') && R2_PUBLIC_BASE_URL !== '';
}

/**
 * Check whether new uploads should be routed to Cloudflare R2 instead of Cloudinary.
 * Defaults strictly to false until USE_R2_UPLOADS=true AND R2 credentials are set.
 */
function shouldUseR2Uploads(): bool
{
    return defined('USE_R2_UPLOADS') && USE_R2_UPLOADS === true && isR2Configured();
}

/**
 * Check whether client downloads (Single Photos + Bulk Gallery .ZIP archives) should be offloaded to Cloudflare R2.
 * Enabled automatically whenever R2 credentials are configured (unless USE_R2_DOWNLOADS=false).
 */
function shouldUseR2Downloads(): bool
{
    return (!defined('USE_R2_DOWNLOADS') || USE_R2_DOWNLOADS === true) && isR2Configured();
}

/**
 * Build a sanitized R2 object key that maps 1:1 from Cloudinary client folders.
 *
 * Examples:
 * - buildMediaKey('falhen/client-galleries/king-david-grad-shoot', 'king-david-grad-shoot-01.jpg')
 *   => 'falhen/client-galleries/king-david-grad-shoot/king-david-grad-shoot-01.jpg'
 * - buildMediaKey('falhen/client-galleries/drive-1g5-oU6QU5RHT6hxcYVljFfnH37Z', 'file-15ohQ5q5.jpg')
 *   => 'falhen/client-galleries/drive-1g5-oU6QU5RHT6hxcYVljFfnH37Z/file-15ohQ5q5.jpg'
 */
function buildMediaKey(string $clientFolder, string $filename): string
{
    // Normalize directory separators and strip traversal / control characters
    $rawFolder = str_replace('\\', '/', trim($clientFolder));
    $rawFolder = preg_replace('#/+#', '/', $rawFolder);
    $rawFolder = trim((string) $rawFolder, '/');

    $cleanSegments = [];
    if ($rawFolder !== '') {
        foreach (explode('/', $rawFolder) as $seg) {
            $seg = trim($seg);
            if ($seg === '' || $seg === '.' || $seg === '..') {
                continue;
            }
            // Replace spaces with hyphens and keep safe URL/S3 characters
            $seg = preg_replace('/\s+/', '-', $seg);
            $seg = preg_replace('/[^a-zA-Z0-9._-]/', '-', $seg);
            $seg = preg_replace('/-+/', '-', trim((string) $seg, '-.'));
            if ($seg !== '') {
                $cleanSegments[] = $seg;
            }
        }
    }

    // Sanitize filename while preserving extension
    $rawFile = str_replace('\\', '/', trim($filename));
    $baseFile = basename($rawFile);
    $ext = strtolower((string) pathinfo($baseFile, PATHINFO_EXTENSION));
    $stem = (string) pathinfo($baseFile, PATHINFO_FILENAME);
    if ($stem === '' || $stem === '.' || $stem === '..') {
        $stem = 'asset-' . substr(md5($filename . microtime(true)), 0, 12);
    }
    $stem = preg_replace('/\s+/', '-', trim($stem));
    $stem = preg_replace('/[^a-zA-Z0-9._-]/', '-', $stem);
    $stem = preg_replace('/-+/', '-', trim((string) $stem, '-.'));
    if ($stem === '') {
        $stem = 'asset';
    }

    $ext = preg_replace('/[^a-z0-9]/', '', $ext);
    $cleanFilename = ($ext !== '') ? "{$stem}.{$ext}" : $stem;

    // Prevent double-nesting if filename already started with the folder prefix
    if (!empty($cleanSegments)) {
        return implode('/', $cleanSegments) . '/' . $cleanFilename;
    }
    return $cleanFilename;
}

/**
 * Determine whether a URL is served from Cloudflare R2 (custom domain or r2.dev / r2.cloudflarestorage.com).
 */
function isR2Url($url): bool
{
    $u = trim((string) $url);
    if ($u === '' || !preg_match('#^https?://#i', $u)) {
        return false;
    }
    if (defined('R2_PUBLIC_BASE_URL') && R2_PUBLIC_BASE_URL !== '') {
        $base = rtrim(R2_PUBLIC_BASE_URL, '/');
        if (stripos($u, $base . '/') === 0 || strcasecmp($u, $base) === 0) {
            return true;
        }
    }
    $host = strtolower((string) (parse_url($u, PHP_URL_HOST) ?? ''));
    if ($host === '') {
        return false;
    }
    return (bool) preg_match('/(?:\.r2\.dev|\.r2\.cloudflarestorage\.com)$/i', $host);
}

/**
 * Build public R2 HTTPS URL from an R2 object key.
 */
function getR2PublicUrl(string $objectKey): string
{
    $cleanKey = ltrim(trim($objectKey), '/');
    $encodedSegments = array_map('rawurlencode', array_filter(explode('/', $cleanKey), 'strlen'));
    $encodedPath = implode('/', $encodedSegments);

    if (defined('R2_PUBLIC_BASE_URL') && R2_PUBLIC_BASE_URL !== '') {
        return rtrim(R2_PUBLIC_BASE_URL, '/') . '/' . $encodedPath;
    }
    if (defined('R2_ACCOUNT_ID') && R2_ACCOUNT_ID !== '' && defined('R2_BUCKET_NAME') && R2_BUCKET_NAME !== '') {
        return 'https://' . R2_ACCOUNT_ID . '.r2.cloudflarestorage.com/' . rawurlencode(R2_BUCKET_NAME) . '/' . $encodedPath;
    }
    return $encodedPath;
}

/**
 * Extract the decoded R2 object key from a public R2 URL.
 */
function extractR2KeyFromUrl(string $url): string
{
    $u = trim($url);
    if (!isR2Url($u)) {
        return '';
    }
    // Strip query string
    $noQuery = strtok($u, '?') ?: $u;

    if (defined('R2_PUBLIC_BASE_URL') && R2_PUBLIC_BASE_URL !== '') {
        $base = rtrim(R2_PUBLIC_BASE_URL, '/') . '/';
        if (stripos($noQuery, $base) === 0) {
            $rel = substr($noQuery, strlen($base));
            return implode('/', array_map('rawurldecode', explode('/', ltrim($rel, '/'))));
        }
    }

    $path = ltrim((string) (parse_url($noQuery, PHP_URL_PATH) ?? ''), '/');
    if ($path === '') {
        return '';
    }
    $host = strtolower((string) (parse_url($noQuery, PHP_URL_HOST) ?? ''));
    if (str_ends_with($host, '.r2.cloudflarestorage.com') && defined('R2_BUCKET_NAME') && R2_BUCKET_NAME !== '') {
        $bucketPrefix = R2_BUCKET_NAME . '/';
        if (stripos($path, $bucketPrefix) === 0) {
            $path = substr($path, strlen($bucketPrefix));
        }
    }
    return implode('/', array_map('rawurldecode', explode('/', $path)));
}

/**
 * Parse a Cloudinary asset URL into its original master URL (zero downscaling/transforms),
 * client folder prefix, filename (with extension), and target 1:1 R2 key.
 */
function parseCloudinaryAssetForR2(string $cloudinaryUrl, string $fallbackFolder = 'falhen/client-galleries/misc'): array
{
    $u = trim($cloudinaryUrl);
    if ($u === '' || !preg_match('#res\.cloudinary\.com/([^/]+)/(image|video|raw)/upload/(.+)$#i', $u, $m)) {
        return [
            'valid'         => false,
            'master_url'    => $u,
            'resource_type' => 'image',
            'public_id'     => '',
            'ext'           => 'jpg',
            'client_folder' => $fallbackFolder,
            'filename'      => '',
            'r2_key'        => ''
        ];
    }

    $cloudName = $m[1];
    $resourceType = strtolower($m[2]);
    $tail = strtok($m[3], '?') ?: $m[3];
    $segments = array_values(array_filter(explode('/', $tail), 'strlen'));

    $versionSeg = '';
    $versionIdx = -1;
    foreach ($segments as $i => $seg) {
        if (preg_match('/^v\d+$/', $seg)) {
            $versionSeg = $seg;
            $versionIdx = $i;
            break;
        }
    }

    if ($versionIdx >= 0) {
        $assetSegments = array_slice($segments, $versionIdx + 1);
    } else {
        $assetSegments = $segments;
        // Strip leading Cloudinary transformation chains (e.g. f_auto,q_auto, w_1600, fl_attachment)
        while (count($assetSegments) > 1 && preg_match('/^(?:[a-z]{1,3}_[^,]+(?:,[a-z]{1,3}_[^,]+)*)$/i', $assetSegments[0])) {
            array_shift($assetSegments);
        }
    }

    $decodedSegments = array_map('rawurldecode', $assetSegments);
    $lastSeg = array_pop($decodedSegments) ?? 'asset.jpg';
    $ext = strtolower((string) pathinfo($lastSeg, PATHINFO_EXTENSION));
    $stem = (string) pathinfo($lastSeg, PATHINFO_FILENAME);
    if ($ext === '') {
        $ext = ($resourceType === 'video') ? 'mp4' : 'jpg';
        $stem = $lastSeg;
    }

    $folderPath = !empty($decodedSegments) ? implode('/', $decodedSegments) : trim($fallbackFolder, '/');
    $publicId = ($folderPath !== '' ? ($folderPath . '/') : '') . $stem;
    $filename = "{$stem}.{$ext}";
    $r2Key = buildMediaKey($folderPath, $filename);

    // Build zero-transformation original master Cloudinary URL
    $encodedAssetPath = implode('/', array_map('rawurlencode', array_merge($decodedSegments, [$filename])));
    $masterUrl = "https://res.cloudinary.com/{$cloudName}/{$resourceType}/upload/"
        . ($versionSeg !== '' ? ($versionSeg . '/') : '')
        . $encodedAssetPath;

    return [
        'valid'         => true,
        'master_url'    => $masterUrl,
        'resource_type' => $resourceType,
        'public_id'     => $publicId,
        'ext'           => $ext,
        'client_folder' => $folderPath,
        'filename'      => $filename,
        'r2_key'        => $r2Key
    ];
}

/**
 * Detect exact MIME Content-Type for an asset by local file inspection, upstream HTTP header, and extension.
 */
function detectMediaContentType(string $pathOrFilename, string $upstreamMime = ''): string
{
    $extMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'avif' => 'image/avif',
        'heic' => 'image/heic',
        'svg'  => 'image/svg+xml',
        'mp4'  => 'video/mp4',
        'mov'  => 'video/quicktime',
        'webm' => 'video/webm',
        'pdf'  => 'application/pdf',
        'zip'  => 'application/zip',
    ];

    $cleanUpstream = strtolower(trim(explode(';', $upstreamMime)[0] ?? ''));
    if ($cleanUpstream !== '' && $cleanUpstream !== 'application/octet-stream' && $cleanUpstream !== 'binary/octet-stream') {
        return $cleanUpstream;
    }

    if (is_file($pathOrFilename) && function_exists('finfo_open')) {
        $fi = @finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $detected = strtolower(trim((string) @finfo_file($fi, $pathOrFilename)));
            @finfo_close($fi);
            if ($detected !== '' && $detected !== 'application/octet-stream') {
                return $detected;
            }
        }
    }

    $cleanPath = strtok($pathOrFilename, '?') ?: $pathOrFilename;
    $ext = strtolower((string) pathinfo($cleanPath, PATHINFO_EXTENSION));
    return $extMap[$ext] ?? 'image/jpeg';
}

/**
 * Map MIME Content-Type to canonical file extension.
 */
function mimeToExtension(string $mime, string $fallback = 'jpg'): string
{
    $map = [
        'image/jpeg'      => 'jpg',
        'image/jpg'       => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'image/gif'       => 'gif',
        'image/avif'      => 'avif',
        'image/heic'      => 'heic',
        'image/svg+xml'   => 'svg',
        'video/mp4'       => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm'      => 'webm',
        'application/pdf' => 'pdf',
    ];
    $clean = strtolower(trim(explode(';', $mime)[0] ?? ''));
    return $map[$clean] ?? $fallback;
}

/**
 * Unified Dual-Read Media URL Helper:
 * - Supports legacy Cloudinary URLs (with optional Cloudinary transforms like f_auto,q_auto or w_1600)
 * - Supports Cloudflare R2 URLs (and bare R2 keys when R2_PUBLIC_BASE_URL is configured)
 * - Supports Google Drive preview URLs (=w1600, =w3840)
 */
function getMediaUrl($pathOrUrl, array $options = []): string
{
    $raw = trim((string) $pathOrUrl);
    $cloudinaryTransform = isset($options['cloudinary_transform']) ? (string) $options['cloudinary_transform'] : 'f_auto,q_auto';
    $width = isset($options['width']) ? (int) $options['width'] : 0;

    if ($raw === '') {
        return function_exists('getCloudinaryUrl') ? getCloudinaryUrl('', $cloudinaryTransform) : '';
    }

    // 1. Cloudflare R2 URL (Dual-Read: migrated or newly uploaded R2 object)
    if (isR2Url($raw)) {
        if ($width > 0 && defined('R2_ENABLE_CF_IMAGE_RESIZING') && R2_ENABLE_CF_IMAGE_RESIZING === true) {
            $parsed = parse_url($raw);
            if (!empty($parsed['scheme']) && !empty($parsed['host']) && !empty($parsed['path'])) {
                $quality = (int) ($options['quality'] ?? 90);
                $fit = (string) ($options['fit'] ?? 'scale-down');
                return $parsed['scheme'] . '://' . $parsed['host']
                    . "/cdn-cgi/image/width={$width},quality={$quality},fit={$fit},format=auto"
                    . $parsed['path'];
            }
        }
        return $raw;
    }

    // 2. Legacy Cloudinary URL
    if (function_exists('isCloudinaryUrl') && isCloudinaryUrl($raw)) {
        return getCloudinaryUrl($raw, $cloudinaryTransform);
    }

    // 3. Google Drive lh3 preview URL
    if (strpos($raw, 'lh3.googleusercontent.com/d/') !== false && $width > 0) {
        return (string) preg_replace('/=w\d+.*$/', '=w' . $width, $raw);
    }

    // 4. Relative R2 object key (if stored as key rather than full URL)
    if (!preg_match('#^https?://#i', $raw) && !str_starts_with($raw, '/') && defined('R2_PUBLIC_BASE_URL') && R2_PUBLIC_BASE_URL !== '' && preg_match('/\.[a-z0-9]{2,5}$/i', $raw)) {
        return getR2PublicUrl($raw);
    }

    return function_exists('getCloudinaryUrl') ? getCloudinaryUrl($raw, $cloudinaryTransform) : $raw;
}

/**
 * Internal helper: RFC 3986 URI encoding for AWS SigV4 canonical paths & query strings.
 */
function r2AwsUriEncode(string $value, bool $encodeSlash = true): string
{
    $encoded = rawurlencode($value);
    if (!$encodeSlash) {
        $encoded = str_replace('%2F', '/', $encoded);
    }
    return $encoded;
}

/**
 * Internal helper: Derive AWS Signature V4 signing key (`auto` region, `s3` service for Cloudflare R2).
 */
function r2DeriveSigningKey(string $secretKey, string $dateStamp, string $region = 'auto', string $service = 's3'): string
{
    $kDate    = hash_hmac('sha256', $dateStamp, 'AWS4' . $secretKey, true);
    $kRegion  = hash_hmac('sha256', $region, $kDate, true);
    $kService = hash_hmac('sha256', $service, $kRegion, true);
    return hash_hmac('sha256', 'aws4_request', $kService, true);
}

/**
 * Generate a short-lived S3 SigV4 Presigned URL for Cloudflare R2 (`GET` download or `PUT` direct upload).
 *
 * Equivalent to `@aws-sdk/client-s3` `getSignedUrl(s3, new GetObjectCommand({ Bucket, Key, ResponseContentDisposition }))`.
 */
function r2CreatePresignedUrl(
    string $method,
    string $objectKey,
    int $expiresSeconds = 900,
    array $queryOverrides = [],
    array $extraSignedHeaders = []
): string {
    if (!defined('R2_ACCOUNT_ID') || R2_ACCOUNT_ID === '' || !defined('R2_ACCESS_KEY_ID') || R2_ACCESS_KEY_ID === '' || !defined('R2_SECRET_ACCESS_KEY') || R2_SECRET_ACCESS_KEY === '' || !defined('R2_BUCKET_NAME') || R2_BUCKET_NAME === '') {
        return '';
    }

    $method = strtoupper(trim($method));
    $expiresSeconds = max(60, min(86400, $expiresSeconds));
    $cleanKey = ltrim(trim($objectKey), '/');
    $host = R2_ACCOUNT_ID . '.r2.cloudflarestorage.com';
    $region = 'auto';
    $service = 's3';

    $now = time();
    $amzDate = gmdate('Ymd\THis\Z', $now);
    $dateStamp = gmdate('Ymd', $now);
    $credentialScope = "{$dateStamp}/{$region}/{$service}/aws4_request";

    $canonicalUri = '/' . r2AwsUriEncode(R2_BUCKET_NAME, true) . '/' . r2AwsUriEncode($cleanKey, false);

    $headersToSign = ['host' => $host];
    foreach ($extraSignedHeaders as $hk => $hv) {
        $headersToSign[strtolower(trim((string) $hk))] = trim((string) $hv);
    }
    ksort($headersToSign);

    $canonicalHeaders = '';
    foreach ($headersToSign as $hk => $hv) {
        $canonicalHeaders .= $hk . ':' . preg_replace('/\s+/', ' ', $hv) . "\n";
    }
    $signedHeadersList = implode(';', array_keys($headersToSign));

    $queryParams = array_merge($queryOverrides, [
        'X-Amz-Algorithm'     => 'AWS4-HMAC-SHA256',
        'X-Amz-Credential'    => R2_ACCESS_KEY_ID . '/' . $credentialScope,
        'X-Amz-Date'          => $amzDate,
        'X-Amz-Expires'       => (string) $expiresSeconds,
        'X-Amz-SignedHeaders' => $signedHeadersList,
    ]);

    $encodedQueryPairs = [];
    foreach ($queryParams as $qk => $qv) {
        $encodedQueryPairs[r2AwsUriEncode((string) $qk, true)] = r2AwsUriEncode((string) $qv, true);
    }
    ksort($encodedQueryPairs);

    $canonicalQueryParts = [];
    foreach ($encodedQueryPairs as $ek => $ev) {
        $canonicalQueryParts[] = "{$ek}={$ev}";
    }
    $canonicalQuery = implode('&', $canonicalQueryParts);

    $canonicalRequest = implode("\n", [
        $method,
        $canonicalUri,
        $canonicalQuery,
        $canonicalHeaders,
        $signedHeadersList,
        'UNSIGNED-PAYLOAD',
    ]);

    $stringToSign = implode("\n", [
        'AWS4-HMAC-SHA256',
        $amzDate,
        $credentialScope,
        hash('sha256', $canonicalRequest),
    ]);

    $signingKey = r2DeriveSigningKey(R2_SECRET_ACCESS_KEY, $dateStamp, $region, $service);
    $signature = hash_hmac('sha256', $stringToSign, $signingKey);

    return "https://{$host}{$canonicalUri}?{$canonicalQuery}&X-Amz-Signature={$signature}";
}

/**
 * Build a force-download URL for an R2 asset:
 * 1. If an R2 Edge Download Worker secret (`R2_WORKER_DOWNLOAD_SECRET`) and `R2_PUBLIC_BASE_URL` are configured,
 *    generates a compact HMAC-signed Cloudflare Worker download URL (`?dl=1&filename=...&exp=...&sig=...`).
 * 2. Otherwise generates a standard S3 SigV4 Presigned `GetObject` URL against Cloudflare R2 with
 *    `response-content-disposition: attachment; filename="..."`.
 */
function buildR2AttachmentDownloadUrl(string $r2UrlOrKey, string $downloadFilename, int $expiresSeconds = 900): string
{
    $key = isR2Url($r2UrlOrKey) ? extractR2KeyFromUrl($r2UrlOrKey) : ltrim(trim($r2UrlOrKey), '/');
    if ($key === '') {
        return '';
    }
    $safeFile = preg_replace('/[^a-zA-Z0-9._ -]/', '_', basename($downloadFilename));
    if ($safeFile === '') {
        $safeFile = basename($key) ?: 'photo.jpg';
    }
    $mime = detectMediaContentType($safeFile !== '' ? $safeFile : $key);

    if (defined('R2_WORKER_DOWNLOAD_SECRET') && R2_WORKER_DOWNLOAD_SECRET !== '' && defined('R2_PUBLIC_BASE_URL') && R2_PUBLIC_BASE_URL !== '') {
        $exp = time() + max(60, $expiresSeconds);
        $payload = "{$key}|{$safeFile}|{$exp}";
        $sig = hash_hmac('sha256', $payload, R2_WORKER_DOWNLOAD_SECRET);
        $pubUrl = getR2PublicUrl($key);
        return $pubUrl . '?dl=1&filename=' . rawurlencode($safeFile) . '&exp=' . $exp . '&sig=' . $sig;
    }

    $overrides = [
        'response-content-disposition' => 'attachment; filename="' . $safeFile . '"',
        'response-content-type'        => $mime,
    ];
    return r2CreatePresignedUrl('GET', $key, $expiresSeconds, $overrides);
}

/**
 * Execute a signed AWS SigV4 HTTP request (HEAD, PUT, POST, GET, DELETE) against Cloudflare R2 S3 API.
 * Supports S3 query parameters (e.g. ?uploads, ?partNumber=1&uploadId=..., ?list-type=2&prefix=...).
 */
function r2SignedRequest(
    string $method,
    string $objectKey,
    array $headers = [],
    string $bodyOrFilePath = '',
    bool $bodyIsFilePath = false,
    int $timeoutSec = 60,
    array $queryParams = []
): array {
    if (!defined('R2_ACCOUNT_ID') || R2_ACCOUNT_ID === '' || !defined('R2_ACCESS_KEY_ID') || R2_ACCESS_KEY_ID === '' || !defined('R2_SECRET_ACCESS_KEY') || R2_SECRET_ACCESS_KEY === '' || !defined('R2_BUCKET_NAME') || R2_BUCKET_NAME === '') {
        return ['success' => false, 'status' => 0, 'message' => 'Cloudflare R2 credentials are not configured.'];
    }

    $method = strtoupper(trim($method));
    $cleanKey = ltrim(trim($objectKey), '/');
    $host = R2_ACCOUNT_ID . '.r2.cloudflarestorage.com';
    $region = 'auto';
    $service = 's3';

    $payloadHash = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'; // SHA-256 of ''
    $contentLength = 0;

    if ($method === 'PUT' || $method === 'POST') {
        if ($bodyIsFilePath) {
            if (!is_file($bodyOrFilePath)) {
                return ['success' => false, 'status' => 0, 'message' => 'Local file for R2 upload does not exist.'];
            }
            $payloadHash = hash_file('sha256', $bodyOrFilePath) ?: $payloadHash;
            $contentLength = (int) filesize($bodyOrFilePath);
        } elseif ($bodyOrFilePath !== '') {
            $payloadHash = hash('sha256', $bodyOrFilePath);
            $contentLength = strlen($bodyOrFilePath);
        }
    }

    $now = time();
    $amzDate = gmdate('Ymd\THis\Z', $now);
    $dateStamp = gmdate('Ymd', $now);
    $credentialScope = "{$dateStamp}/{$region}/{$service}/aws4_request";
    $canonicalUri = '/' . r2AwsUriEncode(R2_BUCKET_NAME, true) . ($cleanKey !== '' ? ('/' . r2AwsUriEncode($cleanKey, false)) : '');

    // Build canonical query string (sorted by encoded parameter name per AWS SigV4 spec)
    $encodedQueryMap = [];
    foreach ($queryParams as $qk => $qv) {
        $encodedQueryMap[r2AwsUriEncode((string) $qk, true)] = ($qv === null || $qv === '')
            ? ''
            : r2AwsUriEncode((string) $qv, true);
    }
    ksort($encodedQueryMap);
    $canonicalQueryParts = [];
    foreach ($encodedQueryMap as $ek => $ev) {
        $canonicalQueryParts[] = "{$ek}={$ev}";
    }
    $canonicalQuery = implode('&', $canonicalQueryParts);

    $normHeaders = [
        'host'                 => $host,
        'x-amz-content-sha256' => $payloadHash,
        'x-amz-date'           => $amzDate,
    ];
    foreach ($headers as $hk => $hv) {
        $normHeaders[strtolower(trim((string) $hk))] = trim((string) $hv);
    }
    ksort($normHeaders);

    $canonicalHeaders = '';
    foreach ($normHeaders as $hk => $hv) {
        $canonicalHeaders .= $hk . ':' . preg_replace('/\s+/', ' ', $hv) . "\n";
    }
    $signedHeadersList = implode(';', array_keys($normHeaders));

    $canonicalRequest = implode("\n", [
        $method,
        $canonicalUri,
        $canonicalQuery,
        $canonicalHeaders,
        $signedHeadersList,
        $payloadHash,
    ]);

    $stringToSign = implode("\n", [
        'AWS4-HMAC-SHA256',
        $amzDate,
        $credentialScope,
        hash('sha256', $canonicalRequest),
    ]);

    $signingKey = r2DeriveSigningKey(R2_SECRET_ACCESS_KEY, $dateStamp, $region, $service);
    $signature = hash_hmac('sha256', $stringToSign, $signingKey);

    $authHeader = "AWS4-HMAC-SHA256 Credential=" . R2_ACCESS_KEY_ID . "/{$credentialScope}, SignedHeaders={$signedHeadersList}, Signature={$signature}";

    $curlHeaders = ["Authorization: {$authHeader}"];
    foreach ($normHeaders as $hk => $hv) {
        if ($hk === 'host') {
            continue;
        }
        $curlHeaders[] = "{$hk}: {$hv}";
    }

    $endpoint = "https://{$host}{$canonicalUri}" . ($canonicalQuery !== '' ? "?{$canonicalQuery}" : '');
    $respHeaders = [];
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $curlHeaders,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeoutSec,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => static function ($curl, $headerLine) use (&$respHeaders) {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
    ]);

    $fp = null;
    if ($method === 'HEAD') {
        curl_setopt($ch, CURLOPT_NOBODY, true);
    } elseif ($method === 'PUT' || $method === 'POST') {
        if ($bodyIsFilePath) {
            $fp = @fopen($bodyOrFilePath, 'rb');
            if (!$fp) {
                curl_close($ch);
                return ['success' => false, 'status' => 0, 'message' => 'Could not open file for R2 upload stream.'];
            }
            curl_setopt($ch, CURLOPT_UPLOAD, true);
            curl_setopt($ch, CURLOPT_INFILE, $fp);
            curl_setopt($ch, CURLOPT_INFILESIZE, $contentLength);
        } else {
            $curlHeaders[] = 'Content-Length: ' . $contentLength;
            curl_setopt($ch, CURLOPT_HTTPHEADER, $curlHeaders);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyOrFilePath);
        }
    }

    $respBody = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);
    if (is_resource($fp)) {
        @fclose($fp);
    }

    if ($curlErr !== '') {
        return ['success' => false, 'status' => $status, 'message' => 'R2 cURL error: ' . $curlErr, 'headers' => $respHeaders];
    }

    return [
        'success' => ($status >= 200 && $status < 300),
        'status'  => $status,
        'headers' => $respHeaders,
        'body'    => (string) $respBody,
        'etag'    => isset($respHeaders['etag']) ? trim($respHeaders['etag'], '"') : '',
    ];
}

/**
 * HEAD check on Cloudflare R2 object to verify existence, byte size, and Content-Type.
 */
function r2HeadObject(string $objectKey): array
{
    $res = r2SignedRequest('HEAD', $objectKey, [], '', false, 20);
    return [
        'exists'         => ($res['status'] === 200),
        'status'         => $res['status'],
        'content_length' => isset($res['headers']['content-length']) ? (int) $res['headers']['content-length'] : 0,
        'content_type'   => $res['headers']['content-type'] ?? '',
        'etag'           => $res['etag'] ?? '',
    ];
}

/**
 * Upload a local file (or remote URL downloaded to a temp file) to Cloudflare R2
 * with exact Content-Type header and 1:1 folder preservation.
 */
function uploadToR2($fileOrUrl, string $clientFolder, string $filename, string $explicitContentType = ''): array
{
    if (!isR2Configured()) {
        return ['success' => false, 'message' => 'Cloudflare R2 credentials are missing.'];
    }

    $tmpDownloaded = '';
    $upstreamMime = $explicitContentType;
    $localFile = '';

    if (preg_match('#^https?://#i', (string) $fileOrUrl)) {
        $tmpDownloaded = tempnam(sys_get_temp_dir(), 'falhen_r2_');
        $fp = @fopen($tmpDownloaded, 'wb');
        if (!$fp) {
            return ['success' => false, 'message' => 'Could not allocate temporary buffer for R2 transfer.'];
        }
        $ch = curl_init((string) $fileOrUrl);
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 4,
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'FalhenMediaR2Sync/1.0',
        ]);
        curl_exec($ch);
        $dlCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $dlMime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $dlErr  = curl_error($ch);
        curl_close($ch);
        @fclose($fp);

        if ($dlErr !== '' || $dlCode !== 200 || !is_file($tmpDownloaded) || filesize($tmpDownloaded) < 64) {
            @unlink($tmpDownloaded);
            return ['success' => false, 'message' => "Source fetch failed (HTTP {$dlCode}): {$dlErr}"];
        }
        if ($upstreamMime === '' && $dlMime !== '') {
            $upstreamMime = $dlMime;
        }
        $localFile = $tmpDownloaded;
    } elseif (is_file((string) $fileOrUrl)) {
        $localFile = (string) $fileOrUrl;
    } else {
        return ['success' => false, 'message' => 'Invalid local file or remote URL for R2 upload.'];
    }

    $contentType = detectMediaContentType($localFile, $upstreamMime);
    // Ensure filename has an accurate extension matching the detected MIME if missing
    if (pathinfo($filename, PATHINFO_EXTENSION) === '') {
        $filename .= '.' . mimeToExtension($contentType, 'jpg');
    }

    $objectKey = buildMediaKey($clientFolder, $filename);
    $bytes = (int) filesize($localFile);

    $putRes = r2SignedRequest(
        'PUT',
        $objectKey,
        [
            'content-type'  => $contentType,
            'cache-control' => 'public, max-age=31536000, immutable',
        ],
        $localFile,
        true,
        120
    );

    if ($tmpDownloaded !== '' && is_file($tmpDownloaded)) {
        @unlink($tmpDownloaded);
    }

    if (empty($putRes['success'])) {
        return [
            'success' => false,
            'status'  => $putRes['status'] ?? 0,
            'message' => $putRes['message'] ?? ('R2 PUT failed with HTTP ' . ($putRes['status'] ?? 0)),
        ];
    }

    return [
        'success'      => true,
        'key'          => $objectKey,
        'public_id'    => preg_replace('/\.[a-z0-9]{2,5}$/i', '', $objectKey),
        'url'          => getR2PublicUrl($objectKey),
        'content_type' => $contentType,
        'bytes'        => $bytes,
        'etag'         => $putRes['etag'] ?? '',
    ];
}

/**
 * Delete an object from Cloudflare R2 by key or public R2 URL.
 */
function deleteFromR2(string $keyOrUrl): array
{
    if (!isR2Configured()) {
        return ['success' => false, 'message' => 'R2 not configured.'];
    }
    $key = isR2Url($keyOrUrl) ? extractR2KeyFromUrl($keyOrUrl) : ltrim(trim($keyOrUrl), '/');
    if ($key === '') {
        return ['success' => false, 'message' => 'Could not resolve R2 object key.'];
    }
    $res = r2SignedRequest('DELETE', $key, [], '', false, 20);
    return [
        'success' => ($res['status'] === 204 || $res['status'] === 200 || $res['status'] === 404),
        'status'  => $res['status'],
        'key'     => $key,
    ];
}

/**
 * Upload arbitrarily large files (e.g. 100MB - 3GB full-gallery .ZIP archives) to Cloudflare R2
 * using streamed single PUT (< 64MB) or S3 Multipart Upload (>= 64MB in 25MB chunks, < 30MB PHP RAM).
 */
function r2UploadFileSmart(
    string $objectKey,
    string $localFilePath,
    string $contentType = 'application/zip',
    int $multipartThreshold = 67108864
): array {
    if (!isR2Configured()) {
        return ['success' => false, 'message' => 'Cloudflare R2 credentials are not configured.'];
    }
    if (!is_file($localFilePath)) {
        return ['success' => false, 'message' => 'Local file does not exist for R2 upload.'];
    }

    $cleanKey = ltrim(trim($objectKey), '/');
    $totalSize = (int) filesize($localFilePath);
    if ($contentType === '') {
        $contentType = detectMediaContentType($localFilePath);
    }

    // Fast single-PUT stream for files under 64 MB
    if ($totalSize < $multipartThreshold) {
        $put = r2SignedRequest(
            'PUT',
            $cleanKey,
            [
                'content-type'  => $contentType,
                'cache-control' => 'public, max-age=604800',
            ],
            $localFilePath,
            true,
            240
        );
        if (empty($put['success'])) {
            return ['success' => false, 'message' => $put['message'] ?? ('R2 PUT HTTP ' . ($put['status'] ?? 0))];
        }
        return [
            'success'      => true,
            'key'          => $cleanKey,
            'url'          => getR2PublicUrl($cleanKey),
            'bytes'        => $totalSize,
            'content_type' => $contentType,
            'etag'         => $put['etag'] ?? '',
        ];
    }

    // S3 Multipart Upload for large .ZIP archives (>= 64 MB)
    $initRes = r2SignedRequest(
        'POST',
        $cleanKey,
        ['content-type' => $contentType],
        '',
        false,
        30,
        ['uploads' => '']
    );
    if (empty($initRes['success']) || !preg_match('/<UploadId>([^<]+)<\/UploadId>/i', (string) ($initRes['body'] ?? ''), $um)) {
        return ['success' => false, 'message' => 'Failed to initiate R2 Multipart Upload (HTTP ' . ($initRes['status'] ?? 0) . ')'];
    }
    $uploadId = trim($um[1]);

    $partSize = 25 * 1024 * 1024; // 25 MB parts
    $fp = @fopen($localFilePath, 'rb');
    if (!$fp) {
        r2SignedRequest('DELETE', $cleanKey, [], '', false, 20, ['uploadId' => $uploadId]);
        return ['success' => false, 'message' => 'Could not open local archive for multipart read.'];
    }

    $completedParts = [];
    $partNumber = 1;

    while (!feof($fp)) {
        $chunkTmp = tempnam(sys_get_temp_dir(), 'falhen_r2_part_');
        $cfp = @fopen($chunkTmp, 'wb');
        if (!$cfp) {
            @fclose($fp);
            r2SignedRequest('DELETE', $cleanKey, [], '', false, 20, ['uploadId' => $uploadId]);
            return ['success' => false, 'message' => 'Could not open temporary buffer for R2 multipart chunk.'];
        }
        $copied = stream_copy_to_stream($fp, $cfp, $partSize);
        @fclose($cfp);

        if ($copied === false || $copied === 0) {
            @unlink($chunkTmp);
            break;
        }

        $partOk = false;
        $partEtag = '';
        for ($attempt = 0; $attempt < 3; $attempt++) {
            if ($attempt > 0) {
                usleep($attempt * 600000);
            }
            $pRes = r2SignedRequest(
                'PUT',
                $cleanKey,
                [],
                $chunkTmp,
                true,
                240,
                [
                    'partNumber' => (string) $partNumber,
                    'uploadId'   => $uploadId,
                ]
            );
            if (!empty($pRes['success']) && !empty($pRes['etag'])) {
                $partOk = true;
                $partEtag = $pRes['etag'];
                break;
            }
        }
        @unlink($chunkTmp);

        if (!$partOk) {
            @fclose($fp);
            r2SignedRequest('DELETE', $cleanKey, [], '', false, 20, ['uploadId' => $uploadId]);
            return ['success' => false, 'message' => "R2 Multipart UploadPart #{$partNumber} failed."];
        }

        $completedParts[$partNumber] = $partEtag;
        $partNumber++;
    }
    @fclose($fp);

    if (empty($completedParts)) {
        r2SignedRequest('DELETE', $cleanKey, [], '', false, 20, ['uploadId' => $uploadId]);
        return ['success' => false, 'message' => 'No multipart chunks read from archive.'];
    }

    $xmlParts = '<CompleteMultipartUpload>';
    foreach ($completedParts as $pNum => $etag) {
        $safeEtag = htmlspecialchars('"' . trim($etag, '"') . '"', ENT_XML1, 'UTF-8');
        $xmlParts .= "<Part><PartNumber>{$pNum}</PartNumber><ETag>{$safeEtag}</ETag></Part>";
    }
    $xmlParts .= '</CompleteMultipartUpload>';

    $compRes = r2SignedRequest(
        'POST',
        $cleanKey,
        ['content-type' => 'application/xml'],
        $xmlParts,
        false,
        60,
        ['uploadId' => $uploadId]
    );
    if (empty($compRes['success']) || stripos((string) ($compRes['body'] ?? ''), '<Error>') !== false) {
        r2SignedRequest('DELETE', $cleanKey, [], '', false, 20, ['uploadId' => $uploadId]);
        return ['success' => false, 'message' => 'R2 CompleteMultipartUpload failed (HTTP ' . ($compRes['status'] ?? 0) . ')'];
    }

    return [
        'success'      => true,
        'key'          => $cleanKey,
        'url'          => getR2PublicUrl($cleanKey),
        'bytes'        => $totalSize,
        'content_type' => $contentType,
        'multipart'    => true,
        'parts'        => count($completedParts),
    ];
}

/**
 * List object keys in Cloudflare R2 under a folder prefix (S3 ListObjectsV2).
 */
function r2ListObjectKeysByPrefix(string $prefix, int $maxKeys = 200): array
{
    if (!isR2Configured()) {
        return [];
    }
    $cleanPrefix = ltrim(trim($prefix), '/');
    $res = r2SignedRequest(
        'GET',
        '',
        [],
        '',
        false,
        25,
        [
            'list-type' => '2',
            'max-keys'  => (string) max(1, min(1000, $maxKeys)),
            'prefix'    => $cleanPrefix,
        ]
    );
    if (empty($res['success']) || empty($res['body'])) {
        return [];
    }
    $keys = [];
    if (preg_match_all('/<Key>([^<]+)<\/Key>/i', (string) $res['body'], $matches)) {
        foreach ($matches[1] as $rawXmlKey) {
            $decoded = html_entity_decode($rawXmlKey, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            if ($decoded !== '') {
                $keys[] = $decoded;
            }
        }
    }
    return $keys;
}

/**
 * Delete superseded objects in Cloudflare R2 under a given prefix (e.g. old cached .ZIP archives for an album).
 */
function r2PrunePrefixExcept(string $prefix, string $keepExactKey = ''): int
{
    if (!isR2Configured()) {
        return 0;
    }
    $keys = r2ListObjectKeysByPrefix($prefix, 200);
    $keepClean = ltrim(trim($keepExactKey), '/');
    $deleted = 0;
    foreach ($keys as $k) {
        if ($keepClean !== '' && $k === $keepClean) {
            continue;
        }
        $del = deleteFromR2($k);
        if (!empty($del['success'])) {
            $deleted++;
        }
    }
    return $deleted;
}

/**
 * Resolve or lazily promote any single photo asset (R2, Cloudinary, or Google Drive) into Cloudflare R2
 * and return its signed force-download attachment URL (`ResponseContentDisposition: attachment`).
 */
function resolveR2ForceDownloadUrlForPhoto(
    string $sourceUrl,
    string $downloadFilename,
    string $albumSlug = 'gallery',
    string $driveFolderId = '',
    int $photoIndex = 0,
    int $expiresSeconds = 900
): string {
    if (!shouldUseR2Downloads()) {
        return '';
    }

    // 1. Already an R2 URL -> sign immediately
    if (isR2Url($sourceUrl)) {
        return buildR2AttachmentDownloadUrl($sourceUrl, $downloadFilename, $expiresSeconds);
    }

    // 2. Legacy Cloudinary URL -> map 1:1 to its deterministic R2 key; check HEAD or lazily push master to R2
    if (function_exists('isCloudinaryUrl') && isCloudinaryUrl($sourceUrl)) {
        $parsed = parseCloudinaryAssetForR2($sourceUrl, 'falhen/client-galleries/' . ($albumSlug ?: 'gallery'));
        if (!empty($parsed['valid']) && $parsed['r2_key'] !== '') {
            $r2Key = $parsed['r2_key'];
            $head = r2HeadObject($r2Key);
            if (!empty($head['exists']) && (int) $head['content_length'] > 64) {
                return buildR2AttachmentDownloadUrl($r2Key, $downloadFilename, $expiresSeconds);
            }
            $up = uploadToR2($parsed['master_url'], $parsed['client_folder'], $parsed['filename']);
            if (!empty($up['success']) && !empty($up['key'])) {
                return buildR2AttachmentDownloadUrl($up['key'], $downloadFilename, $expiresSeconds);
            }
        }
        return '';
    }

    // 3. Google Drive URL -> deterministic folder-isolated R2 key
    if (function_exists('extractGoogleDriveFileId')) {
        $gId = extractGoogleDriveFileId($sourceUrl);
        if (!empty($gId)) {
            $cleanFolder = preg_replace('/[^a-zA-Z0-9_-]/', '', $driveFolderId);
            $folder = $cleanFolder !== ''
                ? ('falhen/client-galleries/drive-' . substr($cleanFolder, 0, 28))
                : ('falhen/client-galleries/' . (preg_replace('/[^a-z0-9_-]/i', '-', strtolower($albumSlug)) ?: 'gallery'));
            $fileName = 'file-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $gId) . '.jpg';
            $r2Key = buildMediaKey($folder, $fileName);
            $head = r2HeadObject($r2Key);
            if (!empty($head['exists']) && (int) $head['content_length'] > 64) {
                return buildR2AttachmentDownloadUrl($r2Key, $downloadFilename, $expiresSeconds);
            }
            $hdDriveUrl = (strpos($sourceUrl, 'lh3.googleusercontent.com/d/') !== false)
                ? preg_replace('/=w\d+.*$/', '=w6000', $sourceUrl)
                : ('https://drive.google.com/uc?export=download&id=' . urlencode($gId));
            $up = uploadToR2($hdDriveUrl, $folder, $fileName);
            if (!empty($up['success']) && !empty($up['key'])) {
                return buildR2AttachmentDownloadUrl($up['key'], $downloadFilename, $expiresSeconds);
            }
        }
    }

    return '';
}
