<?php
/**
 * Cloudinary Media Helper & API Handler
 * Falhen Productions
 */

require_once __DIR__ . '/../config/cloudinary.php';
require_once __DIR__ . '/r2_helper.php';

/**
 * Check if a URL is hosted on Cloudinary
 */
function isCloudinaryUrl($url)
{
    return (bool) preg_match('/res\.cloudinary\.com/i', (string) $url);
}

/**
 * Transform & optimize image URL via Cloudinary CDN
 */
function getCloudinaryUrl($pathOrUrl, $transform = 'f_auto,q_auto')
{
    // Dual-Read: Transparently resolve Cloudflare R2 URLs without mangling or prepending Cloudinary domain
    if (!empty($pathOrUrl) && function_exists('isR2Url') && isR2Url($pathOrUrl)) {
        $width = 0;
        if (!empty($transform) && preg_match('/\bw_(\d+)\b/', (string) $transform, $wm)) {
            $width = (int) $wm[1];
        }
        $fit = (strpos((string) $transform, 'c_fill') !== false) ? 'cover' : 'scale-down';
        return getMediaUrl($pathOrUrl, ['width' => $width, 'fit' => $fit]);
    }

    // Brand Protection Sanitizer: Intercept empty, unsplash, or placeholder URLs and resolve to authentic Falhen assets
    if (empty($pathOrUrl) || preg_match('/(?:unsplash\.com|placeholder|via\.placeholder)/i', (string) $pathOrUrl)) {
        return 'https://res.cloudinary.com/pnabfi91/image/upload/' . (!empty($transform) ? $transform . '/' : '') . 'v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg';
    }

    $cloudName = CLOUDINARY_CLOUD_NAME;

    // If it's already a full Cloudinary URL
    if (isCloudinaryUrl($pathOrUrl)) {
        if (!empty($transform) && strpos($pathOrUrl, '/upload/') !== false) {
            // Strip any existing transformations between /upload/ and /v\d+/ to allow clean transformation changes
            $cleanUrl = preg_replace('#/upload/(?:[a-zA-Z0-9_,:]+/)+(v\d+/)#', '/upload/$1', $pathOrUrl);
            return str_replace('/upload/', '/upload/' . $transform . '/', $cleanUrl);
        }
        return $pathOrUrl;
    }

    // If it's a Cloudinary public ID (no http, no slashes at start)
    if (!preg_match('/^https?:\/\//i', $pathOrUrl) && !preg_match('/^\//', $pathOrUrl)) {
        return "https://res.cloudinary.com/{$cloudName}/image/upload/{$transform}/{$pathOrUrl}";
    }

    // Return direct path or fetch URL fallback
    return $pathOrUrl;
}

/**
 * Upload local file or remote URL directly to Cloudinary account using API Signature
 */
function uploadToCloudinary($fileOrUrl, $folder = 'falhen', $customPublicId = null)
{
    $cloudName = CLOUDINARY_CLOUD_NAME;
    $apiKey = CLOUDINARY_API_KEY;
    $apiSecret = CLOUDINARY_API_SECRET;

    if (empty($cloudName) || empty($apiKey) || empty($apiSecret)) {
        return ['success' => false, 'message' => 'Cloudinary API credentials are missing.'];
    }

    // Auto-detect PDF or raw documents to prevent Cloudinary image 401 error
    $ext = strtolower(pathinfo((string) $fileOrUrl, PATHINFO_EXTENSION));
    $resourceType = 'image';
    if ($ext === 'pdf' || $ext === 'doc' || $ext === 'docx' || strpos((string) $fileOrUrl, '.pdf') !== false) {
        $resourceType = 'raw';
    } else if ($ext === 'mp4' || $ext === 'mov' || $ext === 'avi' || $ext === 'webm') {
        $resourceType = 'video';
    }

    // HARD-CODED ANTI-POLLUTION GUARD: Never allow uploads into generic colliding folders ("gallery" / "general")
    $normalizedFolder = rtrim(trim((string)$folder), '/');
    if (preg_match('#^falhen/client-galleries/(?:gallery|general)$#i', $normalizedFolder)) {
        $safeHash = substr(md5((string)$fileOrUrl . '|' . (string)$customPublicId), 0, 12);
        $normalizedFolder = 'falhen/client-galleries/isolated-' . $safeHash;
    }
    $folder = $normalizedFolder !== '' ? $normalizedFolder : 'falhen';

    // Feature-Flagged Cloudflare R2 Upload Routing (USE_R2_UPLOADS=true; default false keeps Cloudinary active)
    if (function_exists('shouldUseR2Uploads') && shouldUseR2Uploads()) {
        $baseName = !empty($customPublicId)
            ? basename((string) $customPublicId)
            : ('asset-' . substr(md5((string) $fileOrUrl . '|' . microtime(true)), 0, 14));
        if ($ext !== '' && pathinfo($baseName, PATHINFO_EXTENSION) === '') {
            $baseName .= '.' . $ext;
        }
        $r2Res = uploadToR2($fileOrUrl, $folder, $baseName);
        if (!empty($r2Res['success'])) {
            return [
                'success'   => true,
                'provider'  => 'r2',
                'url'       => $r2Res['url'],
                'r2_key'    => $r2Res['key'],
                'public_id' => $r2Res['public_id'] ?? $r2Res['key'],
                'format'    => pathinfo((string) $r2Res['key'], PATHINFO_EXTENSION) ?: $ext,
                'bytes'     => $r2Res['bytes'] ?? 0,
            ];
        }
        return [
            'success' => false,
            'message' => $r2Res['message'] ?? 'Cloudflare R2 upload failed.',
        ];
    }

    $timestamp = time();
    $paramsToSign = [
        'folder' => $folder,
        'image_metadata' => 'true',
        'timestamp' => $timestamp
    ];
    if (!empty($customPublicId)) {
        // HARD-CODED ZERO-DUPLICATION POLICY:
        // Deterministic public_id uploads ALWAYS overwrite in-place with unique_filename=false & invalidate=true
        // so Cloudinary never accumulates duplicate copies on re-syncs.
        $paramsToSign['invalidate'] = 'true';
        $paramsToSign['overwrite'] = 'true';
        $paramsToSign['public_id'] = $customPublicId;
        $paramsToSign['unique_filename'] = 'false';
    }
    ksort($paramsToSign);

    $stringToSign = "";
    foreach ($paramsToSign as $k => $v) {
        $stringToSign .= "{$k}={$v}&";
    }
    $stringToSign = rtrim($stringToSign, '&') . $apiSecret;
    $signature = sha1($stringToSign);

    $endpoint = "https://api.cloudinary.com/v1_1/{$cloudName}/{$resourceType}/upload";

    $postFields = [
        'api_key' => $apiKey,
        'timestamp' => $timestamp,
        'folder' => $folder,
        'image_metadata' => 'true',
        'signature' => $signature
    ];
    if (!empty($customPublicId)) {
        $postFields['invalidate'] = 'true';
        $postFields['overwrite'] = 'true';
        $postFields['public_id'] = $customPublicId;
        $postFields['unique_filename'] = 'false';
    }

    if (preg_match('/^https?:\/\//i', $fileOrUrl) || preg_match('/^data:image\//i', $fileOrUrl)) {
        $postFields['file'] = $fileOrUrl;
    } else if (file_exists($fileOrUrl)) {
        $postFields['file'] = new CURLFile($fileOrUrl);
    } else {
        return ['success' => false, 'message' => 'Invalid file or URL for Cloudinary upload.'];
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $endpoint);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['success' => false, 'message' => 'Curl upload error: ' . $error];
    }

    $data = json_decode($response, true);
    if (!empty($data['secure_url'])) {
        return [
            'success' => true,
            'url' => $data['secure_url'],
            'public_id' => $data['public_id'] ?? '',
            'format' => $data['format'] ?? '',
            'bytes' => $data['bytes'] ?? 0
        ];
    }

    return [
        'success' => false,
        'message' => $data['error']['message'] ?? 'Cloudinary upload failed.'
    ];
}

/**
 * Detect legacy polluted Cloudinary URLs uploaded under generic colliding slugs ("gallery" / "general")
 * These positional URLs (e.g. falhen/client-galleries/gallery/gallery-01.jpg) were overwritten across clients
 * and must NEVER be served or matched from cache.
 */
function isPollutedLegacyCloudinaryUrl(string $url): bool
{
    if ($url === '' || !isCloudinaryUrl($url)) {
        return false;
    }
    return (bool) preg_match('#/falhen/client-galleries/(?:gallery|general)/(?:gallery|general)-\d+#i', $url);
}

/**
 * Scrub all polluted legacy generic-slug entries (/client-galleries/gallery/gallery-XX)
 * from cloudinary_sync_map.json atomically.
 */
function scrubPollutedLegacySyncMapEntries(): int
{
    $removed = 0;
    updateCloudinarySyncMapAtomic(function (&$map) use (&$removed) {
        if (!empty($map['by_gdrive_id']) && is_array($map['by_gdrive_id'])) {
            foreach ($map['by_gdrive_id'] as $k => $entry) {
                $cUrl = is_array($entry) ? (string)($entry['cloudinary_url'] ?? '') : '';
                if ($cUrl !== '' && isPollutedLegacyCloudinaryUrl($cUrl)) {
                    unset($map['by_gdrive_id'][$k]);
                    $removed++;
                }
            }
        }
        foreach ($map as $k => $entry) {
            if ($k === 'by_gdrive_id' || $k === 'by_folder') continue;
            if (is_array($entry)) {
                $cUrl = (string)($entry['cloudinary_url'] ?? '');
                if ($cUrl !== '' && isPollutedLegacyCloudinaryUrl($cUrl)) {
                    unset($map[$k]);
                    $removed++;
                }
            }
        }
    });
    return $removed;
}

/**
 * Resolve a Google Drive image URL to its strictly isolated Cloudinary asset (if verified),
 * NEVER hijacking clean photos with polluted legacy generic-slug ("gallery-01") mappings.
 */
function syncDrivePhotoToCloudinary($photoUrl, $albumId = 0, $autoUpload = false, $driveFolderId = '')
{
    if (empty($photoUrl)) {
        return 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg';
    }

    if (function_exists('isR2Url') && isR2Url($photoUrl)) {
        return getMediaUrl($photoUrl);
    }

    if (isCloudinaryUrl($photoUrl)) {
        return getCloudinaryUrl($photoUrl, 'f_auto,q_auto');
    }

    // Check persistent sync map (cached in-memory per request via shared lock)
    static $syncMap = null;
    if ($syncMap === null) {
        $syncMap = readCloudinarySyncMap();
    }

    $cleanFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)$driveFolderId));
    $hashKey = md5((string)$photoUrl);
    $gId = extractGoogleDriveFileId($photoUrl);
    $w6000Url = (strpos((string)$photoUrl, 'lh3.googleusercontent.com/d/') !== false)
        ? preg_replace('/=w\d+$/', '=w6000', (string)$photoUrl)
        : (string)$photoUrl;
    $w6000Hash = md5($w6000Url);

    // 1. STRICT FOLDER-SCOPED LOOKUP FIRST (by_folder[driveFolderId])
    if ($cleanFolderId !== '' && !empty($syncMap['by_folder'][$cleanFolderId]) && is_array($syncMap['by_folder'][$cleanFolderId])) {
        $bucket = $syncMap['by_folder'][$cleanFolderId];
        $hit = null;
        if (!empty($gId) && (!empty($bucket[$gId]['r2_url']) || !empty($bucket[$gId]['cloudinary_url']))) {
            $hit = $bucket[$gId];
        } elseif (!empty($bucket[$w6000Hash]['r2_url']) || !empty($bucket[$w6000Hash]['cloudinary_url'])) {
            $hit = $bucket[$w6000Hash];
        } elseif (!empty($bucket[$hashKey]['r2_url']) || !empty($bucket[$hashKey]['cloudinary_url'])) {
            $hit = $bucket[$hashKey];
        }
        if ($hit !== null) {
            if (!empty($hit['r2_url']) && function_exists('isR2Url') && isR2Url($hit['r2_url'])) {
                return getMediaUrl($hit['r2_url']);
            }
            if (!empty($hit['cloudinary_url']) && !isPollutedLegacyCloudinaryUrl((string)$hit['cloudinary_url'])) {
                return getCloudinaryUrl($hit['cloudinary_url'], 'f_auto,q_auto');
            }
        }
    }

    // 2. Deterministic file-ID lookup in by_folder when folderId wasn't passed (file-<gdriveId> cannot collide across clients)
    if (!empty($gId) && !empty($syncMap['by_folder']) && is_array($syncMap['by_folder'])) {
        foreach ($syncMap['by_folder'] as $fId => $bucket) {
            if ($cleanFolderId !== '' && $fId !== $cleanFolderId) continue;
            if (is_array($bucket) && !empty($bucket[$gId])) {
                if (!empty($bucket[$gId]['r2_url']) && strpos((string)$bucket[$gId]['r2_url'], 'file-' . $gId) !== false) {
                    return getMediaUrl($bucket[$gId]['r2_url']);
                }
                if (!empty($bucket[$gId]['cloudinary_url'])) {
                    $cand = (string)$bucket[$gId]['cloudinary_url'];
                    if (strpos($cand, 'file-' . $gId) !== false && !isPollutedLegacyCloudinaryUrl($cand)) {
                        return getCloudinaryUrl($cand, 'f_auto,q_auto');
                    }
                }
            }
        }
    }

    // 3. Legacy lookup ONLY if entry is clean (NOT polluted /gallery/gallery-XX and NOT from a different Drive folder)
    $isSafeLegacyMatch = function ($entry) use ($cleanFolderId): bool {
        if (!is_array($entry) || empty($entry['cloudinary_url'])) return false;
        $cUrl = (string)$entry['cloudinary_url'];
        if (isPollutedLegacyCloudinaryUrl($cUrl)) return false;
        $eFolder = (string)($entry['drive_folder_id'] ?? '');
        if ($cleanFolderId !== '' && $eFolder !== '' && $eFolder !== $cleanFolderId) return false;
        return true;
    };

    if (!empty($syncMap[$hashKey]) && $isSafeLegacyMatch($syncMap[$hashKey])) {
        return getCloudinaryUrl($syncMap[$hashKey]['cloudinary_url'], 'f_auto,q_auto');
    }
    if (!empty($gId)) {
        if (!empty($syncMap['by_gdrive_id'][$gId]) && $isSafeLegacyMatch($syncMap['by_gdrive_id'][$gId])) {
            return getCloudinaryUrl($syncMap['by_gdrive_id'][$gId]['cloudinary_url'], 'f_auto,q_auto');
        }
    }

    // Optional on-demand upload when explicitly requested
    if ($autoUpload && preg_match('/^https?:\/\//i', (string)$photoUrl)) {
        $res = syncSinglePhotoToCloudinary($photoUrl, 'album-' . (int)$albumId, 1, $cleanFolderId, false);
        if (!empty($res['success']) && !empty($res['url'])) {
            return getCloudinaryUrl($res['url'], 'f_auto,q_auto');
        }
    }

    // Return clean authentic Google Drive URL directly (never substitute polluted cache!)
    if (strpos((string)$photoUrl, 'lh3.googleusercontent.com/d/') !== false) {
        return preg_replace('/=w\d+$/', '=w2560', (string)$photoUrl);
    }

    return $photoUrl;
}

/**
 * Build structured lightweight gallery photo items (masonry preview, full-view HD, download URL)
 */
function buildClientGalleryPhotoItems(array $rawPhotos, $albumId = 0, $driveFolderId = '')
{
    $items = [];
    foreach (array_values($rawPhotos) as $idx => $rawUrl) {
        $syncedUrl = syncDrivePhotoToCloudinary($rawUrl, $albumId, false, $driveFolderId);
        $isR2 = function_exists('isR2Url') && isR2Url($syncedUrl);
        $isCloud = !$isR2 && isCloudinaryUrl($syncedUrl);

        $thumbUrl = $isR2
            ? getMediaUrl($syncedUrl, ['width' => 400, 'fit' => 'cover'])
            : ($isCloud
                ? getCloudinaryUrl($syncedUrl, 'f_auto,q_auto:good,w_400,h_267,c_fill')
                : (strpos($syncedUrl, 'lh3.googleusercontent.com/d/') !== false
                    ? preg_replace('/=w\d+.*$/', '=w400-h267-p', $syncedUrl)
                    : $syncedUrl));

        // High-fidelity Retina masonry preview
        $masonryUrl = $isR2
            ? getMediaUrl($syncedUrl, ['width' => 1600])
            : ($isCloud
                ? getCloudinaryUrl($syncedUrl, 'f_auto,q_auto:best,w_1600,c_limit')
                : (strpos($syncedUrl, 'lh3.googleusercontent.com/d/') !== false
                    ? preg_replace('/=w\d+.*$/', '=w1600', $syncedUrl)
                    : $syncedUrl));

        $mobileUrl = $isR2
            ? getMediaUrl($syncedUrl, ['width' => 1920])
            : ($isCloud
                ? getCloudinaryUrl($syncedUrl, 'f_auto,q_auto:best,w_1920,c_limit')
                : (strpos($syncedUrl, 'lh3.googleusercontent.com/d/') !== false
                    ? preg_replace('/=w\d+.*$/', '=w1920', $syncedUrl)
                    : $syncedUrl));

        // 4K Ultra-HD full view for lightbox slideshow
        $fullViewUrl = $isR2
            ? getMediaUrl($syncedUrl, ['width' => 3840])
            : ($isCloud
                ? getCloudinaryUrl($syncedUrl, 'f_auto,q_auto:best,w_3840,c_limit')
                : (strpos($syncedUrl, 'lh3.googleusercontent.com/d/') !== false
                    ? preg_replace('/=w\d+.*$/', '=w3840', $syncedUrl)
                    : $syncedUrl));

        // Force-download link:
        // - Unmigrated Cloudinary assets keep direct fl_attachment CDN delivery
        // - Migrated/new R2 assets route through download-album.php which issues a 15-min signed R2 GetObject URL
        //   with ResponseContentDisposition: attachment (or streams with Content-Disposition header)
        $portalDownloadEndpoint = "/api/download-album.php?album_id=" . (int) $albumId . "&photo_index=" . $idx;
        $directDownloadUrl = $isCloud
            ? getCloudinaryUrl($syncedUrl, 'fl_attachment')
            : ($isR2
                ? $portalDownloadEndpoint
                : (strpos($syncedUrl, 'lh3.googleusercontent.com/d/') !== false
                    ? preg_replace('/=w\d+.*$/', '=s0', $syncedUrl)
                    : $syncedUrl));

        // Assign deterministic natural aspect ratio for editorial Masonry variety
        $ratios = ['3 / 4', '4 / 5', '1 / 1', '4 / 3', '2 / 3', '5 / 4'];
        $aspectRatio = $ratios[$idx % count($ratios)];

        $items[] = [
            'index' => $idx,
            'number' => $idx + 1,
            'raw_url' => $isR2 ? $syncedUrl : $rawUrl,
            'thumb_url' => $thumbUrl,
            'masonry_url' => $masonryUrl,
            'mobile_url' => $mobileUrl,
            'full_url' => $fullViewUrl,
            'download_url' => $portalDownloadEndpoint,
            'direct_download_url' => $directDownloadUrl,
            'aspect_ratio' => $aspectRatio,
            'is_r2' => $isR2,
            'is_cloudinary' => $isCloud,
            'is_gdrive' => (strpos($rawUrl, 'googleusercontent.com') !== false || strpos($rawUrl, 'drive.google.com') !== false)
        ];
    }
    return $items;
}

/**
 * Extract Google Drive file ID from an image share or preview URL
 */
function extractGoogleDriveFileId($urlOrFile)
{
    if (empty($urlOrFile) || !is_string($urlOrFile))
        return null;
    if (preg_match('#(?:lh3\.googleusercontent\.com/d/|drive\.google\.com/(?:file/d/|open\?id=)|id=)([a-zA-Z0-9_-]{20,55})#i', $urlOrFile, $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Read cloudinary_sync_map.json safely with shared file lock
 */
function readCloudinarySyncMap(): array
{
    $mapFile = __DIR__ . '/../config/cloudinary_sync_map.json';
    if (!file_exists($mapFile)) {
        return [];
    }
    $fp = @fopen($mapFile, 'r');
    if (!$fp) {
        $raw = @file_get_contents($mapFile);
        $decoded = $raw ? @json_decode($raw, true) : [];
        return is_array($decoded) ? $decoded : [];
    }
    @flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    @flock($fp, LOCK_UN);
    @fclose($fp);
    $decoded = $raw ? @json_decode($raw, true) : [];
    return is_array($decoded) ? $decoded : [];
}

/**
 * Atomically read-modify-write cloudinary_sync_map.json under an exclusive file lock
 * Prevents concurrent sync workers from overwriting each other's mappings.
 */
function updateCloudinarySyncMapAtomic(callable $mutator): array
{
    $mapFile = __DIR__ . '/../config/cloudinary_sync_map.json';
    $dir = dirname($mapFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $fp = @fopen($mapFile, 'c+');
    if (!$fp) {
        $map = readCloudinarySyncMap();
        $mutator($map);
        @file_put_contents($mapFile, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $map;
    }

    @flock($fp, LOCK_EX);
    @rewind($fp);
    $raw = stream_get_contents($fp);
    $map = $raw ? @json_decode($raw, true) : [];
    if (!is_array($map)) {
        $map = [];
    }

    $mutator($map);

    @ftruncate($fp, 0);
    @rewind($fp);
    @fwrite($fp, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    @fflush($fp);
    @flock($fp, LOCK_UN);
    @fclose($fp);

    return $map;
}

/**
 * Extract Cloudinary public_id (without extension) from a full res.cloudinary.com URL
 */
function extractCloudinaryPublicIdFromUrl(string $url): string
{
    if (!isCloudinaryUrl($url)) {
        return '';
    }
    // Match after /upload/(optional transforms/)(optional v123456/) up to file extension
    if (preg_match('#/image/upload/(?:[^/]+/)*?(?:v\d+/)?(.+?)(?:\.[a-zA-Z0-9]{2,5})?(?:\?.*)?$#i', $url, $m)) {
        $candidate = ltrim($m[1], '/');
        // Strip leading transformation segments if no version number was present
        $parts = explode('/', $candidate);
        while (count($parts) > 1 && preg_match('/^(?:[a-z]{1,3}_[^,]+(?:,[a-z]{1,3}_[^,]+)*)$/i', $parts[0])) {
            array_shift($parts);
        }
        return implode('/', $parts);
    }
    return '';
}

/**
 * Delete an image asset from Cloudinary CDN with invalidate=true
 */
function deleteFromCloudinary(string $publicIdOrUrl): array
{
    $cloudName = defined('CLOUDINARY_CLOUD_NAME') ? CLOUDINARY_CLOUD_NAME : '';
    $apiKey = defined('CLOUDINARY_API_KEY') ? CLOUDINARY_API_KEY : '';
    $apiSecret = defined('CLOUDINARY_API_SECRET') ? CLOUDINARY_API_SECRET : '';

    if ($cloudName === '' || $apiKey === '' || $apiSecret === '') {
        return ['success' => false, 'message' => 'Cloudinary credentials missing.'];
    }

    $publicId = isCloudinaryUrl($publicIdOrUrl)
        ? extractCloudinaryPublicIdFromUrl($publicIdOrUrl)
        : trim($publicIdOrUrl);

    if ($publicId === '') {
        return ['success' => false, 'message' => 'Could not resolve Cloudinary public_id.'];
    }

    $timestamp = time();
    $paramsToSign = [
        'invalidate' => 'true',
        'public_id' => $publicId,
        'timestamp' => $timestamp
    ];
    ksort($paramsToSign);
    $stringToSign = '';
    foreach ($paramsToSign as $k => $v) {
        $stringToSign .= "{$k}={$v}&";
    }
    $signature = sha1(rtrim($stringToSign, '&') . $apiSecret);

    $ch = curl_init("https://api.cloudinary.com/v1_1/{$cloudName}/image/destroy");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'api_key' => $apiKey,
            'invalidate' => 'true',
            'public_id' => $publicId,
            'signature' => $signature,
            'timestamp' => $timestamp
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return ['success' => false, 'message' => $err];
    }
    $data = @json_decode((string) $resp, true);
    $result = $data['result'] ?? '';
    return [
        'success' => ($result === 'ok' || $result === 'not found'),
        'result' => $result,
        'public_id' => $publicId
    ];
}

/**
 * Thoroughly purge deleted gallery/photo records from sync map, Drive cache, ZIP archive cache,
 * background sync jobs, and optionally remote Cloudinary CDN so purged photos can NEVER resurface.
 */
function purgeGalleryAssetsFromStorage(array $options): array
{
    $albumId = (int) ($options['album_id'] ?? 0);
    $slug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower(trim((string) ($options['slug'] ?? ''))));
    $gdriveUrl = trim((string) ($options['gdrive_url'] ?? ''));
    $driveFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) ($options['drive_folder_id'] ?? '')));
    if ($driveFolderId === '' && $gdriveUrl !== '' && function_exists('extractGoogleDriveFolderId')) {
        $driveFolderId = extractGoogleDriveFolderId($gdriveUrl);
    }
    $targetUrls = isset($options['urls']) && is_array($options['urls']) ? array_values(array_filter(array_map('trim', $options['urls']))) : [];
    $purgeAll = !empty($options['purge_all']);
    $deleteCloudinary = !empty($options['delete_cloudinary']);

    $targetUrlLookup = array_fill_keys($targetUrls, true);
    $targetDriveIds = [];
    $targetPublicIds = [];
    $targetR2Keys = [];

    foreach ($targetUrls as $u) {
        $gid = extractGoogleDriveFileId($u);
        if (!empty($gid)) {
            $targetDriveIds[$gid] = true;
        }
        if (function_exists('isR2Url') && isR2Url($u)) {
            $rk = extractR2KeyFromUrl($u);
            if ($rk !== '') {
                $targetR2Keys[$rk] = true;
            }
        }
        $pid = extractCloudinaryPublicIdFromUrl($u);
        if ($pid !== '') {
            $targetPublicIds[$pid] = true;
        }
    }

    $removedMapEntries = 0;
    $collectedPublicIds = array_keys($targetPublicIds);

    // 1. Atomically purge matching entries from cloudinary_sync_map.json
    updateCloudinarySyncMapAtomic(function (&$map) use ($albumId, $slug, $driveFolderId, $purgeAll, $targetUrlLookup, $targetDriveIds, $targetPublicIds, &$removedMapEntries, &$collectedPublicIds) {
        $matchesEntry = function ($entry) use ($albumId, $slug, $driveFolderId, $purgeAll, $targetUrlLookup, $targetDriveIds, $targetPublicIds): bool {
            if (!is_array($entry))
                return false;
            $cUrl = (string) ($entry['cloudinary_url'] ?? '');
            $sUrl = (string) ($entry['source_url'] ?? '');
            $gId = (string) ($entry['gdrive_id'] ?? '');
            $pId = (string) ($entry['public_id'] ?? '');
            $eFolder = (string) ($entry['drive_folder_id'] ?? '');
            $eSlug = (string) ($entry['slug'] ?? '');
            $eAlbum = (int) ($entry['album_id'] ?? 0);

            if ($purgeAll) {
                if ($driveFolderId !== '' && $eFolder === $driveFolderId)
                    return true;
                if ($albumId > 0 && $eAlbum === $albumId)
                    return true;
                if ($slug !== '' && $slug !== 'gallery' && $slug !== 'general' && $eSlug === $slug)
                    return true;
            }
            if ($cUrl !== '' && isset($targetUrlLookup[$cUrl]))
                return true;
            if ($sUrl !== '' && isset($targetUrlLookup[$sUrl]))
                return true;
            if ($gId !== '' && isset($targetDriveIds[$gId]))
                return true;
            if ($pId !== '' && isset($targetPublicIds[$pId]))
                return true;
            return false;
        };

        // Purge scoped by_folder bucket
        if (!empty($map['by_folder']) && is_array($map['by_folder'])) {
            if ($purgeAll && $driveFolderId !== '' && isset($map['by_folder'][$driveFolderId])) {
                foreach ($map['by_folder'][$driveFolderId] as $entry) {
                    if (is_array($entry) && !empty($entry['public_id'])) {
                        $collectedPublicIds[] = $entry['public_id'];
                    }
                    $removedMapEntries++;
                }
                unset($map['by_folder'][$driveFolderId]);
            } else {
                foreach ($map['by_folder'] as $fId => &$bucket) {
                    if (!is_array($bucket))
                        continue;
                    foreach ($bucket as $k => $entry) {
                        if ($matchesEntry($entry)) {
                            if (!empty($entry['public_id'])) {
                                $collectedPublicIds[] = $entry['public_id'];
                            }
                            unset($bucket[$k]);
                            $removedMapEntries++;
                        }
                    }
                    if (empty($bucket)) {
                        unset($map['by_folder'][$fId]);
                    }
                }
                unset($bucket);
            }
        }

        // Purge legacy by_gdrive_id bucket
        if (!empty($map['by_gdrive_id']) && is_array($map['by_gdrive_id'])) {
            foreach ($map['by_gdrive_id'] as $gKey => $entry) {
                if (isset($targetDriveIds[$gKey]) || $matchesEntry($entry)) {
                    if (is_array($entry) && !empty($entry['public_id'])) {
                        $collectedPublicIds[] = $entry['public_id'];
                    }
                    unset($map['by_gdrive_id'][$gKey]);
                    $removedMapEntries++;
                }
            }
        }

        // Purge top-level hash / scoped entries
        foreach ($map as $k => $entry) {
            if ($k === 'by_gdrive_id' || $k === 'by_folder')
                continue;
            if ($matchesEntry($entry)) {
                if (!empty($entry['public_id'])) {
                    $collectedPublicIds[] = $entry['public_id'];
                }
                unset($map[$k]);
                $removedMapEntries++;
            }
        }
    });

    // 2. Clear Google Drive folder listing cache
    $clearedDriveCache = false;
    if (function_exists('clearGoogleDriveFolderCache')) {
        if ($driveFolderId !== '') {
            $clearedDriveCache = clearGoogleDriveFolderCache($driveFolderId) || $clearedDriveCache;
        }
        if ($gdriveUrl !== '') {
            $clearedDriveCache = clearGoogleDriveFolderCache($gdriveUrl) || $clearedDriveCache;
        }
    }

    // 3. Invalidate cached ZIP archives for this album (both local disk and Cloudflare R2) so clients never download purged photos
    $deletedArchives = 0;
    if ($albumId > 0) {
        $archiveDir = __DIR__ . '/../storage/archives';
        if (is_dir($archiveDir)) {
            $pattern = $archiveDir . '/falhen_gallery_album_' . $albumId . '_*.zip';
            foreach (glob($pattern) ?: [] as $zipFile) {
                if (@unlink($zipFile)) {
                    $deletedArchives++;
                }
            }
            $lockFile = $archiveDir . '/build_album_' . $albumId . '.lock';
            if (file_exists($lockFile)) {
                @unlink($lockFile);
            }
        }
        if (function_exists('r2PrunePrefixExcept') && function_exists('isR2Configured') && isR2Configured()) {
            $deletedArchives += r2PrunePrefixExcept('falhen/client-archives/album-' . $albumId . '/', '');
        }
    }

    // 4. Clean stale background sync jobs matching this album/folder when purging all
    if ($purgeAll && ($albumId > 0 || $driveFolderId !== '')) {
        $jobsFile = __DIR__ . '/../config/cloudinary_sync_jobs.json';
        if (file_exists($jobsFile)) {
            $fp = @fopen($jobsFile, 'c+');
            if ($fp) {
                @flock($fp, LOCK_EX);
                @rewind($fp);
                $jobs = @json_decode((string) stream_get_contents($fp), true);
                if (is_array($jobs)) {
                    foreach ($jobs as $jId => $j) {
                        $jAlb = (int) ($j['album_id'] ?? 0);
                        $jFolder = (string) ($j['drive_folder_id'] ?? '');
                        if (($albumId > 0 && $jAlb === $albumId) || ($driveFolderId !== '' && $jFolder === $driveFolderId)) {
                            unset($jobs[$jId]);
                        }
                    }
                    @ftruncate($fp, 0);
                    @rewind($fp);
                    @fwrite($fp, json_encode($jobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    @fflush($fp);
                }
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
        }
    }

    // 5. Cloudinary (and R2 if migrated) remote CDN bulk asset destruction
    $cloudinaryDestroyed = 0;
    if ($deleteCloudinary && !empty($collectedPublicIds)) {
        $uniquePids = array_values(array_unique(array_filter($collectedPublicIds)));
        $bulkRes = deleteMultipleFromCloudinary($uniquePids);
        $cloudinaryDestroyed = (int)($bulkRes['deleted_count'] ?? 0);
    }
    $r2Destroyed = 0;
    if ($deleteCloudinary && !empty($targetR2Keys) && function_exists('deleteFromR2') && isR2Configured()) {
        foreach (array_keys($targetR2Keys) as $r2KeyToDel) {
            $rDel = deleteFromR2($r2KeyToDel);
            if (!empty($rDel['success'])) {
                $r2Destroyed++;
            }
        }
    }

    return [
        'removed_map_entries' => $removedMapEntries,
        'cleared_drive_cache' => $clearedDriveCache,
        'deleted_archives' => $deletedArchives,
        'cloudinary_destroyed' => $cloudinaryDestroyed,
        'r2_destroyed' => $r2Destroyed
    ];
}

/**
 * Bulk-delete up to 100 Cloudinary assets per API call using Cloudinary Admin API (invalidate=true)
 * Falls back to individual signed destroy if Admin API is unavailable.
 */
function deleteMultipleFromCloudinary(array $publicIds): array
{
    $cloudName = defined('CLOUDINARY_CLOUD_NAME') ? CLOUDINARY_CLOUD_NAME : '';
    $apiKey = defined('CLOUDINARY_API_KEY') ? CLOUDINARY_API_KEY : '';
    $apiSecret = defined('CLOUDINARY_API_SECRET') ? CLOUDINARY_API_SECRET : '';

    $cleanIds = [];
    foreach ($publicIds as $raw) {
        $pid = isCloudinaryUrl((string)$raw) ? extractCloudinaryPublicIdFromUrl((string)$raw) : trim((string)$raw);
        if ($pid !== '') {
            $cleanIds[$pid] = true;
        }
    }
    $cleanIds = array_keys($cleanIds);

    if (empty($cleanIds) || $cloudName === '' || $apiKey === '' || $apiSecret === '') {
        return ['success' => false, 'deleted_count' => 0];
    }

    $deletedCount = 0;
    foreach (array_chunk($cleanIds, 100) as $batch) {
        $qs = 'invalidate=true';
        foreach ($batch as $pid) {
            $qs .= '&public_ids[]=' . rawurlencode($pid);
        }
        $url = "https://api.cloudinary.com/v1_1/{$cloudName}/resources/image/upload?{$qs}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'DELETE',
            CURLOPT_USERPWD        => "{$apiKey}:{$apiSecret}",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300 && $resp) {
            $data = @json_decode($resp, true);
            if (!empty($data['deleted']) && is_array($data['deleted'])) {
                foreach ($data['deleted'] as $status) {
                    if ($status === 'deleted') {
                        $deletedCount++;
                    }
                }
            }
        } else {
            foreach (array_slice($batch, 0, 25) as $pid) {
                $r = deleteFromCloudinary($pid);
                if (!empty($r['success'])) $deletedCount++;
            }
        }
    }

    return ['success' => true, 'deleted_count' => $deletedCount];
}

/**
 * List Cloudinary resources under a prefix via Admin API (paginated, capped safely)
 */
function listCloudinaryResourcesByPrefix(string $prefix, int $maxTotal = 1500): array
{
    $cloudName = defined('CLOUDINARY_CLOUD_NAME') ? CLOUDINARY_CLOUD_NAME : '';
    $apiKey = defined('CLOUDINARY_API_KEY') ? CLOUDINARY_API_KEY : '';
    $apiSecret = defined('CLOUDINARY_API_SECRET') ? CLOUDINARY_API_SECRET : '';
    if ($cloudName === '' || $apiKey === '' || $apiSecret === '') {
        return [];
    }

    $resources = [];
    $nextCursor = '';
    $pages = 0;
    $maxPages = max(6, (int) ceil($maxTotal / 500) + 2);

    do {
        $url = "https://api.cloudinary.com/v1_1/{$cloudName}/resources/image/upload?prefix=" . rawurlencode($prefix) . "&max_results=500";
        if ($nextCursor !== '') {
            $url .= "&next_cursor=" . rawurlencode($nextCursor);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_USERPWD        => "{$apiKey}:{$apiSecret}",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code < 200 || $code >= 300 || !$resp) {
            break;
        }
        $data = @json_decode($resp, true);
        if (!empty($data['resources']) && is_array($data['resources'])) {
            foreach ($data['resources'] as $res) {
                if (!empty($res['public_id'])) {
                    $resources[] = $res;
                }
            }
        }
        $nextCursor = (string)($data['next_cursor'] ?? '');
        $pages++;
    } while ($nextCursor !== '' && count($resources) < $maxTotal && $pages < $maxPages);

    return $resources;
}

/**
 * Automated Cloudinary hygiene:
 * 1) Permanently destroys all legacy collided generic-slug assets (falhen/client-galleries/gallery/* and general/*)
 * 2) Removes unreferenced orphaned assets inside falhen/client-galleries/ that are no longer
 *    attached to any active gallery in MySQL site_settings (with a 2-hour grace window for active uploads).
 */
function cleanupCloudinaryLegacyAndOrphans(bool $removeUnreferencedOrphans = true): array
{
    $activePublicIds = [];
    if (function_exists('getPortfolioRepo')) {
        foreach (getPortfolioRepo() as $alb) {
            $candidates = [];
            if (!empty($alb['image'])) $candidates[] = $alb['image'];
            if (!empty($alb['cover'])) $candidates[] = $alb['cover'];
            if (!empty($alb['gallery_photos']) && is_array($alb['gallery_photos'])) {
                $candidates = array_merge($candidates, $alb['gallery_photos']);
            }
            if (!empty($alb['photos']) && is_array($alb['photos'])) {
                $candidates = array_merge($candidates, $alb['photos']);
            }
            foreach ($candidates as $u) {
                if (isCloudinaryUrl((string)$u)) {
                    $pid = extractCloudinaryPublicIdFromUrl((string)$u);
                    if ($pid !== '') {
                        $activePublicIds[$pid] = true;
                    }
                }
            }
        }
    }

    $legacyToDelete = [];
    foreach (['falhen/client-galleries/gallery/', 'falhen/client-galleries/general/'] as $legacyPrefix) {
        $resList = listCloudinaryResourcesByPrefix($legacyPrefix, 500);
        foreach ($resList as $r) {
            $pid = (string)($r['public_id'] ?? '');
            if ($pid !== '' && !isset($activePublicIds[$pid])) {
                $legacyToDelete[] = $pid;
            }
        }
    }

    $orphansToDelete = [];
    if ($removeUnreferencedOrphans && !empty($activePublicIds)) {
        $allClientGalleryAssets = listCloudinaryResourcesByPrefix('falhen/client-galleries/', 1500);
        $safeCutoff = time() - 7200;
        foreach ($allClientGalleryAssets as $r) {
            $pid = (string)($r['public_id'] ?? '');
            if ($pid === '' || isset($activePublicIds[$pid])) {
                continue;
            }
            $createdTs = !empty($r['created_at']) ? @strtotime((string)$r['created_at']) : 0;
            if ($createdTs > 0 && $createdTs < $safeCutoff) {
                $orphansToDelete[] = $pid;
            }
        }
    }

    $allToDelete = array_values(array_unique(array_merge($legacyToDelete, $orphansToDelete)));
    $deletedTotal = 0;
    if (!empty($allToDelete)) {
        $delRes = deleteMultipleFromCloudinary($allToDelete);
        $deletedTotal = (int)($delRes['deleted_count'] ?? 0);
    }

    $mapScrubbed = scrubPollutedLegacySyncMapEntries();
    if (!empty($allToDelete)) {
        $delLookup = array_fill_keys($allToDelete, true);
        updateCloudinarySyncMapAtomic(function (&$map) use ($delLookup, &$mapScrubbed) {
            if (!empty($map['by_folder']) && is_array($map['by_folder'])) {
                foreach ($map['by_folder'] as $fId => &$bucket) {
                    if (!is_array($bucket)) continue;
                    foreach ($bucket as $k => $entry) {
                        if (is_array($entry) && !empty($entry['public_id']) && isset($delLookup[$entry['public_id']])) {
                            unset($bucket[$k]);
                            $mapScrubbed++;
                        }
                    }
                    if (empty($bucket)) unset($map['by_folder'][$fId]);
                }
                unset($bucket);
            }
        });
    }

    return [
        'success'            => true,
        'active_referenced'  => count($activePublicIds),
        'legacy_found'       => count($legacyToDelete),
        'orphans_found'      => count($orphansToDelete),
        'cloudinary_deleted' => $deletedTotal,
        'sync_map_scrubbed'  => $mapScrubbed
    ];
}

/**
 * Read already-uploaded images strictly scoped to a specific Google Drive folder ID (or slug fallback)
 * Prevents cross-client cache leaks and duplicate uploads.
 */
function getFolderUploadedMap($slug = '', $driveFolderId = '')
{
    $cleanSlug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower(trim((string) $slug)));
    $cleanFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) $driveFolderId));
    $syncMap = readCloudinarySyncMap();

    $existing = [
        'by_gdrive_id' => [],
        'by_hash' => [],
        'by_public_id' => []
    ];

    // Strict per-Drive-folder isolation: ONLY match assets previously synced for THIS exact Drive folder
    if ($cleanFolderId !== '') {
        if (!empty($syncMap['by_folder'][$cleanFolderId]) && is_array($syncMap['by_folder'][$cleanFolderId])) {
            foreach ($syncMap['by_folder'][$cleanFolderId] as $k => $entry) {
                if (!is_array($entry) || empty($entry['cloudinary_url']))
                    continue;
                $existing['by_hash'][$k] = $entry;
                if (!empty($entry['gdrive_id'])) {
                    $existing['by_gdrive_id'][$entry['gdrive_id']] = $entry;
                }
                if (!empty($entry['public_id'])) {
                    $existing['by_public_id'][$entry['public_id']] = $entry;
                }
            }
        }
        return $existing;
    }

    // Legacy fallback ONLY when no Drive folder ID is present and slug is non-generic
    if ($cleanSlug !== '' && $cleanSlug !== 'gallery' && $cleanSlug !== 'general') {
        foreach ($syncMap as $k => $entry) {
            if ($k === 'by_gdrive_id' || $k === 'by_folder')
                continue;
            if (is_array($entry) && ($entry['slug'] ?? '') === $cleanSlug && !empty($entry['cloudinary_url'])) {
                $existing['by_hash'][$k] = $entry;
                if (!empty($entry['gdrive_id'])) {
                    $existing['by_gdrive_id'][$entry['gdrive_id']] = $entry;
                }
                if (!empty($entry['public_id'])) {
                    $existing['by_public_id'][$entry['public_id']] = $entry;
                }
            }
        }
    }

    return $existing;
}

/**
 * Synchronize a single photo asset to Cloudinary using an isolated, deterministic namespace
 * scoped strictly to its Google Drive Folder ID + Drive File ID (never colliding across clients).
 */
function syncSinglePhotoToCloudinary($photoUrlOrFile, $slug = 'general', $index = 1, $driveFolderId = '', $forceRefresh = false)
{
    $cleanSlug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower(trim((string) $slug))) ?: 'gallery';
    $cleanFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) $driveFolderId));
    $gdriveId = extractGoogleDriveFileId($photoUrlOrFile);
    $hashKey = md5((string) $photoUrlOrFile);

    // Strictly independent Cloudinary folder & deterministic file-ID public_id (zero cross-client overwrite risk)
    if ($cleanFolderId !== '') {
        $folder = 'falhen/client-galleries/drive-' . substr($cleanFolderId, 0, 28);
        $publicId = !empty($gdriveId)
            ? ('file-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $gdriveId))
            : ('asset-' . substr($hashKey, 0, 16));
    } else {
        $folder = 'falhen/client-galleries/' . $cleanSlug;
        $publicId = !empty($gdriveId)
            ? ('file-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $gdriveId))
            : ($cleanSlug . '-' . substr(md5(uniqid('', true) . (string) $index), 0, 10));
    }

    // Target 6K Ultra-HD stream (=w6000) for Drive photos so studio sharpness & skin tones stay pristine
    $targetSource = $photoUrlOrFile;
    if (strpos((string) $photoUrlOrFile, 'lh3.googleusercontent.com/d/') !== false) {
        $targetSource = preg_replace('/=w\d+$/', '=w6000', (string) $photoUrlOrFile);
    }
    $targetHash = md5((string) $targetSource);

    // 1. Folder-scoped cache lookup (skipped completely if forceRefresh is enabled)
    if (!$forceRefresh) {
        $syncMap = readCloudinarySyncMap();
        if ($cleanFolderId !== '') {
            $bucket = (isset($syncMap['by_folder'][$cleanFolderId]) && is_array($syncMap['by_folder'][$cleanFolderId]))
                ? $syncMap['by_folder'][$cleanFolderId]
                : [];
            $hit = null;
            if (!empty($gdriveId) && !empty($bucket[$gdriveId]['cloudinary_url'])) {
                $hit = $bucket[$gdriveId];
            } elseif (!empty($bucket[$targetHash]['cloudinary_url'])) {
                $hit = $bucket[$targetHash];
            } elseif (!empty($bucket[$hashKey]['cloudinary_url'])) {
                $hit = $bucket[$hashKey];
            }

            // Verify cached asset actually lives in THIS Drive folder's isolated Cloudinary namespace
            if ($hit !== null && strpos((string) $hit['cloudinary_url'], 'drive-' . substr($cleanFolderId, 0, 28)) !== false) {
                return [
                    'success' => true,
                    'url' => $hit['cloudinary_url'],
                    'public_id' => $hit['public_id'] ?? ($folder . '/' . $publicId),
                    'drive_folder_id' => $cleanFolderId,
                    'drive_file_id' => $gdriveId,
                    'cached' => true,
                    'duplicate' => true,
                    'verified' => true
                ];
            }
        } elseif ($cleanSlug !== 'gallery' && $cleanSlug !== 'general') {
            $scopeKey = "slug:{$cleanSlug}:" . ($gdriveId ?: $targetHash);
            if (!empty($syncMap[$scopeKey]['cloudinary_url'])) {
                $hit = $syncMap[$scopeKey];
                return [
                    'success' => true,
                    'url' => $hit['cloudinary_url'],
                    'public_id' => $hit['public_id'] ?? ($folder . '/' . $publicId),
                    'drive_folder_id' => '',
                    'drive_file_id' => $gdriveId,
                    'cached' => true,
                    'duplicate' => true,
                    'verified' => true
                ];
            }
        }
    }

    // 2. Upload fresh uncompressed/6K asset directly into its isolated Cloudinary (or R2 if USE_R2_UPLOADS=true) folder
    $res = uploadToCloudinary($targetSource, $folder, $publicId);
    if (!empty($res['success']) && !empty($res['url'])) {
        $isR2Upload = (($res['provider'] ?? '') === 'r2') || (function_exists('isR2Url') && isR2Url($res['url']));
        $record = [
            'source_url' => $photoUrlOrFile,
            'gdrive_id' => $gdriveId,
            'drive_folder_id' => $cleanFolderId,
            'cloudinary_url' => $res['url'],
            'r2_url' => $isR2Upload ? $res['url'] : '',
            'r2_key' => $isR2Upload ? ($res['r2_key'] ?? '') : '',
            'storage_provider' => $isR2Upload ? 'r2' : 'cloudinary',
            'public_id' => $res['public_id'] ?? ($folder . '/' . $publicId),
            'slug' => $cleanSlug,
            'synced_at' => date('c')
        ];

        // 3. Persist atomically with exclusive file lock (safe under concurrent workers)
        updateCloudinarySyncMapAtomic(function (&$map) use ($cleanFolderId, $cleanSlug, $gdriveId, $hashKey, $targetHash, $record) {
            if ($cleanFolderId !== '') {
                if (!isset($map['by_folder']) || !is_array($map['by_folder'])) {
                    $map['by_folder'] = [];
                }
                if (!isset($map['by_folder'][$cleanFolderId]) || !is_array($map['by_folder'][$cleanFolderId])) {
                    $map['by_folder'][$cleanFolderId] = [];
                }
                if (!empty($gdriveId)) {
                    $map['by_folder'][$cleanFolderId][$gdriveId] = $record;
                    // Eradicate any stale polluted legacy generic-slug mapping for this Drive file ID
                    if (!empty($map['by_gdrive_id'][$gdriveId]['cloudinary_url']) && isPollutedLegacyCloudinaryUrl((string)$map['by_gdrive_id'][$gdriveId]['cloudinary_url'])) {
                        unset($map['by_gdrive_id'][$gdriveId]);
                    }
                }
                if (!empty($map[$hashKey]['cloudinary_url']) && isPollutedLegacyCloudinaryUrl((string)$map[$hashKey]['cloudinary_url'])) {
                    unset($map[$hashKey]);
                }
                if (!empty($map[$targetHash]['cloudinary_url']) && isPollutedLegacyCloudinaryUrl((string)$map[$targetHash]['cloudinary_url'])) {
                    unset($map[$targetHash]);
                }
                $map['by_folder'][$cleanFolderId][$hashKey] = $record;
                $map['by_folder'][$cleanFolderId][$targetHash] = $record;
            } else {
                $scopeKey = "slug:{$cleanSlug}:" . ($gdriveId ?: $targetHash);
                $map[$scopeKey] = $record;
            }
        });

        return [
            'success' => true,
            'url' => $res['url'],
            'public_id' => $res['public_id'] ?? ($folder . '/' . $publicId),
            'drive_folder_id' => $cleanFolderId,
            'drive_file_id' => $gdriveId,
            'cached' => false,
            'duplicate' => false,
            'verified' => true
        ];
    }

    return $res;
}

/**
 * Synchronize all photos in a Google Drive folder to Cloudinary with isolated Drive-folder paths.
 * Does not limit pictures so client receives full gallery for personal downloads.
 * Detects existing uploaded images strictly within this Drive folder to avoid duplicates & cross-client leaks.
 */
function syncGoogleDriveFolderToCloudinary($gdriveUrl, $slug = 'general', $limit = 0, $forceRefresh = false)
{
    if (!function_exists('getGoogleDriveFolderPhotos')) {
        require_once __DIR__ . '/../config/gdrive.php';
    }

    $driveFolderId = function_exists('extractGoogleDriveFolderId') ? extractGoogleDriveFolderId($gdriveUrl) : '';
    $rawPhotos = getGoogleDriveFolderPhotos($gdriveUrl, $limit, $forceRefresh);
    if (empty($rawPhotos)) {
        return [
            'success' => false,
            'message' => 'No photos found in Google Drive folder or folder is not public.'
        ];
    }

    $synced = [];
    $photosSlice = ($limit > 0) ? array_slice($rawPhotos, 0, $limit) : $rawPhotos;
    $existingCount = 0;
    $uploadedCount = 0;

    foreach ($photosSlice as $i => $rawUrl) {
        $res = syncSinglePhotoToCloudinary($rawUrl, $slug, $i + 1, $driveFolderId, $forceRefresh);
        if (!empty($res['success']) && !empty($res['url'])) {
            $synced[] = $res['url'];
            if (!empty($res['cached']) || !empty($res['duplicate'])) {
                $existingCount++;
            } else {
                $uploadedCount++;
            }
        } else {
            $synced[] = $rawUrl; // fallback to original
        }
    }

    return [
        'success' => true,
        'drive_folder_id' => $driveFolderId,
        'total_found' => count($rawPhotos),
        'synced_count' => count($synced),
        'existing_count' => $existingCount,
        'uploaded_count' => $uploadedCount,
        'photos' => $synced
    ];
}

/**
 * Sync Cloudinary assets back into an authoritative Client Gallery record
 * Automatically persists to MySQL site_settings and disk cache
 */
function syncCloudinaryClientGalleryFolder($albumSlug, $albumId = null)
{
    require_once __DIR__ . '/functions.php';

    $settings = getSiteSettings();
    $portfolio = $settings['portfolio_items'] ?? [];
    $targetIdx = null;

    foreach ($portfolio as $idx => $it) {
        $itSlug = $it['slug'] ?? generateSlug($it['title'] ?? '');
        $itId = (int) ($it['id'] ?? 0);
        if (($albumId !== null && $itId === (int) $albumId) || $itSlug === $albumSlug) {
            $targetIdx = $idx;
            $albumId = $itId;
            $albumSlug = $itSlug;
            break;
        }
    }

    if ($targetIdx === null) {
        return [
            'success' => false,
            'message' => "Client gallery with slug '{$albumSlug}' could not be located."
        ];
    }

    $gallery = $portfolio[$targetIdx];
    $gdriveUrl = $gallery['gdrive_url'] ?? '';
    $existingPhotos = $gallery['gallery_photos'] ?? [];

    $syncedPhotos = [];

    // 1. If Google Drive URL exists, sync photos to Cloudinary
    if (!empty($gdriveUrl)) {
        $syncResult = syncGoogleDriveFolderToCloudinary($gdriveUrl, $albumSlug, 0);
        if (!empty($syncResult['success']) && !empty($syncResult['photos'])) {
            $syncedPhotos = $syncResult['photos'];
        }
    }

    // 2. If no Drive sync photos, preserve existing photos
    if (empty($syncedPhotos) && !empty($existingPhotos)) {
        $syncedPhotos = $existingPhotos;
    }

    // 3. Ensure photos are unique while preserving order
    $cleanPhotos = array_values(array_unique($syncedPhotos));

    // Update gallery in portfolio items
    $portfolio[$targetIdx]['gallery_photos'] = $cleanPhotos;
    $portfolio[$targetIdx]['photosCount'] = count($cleanPhotos);
    if (!empty($cleanPhotos[0]) && isCloudinaryUrl($cleanPhotos[0])) {
        $portfolio[$targetIdx]['image'] = $cleanPhotos[0];
        $portfolio[$targetIdx]['cover'] = $cleanPhotos[0];
    }

    // Persist to MySQL and settings.json
    saveSiteSettings(['portfolio_items' => $portfolio]);

    return [
        'success' => true,
        'message' => "Synced " . count($cleanPhotos) . " Cloudinary photos for {$gallery['title']}.",
        'album_id' => $albumId,
        'album_slug' => $albumSlug,
        'photos_count' => count($cleanPhotos),
        'photos' => $cleanPhotos
    ];
}


