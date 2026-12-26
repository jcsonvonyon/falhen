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

// Capture actor identity before releasing session lock
$actorRole     = trim((string)($_SESSION['admin_role'] ?? 'Staff'));
$actorEmail    = strtolower(trim((string)($_SESSION['admin_email'] ?? '')));
$actorUsername = strtolower(trim((string)($_SESSION['admin_username'] ?? 'admin')));

// Enforce POST + CSRF token on all mutating actions (before releasing session)
$mutatingActions = ['sync_chunk', 'add_category', 'delete_category', 'direct_upload', 'sign_pc_upload_batch', 'register_pc_upload_batch', 'sync_cloudinary_folder', 'start_background_sync', 'purge_gallery_assets', 'clean_download_logs', 'request_logs_otp', 'verify_logs_otp', 'lock_logs_otp'];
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

// Handle Download History PII Vault OTP session actions BEFORE global session_write_close()
if (in_array($action, ['request_logs_otp', 'verify_logs_otp', 'lock_logs_otp'], true)) {
    if ($action === 'lock_logs_otp') {
        unset($_SESSION['dl_pii_otp_verified_until'], $_SESSION['dl_pii_otp_verified_user'], $_SESSION['dl_pii_otp_challenge']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        echo json_encode(['success' => true, 'message' => 'Download History locked.']);
        exit;
    }

    if (!function_exists('canAccessDownloadHistoryPii') || !canAccessDownloadHistoryPii($actorRole, $actorEmail, $actorUsername)) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Restricted: Only Super Admin and IT roles can unlock Client Download History.'
        ]);
        exit;
    }

    if ($action === 'request_logs_otp') {
        $targetEmail = function_exists('resolveDownloadHistoryOtpEmail')
            ? resolveDownloadHistoryOtpEmail($actorUsername, $actorEmail)
            : $actorEmail;
        if ($targetEmail === '' || !filter_var($targetEmail, FILTER_VALIDATE_EMAIL)) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'No valid email address is linked to your Super Admin / IT account. Add one in My Profile first.'
            ]);
            exit;
        }

        $existingChallenge = $_SESSION['dl_pii_otp_challenge'] ?? null;
        $lastSentAt = is_array($existingChallenge) ? (int)($existingChallenge['sent_at'] ?? 0) : 0;
        if ($lastSentAt > 0 && (time() - $lastSentAt) < 25) {
            $waitSec = 25 - (time() - $lastSentAt);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            echo json_encode([
                'success'  => false,
                'cooldown' => true,
                'message'  => "Please wait {$waitSec}s before requesting another code."
            ]);
            exit;
        }

        $otpCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['dl_pii_otp_challenge'] = [
            'hash'     => password_hash($otpCode, PASSWORD_DEFAULT),
            'expires'  => time() + 600,
            'attempts' => 0,
            'email'    => $targetEmail,
            'user'     => $actorUsername,
            'sent_at'  => time(),
        ];

        $actorFullName = trim((string)($_SESSION['admin_name'] ?? ($_SESSION['admin_full_name'] ?? ucfirst($actorUsername))));
        // Release session lock immediately before SMTP / Resend network I/O
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        require_once __DIR__ . '/../includes/smtp_mailer.php';
        $masked = function_exists('maskEmailAddress') ? maskEmailAddress($targetEmail) : $targetEmail;
        $safeOtp = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');
        $safeActor = htmlspecialchars($actorFullName !== '' ? $actorFullName : 'Administrator', ENT_QUOTES, 'UTF-8');
        $subject = "{$otpCode} — Falhen Download History Access Code";
        $htmlOtp = '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
:root { color-scheme: light dark; supported-color-schemes: light dark; }
@media (prefers-color-scheme: dark) {
  body, .otp-bg { background-color: #09090b !important; }
  .otp-card { background-color: #11131a !important; border-color: #27272a !important; }
  .otp-h1 { color: #ffffff !important; }
  .otp-txt { color: #cbd5e1 !important; }
  .otp-box { background-color: #18181b !important; border-color: #3f3f46 !important; color: #ffffff !important; }
  .otp-sub { color: #94a3b8 !important; }
}
</style>
</head>
<body class="otp-bg" style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="otp-bg" style="background-color:#f4f4f5;">
  <tr>
    <td align="center" style="padding:32px 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="otp-card" style="max-width:440px;background-color:#ffffff;border:1px solid #e4e4e7;border-radius:16px;overflow:hidden;">
        <tr>
          <td style="padding:28px 26px;text-align:center;">
            <table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto 18px auto;">
              <tr>
                <td style="background-color:#09090b;padding:9px 22px;border-radius:999px;border:1px solid #27272a;">
                  <img src="https://falhen.com/assets/img/icons/wordmark-nighttime.png" alt="Falhen" width="112" height="24" style="display:block;height:24px;width:auto;border:0;">
                </td>
              </tr>
            </table>
            <h1 class="otp-h1" style="margin:0 0 8px 0;font-size:19px;font-weight:700;color:#111111;letter-spacing:-0.015em;">Download History PII Access</h1>
            <p class="otp-txt" style="margin:0 0 20px 0;font-size:14px;line-height:1.5;color:#52525b;">Hi ' . $safeActor . ', enter this 6-digit code to unlock client download records for 30 minutes.</p>
            <div class="otp-box" style="background-color:#f8fafc;border:1px solid #d4d4d8;border-radius:12px;padding:16px 12px;margin:0 0 18px 0;font-size:28px;font-weight:700;letter-spacing:0.28em;color:#111111;font-variant-numeric:tabular-nums;">' . $safeOtp . '</div>
            <p class="otp-sub" style="margin:0;font-size:12px;line-height:1.5;color:#71717a;">Expires in 10 minutes &middot; Super Admin &amp; IT Vault</p>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>';
        $textOtp = "Falhen Admin — Download History PII Access Code\n\nCode: {$otpCode}\n\nValid for 10 minutes (unlocks Download History for 30 minutes).";
        $sent = function_exists('sendFalhenEmail')
            ? sendFalhenEmail($targetEmail, $subject, $htmlOtp, $actorFullName, $textOtp, true)
            : false;

        if (!$sent) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Could not deliver the verification email right now. Please check email settings and retry.'
            ]);
            exit;
        }

        echo json_encode([
            'success'      => true,
            'masked_email' => $masked,
            'message'      => "6-digit code sent to {$masked}."
        ]);
        exit;
    }

    if ($action === 'verify_logs_otp') {
        $submittedOtp = preg_replace('/\D+/', '', (string)($_POST['otp'] ?? ''));
        if (strlen($submittedOtp) !== 6) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            echo json_encode(['success' => false, 'message' => 'Enter all 6 digits of your access code.']);
            exit;
        }

        $challenge = $_SESSION['dl_pii_otp_challenge'] ?? null;
        if (!is_array($challenge) || ($challenge['user'] ?? '') !== $actorUsername || (int)($challenge['expires'] ?? 0) < time()) {
            unset($_SESSION['dl_pii_otp_challenge']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            echo json_encode(['success' => false, 'expired' => true, 'message' => 'Code expired or missing. Request a new 6-digit code.']);
            exit;
        }

        $attempts = (int)($challenge['attempts'] ?? 0);
        if ($attempts >= 5) {
            unset($_SESSION['dl_pii_otp_challenge']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            echo json_encode(['success' => false, 'expired' => true, 'message' => 'Too many failed attempts. Request a new 6-digit code.']);
            exit;
        }

        $_SESSION['dl_pii_otp_challenge']['attempts'] = $attempts + 1;
        if (!password_verify($submittedOtp, (string)($challenge['hash'] ?? ''))) {
            $rem = max(0, 4 - $attempts);
            if ($rem === 0) {
                unset($_SESSION['dl_pii_otp_challenge']);
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            echo json_encode([
                'success' => false,
                'message' => $rem > 0
                    ? "Incorrect code ({$rem} " . ($rem === 1 ? 'attempt' : 'attempts') . " remaining)."
                    : 'Too many failed attempts. Request a new 6-digit code.'
            ]);
            exit;
        }

        unset($_SESSION['dl_pii_otp_challenge']);
        $_SESSION['dl_pii_otp_verified_until'] = time() + 1800;
        $_SESSION['dl_pii_otp_verified_user']  = $actorUsername;
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (function_exists('logDatabaseAudit')) {
            logDatabaseAudit($actorUsername, 'unlock_download_history_pii', 'client_download_logs', null, 'Unlocked Client Download History PII via 6-digit email OTP');
        }

        echo json_encode(['success' => true, 'unlocked_for_seconds' => 1800]);
        exit;
    }
}

// CRITICAL: Immediately release PHP session write lock!
// Prevents long-running background sync or concurrent requests from blocking subsequent page loads in the admin panel or client portal.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Strict allowlist for remote photo URLs (prevents local file exfiltration & SSRF via uploadToCloudinary / uploadToR2)
$isAllowedRemotePhotoUrl = function ($url) {
    $url = trim((string)$url);
    if (!preg_match('/^https:\/\//i', $url)) {
        return false;
    }
    if (function_exists('isR2Url') && isR2Url($url)) {
        return true;
    }
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    if ($host === '') {
        return false;
    }
    $allowedHosts = ['lh3.googleusercontent.com', 'drive.google.com', 'res.cloudinary.com', 'r2.dev', 'r2.cloudflarestorage.com'];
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

            // If URL is already a Cloudinary or R2 URL in THIS exact Drive folder namespace and not forcing re-sync, verify and preserve
            $isExistingCloudOrR2 = isCloudinaryUrl($rawPhotoUrl) || (function_exists('isR2Url') && isR2Url($rawPhotoUrl));
            if (!$forceRefresh && $isExistingCloudOrR2 && $driveFolderId !== '' && strpos($rawPhotoUrl, 'drive-' . substr($driveFolderId, 0, 28)) !== false) {
                $results[] = [
                    'success'         => true,
                    'original_url'    => $rawPhotoUrl,
                    'synced_url'      => $rawPhotoUrl,
                    'public_id'       => isCloudinaryUrl($rawPhotoUrl) ? extractCloudinaryPublicIdFromUrl($rawPhotoUrl) : (function_exists('extractR2KeyFromUrl') ? extractR2KeyFromUrl($rawPhotoUrl) : ''),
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

    // 4. Direct multi-file upload (fallback via cPanel) strictly isolated per PC folder key
    case 'direct_upload':
        $slug = trim($_POST['slug'] ?? 'general');
        $index = (int)($_POST['index'] ?? 1);
        $pcFolderKey = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['pc_folder_key'] ?? '')));
        $fingerprint = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['fingerprint'] ?? '')));
        $forceRefresh = !empty($_POST['force_refresh']);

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

        if ($pcFolderKey === '' || !preg_match('/^pc-[a-zA-Z0-9_-]{4,48}$/', $pcFolderKey)) {
            $cleanSlug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower($slug)) ?: 'upload';
            $pcFolderKey = 'pc-' . substr($cleanSlug, 0, 20) . '-' . substr(md5($slug . '_' . date('Ymd')), 0, 8);
        }
        if ($fingerprint === '') {
            $fingerprint = substr(md5_file($_FILES['file']['tmp_name']) ?: md5(uniqid('', true)), 0, 20);
        }

        $folder = 'falhen/client-galleries/' . $pcFolderKey;
        $publicId = 'file-' . substr($fingerprint, 0, 28);

        // Check isolated folder map before uploading unless forceRefresh
        if (!$forceRefresh && function_exists('readCloudinarySyncMap')) {
            $syncMap = readCloudinarySyncMap();
            $hit = $syncMap['by_folder'][$pcFolderKey][$fingerprint] ?? null;
            if (is_array($hit) && !empty($hit['cloudinary_url'])) {
                echo json_encode([
                    'success'   => true,
                    'url'       => $hit['cloudinary_url'],
                    'public_id' => $hit['public_id'] ?? ($folder . '/' . $publicId),
                    'cached'    => true,
                    'duplicate' => true,
                    'index'     => $index
                ]);
                exit;
            }
        }

        $uploadRes = uploadToCloudinary($_FILES['file']['tmp_name'], $folder, $publicId);
        if (!empty($uploadRes['success']) && !empty($uploadRes['url'])) {
            $record = [
                'source_url'      => 'pc://' . $pcFolderKey . '/' . ($_FILES['file']['name'] ?? ('photo_' . $index)),
                'gdrive_id'       => '',
                'drive_folder_id' => $pcFolderKey,
                'cloudinary_url'  => $uploadRes['url'],
                'public_id'       => $uploadRes['public_id'] ?? ($folder . '/' . $publicId),
                'slug'            => $slug,
                'synced_at'       => date('c')
            ];
            if (function_exists('updateCloudinarySyncMapAtomic')) {
                updateCloudinarySyncMapAtomic(function (&$map) use ($pcFolderKey, $fingerprint, $record) {
                    if (!isset($map['by_folder']) || !is_array($map['by_folder'])) $map['by_folder'] = [];
                    if (!isset($map['by_folder'][$pcFolderKey]) || !is_array($map['by_folder'][$pcFolderKey])) $map['by_folder'][$pcFolderKey] = [];
                    $map['by_folder'][$pcFolderKey][$fingerprint] = $record;
                });
            }
            echo json_encode([
                'success'   => true,
                'url'       => $uploadRes['url'],
                'public_id' => $uploadRes['public_id'] ?? ($folder . '/' . $publicId),
                'cached'    => false,
                'duplicate' => false,
                'index'     => $index
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => $uploadRes['message'] ?? 'Direct Cloudinary upload failed.'
            ]);
        }
        exit;

    // 4b. Generate signed direct-to-R2 (when USE_R2_UPLOADS=true) or direct-to-Cloudinary upload parameters for a batch of PC folder files
    // Bypasses cPanel PHP upload limits & Cloudflare timeouts, with hard-coded zero-duplication & folder isolation!
    case 'sign_pc_upload_batch':
        $useR2Direct = function_exists('shouldUseR2Uploads') && shouldUseR2Uploads();
        $cloudName = defined('CLOUDINARY_CLOUD_NAME') ? CLOUDINARY_CLOUD_NAME : '';
        $apiKey = defined('CLOUDINARY_API_KEY') ? CLOUDINARY_API_KEY : '';
        $apiSecret = defined('CLOUDINARY_API_SECRET') ? CLOUDINARY_API_SECRET : '';
        if (!$useR2Direct && ($cloudName === '' || $apiKey === '' || $apiSecret === '')) {
            echo json_encode(['success' => false, 'message' => 'Cloudinary credentials are not configured on the server.']);
            exit;
        }

        $slug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower(trim((string)($_POST['slug'] ?? 'upload')))) ?: 'upload';
        $pcFolderKey = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['pc_folder_key'] ?? '')));
        if ($pcFolderKey === '' || !preg_match('/^pc-[a-zA-Z0-9_-]{4,48}$/', $pcFolderKey)) {
            $pcFolderKey = 'pc-' . substr($slug, 0, 20) . '-' . substr(md5($slug . '_' . date('Ymd')), 0, 8);
        }
        $forceRefresh = !empty($_POST['force_refresh']);

        $rawFiles = $_POST['files'] ?? '[]';
        $filesList = is_string($rawFiles) ? @json_decode($rawFiles, true) : $rawFiles;
        if (!is_array($filesList) || empty($filesList)) {
            echo json_encode(['success' => false, 'message' => 'No local files supplied for upload signing.']);
            exit;
        }
        $filesList = array_slice($filesList, 0, 30);

        $folder = 'falhen/client-galleries/' . $pcFolderKey;
        $syncMap = function_exists('readCloudinarySyncMap') ? readCloudinarySyncMap() : [];
        $folderBucket = (isset($syncMap['by_folder'][$pcFolderKey]) && is_array($syncMap['by_folder'][$pcFolderKey]))
            ? $syncMap['by_folder'][$pcFolderKey]
            : [];

        $timestamp = time();
        $uploadEndpoint = "https://api.cloudinary.com/v1_1/{$cloudName}/image/upload";
        $signedItems = [];

        foreach ($filesList as $fItem) {
            $clientId = (string)($fItem['client_id'] ?? '');
            $fingerprint = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($fItem['fingerprint'] ?? ''));
            if ($fingerprint === '') {
                $fingerprint = substr(md5(($fItem['name'] ?? '') . '|' . ($fItem['size'] ?? '') . '|' . ($fItem['last_modified'] ?? '')), 0, 20);
            }
            $publicId = 'file-' . substr($fingerprint, 0, 28);

            // Deduplication check: if this exact PC file was already uploaded into this isolated PC folder, skip re-upload!
            $existingSyncedUrl = (string)($folderBucket[$fingerprint]['r2_url'] ?? ($folderBucket[$fingerprint]['cloudinary_url'] ?? ''));
            if (!$forceRefresh && $existingSyncedUrl !== '') {
                $hit = $folderBucket[$fingerprint];
                if (!function_exists('isPollutedLegacyCloudinaryUrl') || !isPollutedLegacyCloudinaryUrl($existingSyncedUrl)) {
                    $signedItems[] = [
                        'client_id'      => $clientId,
                        'fingerprint'    => $fingerprint,
                        'already_synced' => true,
                        'synced_url'     => $existingSyncedUrl,
                        'public_id'      => $hit['public_id'] ?? ($folder . '/' . $publicId)
                    ];
                    continue;
                }
            }

            if ($useR2Direct) {
                $rawName = trim((string)($fItem['name'] ?? 'photo.jpg'));
                $itemMime = function_exists('detectMediaContentType')
                    ? detectMediaContentType($rawName, (string)($fItem['type'] ?? ''))
                    : 'image/jpeg';
                $itemExt = strtolower((string)pathinfo($rawName, PATHINFO_EXTENSION));
                if (!in_array($itemExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                    $itemExt = function_exists('mimeToExtension') ? mimeToExtension($itemMime, 'jpg') : 'jpg';
                }
                $r2Key = buildMediaKey($folder, "{$publicId}.{$itemExt}");
                $presignedPutUrl = r2CreatePresignedUrl('PUT', $r2Key, 900, [], ['content-type' => $itemMime]);
                $signedItems[] = [
                    'client_id'      => $clientId,
                    'fingerprint'    => $fingerprint,
                    'already_synced' => false,
                    'provider'       => 'r2',
                    'method'         => 'PUT',
                    'content_type'   => $itemMime,
                    'upload_url'     => $presignedPutUrl,
                    'public_url'     => getR2PublicUrl($r2Key),
                    'public_id'      => $r2Key,
                ];
                continue;
            }

            // Hard-coded zero-duplication signed Cloudinary parameters
            $paramsToSign = [
                'folder'          => $folder,
                'image_metadata'  => 'true',
                'invalidate'      => 'true',
                'overwrite'       => 'true',
                'public_id'       => $publicId,
                'timestamp'       => $timestamp,
                'unique_filename' => 'false'
            ];
            ksort($paramsToSign);
            $signStr = '';
            foreach ($paramsToSign as $k => $v) {
                $signStr .= "{$k}={$v}&";
            }
            $signature = sha1(rtrim($signStr, '&') . $apiSecret);

            $signedItems[] = [
                'client_id'      => $clientId,
                'fingerprint'    => $fingerprint,
                'already_synced' => false,
                'provider'       => 'cloudinary',
                'upload_url'     => $uploadEndpoint,
                'params'         => [
                    'api_key'         => $apiKey,
                    'timestamp'       => $timestamp,
                    'folder'          => $folder,
                    'public_id'       => $publicId,
                    'overwrite'       => 'true',
                    'unique_filename' => 'false',
                    'invalidate'      => 'true',
                    'image_metadata'  => 'true',
                    'signature'       => $signature
                ]
            ];
        }

        echo json_encode([
            'success'       => true,
            'provider'      => $useR2Direct ? 'r2' : 'cloudinary',
            'pc_folder_key' => $pcFolderKey,
            'folder'        => $folder,
            'items'         => $signedItems
        ]);
        exit;

    // 4c. Register direct-to-Cloudinary / direct-to-R2 PC folder uploads into atomic sync map (for dedup & DB purge tracking)
    case 'register_pc_upload_batch':
        $cloudName = defined('CLOUDINARY_CLOUD_NAME') ? CLOUDINARY_CLOUD_NAME : '';
        $slug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower(trim((string)($_POST['slug'] ?? 'upload')))) ?: 'upload';
        $pcFolderKey = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($_POST['pc_folder_key'] ?? '')));
        $rawUploaded = $_POST['uploaded'] ?? '[]';
        $uploadedList = is_string($rawUploaded) ? @json_decode($rawUploaded, true) : $rawUploaded;

        if ($pcFolderKey === '' || !is_array($uploadedList) || empty($uploadedList)) {
            echo json_encode(['success' => false, 'message' => 'Missing PC folder key or uploaded items list.']);
            exit;
        }

        $registered = 0;
        if (function_exists('updateCloudinarySyncMapAtomic')) {
            updateCloudinarySyncMapAtomic(function (&$map) use ($pcFolderKey, $slug, $cloudName, $uploadedList, &$registered) {
                if (!isset($map['by_folder']) || !is_array($map['by_folder'])) $map['by_folder'] = [];
                if (!isset($map['by_folder'][$pcFolderKey]) || !is_array($map['by_folder'][$pcFolderKey])) $map['by_folder'][$pcFolderKey] = [];

                foreach ($uploadedList as $uItem) {
                    $url = trim((string)($uItem['url'] ?? ''));
                    $fpKey = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($uItem['fingerprint'] ?? ''));
                    $pubId = trim((string)($uItem['public_id'] ?? ''));
                    $fName = trim((string)($uItem['name'] ?? 'photo'));
                    if ($url === '' || $fpKey === '') continue;
                    $isValidR2 = function_exists('isR2Url') && isR2Url($url);
                    $isValidCloudinary = ($cloudName !== '' && stripos($url, "https://res.cloudinary.com/{$cloudName}/") === 0);
                    if (!$isValidR2 && !$isValidCloudinary) {
                        continue;
                    }
                    $map['by_folder'][$pcFolderKey][$fpKey] = [
                        'source_url'       => 'pc://' . $pcFolderKey . '/' . $fName,
                        'gdrive_id'        => '',
                        'drive_folder_id'  => $pcFolderKey,
                        'cloudinary_url'   => $url,
                        'r2_url'           => $isValidR2 ? $url : '',
                        'r2_key'           => $isValidR2 ? ($pubId ?: extractR2KeyFromUrl($url)) : '',
                        'storage_provider' => $isValidR2 ? 'r2' : 'cloudinary',
                        'public_id'        => $pubId,
                        'slug'             => $slug,
                        'synced_at'        => date('c')
                    ];
                    $registered++;
                }
            });
        }

        echo json_encode([
            'success'    => true,
            'registered' => $registered
        ]);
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

    // 8. Clean up / prune Client Download History logs
    case 'clean_download_logs':
        $isVaultUnlocked = function_exists('isDownloadHistoryPiiUnlocked')
            ? isDownloadHistoryPiiUnlocked($actorRole, $actorEmail, $actorUsername)
            : false;
        if (!$isVaultUnlocked) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'locked'  => true,
                'message' => 'Locked: Verify your Super Admin or IT 6-digit OTP before modifying download history.'
            ]);
            exit;
        }

        $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
        if (!$pdo) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database connection unavailable.']);
            exit;
        }

        $mode = trim((string)($_POST['mode'] ?? 'smart_cleanup'));
        $isSuperOrAdmin = function_exists('canAccessDownloadHistoryPii') ? canAccessDownloadHistoryPii($actorRole, $actorEmail, $actorUsername) : false;
        $removedCount = 0;
        $zipPruneStats = ['deleted_files' => 0, 'freed_bytes' => 0];

        try {
            if ($mode === 'delete_selected') {
                $rawIds = $_POST['ids'] ?? '[]';
                $decodedIds = is_array($rawIds) ? $rawIds : json_decode((string)$rawIds, true);
                $ids = array_values(array_unique(array_filter(array_map('intval', is_array($decodedIds) ? $decodedIds : []), fn($v) => $v > 0)));
                if (empty($ids)) {
                    echo json_encode(['success' => false, 'message' => 'No log entries selected.']);
                    exit;
                }
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $delStmt = $pdo->prepare("DELETE FROM `client_download_logs` WHERE `id` IN ({$placeholders})");
                $delStmt->execute($ids);
                $removedCount = (int)$delStmt->rowCount();
            } elseif ($mode === 'clear_all') {
                if (!$isSuperOrAdmin) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Only administrators can clear the entire download history.']);
                    exit;
                }
                $cntStmt = $pdo->query("SELECT COUNT(1) FROM `client_download_logs`");
                $removedCount = $cntStmt ? (int)$cntStmt->fetchColumn() : 0;
                $pdo->exec("DELETE FROM `client_download_logs`");
            } else {
                // smart_cleanup: evaluate selected rules cleanly in PHP against current log rows
                $dedupeRepeats = !empty($_POST['dedupe_repeats']);
                $pruneTests    = !empty($_POST['prune_internal_tests']);
                $pruneUnlinked = !empty($_POST['prune_unlinked']);
                $olderDays     = (int)($_POST['prune_older_days'] ?? 0);

                $activeAlbumIds = [];
                if ($pruneUnlinked && function_exists('getPortfolioRepo')) {
                    foreach (getPortfolioRepo() as $pItem) {
                        if (($pItem['media_type'] ?? 'photo') === 'photo' && !empty($pItem['id'])) {
                            $activeAlbumIds[(int)$pItem['id']] = true;
                        }
                    }
                }

                $allStmt = $pdo->query("SELECT `id`, `client_name`, `client_email`, `album_id`, `album_title`, `email_sent`, `ip_address`, `downloaded_at` FROM `client_download_logs` ORDER BY `id` ASC");
                $rows = $allStmt ? $allStmt->fetchAll(PDO::FETCH_ASSOC) : [];

                $idsToDelete = [];
                $lastSeenByActorAlbum = [];
                $cutoffTs = $olderDays > 0 ? (time() - ($olderDays * 86400)) : 0;

                foreach ($rows as $r) {
                    $rid   = (int)$r['id'];
                    $em    = strtolower(trim((string)($r['client_email'] ?? '')));
                    $ip    = trim((string)($r['ip_address'] ?? ''));
                    $aid   = (int)($r['album_id'] ?? 0);
                    $title = trim((string)($r['album_title'] ?? ''));
                    $ts    = !empty($r['downloaded_at']) ? (int)strtotime($r['downloaded_at']) : 0;

                    // Rule 1: Internal studio / test addresses
                    if ($pruneTests && $em !== '') {
                        if (str_ends_with($em, '@falhen.com') || $em === 'falhenmedia@gmail.com') {
                            $idsToDelete[$rid] = true;
                            continue;
                        }
                    }

                    // Rule 2: Orphaned / unlinked or deleted galleries
                    if ($pruneUnlinked) {
                        if ($aid <= 0 || (!empty($activeAlbumIds) && !isset($activeAlbumIds[$aid]))) {
                            $idsToDelete[$rid] = true;
                            continue;
                        }
                    }

                    // Rule 3: Age retention cutoff
                    if ($cutoffTs > 0 && $ts > 0 && $ts < $cutoffTs) {
                        $idsToDelete[$rid] = true;
                        continue;
                    }

                    // Rule 4: Rapid duplicate downloads (same person + same gallery within 30 minutes)
                    if ($dedupeRepeats) {
                        $actorKey = ($em !== '' ? $em : ('ip:' . $ip)) . '|album:' . $aid . '|' . strtolower($title);
                        if (isset($lastSeenByActorAlbum[$actorKey])) {
                            $prev = $lastSeenByActorAlbum[$actorKey];
                            if ($ts > 0 && $prev['ts'] > 0 && abs($ts - $prev['ts']) <= 1800) {
                                // Prefer keeping the row where email_sent = 1
                                $curSent = (int)($r['email_sent'] ?? 0);
                                if ($curSent === 1 && $prev['sent'] === 0) {
                                    $idsToDelete[$prev['id']] = true;
                                    $lastSeenByActorAlbum[$actorKey] = ['id' => $rid, 'ts' => $ts, 'sent' => $curSent];
                                } else {
                                    $idsToDelete[$rid] = true;
                                }
                                continue;
                            }
                        }
                        $lastSeenByActorAlbum[$actorKey] = [
                            'id'   => $rid,
                            'ts'   => $ts,
                            'sent' => (int)($r['email_sent'] ?? 0),
                        ];
                    }
                }

                $delList = array_keys($idsToDelete);
                if (!empty($delList)) {
                    foreach (array_chunk($delList, 250) as $chunk) {
                        $ph = implode(',', array_fill(0, count($chunk), '?'));
                        $dStmt = $pdo->prepare("DELETE FROM `client_download_logs` WHERE `id` IN ({$ph})");
                        $dStmt->execute($chunk);
                        $removedCount += (int)$dStmt->rowCount();
                    }
                }

                if (!empty($_POST['prune_zip_cache']) && function_exists('pruneStaleGalleryZipArchives')) {
                    $zipPruneStats = pruneStaleGalleryZipArchives(0);
                }
            }

            // Keep fallback JSONL stream file synchronized so deleted logs never resurface
            $remStmt = $pdo->query("SELECT `id`, `client_name`, `client_email`, `client_phone`, `access_tier`, `email_sent`, `album_id`, `album_title`, `download_type`, `downloaded_at`, UNIX_TIMESTAMP(`downloaded_at`) AS `downloaded_ts` FROM `client_download_logs` ORDER BY `id` ASC LIMIT 2500");
            $remainingRows = $remStmt ? ($remStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            $streamFile = __DIR__ . '/../config/backups/client_downloads_stream.jsonl';
            if (file_exists($streamFile)) {
                $jsonlLines = [];
                foreach ($remainingRows as $rr) {
                    $jsonlLines[] = json_encode($rr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
                @file_put_contents($streamFile, empty($jsonlLines) ? '' : (implode("\n", $jsonlLines) . "\n"), LOCK_EX);
            }

            if (function_exists('logDatabaseAudit') && ($removedCount > 0 || $zipPruneStats['deleted_files'] > 0)) {
                logDatabaseAudit($actorUsername, 'clean_download_logs', 'client_download_logs', null, "Cleaned {$removedCount} download log(s), pruned {$zipPruneStats['deleted_files']} cached ZIP(s) via mode={$mode}");
            }

            $msgParts = [];
            if ($removedCount > 0) {
                $msgParts[] = "Removed {$removedCount} log " . ($removedCount === 1 ? 'entry' : 'entries');
            }
            if ($zipPruneStats['deleted_files'] > 0) {
                $freedMb = round($zipPruneStats['freed_bytes'] / 1048576, 1);
                $msgParts[] = "cleared {$zipPruneStats['deleted_files']} cached ZIP " . ($zipPruneStats['deleted_files'] === 1 ? 'archive' : 'archives') . " ({$freedMb} MB freed)";
            }
            $finalMsg = !empty($msgParts)
                ? (ucfirst(implode(' and ', $msgParts)) . '.')
                : 'History is already clean — no matching entries found.';

            echo json_encode([
                'success'         => true,
                'removed_count'   => $removedCount,
                'zip_pruned'      => $zipPruneStats['deleted_files'],
                'server_now'      => time(),
                'remaining_count' => count($remainingRows),
                'logs'            => array_reverse($remainingRows),
                'message'         => $finalMsg
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Failed to clean download logs: ' . $e->getMessage()]);
        }
        exit;

    default:
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Unknown action: ' . htmlspecialchars($action)
        ]);
        exit;
}

