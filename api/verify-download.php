<?php
/**
 * api/verify-download.php
 * Client Identity (Name, Email, Phone) & 6-Digit OTP Verification Gate
 * Falhen Productions Client Portal (client.falhen.com)
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/smtp_mailer.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method. Use POST.']);
    exit;
}

// Parse JSON body if Content-Type is application/json, otherwise use $_POST
$rawBody = file_get_contents('php://input');
if (!empty($rawBody) && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
    $jsonInput = json_decode($rawBody, true);
    if (is_array($jsonInput)) {
        $_POST = array_merge($_POST, $jsonInput);
    }
}

$action = trim($_POST['action'] ?? '');
$email  = strtolower(trim($_POST['email'] ?? ''));
$name   = trim($_POST['name'] ?? '');
$phone  = trim($_POST['phone'] ?? '');
$albumId = (int)($_POST['album_id'] ?? 1);
$albumTitle = trim($_POST['album_title'] ?? 'Falhen Client Gallery');

// Authorized studio administrator emails (can verify any album for QA / client handover)
$adminAuthorizedEmails = [
    'jcsonvonyon@gmail.com',
    'admin@falhen.com',
    'henry@falhen.com'
];

/**
 * Strict folder-scoped authorization check:
 * Validates that the provided email is authorized for THIS specific album folder.
 * Clients of Folder A cannot unlock or download Folder B.
 */
function isClientAuthorizedForFolder(string $email, int $albumId, string $albumTitle, string $name, array $adminEmails): bool {
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $cleanEmail = strtolower(trim($email));

    // 1. Studio superadmins can authorize any album
    if (in_array($cleanEmail, array_map('strtolower', $adminEmails), true)) {
        return true;
    }

    // 2. Resolve the specific album record from Portfolio Repository
    $portfolioRepo = getPortfolioRepo();
    $targetAlbum = null;
    foreach ($portfolioRepo as $alb) {
        if ((int)($alb['id'] ?? 0) === $albumId) {
            $targetAlbum = $alb;
            break;
        }
    }
    if (!$targetAlbum && !empty($albumTitle)) {
        foreach ($portfolioRepo as $alb) {
            if (!empty($alb['title']) && strcasecmp(trim($alb['title']), trim($albumTitle)) === 0) {
                $targetAlbum = $alb;
                break;
            }
        }
    }

    if (!$targetAlbum) {
        return false;
    }

    // 3. Match against the folder-specific client_email configured for THIS album (strict: no fallthrough!)
    $albumEmailConfig = trim($targetAlbum['client_email'] ?? '');
    if ($albumEmailConfig !== '') {
        $allowedFolderEmails = array_filter(array_map('trim', preg_split('/[,;\s]+/', strtolower($albumEmailConfig))));
        return in_array($cleanEmail, $allowedFolderEmails, true);
    }

    // 4. Fallback when album has no explicit client_email: require exact normalized client name/prefix match (min 4 chars)
    $albClient = strtolower(trim($targetAlbum['client'] ?? ''));
    if ($albClient !== '') {
        $clientClean = preg_replace('/[^a-z0-9]/', '', $albClient);
        $emailPrefixClean = preg_replace('/[^a-z0-9]/', '', strstr($cleanEmail, '@', true) ?: $cleanEmail);
        if (strlen($clientClean) >= 4 && $emailPrefixClean === $clientClean) {
            return true;
        }
        $nameClean = preg_replace('/[^a-z0-9]/', '', strtolower($name));
        if (strlen($clientClean) >= 4 && $nameClean === $clientClean) {
            return true;
        }
    }

    // 5. Check Database: inquiries matching this exact email AND client name (using real column full_name)
    $pdo = getDBConnection();
    if ($pdo && $albClient !== '') {
        try {
            $stmt = $pdo->prepare("SELECT id FROM `inquiries` WHERE `email` = :email AND `full_name` LIKE :cname LIMIT 1");
            $stmt->execute([':email' => $cleanEmail, ':cname' => '%' . $albClient . '%']);
            if ($stmt->fetch()) {
                return true;
            }
        } catch (Exception $e) {}
    }

    // Default: Email is NOT authorized for this specific folder
    return false;
}

/**
 * Log verified client download event cleanly to MySQL (no redundant config/downloads_log.json disk rewrite)
 */
function logClientDownloadEvent(array $entry): void {
    if (function_exists('logClientDownload')) {
        logClientDownload([
            'client_name'   => $entry['name'] ?? ($entry['client_name'] ?? 'Client'),
            'client_email'  => $entry['email'] ?? ($entry['client_email'] ?? ''),
            'client_phone'  => $entry['phone'] ?? ($entry['client_phone'] ?? ''),
            'access_tier'   => $entry['access_tier'] ?? 'authorized_client',
            'email_sent'    => !empty($entry['email_sent']) ? 1 : 0,
            'album_id'      => (int)($entry['album_id'] ?? 0),
            'album_title'   => $entry['album_title'] ?? 'Gallery',
            'download_type' => $entry['event'] ?? ($entry['status'] ?? 'Full Gallery ZIP')
        ]);
    }
}

// ============================================================================
// STEP 1: REQUEST 6-DIGIT OTP CODE (Two-Tier: Authorized Client or Verified Public Guest)
// ============================================================================
if ($action === 'request_code' || ($action === 'verify_client_download' && !empty($_POST['require_otp']))) {
    if (empty($name) || strlen($name) < 2) {
        http_response_code(422);
        echo json_encode(['success' => false, 'field' => 'name', 'message' => 'Please provide your full name.']);
        exit;
    }
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'field' => 'email', 'message' => 'Please provide a valid email address.']);
        exit;
    }
    $cleanPhone = preg_replace('/[^0-9+]/', '', $phone);
    if (empty($cleanPhone) || strlen($cleanPhone) < 7) {
        http_response_code(422);
        echo json_encode(['success' => false, 'field' => 'phone', 'message' => 'Please provide a valid phone number for security verification.']);
        exit;
    }

    // Rate-limit OTP dispatch (prevents email bombing & brute-force reset abuse)
    if (function_exists('falhenRateLimitCheck')) {
        if (!falhenRateLimitCheck('otp_ip', 10, 600) || !falhenRateLimitCheck('otp_email_' . $email, 1, 45)) {
            http_response_code(429);
            echo json_encode(['success' => false, 'message' => 'Please wait 45 seconds before requesting another access code.']);
            exit;
        }
    }

    $isAuthorized = isClientAuthorizedForFolder($email, $albumId, $albumTitle, $name, $adminAuthorizedEmails);
    $accessTier = $isAuthorized ? 'authorized_client' : 'public_verified';
    $organization = trim($_POST['organization'] ?? '');
    $downloadReason = trim($_POST['download_reason'] ?? '');

    // Generate cryptographically secure 6-digit OTP (hashed only; never store plaintext OTP in session)
    $code = (string)random_int(100000, 999999);
    $_SESSION['download_code_hash']    = hash('sha256', $code);
    $_SESSION['download_code_expires'] = time() + 600; // 10 minutes TTL
    $_SESSION['download_code_attempts']= 0;
    $_SESSION['download_email']        = $email;
    $_SESSION['download_name']         = $name;
    $_SESSION['download_phone']        = $cleanPhone;
    $_SESSION['download_organization'] = $organization;
    $_SESSION['download_reason']       = $downloadReason;
    $_SESSION['download_access_tier']  = $accessTier;
    $_SESSION['download_album_id']     = $albumId;
    $_SESSION['download_album_title']  = $albumTitle;

    // Release PHP session write lock BEFORE external SMTP/Resend network call
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // Dispatch 6-digit OTP via SMTP / Resend Email
    $mailSent = false;
    if (function_exists('sendVerificationCodeEmail')) {
        $mailSent = @sendVerificationCodeEmail($email, $code, $name);
    }

    // Mask email and phone for UI confirmation (never expose full email publicly)
    $emailParts = explode('@', $email);
    $maskedEmail = substr($emailParts[0], 0, 2) . '***@' . ($emailParts[1] ?? '');
    $tierNotice = $isAuthorized ? 'authorized client contact' : 'verified guest contact';

    $responsePayload = [
        'success'              => true,
        'otp_required'         => true,
        'is_authorized_client' => $isAuthorized,
        'access_tier'          => $accessTier,
        'mail_sent'            => (bool)$mailSent,
        'expires_in'           => 600,
        'message'              => 'A 6-digit access code has been dispatched to ' . htmlspecialchars($email) . '.'
    ];

    echo json_encode($responsePayload);
    exit;
}

// ============================================================================
// STEP 2: VERIFY 6-DIGIT OTP CODE & UNLOCK DOWNLOAD GATE FOR THIS FOLDER
// ============================================================================
if ($action === 'verify_code') {
    $enteredCode = trim($_POST['code'] ?? $_POST['otp'] ?? '');
    $savedHash   = $_SESSION['download_code_hash'] ?? '';
    $savedEmail  = $_SESSION['download_email'] ?? '';
    $expiresAt   = (int)($_SESSION['download_code_expires'] ?? 0);
    $attempts    = (int)($_SESSION['download_code_attempts'] ?? 0);

    if (empty($savedHash) || empty($savedEmail)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Verification session expired. Please request a new 6-digit code.']);
        exit;
    }

    if (time() > $expiresAt) {
        unset($_SESSION['download_code_hash'], $_SESSION['download_code_plain'], $_SESSION['download_code_expires']);
        http_response_code(410);
        echo json_encode(['success' => false, 'message' => 'Your 6-digit verification code has expired. Please request a new code.']);
        exit;
    }

    if ($attempts >= 3) {
        unset($_SESSION['download_code_hash'], $_SESSION['download_code_plain'], $_SESSION['download_code_expires']);
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Too many incorrect attempts. For your security, please request a new verification code.']);
        exit;
    }

    if (!empty($email) && $email !== $savedEmail) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email mismatch. Please request a new verification code.']);
        exit;
    }

    if (empty($enteredCode) || !hash_equals($savedHash, hash('sha256', $enteredCode))) {
        $_SESSION['download_code_attempts'] = $attempts + 1;
        $remaining = max(0, 3 - $_SESSION['download_code_attempts']);
        http_response_code(401);
        echo json_encode([
            'success'            => false,
            'remaining_attempts' => $remaining,
            'message'            => $remaining > 0
                ? "Invalid verification code. {$remaining} attempt(s) remaining."
                : "Invalid code. Maximum attempts reached — please request a new code."
        ]);
        exit;
    }

    // OTP Verified! Issue signed download token and unlock client session strictly for this album
    $verifiedName       = $_SESSION['download_name'] ?? $name;
    $verifiedPhone      = $_SESSION['download_phone'] ?? $phone;
    $verifiedAlbumId    = (int)($_SESSION['download_album_id'] ?? $albumId);
    $verifiedAlbumTitle = $_SESSION['download_album_title'] ?? $albumTitle;
    $accessTier         = $_SESSION['download_access_tier'] ?? 'authorized_client';
    $organization       = $_SESSION['download_organization'] ?? '';
    $downloadReason     = $_SESSION['download_reason'] ?? '';

    unset($_SESSION['download_code_hash'], $_SESSION['download_code_plain'], $_SESSION['download_code_expires'], $_SESSION['download_code_attempts']);

    $downloadToken = bin2hex(random_bytes(24));

    // Persist token in database and local cache so direct email links work across all devices and browsers
    if (function_exists('saveClientDownloadToken')) {
        saveClientDownloadToken($downloadToken, [
            'album_id'    => $verifiedAlbumId,
            'email'       => $savedEmail,
            'name'        => $verifiedName,
            'phone'       => $verifiedPhone,
            'access_tier' => $accessTier,
            'created_at'  => time(),
            'expires_at'  => time() + (14 * 86400)
        ]);
    }
    
    // Strict folder-scoped session storage
    if (!isset($_SESSION['verified_albums']) || !is_array($_SESSION['verified_albums'])) {
        $_SESSION['verified_albums'] = [];
    }
    $_SESSION['verified_albums'][$verifiedAlbumId] = true;

    if (!isset($_SESSION['verified_album_tokens']) || !is_array($_SESSION['verified_album_tokens'])) {
        $_SESSION['verified_album_tokens'] = [];
    }
    $_SESSION['verified_album_tokens'][$verifiedAlbumId] = $downloadToken;

    // Backward compatibility keys
    $_SESSION['client_download_verified'] = true;
    $_SESSION['client_download_token']    = $downloadToken;
    $_SESSION['last_verified_album_id']   = $verifiedAlbumId;
    $_SESSION['registered_client_name']   = $verifiedName;
    $_SESSION['registered_client_phone']  = $verifiedPhone;

    // Release session write lock immediately BEFORE external email dispatch & DB logging
    // so client can browse/download concurrently without Cloudflare 524 timeouts
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // Build absolute download link using strict host allowlist (prevents Host header injection)
    $rawHost = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'client.falhen.com')));
    $allowedHosts = ['client.falhen.com', 'www.falhen.com', 'falhen.com'];
    $host = in_array($rawHost, $allowedHosts, true) ? $rawHost : 'client.falhen.com';
    $downloadZipUrl = "https://{$host}/api/download-album.php?album_id={$verifiedAlbumId}&token=" . urlencode($downloadToken);

    // Resolve album metadata for email delivery
    $portfolioRepo = getPortfolioRepo();
    $targetAlbum = null;
    foreach ($portfolioRepo as $alb) {
        if ((int)($alb['id'] ?? 0) === $verifiedAlbumId) {
            $targetAlbum = $alb;
            break;
        }
    }
    $coverUrl = getCloudinaryUrl($targetAlbum['image'] ?? $targetAlbum['cover'] ?? '');
    $photoCount = (int)($targetAlbum['photosCount'] ?? count($targetAlbum['gallery_photos'] ?? []));

    // Pre-warm gallery .ZIP archive onto Cloudflare R2 in the background right after OTP verification
    if ($verifiedAlbumId > 0 && function_exists('shouldUseR2Downloads') && shouldUseR2Downloads()) {
        $lockCheck = __DIR__ . '/../storage/archives/build_album_' . $verifiedAlbumId . '.lock';
        $alreadyBuilding = file_exists($lockCheck) && (time() - filemtime($lockCheck) < 240);
        if (!$alreadyBuilding && function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) {
            $dlScript = __DIR__ . '/download-album.php';
            @exec("nohup php " . escapeshellarg($dlScript) . " --album_id={$verifiedAlbumId} </dev/null >/dev/null 2>&1 &");
        }
    }

    // Dispatch download link directly to requestor's email
    $emailSent = false;
    if (function_exists('sendClientGalleryDownloadDeliveryEmail')) {
        $emailSent = @sendClientGalleryDownloadDeliveryEmail(
            $savedEmail,
            $verifiedName,
            $verifiedAlbumTitle,
            $downloadZipUrl,
            $photoCount,
            $coverUrl,
            $accessTier
        );
    }

    logClientDownloadEvent([
        'name'            => $verifiedName,
        'email'           => $savedEmail,
        'email_hash'      => hash('sha256', $savedEmail),
        'phone'           => $verifiedPhone,
        'phone_masked'    => substr($verifiedPhone, 0, 3) . '****' . substr($verifiedPhone, -3),
        'organization'    => $organization,
        'download_reason' => $downloadReason,
        'access_tier'     => $accessTier,
        'email_sent'      => $emailSent ? 1 : 0,
        'album_id'        => $verifiedAlbumId,
        'album_title'     => $verifiedAlbumTitle,
        'event'           => ($accessTier === 'public_verified') ? 'Public Verified Download (Emailed)' : 'Client OTP Download (Emailed)'
    ]);

    $emailParts = explode('@', $savedEmail);
    $maskedEmail = substr($emailParts[0], 0, 2) . '***@' . ($emailParts[1] ?? '');

    $successMsg = $emailSent 
        ? 'Identity verified! Your download has started and a copy of the download link has been sent to your email (' . htmlspecialchars($maskedEmail) . ').'
        : 'Identity verified! Preparing your gallery download...';

    echo json_encode([
        'success'          => true,
        'verified'         => true,
        'access_tier'      => $accessTier,
        'email_sent'       => (bool)$emailSent,
        'download_emailed' => (bool)$emailSent,
        'masked_email'     => $maskedEmail,
        'name'             => $verifiedName,
        'album_id'         => $verifiedAlbumId,
        'download_token'   => $downloadToken,
        'download_zip_url' => $downloadZipUrl,
        'message'          => $successMsg
    ]);
    exit;
}

// ============================================================================
// LEGACY / DIRECT VERIFICATION (Strictly gated to active authenticated Admin session;
// all external clients MUST complete the 6-digit OTP challenge via request_code + verify_code)
// ============================================================================
if ($action === 'verify_client_download') {
    if (!function_exists('isAdminLoggedIn') || !isAdminLoggedIn()) {
        http_response_code(403);
        echo json_encode([
            'success'      => false,
            'otp_required' => true,
            'message'      => 'Security Verification Required: Please request and verify a 6-digit email access code.'
        ]);
        exit;
    }
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Please provide a valid email address.']);
        exit;
    }
    if (empty($name)) {
        echo json_encode(['success' => false, 'message' => 'Please provide your full name.']);
        exit;
    }
    $cleanPhone = preg_replace('/[^0-9+]/', '', $phone);
    if (empty($cleanPhone) || strlen($cleanPhone) < 7) {
        echo json_encode(['success' => false, 'message' => 'Please provide a valid phone number.']);
        exit;
    }

    if (!isClientAuthorizedForFolder($email, $albumId, $albumTitle, $name, $adminAuthorizedEmails)) {
        echo json_encode([
            'success'       => false,
            'is_registered' => false,
            'message'       => 'Access Restricted: The email provided is not authorized to download this private gallery folder.'
        ]);
        exit;
    }

    $downloadToken = bin2hex(random_bytes(24));

    if (function_exists('saveClientDownloadToken')) {
        saveClientDownloadToken($downloadToken, [
            'album_id'    => $albumId,
            'email'       => $email,
            'name'        => $name,
            'phone'       => $phone,
            'access_tier' => 'direct_client',
            'created_at'  => time(),
            'expires_at'  => time() + (14 * 86400)
        ]);
    }

    if (!isset($_SESSION['verified_albums']) || !is_array($_SESSION['verified_albums'])) {
        $_SESSION['verified_albums'] = [];
    }
    $_SESSION['verified_albums'][$albumId] = true;

    if (!isset($_SESSION['verified_album_tokens']) || !is_array($_SESSION['verified_album_tokens'])) {
        $_SESSION['verified_album_tokens'] = [];
    }
    $_SESSION['verified_album_tokens'][$albumId] = $downloadToken;

    $_SESSION['client_download_verified'] = true;
    $_SESSION['client_download_token']    = $downloadToken;
    $_SESSION['last_verified_album_id']   = $albumId;
    $_SESSION['registered_client_name']   = $name;

    logClientDownloadEvent([
        'name'        => $name,
        'email_hash'  => hash('sha256', $email),
        'phone_masked'=> substr($phone, 0, 3) . '****' . substr($phone, -3),
        'album_id'    => $albumId,
        'album_title' => $albumTitle,
        'verified_by' => 'direct_identity'
    ]);

    $emailParts = explode('@', $email);
    $maskedEmail = substr($emailParts[0], 0, 2) . '***@' . ($emailParts[1] ?? '');

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    echo json_encode([
        'success'          => true,
        'is_registered'    => true,
        'masked_email'     => $maskedEmail,
        'name'             => $name,
        'album_id'         => $albumId,
        'download_token'   => $downloadToken,
        'download_zip_url' => '/api/download-album.php?album_id=' . $albumId . '&token=' . urlencode($downloadToken),
        'message'          => 'Client verified successfully! Your download is starting...'
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Invalid action.']);
exit;
