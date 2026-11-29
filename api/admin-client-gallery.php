<?php
/**
 * api/admin-client-gallery.php
 * Falhen Productions — Admin AJAX Endpoint for Client Galleries Management
 * - Google Drive API v3 photo extraction
 * - Cloudinary chunked synchronization with SEO-friendly public IDs
 * - Automated SEO keyword strategy and meta optimization generator
 * - Direct multi-asset uploads
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/gdrive.php';
require_once __DIR__ . '/../includes/cloudinary_helper.php';

// Enforce admin login
if (!function_exists('isAdminLoggedIn') || !isAdminLoggedIn()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized: Please log in to the Falhen Admin Dashboard.'
    ]);
    exit;
}

$action = trim($_POST['action'] ?? $_GET['action'] ?? '');

// Enforce POST + CSRF token on all mutating actions (before releasing session)
$mutatingActions = ['sync_chunk', 'add_category', 'delete_category', 'direct_upload', 'sync_cloudinary_folder', 'start_background_sync', 'purge_gallery_assets'];
if (in_array($action, $mutatingActions, true)) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'POST request required for this action.']);
        exit;
    }
    $csrfToken = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (function_exists('validateCSRFToken') && !validateCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid or expired security token. Please refresh and retry.']);
        exit;
    }
}

// CRITICAL: Immediately release PHP session write lock!
// Prevents long-running background sync or concurrent requests from blocking subsequent page loads in the admin panel or client portal.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Strict allowlist for remote photo URLs (prevents local file exfiltration & SSRF via uploadToCloudinary)
$isAllowedRemotePhotoUrl = function ($url) {
    $url = trim((string)$url);
    if (!preg_match('/^https:\/\//i', $url)) {
        return false;
    }
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    if ($host === '') {
        return false;
    }
    $allowedHosts = ['lh3.googleusercontent.com', 'drive.google.com', 'res.cloudinary.com'];
    foreach ($allowedHosts as $ok) {
        if ($host === $ok || substr($host, -strlen('.' . $ok)) === '.' . $ok) {
            return true;
        }
    }
    return false;
};

switch ($action) {

    // 1. Preview Google Drive Folder (always fresh live read) & verify strictly per Drive Folder ID
    case 'preview_gdrive':
        $gdriveUrl = trim($_POST['gdrive_url'] ?? '');
        $slug = trim($_POST['slug'] ?? 'general');
        $forceRefresh = !isset($_POST['force_refresh']) || !empty($_POST['force_refresh']);

        if (empty($gdriveUrl)) {
            echo json_encode(['success' => false, 'message' => 'Please provide a valid Google Drive folder URL.']);
            exit;
        }

        $folderId = function_exists('extractGoogleDriveFolderId') ? extractGoogleDriveFolderId($gdriveUrl) : '';
        if ($folderId === '') {
            echo json_encode(['success' => false, 'message' => 'Invalid Google Drive link. Paste a valid Google Drive folder or file share URL.']);
            exit;
        }

        // Always read live from Google Drive when fetching in admin so deleted/reuploaded files are exact
        $photos = getGoogleDriveFolderPhotos($gdriveUrl, 0, $forceRefresh);
        if (empty($photos)) {
            echo json_encode([
                'success' => false,
                'message' => 'No image assets could be detected in this Google Drive folder. Ensure the folder is set to "Anyone with the link can view".'
            ]);
            exit;
        }

        // Strict per-Drive-folder uploaded map (never pulls cached images from another client's folder!)
        $existingMap = getFolderUploadedMap($slug, $folderId);
        $alreadyUploadedCount = 0;
        $pendingUploadCount = 0;
        $verifiedFileIds = [];

        foreach ($photos as $pUrl) {
            $gId = extractGoogleDriveFileId($pUrl);
            if (!empty($gId)) {
                $verifiedFileIds[] = $gId;
            }
            $hKey = md5($pUrl);
            if (($gId && isset($existingMap['by_gdrive_id'][$gId])) || isset($existingMap['by_hash'][$hKey])) {
                $alreadyUploadedCount++;
            } else {
                $pendingUploadCount++;
            }
        }

        echo json_encode([
            'success'          => true,
            'folder_id'        => $folderId,
            'verified'         => true,
            'total'            => count($photos),
            'already_uploaded' => $alreadyUploadedCount,
            'pending_upload'   => $pendingUploadCount,
            'verified_ids'     => array_values(array_unique($verifiedFileIds)),
            'photos'           => array_values($photos),
            'thumbnails'       => array_map(function($url) {
                return (strpos($url, 'lh3.googleusercontent.com') !== false)
                    ? preg_replace('/=w\d+$/', '=w400', $url)
                    : $url;
            }, array_slice($photos, 0, 24))
        ]);
        exit;

    // 2. Chunked Sync of verified photo batches to Cloudinary (strictly isolated per Drive Folder ID)
    case 'sync_chunk':
        $slug = trim($_POST['slug'] ?? 'general');
        $gdriveUrl = trim($_POST['gdrive_url'] ?? '');
        $driveFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['drive_folder_id'] ?? '')));
        if ($driveFolderId === '' && $gdriveUrl !== '' && function_exists('extractGoogleDriveFolderId')) {
            $driveFolderId = extractGoogleDriveFolderId($gdriveUrl);
        }
        $forceRefresh = !empty($_POST['force_refresh']);
        $photos = $_POST['photos'] ?? [];
        $startIndex = (int)($_POST['start_index'] ?? 1);

        if (!is_array($photos) || empty($photos)) {
            echo json_encode(['success' => false, 'message' => 'No photos provided for synchronization chunk.']);
            exit;
        }

        // Load verified Drive folder manifest (if this sync is tied to a Drive folder) to block foreign/mixed images
        $verifiedDriveFileSet = null;
        if ($driveFolderId !== '' && strpos($driveFolderId, 'file_') !== 0) {
            $cacheFile = __DIR__ . '/../backups/gdrive_cache_' . md5($driveFolderId) . '.json';
            $manifestUrls = file_exists($cacheFile) ? @json_decode((string)file_get_contents($cacheFile), true) : null;
            if ((!is_array($manifestUrls) || empty($manifestUrls)) && $gdriveUrl !== '') {
                $manifestUrls = getGoogleDriveFolderPhotos($gdriveUrl, 0, false);
            }
            if (is_array($manifestUrls) && !empty($manifestUrls)) {
                $verifiedDriveFileSet = [];
                foreach ($manifestUrls as $mUrl) {
                    $mGid = extractGoogleDriveFileId($mUrl);
                    if (!empty($mGid)) {
                        $verifiedDriveFileSet[$mGid] = true;
                    }
                }
            }
        }

        $results = [];
        $currentIndex = $startIndex;
        $rejectedForeignCount = 0;

        foreach ($photos as $rawPhotoUrl) {
            $rawPhotoUrl = trim((string)$rawPhotoUrl);
            if (empty($rawPhotoUrl) || !$isAllowedRemotePhotoUrl($rawPhotoUrl)) {
                $results[] = [
                    'success'      => false,
                    'original_url' => $rawPhotoUrl,
                    'synced_url'   => '',
                    'error'        => 'Rejected: only Google Drive and Cloudinary HTTPS URLs are permitted.',
                    'index'        => $currentIndex
                ];
                $currentIndex++;
                continue;
            }

            // Cross-client verification guard: ensure Google Drive file actually belongs to THIS Drive folder
            $photoDriveId = extractGoogleDriveFileId($rawPhotoUrl);
            if ($verifiedDriveFileSet !== null && !empty($photoDriveId) && !isset($verifiedDriveFileSet[$photoDriveId])) {
                $rejectedForeignCount++;
                $results[] = [
                    'success'          => false,
                    'rejected_foreign' => true,
                    'original_url'     => $rawPhotoUrl,
                    'synced_url'       => '',
                    'error'            => 'Blocked: photo does not belong to Drive folder ' . $driveFolderId,
                    'index'            => $currentIndex
                ];
                $currentIndex++;
                continue;
            }

            // If URL is already a Cloudinary URL in THIS exact Drive folder namespace and not forcing re-sync, verify and preserve
            if (!$forceRefresh && isCloudinaryUrl($rawPhotoUrl) && $driveFolderId !== '' && strpos($rawPhotoUrl, 'drive-' . substr($driveFolderId, 0, 28)) !== false) {
                $results[] = [
                    'success'         => true,
                    'original_url'    => $rawPhotoUrl,
                    'synced_url'      => $rawPhotoUrl,
                    'public_id'       => extractCloudinaryPublicIdFromUrl($rawPhotoUrl),
                    'drive_folder_id' => $driveFolderId,
                    'cached'          => true,
                    'duplicate'       => true,
                    'verified'        => true,
                    'index'           => $currentIndex
                ];
                $currentIndex++;
                continue;
            }

            $syncRes = syncSinglePhotoToCloudinary($rawPhotoUrl, $slug, $currentIndex, $driveFolderId, $forceRefresh);
            if (!empty($syncRes['success'])) {
                $results[] = [
                    'success'         => true,
                    'original_url'    => $rawPhotoUrl,
                    'synced_url'      => $syncRes['url'],
                    'public_id'       => $syncRes['public_id'] ?? '',
                    'drive_folder_id' => $driveFolderId,
                    'drive_file_id'   => $photoDriveId,
                    'cached'          => !empty($syncRes['cached']),
                    'duplicate'       => !empty($syncRes['duplicate']),
                    'verified'        => true,
                    'index'           => $currentIndex
                ];
            } else {
                $results[] = [
                    'success'      => false,
                    'original_url' => $rawPhotoUrl,
                    'synced_url'   => '',
                    'error'        => $syncRes['message'] ?? 'Upload failed',
                    'index'        => $currentIndex
                ];
            }
            $currentIndex++;
        }

        echo json_encode([
            'success'          => true,
            'drive_folder_id'  => $driveFolderId,
            'processed'        => count($results),
            'rejected_foreign' => $rejectedForeignCount,
            'next_index'       => $currentIndex,
            'results'          => $results
        ]);
        exit;

    // 3. Generate SEO slug, title tag, meta description, and keywords (backstory-first)
    case 'generate_seo':
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? 'Gallery');
        $client = trim($_POST['client'] ?? '');
        $desc = trim($_POST['desc'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $year = trim($_POST['year'] ?? '');

        if (empty($title)) {
            echo json_encode(['success' => false, 'message' => 'Title is required to generate SEO metadata.']);
            exit;
        }

        $seo = generateClientGallerySeo($title, $category, $client, $desc, $location, $year);
        echo json_encode([
            'success' => true,
            'seo'     => $seo
        ]);
        exit;

    // 3b. Add and persist a new custom event/gallery category
    case 'add_category':
        $catName = trim($_POST['name'] ?? $_POST['category'] ?? '');
        $res = addGalleryCategory($catName);
        if (function_exists('getGalleryCategoryUsageCounts')) {
            $res['usage_counts'] = getGalleryCategoryUsageCounts();
        }
        echo json_encode($res);
        exit;

    // 3c. Permanently delete/hide a gallery category (with optional reassignment of existing galleries)
    case 'delete_category':
        $catName = trim($_POST['name'] ?? $_POST['category'] ?? '');
        $reassignTo = trim($_POST['reassign_to'] ?? '');
        if (!function_exists('deleteGalleryCategory')) {
            echo json_encode(['success' => false, 'message' => 'Category deletion helper unavailable.']);
            exit;
        }
        $res = deleteGalleryCategory($catName, $reassignTo);
        echo json_encode($res);
        exit;

    // 3d. Purge selected or all gallery photos from Database, Sync Map, Drive Cache, ZIP Cache & Cloudinary
    case 'purge_gallery_assets':
        $albumId = (int)($_POST['album_id'] ?? 0);
        $slug = trim($_POST['slug'] ?? '');
        $gdriveUrl = trim($_POST['gdrive_url'] ?? '');
        $driveFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['drive_folder_id'] ?? '')));
        if ($driveFolderId === '' && $gdriveUrl !== '' && function_exists('extractGoogleDriveFolderId')) {
            $driveFolderId = extractGoogleDriveFolderId($gdriveUrl);
        }
        $purgeAll = !empty($_POST['purge_all']);
        $deleteCloudinary = !empty($_POST['delete_cloudinary']);
        $rawUrls = $_POST['urls'] ?? [];
        if (is_string($rawUrls)) {
            $decoded = @json_decode($rawUrls, true);
            $rawUrls = is_array($decoded) ? $decoded : [];
        }
        $targetUrls = is_array($rawUrls) ? array_values(array_filter(array_map('trim', $rawUrls))) : [];

        $dbUpdated = false;
        $remainingPhotos = null;
        $removedFromDbCount = 0;

        // If album exists in DB, immediately remove purged URLs from MySQL site_settings so they never come back
        if ($albumId > 0) {
            $items = getPortfolioRepo();
            $targetLookup = array_fill_keys($targetUrls, true);
            foreach ($items as &$it) {
                if ((int)($it['id'] ?? 0) === $albumId) {
                    if ($slug === '' && !empty($it['slug'])) {
                        $slug = (string)$it['slug'];
                    }
                    if ($gdriveUrl === '' && !empty($it['gdrive_url'])) {
                        $gdriveUrl = (string)$it['gdrive_url'];
                        if ($driveFolderId === '' && function_exists('extractGoogleDriveFolderId')) {
                            $driveFolderId = extractGoogleDriveFolderId($gdriveUrl);
                        }
                    }

                    $existingPhotos = is_array($it['gallery_photos'] ?? null) ? $it['gallery_photos'] : [];
                    if ($purgeAll) {
                        // Also add all existing album URLs into purge targets so Cloudinary + sync map get wiped cleanly
                        $targetUrls = array_values(array_unique(array_merge($targetUrls, $existingPhotos)));
                        $removedFromDbCount = count($existingPhotos);
                        $it['gallery_photos'] = [];
                        $it['photosCount'] = 0;
                        $it['image'] = '';
                        $remainingPhotos = [];
                    } else {
                        $before = count($existingPhotos);
                        $filtered = array_values(array_filter($existingPhotos, function ($u) use ($targetLookup) {
                            return !isset($targetLookup[trim((string)$u)]);
                        }));
                        $removedFromDbCount = max(0, $before - count($filtered));
                        $it['gallery_photos'] = $filtered;
                        $it['photosCount'] = count($filtered);
                        if (!empty($it['image']) && isset($targetLookup[trim((string)$it['image'])])) {
                            $it['image'] = !empty($filtered) ? $filtered[0] : '';
                        }
                        $remainingPhotos = $filtered;
                    }
                    $dbUpdated = true;
                    break;
                }
            }
            unset($it);

            if ($dbUpdated) {
                saveSiteSettings(['portfolio_items' => $items]);
            }
        }

        $purgeStats = purgeGalleryAssetsFromStorage([
            'album_id'          => $albumId,
            'slug'              => $slug,
            'gdrive_url'        => $gdriveUrl,
            'drive_folder_id'   => $driveFolderId,
            'urls'              => $targetUrls,
            'purge_all'         => $purgeAll,
            'delete_cloudinary' => $deleteCloudinary
        ]);

        echo json_encode([
            'success'               => true,
            'db_updated'            => $dbUpdated,
            'removed_from_db'       => $removedFromDbCount,
            'remaining_photos'      => $remainingPhotos,
            'removed_map_entries'   => $purgeStats['removed_map_entries'] ?? 0,
            'cleared_drive_cache'   => !empty($purgeStats['cleared_drive_cache']),
            'deleted_archives'      => $purgeStats['deleted_archives'] ?? 0,
            'cloudinary_destroyed'  => $purgeStats['cloudinary_destroyed'] ?? 0,
            'message'               => 'Purge complete: Database, sync cache, Drive cache, and download archives cleaned.'
        ]);
        exit;

    // 4. Direct multi-file upload directly to Cloudinary with SEO slug naming
    case 'direct_upload':
        $slug = trim($_POST['slug'] ?? 'general');
        $index = (int)($_POST['index'] ?? 1);

        if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            echo json_encode(['success' => false, 'message' => 'No valid upload file payload received.']);
            exit;
        }
        $fileSize = (int)($_FILES['file']['size'] ?? 0);
        if ($fileSize <= 0 || $fileSize > 25 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'Image file must be under 25MB.']);
            exit;
        }
        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
        $mime = $finfo ? (string)finfo_file($finfo, $_FILES['file']['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
            echo json_encode(['success' => false, 'message' => 'Unsupported image type. Allowed: JPEG, PNG, WebP, GIF.']);
            exit;
        }

        $syncRes = syncSinglePhotoToCloudinary($_FILES['file']['tmp_name'], $slug, $index);
        if (!empty($syncRes['success'])) {
            echo json_encode([
                'success'   => true,
                'url'       => $syncRes['url'],
                'public_id' => $syncRes['public_id'] ?? '',
                'index'     => $index
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => $syncRes['message'] ?? 'Direct Cloudinary upload failed.'
            ]);
        }
        exit;

    // 5. Automatic Cloudinary Gallery Sync back into client gallery record
    case 'sync_cloudinary_folder':
        $albumSlug = trim($_POST['slug'] ?? '');
        $albumId = isset($_POST['album_id']) ? (int)$_POST['album_id'] : null;

        if (empty($albumSlug) && $albumId === null) {
            echo json_encode(['success' => false, 'message' => 'Please provide an album slug or ID.']);
            exit;
        }

        $res = syncCloudinaryClientGalleryFolder($albumSlug, $albumId);
        echo json_encode($res);
        exit;

    // 6. Start headless server background sync job for large albums (100-500+ photos, safe to close tab)
    case 'start_background_sync':
        $slug = trim($_POST['slug'] ?? 'gallery');
        $albumId = (int)($_POST['album_id'] ?? 0);
        $gdriveUrl = trim($_POST['gdrive_url'] ?? '');
        $driveFolderId = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['drive_folder_id'] ?? '')));
        if ($driveFolderId === '' && $gdriveUrl !== '' && function_exists('extractGoogleDriveFolderId')) {
            $driveFolderId = extractGoogleDriveFolderId($gdriveUrl);
        }
        $forceRefresh = !empty($_POST['force_refresh']);
        $rawPhotos = $_POST['photos'] ?? [];
        $photos = is_array($rawPhotos) ? array_values(array_filter($rawPhotos, $isAllowedRemotePhotoUrl)) : [];

        // Cross-client verification guard: filter to photos verified to belong to this Drive folder
        if ($driveFolderId !== '' && strpos($driveFolderId, 'file_') !== 0 && !empty($photos)) {
            $cacheFile = __DIR__ . '/../backups/gdrive_cache_' . md5($driveFolderId) . '.json';
            $manifestUrls = file_exists($cacheFile) ? @json_decode((string)file_get_contents($cacheFile), true) : null;
            if (is_array($manifestUrls) && !empty($manifestUrls)) {
                $allowedIds = [];
                foreach ($manifestUrls as $mUrl) {
                    $mGid = extractGoogleDriveFileId($mUrl);
                    if (!empty($mGid)) $allowedIds[$mGid] = true;
                }
                if (!empty($allowedIds)) {
                    $photos = array_values(array_filter($photos, function ($u) use ($allowedIds) {
                        $gid = extractGoogleDriveFileId($u);
                        return empty($gid) || isset($allowedIds[$gid]);
                    }));
                }
            }
        }

        if (empty($photos)) {
            echo json_encode(['success' => false, 'message' => 'No verified Google Drive or Cloudinary HTTPS photo URLs provided.']);
            exit;
        }

        $jobId = 'sync_' . bin2hex(random_bytes(5));
        $jobsFile = __DIR__ . '/../config/cloudinary_sync_jobs.json';

        // Atomic flock read-modify-write so concurrent jobs never overwrite each other
        $fp = @fopen($jobsFile, 'c+');
        if ($fp) {
            @flock($fp, LOCK_EX);
            @rewind($fp);
            $jobs = @json_decode((string)stream_get_contents($fp), true);
            if (!is_array($jobs)) $jobs = [];
            if (count($jobs) > 25) {
                $jobs = array_slice($jobs, -25, null, true);
            }
            $jobs[$jobId] = [
                'job_id'          => $jobId,
                'slug'            => $slug,
                'album_id'        => $albumId,
                'gdrive_url'      => $gdriveUrl,
                'drive_folder_id' => $driveFolderId,
                'force_refresh'   => $forceRefresh,
                'total'           => count($photos),
                'processed'       => 0,
                'percent'         => 0,
                'status'          => 'queued',
                'started_at'      => date('c'),
                'photos'          => $photos,
                'synced_photos'   => []
            ];
            @ftruncate($fp, 0);
            @rewind($fp);
            @fwrite($fp, json_encode($jobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            @fflush($fp);
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }

        // 1. Immediately return JSON response and detach HTTP connection from browser/Cloudflare (< 30ms response)
        echo json_encode([
            'success'   => true,
            'job_id'    => $jobId,
            'total'     => count($photos),
            'message'   => 'Background Cloudinary synchronization job started.'
        ]);

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            @ignore_user_abort(true);
            if (ob_get_level() > 0) @ob_end_flush();
            @flush();
        }

        // 2. Spawn detached background worker process via nohup (never blocks or holds web server)
        $workerScript = __DIR__ . '/../cron/sync_worker.php';
        if (function_exists('exec') && !in_array('exec', explode(',', ini_get('disable_functions')))) {
            $cmd = "nohup php " . escapeshellarg($workerScript) . " " . escapeshellarg($jobId) . " </dev/null >/dev/null 2>&1 &";
            @exec($cmd);
        } else {
            // Since browser HTTP connection was already closed above, inline execution via internal constant
            if (file_exists($workerScript)) {
                if (!defined('FALHEN_INTERNAL_WORKER')) {
                    define('FALHEN_INTERNAL_WORKER', true);
                }
                $GLOBALS['FALHEN_INTERNAL_JOB_ID'] = $jobId;
                @include $workerScript;
            }
        }
        exit;

    // 7. Check status of background sync job
    case 'check_sync_job':
        $jobId = trim($_GET['job_id'] ?? $_POST['job_id'] ?? '');
        $jobsFile = __DIR__ . '/../config/cloudinary_sync_jobs.json';
        $jobs = file_exists($jobsFile) ? @json_decode(file_get_contents($jobsFile), true) : [];

        if (empty($jobId) || empty($jobs[$jobId])) {
            echo json_encode(['success' => false, 'message' => 'Job ID not found.']);
            exit;
        }

        $job = $jobs[$jobId];
        echo json_encode([
            'success'       => true,
            'status'        => $job['status'] ?? 'unknown',
            'total'         => (int)($job['total'] ?? 0),
            'processed'     => (int)($job['processed'] ?? 0),
            'percent'       => (int)($job['percent'] ?? 0),
            'synced_photos' => $job['synced_photos'] ?? []
        ]);
        exit;

    default:
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Unknown action: ' . htmlspecialchars($action)
        ]);
        exit;
}

