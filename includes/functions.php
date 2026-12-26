<?php
/**
 * Global Helper Functions
 * Falhen Productions
 */

// Recommended PHP Runtime Settings for Media-Heavy Photography & Video Workloads
@ini_set('memory_limit', '512M');
@ini_set('max_execution_time', '300');
@ini_set('max_input_time', '300');
@ini_set('display_errors', '0');
@ini_set('log_errors', '1');

// Cloudflare Edge IP Restoration & Origin IP Exposure Protection
if (!headers_sent()) {
    @header_remove('X-Powered-By');
}
if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
    $_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_CF_CONNECTING_IP'];
}
$rawHostHeader = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
if (!empty($rawHostHeader) && filter_var($rawHostHeader, FILTER_VALIDATE_IP) && !in_array($rawHostHeader, ['127.0.0.1', '::1'], true)) {
    // Prevent direct access via exposed origin IP address; force traffic through Cloudflare proxy
    header('Location: https://www.falhen.com' . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

/**
 * Determine cross-subdomain SSO cookie domain (.falhen.com on production hosts)
 */
function falhenGetCookieDomain()
{
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    $host = preg_replace('/:\d+$/', '', $host);
    if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
        return '';
    }
    if ($host === 'falhen.com' || str_ends_with($host, '.falhen.com')) {
        return '.falhen.com';
    }
    return '';
}

/**
 * Initialize PHP session with cross-subdomain SSO cookie parameters
 */
function falhenInitSession()
{
    if (session_status() === PHP_SESSION_NONE) {
        $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        if (!headers_sent()) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => falhenGetCookieDomain(),
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
            session_start();
        } else {
            @session_start();
        }
    }
}

falhenInitSession();

require_once __DIR__ . '/cloudinary_helper.php';
require_once __DIR__ . '/../config/db.php';
if (file_exists(__DIR__ . '/../config/gdrive.php')) {
    require_once __DIR__ . '/../config/gdrive.php';
}

/**
 * Sanitize string input for HTML output / legacy callers
 */
function sanitizeInput($data)
{
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(trim((string) $data), ENT_QUOTES, 'UTF-8');
}

/**
 * Data Autocleaning: Normalize raw text for DB/JSON persistence (NO HTML double-encoding).
 * Scrubs invalid UTF-8, strips null bytes/control/zero-width chars, normalizes whitespace, clamps max length.
 */
function cleanTextInput($value, $maxLen = 255, $allowNewlines = false)
{
    $str = (string) $value;
    if (function_exists('mb_scrub')) {
        $str = mb_scrub($str, 'UTF-8');
    }
    // Strip zero-width & control chars (preserve \n and \t only if allowed)
    $str = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $str);
    if ($allowNewlines) {
        $str = str_replace(["\r\n", "\r"], "\n", $str);
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);
        $str = preg_replace("/\n{3,}/", "\n\n", $str);
    } else {
        $str = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $str);
        $str = preg_replace('/\s{2,}/u', ' ', $str);
    }
    $str = trim($str);
    if ($maxLen > 0) {
        $str = function_exists('mb_substr') ? mb_substr($str, 0, $maxLen, 'UTF-8') : substr($str, 0, $maxLen);
    }
    return $str;
}

/**
 * Data Autocleaning: Normalize & validate email address (lowercased, trimmed).
 */
function cleanEmailInput($value)
{
    $email = strtolower(trim((string) $value));
    $valid = filter_var($email, FILTER_VALIDATE_EMAIL);
    return $valid ? substr($valid, 0, 150) : '';
}

/**
 * Data Autocleaning: Normalize phone string safely.
 */
function cleanPhoneInput($value, $maxLen = 40)
{
    $phone = preg_replace('/[^0-9+\-\s().]/', '', trim((string) $value));
    $phone = preg_replace('/\s{2,}/', ' ', $phone);
    return substr(trim($phone), 0, $maxLen);
}

/**
 * Data Autocleaning: Strict http/https URL validator (blocks javascript: / data: XSS URIs).
 */
function cleanUrlInput($value, $maxLen = 500)
{
    $url = trim((string) $value);
    if ($url === '') {
        return '';
    }
    if (!preg_match('/^https?:\/\//i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    $valid = filter_var($url, FILTER_VALIDATE_URL);
    if (!$valid) {
        return '';
    }
    $scheme = strtolower((string) parse_url($valid, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }
    return substr($valid, 0, $maxLen);
}

/**
 * Lightweight file-backed sliding-window rate limiter (LOCK_EX safe across concurrent PHP-FPM workers).
 * Returns true if request is allowed, false if rate limit exceeded.
 */
function falhenRateLimitCheck($bucket, $maxRequests = 8, $windowSeconds = 600)
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $key = hash('sha256', $bucket . '|' . $ip);
    $file = rtrim(sys_get_temp_dir(), '/\\') . '/falhen_api_rl.json';
    $now = time();

    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return true; // Fail open only if tmp dir unwritable
    }
    $allowed = true;
    if (@flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $ledger = $raw ? (@json_decode($raw, true) ?: []) : [];
        if (!is_array($ledger)) {
            $ledger = [];
        }

        // Opportunistic prune to keep ledger tiny
        if (count($ledger) > 400) {
            foreach ($ledger as $k => $hits) {
                $recent = array_values(array_filter((array) $hits, function ($ts) use ($now) {
                    return ($now - (int) $ts) < 3600;
                }));
                if (empty($recent)) {
                    unset($ledger[$k]);
                } else {
                    $ledger[$k] = $recent;
                }
            }
        }

        $hits = isset($ledger[$key]) && is_array($ledger[$key]) ? $ledger[$key] : [];
        $hits = array_values(array_filter($hits, function ($ts) use ($now, $windowSeconds) {
            return ($now - (int) $ts) < $windowSeconds;
        }));

        if (count($hits) >= $maxRequests) {
            $allowed = false;
        } else {
            $hits[] = $now;
            $ledger[$key] = $hits;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($ledger));
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    return $allowed;
}

/**
 * Render Google Analytics (gtag.js) Tag
 */
function renderGoogleAnalyticsTag()
{
    if (file_exists(__DIR__ . '/analytics.php')) {
        require_once __DIR__ . '/analytics.php';
    }
}

/**
 * Generate CSRF Token
 */
function generateCSRFToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF Token
 */
function validateCSRFToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string) $token);
}

/**
 * Send JSON Response
 */
function sendJSONResponse($success, $message, $extra = [])
{
    header('Content-Type: application/json');
    echo json_encode(array_merge([
        'success' => (bool) $success,
        'message' => $message
    ], $extra));
    exit;
}

/**
 * Log Database Audit Event
 */
function logDatabaseAudit($actorUsername, $actionType, $entityType, $entityId = null, $details = '')
{
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        if ($pdo) {
            try {
                $stmt = $pdo->prepare("INSERT INTO `audit_logs` (`actor_username`, `action_type`, `entity_type`, `entity_id`, `details`, `ip_address`) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$actorUsername, $actionType, $entityType, (string) $entityId, (string) $details, $ip]);
                return true;
            } catch (Exception $e) {
            }
        }
    }
    return false;
}

/**
 * Validate strict corporate Falhen email format:
 * - Domain MUST be @falhen.com (never @falhenmedia.com or external domains)
 * - Only Henry Falonipe / core admin has multi-mail access (henry.falonipe, henry, admin, info)
 * - All other staff MUST strictly use firstname.lastname@falhen.com
 */
if (!function_exists('isValidCorporateFalhenEmail')) {
    function isValidCorporateFalhenEmail($email)
    {
        $clean = strtolower(trim((string) $email));
        if ($clean === '' || !filter_var($clean, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $parts = explode('@', $clean);
        if (count($parts) !== 2) {
            return false;
        }
        [$local, $domain] = $parts;
        if ($domain !== 'falhen.com') {
            return false;
        }
        $ownerMultiMailLocals = ['henry.falonipe', 'henry', 'admin', 'info'];
        if (in_array($local, $ownerMultiMailLocals, true)) {
            return true;
        }
        return preg_match('/^[a-z][a-z0-9_-]*\.[a-z][a-z0-9_-]*(?:\.[a-z0-9_-]+)*$/', $local) === 1;
    }
}

/**
 * Check if Admin/Staff is Logged In
 */
function isAdminLoggedIn()
{
    falhenInitSession();

    if (!empty($_SESSION['admin_user_id'])) {
        // Verify User-Agent binding if recorded on login to prevent cross-subdomain session hijacking
        if (!empty($_SESSION['admin_ua_hash'])) {
            $currentUaHash = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
            if (!hash_equals((string) $_SESSION['admin_ua_hash'], $currentUaHash)) {
                clearAdminSession();
                return false;
            }
        }
        return true;
    }

    // Auto-login via remember_me cookie if set (supports both falhen_remember_token and legacy falhen_remember)
    $rememberToken = $_COOKIE['falhen_remember_token'] ?? $_COOKIE['falhen_remember'] ?? '';
    if (!empty($rememberToken) && is_string($rememberToken)) {
        if (function_exists('getDBConnection')) {
            $pdo = getDBConnection();
            if ($pdo) {
                try {
                    $stmt = $pdo->prepare("SELECT * FROM `admin_users` WHERE `remember_token` = ? LIMIT 1");
                    $stmt->execute([$rememberToken]);
                    $user = $stmt->fetch();
                    if ($user && strtolower((string) ($user['status'] ?? 'active')) !== 'suspended') {
                        $uEmail = strtolower(trim((string) ($user['email'] ?? '')));
                        if ($uEmail === '' || isValidCorporateFalhenEmail($uEmail)) {
                            if (!headers_sent()) {
                                @session_regenerate_id(true);
                            }
                            $_SESSION['admin_user_id'] = $user['id'];
                            $_SESSION['admin_username'] = $user['username'];
                            $_SESSION['admin_email'] = $user['email'];
                            $_SESSION['admin_role'] = $user['role'] ?? 'Staff';
                            if (!empty($user['full_name'])) {
                                $_SESSION['admin_full_name'] = $user['full_name'];
                            }
                            $_SESSION['is_owner'] = !empty($user['is_owner']) || isOwnerUser($user['email'] ?? '', $user['username'] ?? '');
                            $_SESSION['admin_ua_hash'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
                            return true;
                        }
                    }
                } catch (Exception $e) {
                }
            }
        }
    }
    return false;
}

/**
 * Require Admin Login
 */
function requireAdmin()
{
    if (!isAdminLoggedIn()) {
        header('Location: /admin/login.php');
        exit;
    }
}

/**
 * Clear Admin Session and Cookies across current host and .falhen.com
 */
function clearAdminSession()
{
    falhenInitSession();

    // Clear DB remember token if logged in
    if (!empty($_SESSION['admin_user_id']) && function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                $stmt = $pdo->prepare("UPDATE `admin_users` SET `remember_token` = NULL WHERE `id` = ?");
                $stmt->execute([$_SESSION['admin_user_id']]);
            } catch (Exception $e) {
            }
        }
    }

    $_SESSION = [];

    if (!headers_sent()) {
        $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
            || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        $cookieDomain = falhenGetCookieDomain();
        $domainsToClear = array_values(array_unique(['', $cookieDomain]));
        $cookiesToClear = ['falhen_remember_token', 'falhen_remember'];
        if (ini_get('session.use_cookies')) {
            $cookiesToClear[] = session_name();
        }
        $params = session_get_cookie_params();
        $cookiePath = !empty($params['path']) ? $params['path'] : '/';

        foreach ($cookiesToClear as $cookieName) {
            foreach ($domainsToClear as $dom) {
                setcookie($cookieName, '', [
                    'expires' => time() - 42000,
                    'path' => $cookiePath,
                    'domain' => $dom,
                    'secure' => $isSecure,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
        }
    }

    @session_destroy();
}

/**
 * Get Team Members Data
 */
function getTeamMembers()
{
    $settings = getSiteSettings();
    $rawItems = $settings['team_items'] ?? [];

    if (empty($rawItems)) {
        $rawItems = [
            [
                'id' => 1,
                'number' => '01',
                'name' => 'Henry Falonipe',
                'role' => 'Creative Director',
                'department' => 'Creative',
                'location' => 'Chicago',
                'experience' => '15+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786712075/falhen/team/ctxjp9mymgqdh2ecg2hu.jpg',
                'bio' => "Visionary Creative Director and founder of Falhen, where he leads high-end cinematic storytelling and media production. With over 15 years of experience, Henry has transformed a boutique studio into a recognized production house.",
                'skills' => ['Creative Direction', 'Brand Strategy', 'Concert Development']
            ],
            [
                'id' => 2,
                'number' => '02',
                'name' => 'Kingsley Falonipe',
                'role' => 'Operations Specialist',
                'department' => 'Operations',
                'location' => 'Lagos',
                'experience' => '4+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713360/falhen/team/ftmzlwwv1szlyurijyno.png',
                'bio' => "Bridging the gap between creative vision and seamless execution. With a proactive and friendly approach, Kingsley ensures that complex production workflows run with precision.",
                'skills' => ['Productions', 'Operational Management', 'Client Relations']
            ],
            [
                'id' => 3,
                'number' => '03',
                'name' => 'Lisa Okoli',
                'role' => 'Client Partnership & Head of Marketing',
                'department' => 'Creative',
                'location' => 'London',
                'experience' => '5+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713962/falhen/team/b5v6o8oirs95xihokmgc.jpg',
                'bio' => "Leading brand partnerships, campaign strategy, and client communications. Lisa connects world-class brands with Falhen's production engine.",
                'skills' => ['Client Partnerships', 'Marketing Strategy', 'Brand Development']
            ],
            [
                'id' => 4,
                'number' => '04',
                'name' => 'Mojisola Emjay',
                'role' => 'HR Manager',
                'department' => 'Strategy',
                'location' => 'Lagos',
                'experience' => '10+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714006/falhen/team/ini79za7jvbjokrf1dup.jpg',
                'bio' => "With over a decade of experience in the HR industry, Mojisola has a proven track record of enhancing operational efficiency and resource allocation.",
                'skills' => ['Resource Management', 'Talent Scheduling', 'Budget Optimization']
            ],
            [
                'id' => 5,
                'number' => '05',
                'name' => 'Daniel Ifeoluwa',
                'role' => 'Graphics Designer',
                'department' => 'Creative',
                'location' => 'Lagos',
                'experience' => '3+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714147/falhen/team/xba4ep38ewfdq3chfx1h.jpg',
                'bio' => "Combining technical precision with creative artistry to produce immersive visual assets that elevate brand storytelling.",
                'skills' => ['Graphics Design', 'Visual Assets', 'Brand Design']
            ],
            [
                'id' => 6,
                'number' => '06',
                'name' => 'Victoria Opemipo',
                'role' => 'Social Media Manager',
                'department' => 'Creative',
                'location' => 'Lagos',
                'experience' => '3+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714208/falhen/team/ri0fc0rdmjfvyzx1lihn.jpg',
                'bio' => "Specialized in crafting digital narratives that amplify brand identity and foster genuine community engagement.",
                'skills' => ['Social Strategy', 'Audience Engagement Specialist', 'Visual Storytelling for Social']
            ],
            [
                'id' => 7,
                'number' => '07',
                'name' => 'Micheal Otuwho',
                'role' => 'Content Manager',
                'department' => 'Strategy',
                'location' => 'Lagos',
                'experience' => '4+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713917/falhen/team/z0hyfbfy0z2g5m6q2t6f.jpg',
                'bio' => "Specialize in identifying emerging market trends and translating them into actionable growth opportunities for client brands.",
                'skills' => ['Content Strategy', 'Market Analysis', 'Growth Campaigns']
            ],
            [
                'id' => 8,
                'number' => '08',
                'name' => 'Ligali Oluwatosin',
                'role' => 'IT Support Specialist',
                'department' => 'Strategy',
                'location' => 'Lagos',
                'experience' => '5+ years at Falhen',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713958/falhen/team/b9r0j3jqvqflp2x7f64w.jpg',
                'bio' => "Approach technical infrastructure with a proactive, solutions-driven mindset. My mission is to ensure smooth studio operations.",
                'skills' => ['IT Support', 'Technical Infrastructure', 'Systems Security']
            ]
        ];
    }

    $formatted = [];
    foreach ($rawItems as $idx => $item) {
        $id = (int) ($item['id'] ?? ($idx + 1));
        $num = !empty($item['number']) ? $item['number'] : sprintf("%02d", $id);
        $skills = is_array($item['skills'] ?? null) ? $item['skills'] : array_filter(array_map('trim', explode(',', $item['skills'] ?? '')));
        $formatted[$id] = [
            'id' => $id,
            'number' => $num,
            'name' => $item['name'] ?? '',
            'role' => $item['role'] ?? '',
            'department' => $item['department'] ?? 'Creative',
            'location' => $item['location'] ?? '',
            'experience' => $item['experience'] ?? '',
            'image' => !empty($item['image']) ? $item['image'] : '/assets/img/team/team_henry.png',
            'bio' => $item['bio'] ?? '',
            'skills' => $skills
        ];
    }
    return $formatted;
}

function getTeamMemberById($id)
{
    $members = getTeamMembers();
    $id = (int) $id;
    return $members[$id] ?? $members[1];
}

/**
 * Extract 11-character YouTube Video ID from any URL or ID string
 */
function extractYouTubeId($urlOrId)
{
    $urlOrId = trim((string) $urlOrId);
    if (empty($urlOrId))
        return '';
    if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $urlOrId)) {
        return $urlOrId;
    }
    if (preg_match('/(?:v=|\/embed\/|\/shorts\/|\/live\/|\/watch\?v=|youtu\.be\/|\/v\/)([a-zA-Z0-9_-]{11})/i', $urlOrId, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * Extract Vimeo numeric ID from a Vimeo URL or raw numeric string
 */
function extractVimeoId($urlOrId)
{
    $urlOrId = trim((string) $urlOrId);
    if (empty($urlOrId))
        return '';
    if (preg_match('/^\d{6,12}$/', $urlOrId)) {
        return $urlOrId;
    }
    if (preg_match('/vimeo\.com\/(?:video\/|channels\/[^\/]+\/|groups\/[^\/]+\/videos\/)?(\d{6,12})/i', $urlOrId, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * Normalize a Cloudinary image or video URL with an exact responsive transformation
 */
function getResponsiveCloudinaryAsset($pathOrUrl, $transform = 'f_auto,q_auto')
{
    $raw = trim((string) $pathOrUrl);
    if ($raw === '') {
        return '/assets/img/hero.jpg';
    }
    if (function_exists('isCloudinaryUrl') && isCloudinaryUrl($raw)) {
        // Strip any prior inline transformation segment before /v123456/ so transforms never stack
        $clean = preg_replace('#/upload/(?:[a-zA-Z0-9_,:.-]+/)+(v\d+/)#', '/upload/$1', $raw);
        if (strpos($clean, '/upload/') !== false) {
            return str_replace('/upload/', '/upload/' . $transform . '/', $clean);
        }
        return $clean;
    }
    return function_exists('getCloudinaryUrl') ? getCloudinaryUrl($raw, $transform) : $raw;
}

/**
 * Resolve Homepage Hero Media Stack (Backup Poster + Chromeless Primary Video Iframe / Direct Stream)
 */
function resolveHeroMediaConfig($settings = null)
{
    if (!is_array($settings)) {
        $settings = function_exists('getSiteSettings') ? getSiteSettings() : [];
    }

    $showreelRaw = trim((string) ($settings['showreel_youtube_id'] ?? 'Tf8rNMZ-Bw0'));
    $showreelId = extractYouTubeId($showreelRaw) ?: 'Tf8rNMZ-Bw0';
    $showreelModalUrl = 'https://www.youtube-nocookie.com/embed/' . rawurlencode($showreelId) . '?autoplay=1&rel=0&modestbranding=1&playsinline=1';

    $rawPoster = !empty($settings['hero_poster_image']) ? trim((string) $settings['hero_poster_image']) : '/assets/img/hero.jpg';
    if ($rawPoster === 'https://res.cloudinary.com/pnabfi91/image/upload/v1786578372/falhen/uploads/r96mxsji9cdogqrkxwoe.jpg') {
        $rawPoster = '/assets/img/hero.jpg';
    }
    $posterIsCloudinary = function_exists('isCloudinaryUrl') && isCloudinaryUrl($rawPoster);
    $posterPublicId = '';
    if ($posterIsCloudinary && preg_match('#/upload/(?:[^/]+/)*?(?:v\d+/)?(.+)$#i', $rawPoster, $pm)) {
        $posterPublicId = $pm[1];
    }
    $posterDesktop = getResponsiveCloudinaryAsset($rawPoster, 'f_auto,q_auto:good,w_1920,h_1080,c_fill');
    $posterMobile = getResponsiveCloudinaryAsset($rawPoster, 'f_auto,q_auto:good,w_750,h_422,c_fill');
    $posterLqip = getResponsiveCloudinaryAsset($rawPoster, 'f_auto,q_30,w_48,e_blur:200,c_fill');

    $directVideoRaw = trim((string) ($settings['hero_direct_video_url'] ?? ''));
    $directVideoDesktop = $directVideoRaw !== '' ? getResponsiveCloudinaryAsset($directVideoRaw, 'f_auto,q_auto:eco,vc_auto,ac_none,w_1280') : '';
    $directVideoMobile = $directVideoRaw !== '' ? getResponsiveCloudinaryAsset($directVideoRaw, 'f_auto,q_auto:eco,vc_auto,ac_none,w_720') : '';

    // Resolve Third-Party Chromeless Video Iframe (explicit YouTube/Vimeo override OR seamless Showreel sync)
    $ytBgRaw = trim((string) ($settings['hero_youtube_bg'] ?? ''));
    $vimeoBgRaw = trim((string) ($settings['hero_vimeo_bg'] ?? ''));
    $heroVideoUrl = trim((string) ($settings['hero_video_url'] ?? ''));
    $useShowreelAsBg = isset($settings['hero_bg_use_showreel']) ? (bool) $settings['hero_bg_use_showreel'] : true;

    // Check unified video URL input if specific provider fields are blank
    if ($ytBgRaw === '' && $vimeoBgRaw === '' && $heroVideoUrl !== '') {
        $ytCandidate = extractYouTubeId($heroVideoUrl);
        $vmCandidate = $ytCandidate === '' ? extractVimeoId($heroVideoUrl) : '';
        if ($ytCandidate !== '') {
            $ytBgRaw = $heroVideoUrl;
        } elseif ($vmCandidate !== '') {
            $vimeoBgRaw = $heroVideoUrl;
        } elseif ($directVideoRaw === '' && preg_match('#\.(mp4|webm|mov|m4v)($|\?)#i', $heroVideoUrl)) {
            $directVideoRaw = $heroVideoUrl;
        }
    }

    $iframeProvider = '';
    $iframeVideoId = '';
    $iframeEmbedUrl = '';

    // Allow pasting either YouTube or Vimeo into hero_youtube_bg / unified iframe field
    if ($ytBgRaw !== '') {
        $ytCandidate = extractYouTubeId($ytBgRaw);
        $vmCandidate = $ytCandidate === '' ? extractVimeoId($ytBgRaw) : '';
        if ($ytCandidate !== '') {
            $iframeProvider = 'youtube';
            $iframeVideoId = $ytCandidate;
        } elseif ($vmCandidate !== '') {
            $iframeProvider = 'vimeo';
            $iframeVideoId = $vmCandidate;
        }
    }

    if ($iframeProvider === '' && $vimeoBgRaw !== '') {
        $vmCandidate = extractVimeoId($vimeoBgRaw);
        if ($vmCandidate !== '') {
            $iframeProvider = 'vimeo';
            $iframeVideoId = $vmCandidate;
        }
    }

    // Seamless fallback to existing Showreel interaction when enabled and no explicit override is set
    if ($iframeProvider === '' && $directVideoRaw === '' && $useShowreelAsBg && $showreelId !== '') {
        $iframeProvider = 'youtube';
        $iframeVideoId = $showreelId;
    }

    if ($iframeProvider === 'youtube' && $iframeVideoId !== '') {
        $encId = rawurlencode($iframeVideoId);
        $iframeEmbedUrl = "https://www.youtube-nocookie.com/embed/{$encId}"
            . "?autoplay=1&mute=1&controls=0&showinfo=0&rel=0&playsinline=1"
            . "&loop=1&playlist={$encId}&modestbranding=1&iv_load_policy=3"
            . "&disablekb=1&fs=0&cc_load_policy=0&enablejsapi=1";
    } elseif ($iframeProvider === 'vimeo' && $iframeVideoId !== '') {
        $encId = rawurlencode($iframeVideoId);
        $iframeEmbedUrl = "https://player.vimeo.com/video/{$encId}"
            . "?background=1&autoplay=1&muted=1&loop=1&byline=0&title=0&portrait=0&dnt=1&playsinline=1&autopause=0";
    }

    // Determine primary active mode
    $bgMode = 'poster';
    if ($iframeEmbedUrl !== '') {
        $bgMode = $iframeProvider; // 'youtube' or 'vimeo'
    } elseif ($directVideoRaw !== '') {
        $bgMode = 'direct';
    }

    // If BOTH an iframe and direct video are configured, respect explicit priority if direct stream is set without custom iframe
    if ($directVideoRaw !== '' && $ytBgRaw === '' && $vimeoBgRaw === '' && !$useShowreelAsBg) {
        $bgMode = 'direct';
    } elseif ($directVideoRaw !== '' && ($settings['hero_prefer_direct_stream'] ?? false)) {
        $bgMode = 'direct';
    }

    return [
        'bg_mode' => $bgMode,
        'use_showreel_bg' => $useShowreelAsBg,
        'iframe_provider' => $iframeProvider,
        'iframe_video_id' => $iframeVideoId,
        'iframe_embed_url' => $iframeEmbedUrl,
        'direct_video_raw' => $directVideoRaw,
        'direct_video_desktop' => $directVideoDesktop,
        'direct_video_mobile' => $directVideoMobile,
        'poster_raw' => $rawPoster,
        'poster_is_cloudinary' => $posterIsCloudinary,
        'poster_public_id' => $posterPublicId,
        'cloud_name' => defined('CLOUDINARY_CLOUD_NAME') ? CLOUDINARY_CLOUD_NAME : 'pnabfi91',
        'poster_desktop' => $posterDesktop,
        'poster_mobile' => $posterMobile,
        'poster_lqip' => $posterLqip,
        'showreel_id' => $showreelId,
        'showreel_modal_url' => $showreelModalUrl
    ];
}

/**
 * Resolve Homepage Hero / Impact Stats Counter Configuration
 */
function resolveHeroStatsConfig($settings = null)
{
    if (!is_array($settings)) {
        $settings = function_exists('getSiteSettings') ? getSiteSettings() : [];
    }

    $visible = array_key_exists('stats_visible', $settings) ? (bool) $settings['stats_visible'] : true;
    $rawPlacement = strtolower(trim((string) ($settings['stats_placement'] ?? 'hero')));
    $placement = in_array($rawPlacement, ['hero', 'section'], true) ? $rawPlacement : 'hero';

    $defaultItems = [
        ['number' => '150', 'suffix' => '+', 'prefix' => '', 'label' => 'Projects Delivered', 'sublabel' => 'Across commercial, film & events', 'icon' => 'ri-film-line'],
        ['number' => '12', 'suffix' => '+', 'prefix' => '', 'label' => 'Years Experience', 'sublabel' => 'Delivering world-class productions', 'icon' => 'ri-history-line'],
        ['number' => '7', 'suffix' => '+', 'prefix' => '', 'label' => 'Industries Served', 'sublabel' => 'From tech to luxury to social', 'icon' => 'ri-earth-line']
    ];

    $rawItems = (isset($settings['stats_items']) && is_array($settings['stats_items']) && !empty($settings['stats_items']))
        ? $settings['stats_items']
        : $defaultItems;

    $items = [];
    foreach ($rawItems as $it) {
        if (!is_array($it))
            continue;
        $num = trim((string) ($it['number'] ?? ''));
        $label = trim((string) ($it['label'] ?? ''));
        if ($num === '' && $label === '')
            continue;
        $items[] = [
            'number' => $num !== '' ? $num : '0',
            'suffix' => trim((string) ($it['suffix'] ?? '')),
            'prefix' => trim((string) ($it['prefix'] ?? '')),
            'label' => $label,
            'sublabel' => trim((string) ($it['sublabel'] ?? '')),
            'icon' => trim((string) ($it['icon'] ?? 'ri-film-line')) ?: 'ri-film-line'
        ];
    }

    return [
        'visible' => $visible && !empty($items),
        'raw_visible' => $visible,
        'placement' => $placement,
        'badge_label' => trim((string) ($settings['stats_badge_label'] ?? '')),
        'headline_white' => trim((string) ($settings['stats_headline_white'] ?? 'A Decade of')),
        'headline_red' => trim((string) ($settings['stats_headline_red'] ?? 'Impact')),
        'description' => trim((string) ($settings['stats_description'] ?? "The numbers behind Falhen's reputation as one of Africa's most awarded and globally recognised production houses.")),
        'items' => $items
    ];
}

/**
 * Get Production BTS Repository with authentic Cloudinary photography fallback
 */
function getProductionBtsRepo()
{
    $settings = getSiteSettings();
    $rawItems = $settings['bts_items'] ?? [];

    $authenticBtsDefaults = [
        [
            'id' => 1,
            'title' => 'On set — RedBull Campaign, Dubai 2024',
            'subtitle' => 'Director reviewing footage on set',
            'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380693/falhen/bts/uc34zifoyzeyyqvsm5qj.jpg',
            'visible' => true
        ],
        [
            'id' => 2,
            'title' => 'ARRI ALEXA Mini LF — lens prep',
            'subtitle' => 'Camera rig setup',
            'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380709/falhen/bts/yqjuxtubd9ka0gyqw68c.jpg',
            'visible' => true
        ],
        [
            'id' => 3,
            'title' => 'Lighting rig — HBO Teaser, Cape Town',
            'subtitle' => 'Lighting setup',
            'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380721/falhen/bts/gmw6x8ccznwrjbhsuhja.jpg',
            'visible' => true
        ],
        [
            'id' => 4,
            'title' => 'Aerial Drone Scout — Kenya Safari',
            'subtitle' => '4K aerial footage capture',
            'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380756/falhen/bts/ufjkbvwtqxd5f15uxx5h.jpg',
            'visible' => true
        ],
        [
            'id' => 5,
            'title' => 'Post-Production Suite — Color Grading',
            'subtitle' => 'DaVinci Resolve studio session',
            'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380765/falhen/bts/bqpxfuekjfuqrbq1sqed.jpg',
            'visible' => true
        ],
        [
            'id' => 6,
            'title' => 'Wedding Cinema Shoot — Sunset',
            'subtitle' => 'Romantic Golden Hour capture',
            'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380777/falhen/bts/hu9buzs1ccakow1eqsna.jpg',
            'visible' => true
        ]
    ];

    if (empty($rawItems) || !is_array($rawItems)) {
        return $authenticBtsDefaults;
    }

    $sanitized = [];
    foreach ($rawItems as $it) {
        if (!is_array($it))
            continue;
        $img = trim((string) ($it['image'] ?? ''));
        // If image is an unsplash stock url or empty, replace with authentic default counterpart
        if (empty($img) || strpos($img, 'unsplash.com') !== false) {
            $defMatch = array_values(array_filter($authenticBtsDefaults, fn($d) => ($d['id'] ?? 0) == ($it['id'] ?? 0)));
            if (!empty($defMatch)) {
                $img = $defMatch[0]['image'];
            }
        }
        $sanitized[] = [
            'id' => $it['id'] ?? (count($sanitized) + 1),
            'title' => trim((string) ($it['title'] ?? '')),
            'subtitle' => trim((string) ($it['subtitle'] ?? '')),
            'image' => $img ?: '/assets/img/hero.jpg',
            'visible' => array_key_exists('visible', $it) ? (bool) $it['visible'] : true
        ];
    }

    return !empty($sanitized) ? $sanitized : $authenticBtsDefaults;
}

/**
 * Get YouTube Thumbnail URL for a video ID or URL
 */
function getYouTubeThumbnailUrl($urlOrId, $quality = 'maxresdefault')
{
    $id = extractYouTubeId($urlOrId);
    if (!empty($id)) {
        return "https://i.ytimg.com/vi/{$id}/{$quality}.jpg";
    }
    $url = trim((string) $urlOrId);
    if (preg_match('/^https?:\/\//i', $url) || preg_match('/^\//', $url)) {
        return $url;
    }
    return '/assets/img/hero.jpg';
}

/**
 * Get Site Settings: Database-First with zero unnecessary disk reads when MySQL is populated
 */
function getSiteSettings($forceReload = false, $overrideCache = null)
{
    static $cachedSettings = null;
    if (is_array($overrideCache)) {
        $cachedSettings = $overrideCache;
        return $cachedSettings;
    }
    if ($cachedSettings !== null && !$forceReload) {
        return $cachedSettings;
    }

    $dbSettings = [];
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
    if ($pdo) {
        try {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM `site_settings`");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            if (!empty($rows)) {
                foreach ($rows as $r) {
                    $k = $r['setting_key'];
                    $v = $r['setting_value'];
                    $decoded = json_decode($v, true);
                    $dbSettings[$k] = (json_last_error() === JSON_ERROR_NONE) ? $decoded : $v;
                }
            }
        } catch (Exception $e) {
            error_log("Settings DB read error: " . $e->getMessage());
        }
    }

    // Fast path: MySQL has canonical settings — skip reading & JSON-parsing the 143 KB disk file!
    if (!empty($dbSettings)) {
        $cachedSettings = $dbSettings;
        return $cachedSettings;
    }

    // Fallback / first-boot seed from local disk JSON
    $file = __DIR__ . '/../config/settings.json';
    $fileSettings = [];
    if (file_exists($file)) {
        $json = file_get_contents($file);
        $fileSettings = json_decode($json, true) ?: [];
    }

    if (!empty($fileSettings) && $pdo) {
        try {
            $pdo->beginTransaction();
            $ins = $pdo->prepare("INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)");
            foreach ($fileSettings as $k => $v) {
                $valStr = is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_SLASHES);
                $ins->execute([$k, $valStr]);
            }
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    $cachedSettings = !empty($fileSettings) ? $fileSettings : [
        'hero_direct_video_url' => '',
        'hero_youtube_bg' => '',
        'hero_vimeo_bg' => '',
        'hero_poster_image' => '/assets/img/hero.jpg',
        'showreel_youtube_id' => 'Tf8rNMZ-Bw0',
        'hero_title' => 'Cinematic Storytelling & High-Impact Media Production',
        'hero_subtitle' => 'Falhen Productions is a premier full-service media production studio crafting high-end corporate films, commercials, live broadcasts, and brand anthems.'
    ];

    return $cachedSettings;
}

/**
 * Get Single Setting Value (delegates directly to memoized getSiteSettings to avoid stale cache drift)
 */
function getSiteSetting($key, $default = '')
{
    $settings = getSiteSettings();
    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}

/**
 * Save Site Settings array: diffs changed keys, upserts inside a single DB transaction, updates in-memory cache in-place
 */
function saveSiteSettings($newSettings)
{
    $current = getSiteSettings();
    $updated = array_merge($current, $newSettings);

    // Diff changed keys to eliminate write amplification when callers pass full $settings
    $changedEntries = [];
    foreach ($newSettings as $k => $v) {
        $newStr = is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_SLASHES);
        $hasOld = array_key_exists($k, $current);
        $oldStr = $hasOld ? (is_string($current[$k]) ? $current[$k] : json_encode($current[$k], JSON_UNESCAPED_SLASHES)) : null;
        if (!$hasOld || $newStr !== $oldStr) {
            $changedEntries[$k] = $newStr;
        }
    }

    // 1. Batch-upsert ONLY changed keys inside one MySQL transaction
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
    if ($pdo && !empty($changedEntries)) {
        try {
            $inTx = $pdo->inTransaction();
            if (!$inTx) {
                $pdo->beginTransaction();
            }
            $ins = $pdo->prepare("INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)");
            foreach ($changedEntries as $k => $valStr) {
                $ins->execute([$k, $valStr]);
            }
            if (!$inTx && $pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Settings DB save error: " . $e->getMessage());
        }
    }

    // 2. Write to local JSON file for disk caching and backups (only when changed)
    if (!empty($changedEntries)) {
        $file = __DIR__ . '/../config/settings.json';
        @file_put_contents($file, json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    // 3. Update static cache in-place (zero redundant full-table DB reload!)
    getSiteSettings(false, $updated);

    return $updated;
}

/**
 * Log client download activity into MySQL database (with 15-minute duplicate ZIP coalescing)
 * and fallback-only local telemetry stream when MySQL is unavailable.
 */
function logClientDownload($data)
{
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
    $logged = false;

    $clientName  = trim((string) ($data['client_name'] ?? 'Client')) ?: 'Client';
    $clientEmail = strtolower(trim((string) ($data['client_email'] ?? '')));
    $clientPhone = trim((string) ($data['client_phone'] ?? ''));
    $accessTier  = ($data['access_tier'] ?? 'authorized_client') === 'public_verified' ? 'public_verified' : 'authorized_client';
    $emailSent   = !empty($data['email_sent']) ? 1 : 0;
    $albumId     = (int) ($data['album_id'] ?? 0);
    $albumTitle  = trim((string) ($data['album_title'] ?? 'Gallery')) ?: 'Gallery';
    $dlType      = trim((string) ($data['download_type'] ?? 'ZIP Archive')) ?: 'ZIP Archive';
    $ipAddr      = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $isSingleImg = (stripos($dlType, 'Single Photo') === 0);

    if ($pdo) {
        try {
            // Coalesce rapid duplicate OTP + ZIP stream or browser retry events within 15 minutes
            if (!$isSingleImg && $clientEmail !== '' && $albumId > 0) {
                $dupStmt = $pdo->prepare(
                    "SELECT `id`, `download_type`, `email_sent`
                     FROM `client_download_logs`
                     WHERE `client_email` = ? AND `album_id` = ?
                       AND `downloaded_at` >= (NOW() - INTERVAL 15 MINUTE)
                       AND `download_type` NOT LIKE 'Single Photo%'
                     ORDER BY `id` DESC LIMIT 1"
                );
                $dupStmt->execute([$clientEmail, $albumId]);
                $existing = $dupStmt->fetch(PDO::FETCH_ASSOC);
                if ($existing && !empty($existing['id'])) {
                    $mergedSent = max((int) $existing['email_sent'], $emailSent);
                    $mergedType = (stripos($dlType, 'ZIP') !== false) ? $dlType : ($existing['download_type'] ?: $dlType);
                    $updStmt = $pdo->prepare(
                        "UPDATE `client_download_logs`
                         SET `downloaded_at` = CURRENT_TIMESTAMP,
                             `email_sent` = ?,
                             `download_type` = ?,
                             `client_name` = COALESCE(NULLIF(?, 'Authorized Client'), `client_name`),
                             `client_phone` = CASE WHEN ? != '' THEN ? ELSE `client_phone` END
                         WHERE `id` = ?"
                    );
                    $logged = $updStmt->execute([$mergedSent, $mergedType, $clientName, $clientPhone, $clientPhone, (int) $existing['id']]);
                    if ($logged) {
                        return true;
                    }
                }
            }

            $stmt = $pdo->prepare("INSERT INTO `client_download_logs`
                (`client_name`, `client_email`, `client_phone`, `access_tier`, `email_sent`, `album_id`, `album_title`, `download_type`, `ip_address`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $logged = $stmt->execute([
                $clientName,
                $clientEmail,
                $clientPhone,
                $accessTier,
                $emailSent,
                $albumId,
                $albumTitle,
                $dlType,
                substr((string) $ipAddr, 0, 45)
            ]);
        } catch (Exception $e) {
            error_log("Error logging client download: " . $e->getMessage());
        }
    }

    // Write to local disk fallback stream ONLY when MySQL persistence was unavailable
    if (!$logged) {
        $backupDir = __DIR__ . '/../config/backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }
        $streamFile = $backupDir . '/client_downloads_stream.jsonl';
        $entry = [
            'id'            => time(),
            'client_name'   => $clientName,
            'client_email'  => $clientEmail,
            'client_phone'  => $clientPhone,
            'access_tier'   => $accessTier,
            'email_sent'    => $emailSent,
            'album_id'      => $albumId,
            'album_title'   => $albumTitle,
            'download_type' => $dlType,
            'downloaded_at' => date('Y-m-d H:i:s')
        ];
        @file_put_contents($streamFile, json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }
    return true;
}

/**
 * Save an issued client download token persistently (MySQL + local cache fallback)
 */
function saveClientDownloadToken(string $token, array $data): bool {
    if (empty($token)) return false;

    $albumId    = (int)($data['album_id'] ?? 0);
    $email      = strtolower(trim((string)($data['email'] ?? '')));
    $name       = trim((string)($data['name'] ?? 'Client'));
    $phone      = trim((string)($data['phone'] ?? ''));
    $accessTier = trim((string)($data['access_tier'] ?? 'authorized_client'));
    $createdAt  = (int)($data['created_at'] ?? time());
    $expiresAt  = (int)($data['expires_at'] ?? (time() + 14 * 86400)); // 14 days valid

    // 1. Save to persistent MySQL table `client_download_tokens`
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                $stmt = $pdo->prepare("INSERT INTO `client_download_tokens` 
                    (`token`, `album_id`, `email`, `name`, `phone`, `access_tier`, `created_at`, `expires_at`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE `expires_at` = VALUES(`expires_at`)");
                $stmt->execute([$token, $albumId, $email, $name, $phone, $accessTier, $createdAt, $expiresAt]);
            } catch (Throwable $e) {
                error_log("Failed to save download token to MySQL: " . $e->getMessage());
            }
        }
    }

    // 2. Also save to atomic file storage fallback `config/download_tokens.json`
    $tokenFile = __DIR__ . '/../config/download_tokens.json';
    $tokens = file_exists($tokenFile) ? @json_decode(file_get_contents($tokenFile), true) : [];
    if (!is_array($tokens)) {
        $tokens = [];
    }

    $tokens[$token] = [
        'album_id'    => $albumId,
        'email'       => $email,
        'name'        => $name,
        'phone'       => $phone,
        'access_tier' => $accessTier,
        'created_at'  => $createdAt,
        'expires_at'  => $expiresAt
    ];

    // Prune expired tokens (> 30 days) to keep file compact
    $cutoff = time() - 30 * 86400;
    foreach ($tokens as $k => $v) {
        if (!empty($v['expires_at']) && $v['expires_at'] < $cutoff) {
            unset($tokens[$k]);
        }
    }

    @file_put_contents($tokenFile, json_encode($tokens, JSON_PRETTY_PRINT), LOCK_EX);
    return true;
}

/**
 * Verify a client download token (checks MySQL, local JSON cache, and audit stream)
 * @return array|null Token payload if valid, null if invalid/expired
 */
function verifyClientDownloadToken(string $token, int $albumId = 0): ?array {
    if (empty($token) || strlen($token) < 16) {
        return null;
    }

    $now = time();

    // 1. Check MySQL client_download_tokens
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                if ($albumId > 0) {
                    $stmt = $pdo->prepare("SELECT * FROM `client_download_tokens` WHERE `token` = ? AND (`album_id` = ? OR `album_id` = 0) LIMIT 1");
                    $stmt->execute([$token, $albumId]);
                } else {
                    $stmt = $pdo->prepare("SELECT * FROM `client_download_tokens` WHERE `token` = ? LIMIT 1");
                    $stmt->execute([$token]);
                }
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && (!isset($row['expires_at']) || (int)$row['expires_at'] === 0 || (int)$row['expires_at'] >= $now)) {
                    return $row;
                }
            } catch (Throwable $e) {}
        }
    }

    // 2. Check local JSON fallback config/download_tokens.json
    $tokenFile = __DIR__ . '/../config/download_tokens.json';
    if (file_exists($tokenFile)) {
        $tokens = @json_decode(file_get_contents($tokenFile), true);
        if (is_array($tokens) && isset($tokens[$token])) {
            $entry = $tokens[$token];
            $tAlbumId = (int)($entry['album_id'] ?? 0);
            $expiresAt = (int)($entry['expires_at'] ?? 0);
            if (($albumId === 0 || $tAlbumId === $albumId || $tAlbumId === 0) && ($expiresAt === 0 || $expiresAt >= $now)) {
                return $entry;
            }
        }
    }

    // 3. Fallback: Check if the token was logged in downloads_log.json within last 14 days
    $logFile = __DIR__ . '/../config/downloads_log.json';
    if (file_exists($logFile)) {
        $logs = @json_decode(file_get_contents($logFile), true);
        if (is_array($logs)) {
            foreach (array_reverse($logs) as $l) {
                if (!empty($l['token']) && hash_equals($l['token'], $token)) {
                    $lAlbId = (int)($l['album_id'] ?? 0);
                    if ($albumId === 0 || $lAlbId === $albumId || $lAlbId === 0) {
                        return [
                            'album_id'    => $lAlbId ?: $albumId,
                            'email'       => $l['email'] ?? '',
                            'name'        => $l['name'] ?? 'Authorized Client',
                            'phone'       => $l['phone'] ?? '',
                            'access_tier' => $l['access_tier'] ?? 'authorized_client'
                        ];
                    }
                }
            }
        }
    }

    return null;
}

/**
 * Retrieve client download logs with narrow column projection (skipping heavy TEXT user_agent / unused legacy columns)
 */
function getClientDownloadLogs($limit = 100, $albumId = null, $tier = null, $search = null)
{
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
    $dbLogs = [];
    $mysqlQueriedOk = false;
    if ($pdo) {
        try {
            $sql = "SELECT `id`, `client_name`, `client_email`, `client_phone`, `access_tier`, `email_sent`, `album_id`, `album_title`, `download_type`, `downloaded_at`, UNIX_TIMESTAMP(`downloaded_at`) AS `downloaded_ts` FROM `client_download_logs` WHERE 1=1";
            $params = [];
            if ($albumId !== null && (int) $albumId > 0) {
                $sql .= " AND `album_id` = ?";
                $params[] = (int) $albumId;
            }
            if ($tier !== null && $tier !== '' && $tier !== 'all') {
                $sql .= " AND `access_tier` = ?";
                $params[] = (string) $tier;
            }
            if ($search !== null && trim($search) !== '') {
                $sql .= " AND (`client_name` LIKE ? OR `client_email` LIKE ? OR `client_phone` LIKE ? OR `album_title` LIKE ?)";
                $q = '%' . trim($search) . '%';
                $params[] = $q;
                $params[] = $q;
                $params[] = $q;
                $params[] = $q;
            }
            $sql .= " ORDER BY `id` DESC LIMIT " . max(1, (int) $limit);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $dbLogs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $mysqlQueriedOk = true;
        } catch (Exception $e) {
            $dbLogs = [];
            $mysqlQueriedOk = false;
        }
    }

    if (!$mysqlQueriedOk && empty($dbLogs)) {
        $streamFile = __DIR__ . '/../config/backups/client_downloads_stream.jsonl';
        if (file_exists($streamFile)) {
            $lines = file($streamFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $diskLogs = [];
            foreach (array_reverse($lines) as $l) {
                $j = json_decode($l, true);
                if ($j && is_array($j)) {
                    if ($albumId !== null && (int) $albumId > 0 && (int) ($j['album_id'] ?? 0) !== (int) $albumId)
                        continue;
                    if ($tier !== null && $tier !== '' && $tier !== 'all' && ($j['access_tier'] ?? 'authorized_client') !== $tier)
                        continue;
                    $j['downloaded_ts'] = !empty($j['downloaded_at']) ? (int) strtotime($j['downloaded_at']) : 0;
                    $diskLogs[] = $j;
                }
                if (count($diskLogs) >= $limit)
                    break;
            }
            return $diskLogs;
        }
    }

    return $dbLogs;
}

/**
 * Prune superseded or stale cached gallery ZIP archives in storage/archives/ to reclaim disk space.
 */
function pruneStaleGalleryZipArchives($maxAgeDays = 14, $forAlbumId = 0, $keepExactPath = '')
{
    $deleted = 0;
    $freed = 0;

    // Also clear cached R2 .ZIP archives when explicitly requested (maxAgeDays === 0 or targeted album flush)
    if (function_exists('isR2Configured') && isR2Configured() && function_exists('r2PrunePrefixExcept')) {
        if ($forAlbumId > 0 && $keepExactPath === '') {
            $deleted += r2PrunePrefixExcept('falhen/client-archives/album-' . (int) $forAlbumId . '/', '');
        } elseif ((int) $maxAgeDays === 0 && $forAlbumId === 0 && $keepExactPath === '') {
            $deleted += r2PrunePrefixExcept('falhen/client-archives/', '');
        }
    }

    $archiveDir = __DIR__ . '/../storage/archives';
    if (!is_dir($archiveDir)) {
        return ['deleted_files' => $deleted, 'freed_bytes' => $freed];
    }
    $files = @glob($archiveDir . '/falhen_gallery_album_*.zip') ?: [];
    $cutoff = $maxAgeDays > 0 ? (time() - ((int) $maxAgeDays * 86400)) : 0;
    $keepReal = $keepExactPath !== '' ? (@realpath($keepExactPath) ?: $keepExactPath) : '';

    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $real = @realpath($file) ?: $file;
        if ($keepReal !== '' && $real === $keepReal) {
            continue;
        }
        $base = basename($file);
        $shouldDelete = false;
        if ($forAlbumId > 0 && strpos($base, 'falhen_gallery_album_' . (int) $forAlbumId . '_') === 0) {
            $shouldDelete = true;
        } elseif ($cutoff === 0) {
            $shouldDelete = true;
        } elseif (@filemtime($file) > 0 && @filemtime($file) < $cutoff) {
            $shouldDelete = true;
        }
        if ($shouldDelete) {
            $sz = (int) @filesize($file);
            if (@unlink($file)) {
                $deleted++;
                $freed += $sz;
            }
        }
    }
    return ['deleted_files' => $deleted, 'freed_bytes' => $freed];
}

/**
 * Strictly restrict Client Download History PII access to Super Admin and IT roles.
 */
function canAccessDownloadHistoryPii($role = null, $email = null, $username = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? 'Staff';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }
    return isSuperAdminUser($role, $email, $username) || isITUser($role, $email, $username);
}

/**
 * Verify that the signed-in Super Admin or IT user has unlocked the 6-digit OTP PII Vault in this session.
 */
function isDownloadHistoryPiiUnlocked($role = null, $email = null, $username = null)
{
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }
    if (!canAccessDownloadHistoryPii($role, $email, $username)) {
        return false;
    }
    $until = (int) ($_SESSION['dl_pii_otp_verified_until'] ?? 0);
    $verifiedUser = strtolower(trim((string) ($_SESSION['dl_pii_otp_verified_user'] ?? '')));
    return ($until > time() && $verifiedUser !== '' && $verifiedUser === strtolower(trim((string) $username)));
}

/**
 * Resolve verified destination email for the signed-in Super Admin or IT user requesting OTP unlock.
 */
function resolveDownloadHistoryOtpEmail($username = null, $sessionEmail = null)
{
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }
    if ($sessionEmail === null) {
        $sessionEmail = $_SESSION['admin_email'] ?? '';
    }
    $uname = strtolower(trim((string) $username));
    $candidate = strtolower(trim((string) $sessionEmail));
    if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
        return $candidate;
    }
    if ($uname !== '' && function_exists('getStaffAccountByUsername')) {
        $staff = getStaffAccountByUsername($uname);
        $staffEmail = strtolower(trim((string) ($staff['email'] ?? '')));
        if ($staffEmail !== '' && filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
            return $staffEmail;
        }
    }
    if ($uname !== '' && function_exists('getDBConnection')) {
        try {
            $pdo = getDBConnection();
            if ($pdo) {
                $stmt = $pdo->prepare("SELECT `email` FROM `admin_users` WHERE LOWER(`username`) = ? LIMIT 1");
                $stmt->execute([$uname]);
                $dbEmail = strtolower(trim((string) ($stmt->fetchColumn() ?: '')));
                if ($dbEmail !== '' && filter_var($dbEmail, FILTER_VALIDATE_EMAIL)) {
                    return $dbEmail;
                }
            }
        } catch (Throwable $e) {
            // Fall through
        }
    }
    if (function_exists('getAdminUserProfile')) {
        $prof = getAdminUserProfile();
        $profEmail = strtolower(trim((string) ($prof['email'] ?? '')));
        if ($profEmail !== '' && filter_var($profEmail, FILTER_VALIDATE_EMAIL)) {
            return $profEmail;
        }
    }
    return '';
}

/**
 * Mask an email address for UI display (e.g. he***@falhen.com).
 */
function maskEmailAddress($email)
{
    $email = trim((string) $email);
    if ($email === '' || strpos($email, '@') === false) {
        return 'your account email';
    }
    list($local, $domain) = explode('@', $email, 2);
    $len = strlen($local);
    if ($len <= 2) {
        $maskedLocal = substr($local, 0, 1) . '***';
    } else {
        $maskedLocal = substr($local, 0, 2) . '***' . substr($local, -1);
    }
    return $maskedLocal . '@' . $domain;
}

/**
 * Log system backup snapshot to MySQL and local disk ledger
 */
function logSystemBackup($filename, $backupType = 'manual_snapshot', $itemsCount = 0, $notes = '')
{
    $baseFilename = basename($filename);
    $filePath = __DIR__ . '/../config/backups/' . $baseFilename;
    $size = file_exists($filePath) ? filesize($filePath) : 0;
    $author = $_SESSION['admin_username'] ?? ($_SESSION['staff_username'] ?? 'System/IT');
    $createdAt = date('Y-m-d H:i:s');

    // 1. Always record in local disk ledger (config/backups/backups_ledger.json)
    $backupDir = __DIR__ . '/../config/backups';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    $ledgerPath = $backupDir . '/backups_ledger.json';
    $ledger = file_exists($ledgerPath) ? json_decode(@file_get_contents($ledgerPath), true) : [];
    if (!is_array($ledger))
        $ledger = [];

    $record = [
        'id' => count($ledger) + 1,
        'backup_type' => $backupType,
        'filename' => $baseFilename,
        'file_size' => $size,
        'items_count' => (int) $itemsCount,
        'notes' => $notes,
        'created_by' => $author,
        'created_at' => $createdAt
    ];
    $ledger[] = $record;
    @file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

    // 2. Record to MySQL if connected
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("INSERT INTO `system_backups` 
                (`backup_type`, `filename`, `file_size`, `items_count`, `notes`, `created_by`, `created_at`)
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            return $stmt->execute([
                $backupType,
                $baseFilename,
                $size,
                $itemsCount,
                $notes,
                $author,
                $createdAt
            ]);
        } catch (Exception $e) {
            return true;
        }
    }
    return true;
}

/**
 * Create a full codebase ZIP archive
 */
function createCodebaseZipArchive($zipFilename)
{
    if (!class_exists('ZipArchive')) {
        return ['success' => false, 'error' => 'ZipArchive extension not enabled in PHP'];
    }
    $backupDir = __DIR__ . '/../config/backups';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    $zipPath = $backupDir . '/' . basename($zipFilename);
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['success' => false, 'error' => 'Could not create ZIP archive at ' . $zipPath];
    }

    $projectRoot = realpath(dirname(__DIR__));
    $skipDirs = [
        '.git',
        'node_modules',
        'config/backups',
        'backups',
        '.taste-skill',
        '.env',
        'config/db_credentials.json',
        'config/smtp.php'
    ];
    $skipExts = ['zip', 'tar', 'gz', 'mp4', 'mov'];

    $filesCount = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($projectRoot, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $filePath = $item->getRealPath();
        $relative = substr($filePath, strlen($projectRoot) + 1);
        $relativeNormalized = str_replace('\\', '/', $relative);
        $baseName = basename($relativeNormalized);

        if ($baseName === '.env' || str_starts_with($baseName, '.env.')) {
            continue;
        }

        $skip = false;
        foreach ($skipDirs as $sd) {
            if ($relativeNormalized === $sd || str_starts_with($relativeNormalized, $sd . '/')) {
                $skip = true;
                break;
            }
        }
        if ($skip)
            continue;

        if ($item->isDir()) {
            $zip->addEmptyDir($relativeNormalized);
        } elseif ($item->isFile()) {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            if (in_array($ext, $skipExts, true))
                continue;
            if ($item->getSize() > 20 * 1024 * 1024)
                continue; // skip files > 20MB

            $zip->addFile($filePath, $relativeNormalized);
            $filesCount++;
        }
    }

    $zip->close();
    $fsize = file_exists($zipPath) ? filesize($zipPath) : 0;
    return [
        'success' => true,
        'filename' => basename($zipFilename),
        'path' => $zipPath,
        'file_size' => $fsize,
        'files_count' => $filesCount
    ];
}

/**
 * Dump MySQL database schema and data to SQL file
 * Falls back to authoritative disk schema reconstruction if MySQL is offline
 */
function createDatabaseSqlDump($sqlFilename)
{
    $backupDir = __DIR__ . '/../config/backups';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    $sqlPath = $backupDir . '/' . basename($sqlFilename);
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;

    $out = "-- ==========================================================\n";
    $out .= "-- Falhen Productions Database & Pipeline SQL Dump\n";
    $out .= "-- Timestamp: " . date('Y-m-d H:i:s') . "\n";
    $out .= "-- Host: " . (defined('DB_HOST') ? DB_HOST : 'localhost') . "\n";
    $out .= "-- Database: " . (defined('DB_NAME') ? DB_NAME : 'falhen_db') . "\n";
    $out .= "-- ==========================================================\n\n";
    $out .= "SET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n";

    $tablesCount = 0;
    if ($pdo) {
        try {
            $tablesStmt = $pdo->query("SHOW TABLES");
            $tables = $tablesStmt ? $tablesStmt->fetchAll(PDO::FETCH_COLUMN) : [];
            foreach ($tables as $tbl) {
                $tablesCount++;
                $out .= "\n-- Table structure for: `{$tbl}`\n";
                $out .= "DROP TABLE IF EXISTS `{$tbl}`;\n";
                $createStmt = $pdo->query("SHOW CREATE TABLE `{$tbl}`");
                $createRow = $createStmt ? $createStmt->fetch(PDO::FETCH_ASSOC) : null;
                if ($createRow && isset($createRow['Create Table'])) {
                    $out .= $createRow['Create Table'] . ";\n\n";
                }

                $rowsStmt = $pdo->query("SELECT * FROM `{$tbl}`");
                if ($rowsStmt) {
                    $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);
                    if (!empty($rows)) {
                        $out .= "-- Dumping data for: `{$tbl}` (" . count($rows) . " rows)\n";
                        foreach ($rows as $r) {
                            $cols = array_map(function ($c) {
                                return "`{$c}`"; }, array_keys($r));
                            $vals = array_map(function ($v) use ($pdo) {
                                if ($v === null)
                                    return 'NULL';
                                return $pdo->quote($v);
                            }, array_values($r));
                            $out .= "INSERT INTO `{$tbl}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
                        }
                        $out .= "\n";
                    }
                }
            }
        } catch (Exception $e) {
            $out .= "\n-- Warning during live dump: " . $e->getMessage() . "\n";
        }
    }

    if ($tablesCount === 0) {
        $sqlEscape = function ($val) {
            if ($val === null) {
                return 'NULL';
            }
            return "'" . str_replace(
                ["\\", "'", "\r", "\n", "\0"],
                ["\\\\", "''", "\\r", "\\n", "\\0"],
                (string) $val
            ) . "'";
        };

        $settings = function_exists('getSiteSettings') ? getSiteSettings() : [];

        $out .= "-- AUTHORITATIVE RECONSTRUCTION SCRIPT (Generated from Active Disk State)\n";
        $out .= "CREATE TABLE IF NOT EXISTS `admin_users` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL UNIQUE,
            `email` VARCHAR(150) NOT NULL UNIQUE,
            `alt_email` VARCHAR(150) DEFAULT NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `full_name` VARCHAR(150) NOT NULL DEFAULT 'Staff Member',
            `role` VARCHAR(50) DEFAULT 'Staff',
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
            INDEX `idx_admin_users_username_status` (`username`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n\n";

        $staffListForSql = function_exists('getStaffAccountsRepo') ? array_values(getStaffAccountsRepo()) : ($settings['staff_accounts'] ?? []);
        if (!empty($staffListForSql) && is_array($staffListForSql)) {
            $out .= "-- Dumping reconstructed staff accounts into `admin_users`\n";
            foreach ($staffListForSql as $stRow) {
                $stUser = trim((string) ($stRow['username'] ?? ''));
                $stEmail = strtolower(trim((string) ($stRow['email'] ?? '')));
                if ($stUser === '' || $stEmail === '') {
                    continue;
                }
                $stAlt = !empty($stRow['alt_email']) ? trim((string) $stRow['alt_email']) : null;
                $stHash = !empty($stRow['password_hash']) ? (string) $stRow['password_hash'] : password_hash('Password123#', PASSWORD_DEFAULT);
                $stName = trim((string) ($stRow['full_name'] ?? $stUser));
                $stRole = trim((string) ($stRow['role'] ?? 'Staff'));
                $stIsOwner = (!empty($stRow['is_owner']) || isOwnerUser($stEmail, $stUser)) ? 1 : 0;
                $stStatus = in_array($stRow['status'] ?? 'active', ['active', 'pending_activation', 'suspended'], true) ? $stRow['status'] : 'active';

                $out .= "INSERT INTO `admin_users` (`username`, `email`, `alt_email`, `password_hash`, `full_name`, `role`, `is_owner`, `status`) VALUES ("
                    . $sqlEscape($stUser) . ", "
                    . $sqlEscape($stEmail) . ", "
                    . $sqlEscape($stAlt) . ", "
                    . $sqlEscape($stHash) . ", "
                    . $sqlEscape($stName) . ", "
                    . $sqlEscape($stRole) . ", "
                    . (int) $stIsOwner . ", "
                    . $sqlEscape($stStatus)
                    . ") ON DUPLICATE KEY UPDATE `email` = VALUES(`email`), `alt_email` = VALUES(`alt_email`), `full_name` = VALUES(`full_name`), `role` = VALUES(`role`), `is_owner` = VALUES(`is_owner`), `status` = VALUES(`status`);\n";
            }
            $out .= "\n";
        }

        $out .= "CREATE TABLE IF NOT EXISTS `site_settings` (
            `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
            `setting_value` LONGTEXT NOT NULL,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_site_settings_key` (`setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n\n";

        if (is_array($settings)) {
            foreach ($settings as $k => $v) {
                $valStr = is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_SLASHES);
                if ($valStr === false) {
                    continue;
                }
                $out .= "INSERT INTO `site_settings` (`setting_key`, `setting_value`) VALUES ("
                    . $sqlEscape((string) $k) . ", "
                    . $sqlEscape($valStr)
                    . ") ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);\n";
            }
            $out .= "\n";
        }

        $out .= "CREATE TABLE IF NOT EXISTS `client_download_logs` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `client_name` VARCHAR(150) NOT NULL DEFAULT 'Guest',
            `client_email` VARCHAR(150) NOT NULL,
            `client_phone` VARCHAR(50) DEFAULT NULL,
            `album_id` VARCHAR(100) NOT NULL,
            `album_title` VARCHAR(255) NOT NULL,
            `download_type` VARCHAR(50) NOT NULL DEFAULT 'single_photo',
            `ip_address` VARCHAR(45) DEFAULT NULL,
            `user_agent` TEXT DEFAULT NULL,
            `downloaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_dl_email` (`client_email`),
            INDEX `idx_dl_album` (`album_id`),
            INDEX `idx_dl_date` (`downloaded_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n\n";

        $out .= "CREATE TABLE IF NOT EXISTS `system_backups` (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n\n";

        $tablesCount = 4;
    }

    $out .= "SET FOREIGN_KEY_CHECKS=1;\n";
    @file_put_contents($sqlPath, $out, LOCK_EX);
    $fsize = file_exists($sqlPath) ? filesize($sqlPath) : 0;

    return [
        'success' => true,
        'filename' => basename($sqlFilename),
        'path' => $sqlPath,
        'file_size' => $fsize,
        'tables_count' => $tablesCount
    ];
}

/**
 * Prune old backups, retaining the latest N archives
 */
function pruneOldBackups($retentionLimit = 30)
{
    $backupDir = __DIR__ . '/../config/backups';
    if (!is_dir($backupDir))
        return;
    $files = scandir($backupDir);
    $archives = [];
    foreach ($files as $f) {
        if ($f === '.' || $f === '..' || $f === 'backups_ledger.json' || $f === 'settings_latest_live.json' || $f === '.htaccess')
            continue;
        if (preg_match('/\.(zip|sql|json|csv)$/i', $f)) {
            $archives[] = [
                'path' => $backupDir . '/' . $f,
                'time' => filemtime($backupDir . '/' . $f)
            ];
        }
    }
    usort($archives, function ($a, $b) {
        return $b['time'] - $a['time'];
    });
    if (count($archives) > $retentionLimit) {
        $toDelete = array_slice($archives, $retentionLimit);
        foreach ($toDelete as $item) {
            @unlink($item['path']);
        }
    }

    // Prune expired DB tokens (>30d), stale audit logs (>180d), and stale cached ZIP archives (>7d)
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
    if ($pdo) {
        try {
            $pdo->exec("DELETE FROM `client_download_tokens` WHERE `expires_at` > 0 AND `expires_at` < UNIX_TIMESTAMP() - 2592000 LIMIT 5000");
            $pdo->exec("DELETE FROM `audit_logs` WHERE `created_at` < NOW() - INTERVAL 180 DAY LIMIT 5000");
        } catch (Exception $e) {}
    }
    $archiveDir = __DIR__ . '/../storage/archives';
    if (is_dir($archiveDir)) {
        $cutoff = time() - (7 * 86400);
        foreach (glob($archiveDir . '/*.zip') ?: [] as $zipFile) {
            if (is_file($zipFile) && @filemtime($zipFile) < $cutoff) {
                @unlink($zipFile);
            }
        }
    }
}

/**
 * Comprehensive Full Website, Codebase and Pipeline Backup Routine
 */
function createFullSystemBackup($backupType = 'FULL_SYSTEM_SNAPSHOT', $notes = '')
{
    $backupDir = __DIR__ . '/../config/backups';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    $ts = date('Ymd_His');
    $author = $_SESSION['admin_username'] ?? ($_SESSION['staff_username'] ?? 'System/IT');
    if (empty($notes)) {
        $notes = 'Full system snapshot: Codebase ZIP + MySQL SQL Dump + Pipeline Manifest';
    }

    // 1. Codebase ZIP snapshot
    $codebaseFile = 'codebase_snapshot_' . $ts . '.zip';
    $codebaseRes = createCodebaseZipArchive($codebaseFile);

    // 2. Database SQL dump
    $sqlFile = 'database_dump_' . $ts . '.sql';
    $sqlRes = createDatabaseSqlDump($sqlFile);

    // 3. Settings & Pipeline Manifest JSON (with SHA-256 Integrity Verification)
    $settings = function_exists('getSiteSettings') ? getSiteSettings() : [];
    $codebasePath = $codebaseRes['path'] ?? ($backupDir . '/' . $codebaseFile);
    $sqlPath = $sqlRes['path'] ?? ($backupDir . '/' . $sqlFile);
    $codebaseSize = (file_exists($codebasePath) ? (int) filesize($codebasePath) : 0);
    $databaseSize = (file_exists($sqlPath) ? (int) filesize($sqlPath) : 0);
    $codebaseSha256 = ($codebaseSize > 0) ? hash_file('sha256', $codebasePath) : null;
    $databaseSha256 = ($databaseSize > 0) ? hash_file('sha256', $sqlPath) : null;
    $codebaseVerified = !empty($codebaseRes['success']) && $codebaseSize > 0 && !empty($codebaseSha256);
    $databaseVerified = !empty($sqlRes['success']) && $databaseSize > 0 && !empty($databaseSha256);
    $integrityVerified = ($databaseVerified && (!class_exists('ZipArchive') || $codebaseVerified));
    $staffCount = count($settings['staff_accounts'] ?? []);

    $manifestFile = 'pipeline_manifest_' . $ts . '.json';
    $manifestPath = $backupDir . '/' . $manifestFile;
    $manifestData = [
        'timestamp' => date('Y-m-d H:i:s'),
        'backup_type' => $backupType,
        'codebase_archive' => $codebaseFile,
        'codebase_size' => $codebaseSize,
        'codebase_sha256' => $codebaseSha256,
        'database_dump' => $sqlFile,
        'database_size' => $databaseSize,
        'database_sha256' => $databaseSha256,
        'integrity_verified' => $integrityVerified,
        'staff_count' => $staffCount,
        'portfolio_count' => count($settings['portfolio_items'] ?? []),
        'bts_count' => count($settings['bts_items'] ?? []),
        'brands_count' => count($settings['brand_logos_items'] ?? []),
        'clients_count' => count($settings['registered_clients'] ?? []),
        'author' => $author,
        'php_version' => PHP_VERSION,
        'settings' => $settings
    ];
    @file_put_contents($manifestPath, json_encode($manifestData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

    // 4. Downloader Telemetry CSV
    $dlFile = 'client_downloads_' . $ts . '.csv';
    $dlPath = $backupDir . '/' . $dlFile;
    $dlHandle = @fopen($dlPath, 'w');
    if ($dlHandle) {
        fputcsv($dlHandle, ['Log ID', 'Client Name', 'Client Email', 'Client Phone', 'Album ID', 'Album Title', 'Download Type', 'IP Address', 'Downloaded At']);
        $logs = function_exists('getClientDownloadLogs') ? getClientDownloadLogs(2000) : [];
        foreach ($logs as $row) {
            fputcsv($dlHandle, [
                $row['id'] ?? '',
                $row['client_name'] ?? '',
                $row['client_email'] ?? '',
                $row['client_phone'] ?? '',
                $row['album_id'] ?? '',
                $row['album_title'] ?? '',
                $row['download_type'] ?? '',
                $row['ip_address'] ?? '',
                $row['downloaded_at'] ?? ''
            ]);
        }
        fclose($dlHandle);
    }

    // 5. System Backups CSV
    $bkFile = 'system_backups_' . $ts . '.csv';
    $bkPath = $backupDir . '/' . $bkFile;
    $bkHandle = @fopen($bkPath, 'w');
    if ($bkHandle) {
        fputcsv($bkHandle, ['Backup ID', 'Backup Type', 'Filename', 'File Size (Bytes)', 'Items Count', 'Notes', 'Created By', 'Created At']);
        $backups = function_exists('getSystemBackups') ? getSystemBackups(500) : [];
        foreach ($backups as $row) {
            fputcsv($bkHandle, [
                $row['id'] ?? '',
                $row['backup_type'] ?? '',
                $row['filename'] ?? '',
                $row['file_size'] ?? '',
                $row['items_count'] ?? '',
                $row['notes'] ?? '',
                $row['created_by'] ?? '',
                $row['created_at'] ?? ''
            ]);
        }
        fclose($bkHandle);
    }

    // 6. Log snapshot to MySQL and local ledger
    $itemsCount = count($settings['portfolio_items'] ?? []);
    logSystemBackup($manifestFile, $backupType, $itemsCount, $notes);
    if (!empty($codebaseRes['success'])) {
        logSystemBackup($codebaseFile, 'CODEBASE_ZIP', $codebaseRes['files_count'] ?? 0, 'Complete codebase ZIP snapshot');
    }
    if (!empty($sqlRes['success'])) {
        logSystemBackup($sqlFile, 'DATABASE_SQL', $sqlRes['tables_count'] ?? 0, 'Full MySQL schema & pipeline data dump');
    }

    // 7. Auto prune older backups (rolling 30 snapshots)
    pruneOldBackups(30);

    return [
        'success' => $integrityVerified,
        'timestamp' => date('Y-m-d H:i:s'),
        'codebase_zip' => $codebaseFile,
        'codebase_size' => $codebaseSize,
        'codebase_sha256' => $codebaseSha256,
        'database_sql' => $sqlFile,
        'database_size' => $databaseSize,
        'database_sha256' => $databaseSha256,
        'manifest_json' => $manifestFile,
        'dl_csv' => $dlFile,
        'bk_csv' => $bkFile,
        'staff_count' => $staffCount,
        'items_count' => $itemsCount,
        'integrity_verified' => $integrityVerified,
        'notes' => $notes
    ];
}

/**
 * Retrieve system backup logs with disk scan fallback
 * Merges MySQL records, ledger entries, and physical disk archives so history is NEVER empty
 */
function getSystemBackups($limit = 100)
{
    $pdo = function_exists('getDBConnection') ? getDBConnection() : null;
    $dbBackups = [];
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM `system_backups` ORDER BY `id` DESC LIMIT ?");
            $stmt->bindValue(1, (int) $limit, PDO::PARAM_INT);
            $stmt->execute();
            $dbBackups = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            $dbBackups = [];
        }
    }

    // Disk ledger and physical scan fallback
    $backupDir = __DIR__ . '/../config/backups';
    $ledgerPath = $backupDir . '/backups_ledger.json';
    $ledger = file_exists($ledgerPath) ? json_decode(@file_get_contents($ledgerPath), true) : [];
    if (is_array($ledger)) {
        $existingFilenames = array_map('strtolower', array_column($dbBackups, 'filename'));
        foreach ($ledger as $item) {
            if (!in_array(strtolower($item['filename'] ?? ''), $existingFilenames, true)) {
                $dbBackups[] = $item;
                $existingFilenames[] = strtolower($item['filename']);
            }
        }
    }

    if (is_dir($backupDir)) {
        $files = scandir($backupDir);
        $existingFilenames = array_map('strtolower', array_column($dbBackups, 'filename'));
        $idCounter = count($dbBackups) + 1;

        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || $file === 'backups_ledger.json' || !preg_match('/\.(json|csv|zip|sql)$/i', $file)) {
                continue;
            }
            if (in_array(strtolower($file), $existingFilenames, true)) {
                continue;
            }

            $filePath = $backupDir . '/' . $file;
            $fsize = file_exists($filePath) ? filesize($filePath) : 0;
            $mtime = file_exists($filePath) ? filemtime($filePath) : time();
            $bType = str_starts_with($file, 'codebase_snapshot') ? 'CODEBASE_ZIP' :
                (str_starts_with($file, 'database_dump') ? 'DATABASE_SQL' :
                    (str_starts_with($file, 'pipeline_manifest') ? 'FULL_SYSTEM' :
                        (str_starts_with($file, 'full_backup') ? 'FULL_BUNDLE' :
                            (str_starts_with($file, 'settings_pre_deploy') ? 'DEPLOY_SNAPSHOT' : 'SNAPSHOT'))));

            $dbBackups[] = [
                'id' => $idCounter++,
                'backup_type' => $bType,
                'filename' => $file,
                'file_size' => $fsize,
                'items_count' => 0,
                'notes' => 'Physical Disk Restore Point',
                'created_by' => 'System/Disk',
                'created_at' => date('Y-m-d H:i:s', $mtime)
            ];
            $existingFilenames[] = strtolower($file);
        }
    }

    usort($dbBackups, function ($a, $b) {
        return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
    });

    return array_slice($dbBackups, 0, $limit);
}

/**
 * Get Global Payment Gateways & Remittance Settings
 * (Raenest, LemFi, Taptap Send, Paystack, Direct Bank/Dom)
 */
function getPaymentGatewaysSettings()
{
    $settings = getSiteSettings();
    $gateways = $settings['payment_gateways'] ?? [];

    $defaults = [
        'raenest' => [
            'enabled' => true,
            'mode' => 'sandbox', // sandbox or live
            'public_key' => 'rae_pub_test_8921fa76b10',
            'secret_key' => 'rae_sec_test_9921abcf783',
            'webhook_secret' => 'rae_whsec_f89312b918',
            'account_name' => 'Falhen Productions Ltd',
            'usd_bank_name' => 'JPMorgan Chase / Lead Bank',
            'usd_account_number' => '1029384756',
            'usd_routing_number' => '021000021',
            'gbp_bank_name' => 'Barclays Bank UK',
            'gbp_sort_code' => '20-00-00',
            'gbp_account_number' => '83920194',
            'eur_bank_name' => 'Banking Circle',
            'eur_iban' => 'LU9200091823901923',
            'eur_bic' => 'BCIRLULL',
            'ngn_bank_name' => 'Wema Bank / VFD Microfinance Bank',
            'ngn_account_number' => '0129384756',
            'supported_currencies' => ['USD', 'GBP', 'EUR', 'NGN', 'CAD', 'USDC', 'USDT']
        ],
        'lemfi' => [
            'enabled' => true,
            'tag' => '@falhen',
            'account_name' => 'Falhen Productions Global',
            'receiving_bank' => 'LemFi Virtual Account (Providus Bank / Wema)',
            'account_number' => '9920192834',
            'country' => 'Nigeria / Global Diaspora (UK, US, Canada, EU)',
            'instructions' => 'Send zero-fee instant payments via the LemFi App directly to handle @falhen or transfer to our LemFi receiving account.'
        ],
        'taptap' => [
            'enabled' => true,
            'recipient_name' => 'Falhen Productions Limited',
            'receiving_bank' => 'Zenith Bank PLC / Access Bank',
            'account_number' => '1019283746',
            'domiciliary_usd' => '5071928340',
            'country' => 'Nigeria (Global Send: US, UK, EU, CA, UAE)',
            'reference_prefix' => 'FAL-',
            'instructions' => 'Send via the Taptap Send mobile app. Select Nigeria (Bank Transfer), enter our account details, and input your invoice reference code.'
        ],
        'paystack' => [
            'enabled' => true,
            'mode' => 'test',
            'public_key' => 'pk_test_falhen892173819',
            'secret_key' => 'sk_test_falhen892173819'
        ],
        'bank_transfer' => [
            'enabled' => true,
            'bank_name' => 'Zenith Bank PLC',
            'account_name' => 'Falhen Productions Limited',
            'account_number' => '1019283746',
            'dom_usd_bank' => 'Zenith Bank PLC (USD Domiciliary)',
            'dom_usd_acc' => '5071928340',
            'dom_gbp_acc' => '5071928357',
            'dom_eur_acc' => '5071928364',
            'swift_code' => 'ZEIBNGLA'
        ]
    ];

    if (empty($gateways) || !is_array($gateways)) {
        return $defaults;
    }

    foreach ($defaults as $gwKey => $gwDef) {
        if (!isset($gateways[$gwKey]) || !is_array($gateways[$gwKey])) {
            $gateways[$gwKey] = $gwDef;
        } else {
            $gateways[$gwKey] = array_merge($gwDef, $gateways[$gwKey]);
        }
    }

    return $gateways;
}

/**
 * Save Global Payment Gateways & Remittance Settings
 */
function savePaymentGatewaysSettings($gatewayData)
{
    $current = getPaymentGatewaysSettings();
    $updated = array_merge($current, $gatewayData);
    saveSiteSettings(['payment_gateways' => $updated]);
    return $updated;
}

/**
 * Get Dynamic Master Services Repository
 */
function getServicesRepo($includeHidden = false)
{
    $settings = getSiteSettings();
    $items = $settings['services_items'] ?? [];

    if (empty($items)) {
        $items = [
            [
                'id' => 1,
                'slug' => 'video-production',
                'title' => 'Video Production',
                'icon' => 'fa-solid fa-film',
                'short_description' => 'Professional video production services from concept to completion, including scripting, filming, and editing with state-of-the-art equipment.',
                'detail_description' => 'Our full-service video production team handles every stage of the process — from initial creative briefs and scriptwriting through on-set filming with cinema-grade cameras to the final polished edit.',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg',
                'card_features' => ['Corporate videos & commercials', '4K & 8K video capture', 'Drone cinematography', 'Multi-camera productions'],
                'detail_features' => ['4K & 8K Cinema Capture', 'Drone Aerial Cinematography', 'Multi-Camera Rigs', 'Scriptwriting & Storyboarding']
            ]
        ];
    }

    $repo = [];
    foreach ($items as $item) {
        if (!$includeHidden && !empty($item['hidden'])) {
            continue;
        }
        $title = $item['title'] ?? 'Service';
        $slug = !empty($item['slug']) ? $item['slug'] : strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title), '-'));
        $img = getCloudinaryUrl($item['image'] ?? '');

        $cardFeatures = $item['card_features'] ?? [];
        $detailFeatures = $item['detail_features'] ?? [];

        $included = [];
        foreach ($detailFeatures as $df) {
            $included[] = ['icon' => 'fa-solid fa-check', 'text' => $df];
        }

        $repo[$slug] = [
            'id' => $item['id'] ?? 1,
            'slug' => $slug,
            'title' => $title,
            'icon' => !empty($item['icon']) ? $item['icon'] : 'fa-solid fa-film',
            'subtitle' => $item['short_description'] ?? '',
            'short_description' => $item['short_description'] ?? '',
            'detail_description' => $item['detail_description'] ?? '',
            'hero_image' => $img,
            'image' => $img,
            'about' => !empty($item['detail_description']) ? $item['detail_description'] : ($item['short_description'] ?? ''),
            'included' => $included,
            'specialisations' => $cardFeatures,
            'card_features' => $cardFeatures,
            'detail_features' => $detailFeatures,
            'focal_point_desktop' => $item['focal_point_desktop'] ?? 'center center',
            'focal_point_mobile' => $item['focal_point_mobile'] ?? 'center center',
            'badge' => 'Cinema & TV',
            'desc' => $item['short_description'] ?? '',
            'tags' => $cardFeatures
        ];
    }
    return $repo;
}

/**
 * Get Dynamic Testimonials Repository
 */
function getTestimonialsRepo()
{
    $settings = getSiteSettings();
    $items = $settings['testimonials_items'] ?? [];

    if (empty($items)) {
        return [
            [
                'id' => 1,
                'name' => 'Marcus Webb',
                'role' => 'Head of Marketing',
                'company' => 'RedBull EMEA',
                'project' => 'Energy Unleashed Campaign',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786712075/falhen/team/ctxjp9mymgqdh2ecg2hu.jpg',
                'rating' => 5,
                'quote' => 'Falhen Productions delivered a campaign that exceeded every benchmark we set. The team understood our brand DNA from day one and translated it into visuals that literally stopped people mid-scroll. Our engagement numbers tripled.'
            ],
            [
                'id' => 2,
                'name' => 'Serena Okafor',
                'role' => 'Creative Director',
                'company' => 'Nike Africa',
                'project' => 'Sprint Series Brand Film',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714006/falhen/team/ini79za7jvbjokrf1dup.jpg',
                'rating' => 5,
                'quote' => "Working with Falhen was genuinely one of the best creative decisions we made this year. They don't just shoot video — they engineer emotion. The final film had our entire team in tears. In the best way."
            ],
            [
                'id' => 3,
                'name' => 'James Thornton',
                'role' => 'VP of Content',
                'company' => 'HBO Original',
                'project' => 'Dark Horizons Series Teaser',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713958/falhen/team/b9r0j3jqvqflp2x7f64w.jpg',
                'rating' => 5,
                'quote' => 'The teaser Falhen produced for Dark Horizons generated more pre-release buzz than anything we\'d done in five years. Cinematic, punchy, and perfectly on brief. They are our go-to production partner now.'
            ],
            [
                'id' => 4,
                'name' => 'Priya Nair',
                'role' => 'Brand Manager',
                'company' => 'Sony Music',
                'project' => 'Next Generation Product Launch',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714208/falhen/team/ri0fc0rdmjfvyzx1lihn.jpg',
                'rating' => 5,
                'quote' => 'From briefing to final delivery, the Falhen team was exceptional. They pushed back on ideas that weren\'t strong enough and brought solutions we hadn\'t imagined. The launch film is still being shared organically two months later.'
            ],
            [
                'id' => 5,
                'name' => 'Luca Ferrari',
                'role' => 'Event Director',
                'company' => 'Ferrari Private Events',
                'project' => 'Annual Gala Highlight Reel',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713917/falhen/team/z0hyfbfy0z2g5m6q2t6f.jpg',
                'rating' => 5,
                'quote' => 'The same-day highlight reel they produced for our annual gala was breathtaking. Guests were watching it at the closing dinner. I have never seen a production team move that fast without sacrificing a single frame of quality.'
            ],
            [
                'id' => 6,
                'name' => 'Aisha Diallo',
                'role' => 'Founder',
                'company' => 'Diallo Cosmetics',
                'project' => 'Brand Identity Video Series',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714147/falhen/team/xba4ep38ewfdq3chfx1h.jpg',
                'rating' => 5,
                'quote' => 'As a growing brand, we needed content that could compete with the big players. Falhen made us look like a global company on a startup budget. Our Instagram reels from that shoot still perform better than anything we\'ve posted since.'
            ]
        ];
    }

    return $items;
}

/**
 * Convert Google Drive share link to direct viewable image URL or format drive URL
 */
function convertGoogleDriveUrlToDirect($url)
{
    $url = trim((string) $url);
    if (empty($url))
        return '';
    if (preg_match('/(?:file\/d\/|id=)([a-zA-Z0-9_-]+)/i', $url, $matches)) {
        $fileId = $matches[1];
        return "https://lh3.googleusercontent.com/d/{$fileId}";
    }
    return $url;
}

/**
 * Clean URL slug generator per /seo-meta-optimizer guidelines (≤ 60 chars, lowercase, hyphenated)
 */
function generateSlug($text, $maxLength = 60)
{
    $text = trim((string) $text);
    if (empty($text))
        return 'gallery';

    // Convert to lowercase and transliterate special characters
    $text = strtolower($text);
    $text = preg_replace('/[^\p{L}\p{N}]+/u', '-', $text);
    $text = trim($text, '-');

    // Remove common stop words if slug is long
    if (strlen($text) > 40) {
        $stopWords = ['a', 'an', 'the', 'and', 'or', 'in', 'at', 'for', 'of', 'to', 'on', 'with', 'by'];
        $words = explode('-', $text);
        $filtered = array_filter($words, function ($w) use ($stopWords) {
            return !in_array($w, $stopWords, true);
        });
        if (!empty($filtered)) {
            $text = implode('-', $filtered);
        }
    }

    if (strlen($text) > $maxLength) {
        $text = substr($text, 0, $maxLength);
        $text = rtrim($text, '-');
    }

    return $text ?: 'gallery';
}

/**
 * Retrieve all gallery/event categories: curated base + custom saved categories + existing album categories
 * Filters out any explicitly deleted/hidden categories so clutter and duplicates stay gone.
 */
function getGalleryCategories(): array
{
    $defaults = [
        'Portrait',
        'Wedding',
        'Birthday',
        'Events',
        'Corporate',
        'Commercials',
        'Graduation',
        'Fashion Show',
        'Baby Shower',
        'Proposal',
        'Concert / Tour',
        'Anniversary',
        'Documentary',
        'Music Video'
    ];

    $savedCustom = getSiteSetting('gallery_categories', []);
    if (!is_array($savedCustom)) {
        $savedCustom = [];
    }

    $hiddenRaw = getSiteSetting('gallery_categories_hidden', []);
    $hiddenLower = [];
    if (is_array($hiddenRaw)) {
        foreach ($hiddenRaw as $hc) {
            $hClean = strtolower(trim((string)$hc));
            if ($hClean !== '') {
                $hiddenLower[$hClean] = true;
            }
        }
    }

    $existingFromAlbums = [];
    if (function_exists('getPortfolioRepo')) {
        foreach (getPortfolioRepo() as $item) {
            $cat = trim((string) ($item['category'] ?? ''));
            if ($cat !== '') {
                $existingFromAlbums[] = $cat;
            }
        }
    }

    $merged = array_merge($defaults, $savedCustom, $existingFromAlbums);
    $unique = [];
    $seenLower = [];

    foreach ($merged as $cat) {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags((string) $cat)));
        if ($clean === '')
            continue;
        // Normalize singular "Event" -> "Events" so taxonomy stays clean
        if (strcasecmp($clean, 'Event') === 0)
            $clean = 'Events';
        $lower = strtolower($clean);
        if (isset($hiddenLower[$lower])) {
            continue;
        }
        if (!isset($seenLower[$lower])) {
            $seenLower[$lower] = true;
            $unique[] = $clean;
        }
    }

    if (empty($unique)) {
        $unique = ['Portrait'];
    }

    return $unique;
}

/**
 * Count how many portfolio/client galleries currently use each category
 */
function getGalleryCategoryUsageCounts(): array
{
    $counts = [];
    if (function_exists('getPortfolioRepo')) {
        foreach (getPortfolioRepo() as $item) {
            $cat = trim((string)($item['category'] ?? ''));
            if ($cat === '') continue;
            if (strcasecmp($cat, 'Event') === 0) $cat = 'Events';
            $lower = strtolower($cat);
            $counts[$lower] = ($counts[$lower] ?? 0) + 1;
        }
    }
    return $counts;
}

/**
 * Persist a new custom gallery/event category into site_settings
 */
function addGalleryCategory(string $rawName): array
{
    $clean = trim(preg_replace('/\s+/', ' ', strip_tags($rawName)));
    if ($clean === '' || strlen($clean) < 2) {
        return ['success' => false, 'message' => 'Category name must be at least 2 characters.', 'categories' => getGalleryCategories()];
    }
    if (strlen($clean) > 48) {
        $clean = substr($clean, 0, 48);
    }
    // Preserve intentional capitalization if mixed-case, otherwise title-case
    if ($clean === strtolower($clean) || $clean === strtoupper($clean)) {
        $clean = ucwords(strtolower($clean));
    }
    if (strcasecmp($clean, 'Event') === 0) {
        $clean = 'Events';
    }

    // If this category was previously hidden/deleted, restore it
    $hiddenRaw = getSiteSetting('gallery_categories_hidden', []);
    $updatedHidden = [];
    $hiddenChanged = false;
    if (is_array($hiddenRaw)) {
        foreach ($hiddenRaw as $hc) {
            if (strcasecmp(trim((string)$hc), $clean) === 0) {
                $hiddenChanged = true;
                continue;
            }
            $updatedHidden[] = $hc;
        }
    }

    $existing = getGalleryCategories();
    foreach ($existing as $ex) {
        if (strcasecmp($ex, $clean) === 0) {
            if ($hiddenChanged) {
                saveSiteSettings(['gallery_categories_hidden' => array_values(array_unique($updatedHidden))]);
            }
            return ['success' => true, 'category' => $ex, 'categories' => getGalleryCategories(), 'already_exists' => true];
        }
    }

    $savedCustom = getSiteSetting('gallery_categories', []);
    if (!is_array($savedCustom)) {
        $savedCustom = [];
    }
    $savedCustom[] = $clean;
    $payload = ['gallery_categories' => array_values(array_unique($savedCustom))];
    if ($hiddenChanged) {
        $payload['gallery_categories_hidden'] = array_values(array_unique($updatedHidden));
    }
    saveSiteSettings($payload);

    return ['success' => true, 'category' => $clean, 'categories' => getGalleryCategories(), 'already_exists' => false];
}

/**
 * Permanently delete/hide a gallery category to prevent clutter & duplications.
 * Reassigns any galleries currently using that category so it never resurfaces.
 */
function deleteGalleryCategory(string $rawName, string $reassignTo = ''): array
{
    $clean = trim(preg_replace('/\s+/', ' ', strip_tags($rawName)));
    if ($clean === '') {
        return ['success' => false, 'message' => 'Category name is required.', 'categories' => getGalleryCategories()];
    }
    if (strcasecmp($clean, 'Event') === 0) {
        $clean = 'Events';
    }

    $currentCats = getGalleryCategories();
    if (count($currentCats) <= 1) {
        return ['success' => false, 'message' => 'At least one category must remain.', 'categories' => $currentCats];
    }

    // Pick fallback reassignment category if needed
    $cleanReassign = trim(preg_replace('/\s+/', ' ', strip_tags($reassignTo)));
    if ($cleanReassign === '' || strcasecmp($cleanReassign, $clean) === 0) {
        foreach ($currentCats as $c) {
            if (strcasecmp($c, $clean) !== 0) {
                $cleanReassign = $c;
                break;
            }
        }
    }

    // Remove from custom saved list
    $savedCustom = getSiteSetting('gallery_categories', []);
    if (!is_array($savedCustom)) $savedCustom = [];
    $savedCustom = array_values(array_filter($savedCustom, function ($c) use ($clean) {
        return strcasecmp(trim((string)$c), $clean) !== 0;
    }));

    // Add to hidden list so default/built-in categories stay deleted too
    $hiddenRaw = getSiteSetting('gallery_categories_hidden', []);
    if (!is_array($hiddenRaw)) $hiddenRaw = [];
    $alreadyHidden = false;
    foreach ($hiddenRaw as $hc) {
        if (strcasecmp(trim((string)$hc), $clean) === 0) {
            $alreadyHidden = true;
            break;
        }
    }
    if (!$alreadyHidden) {
        $hiddenRaw[] = $clean;
    }

    $savePayload = [
        'gallery_categories'        => $savedCustom,
        'gallery_categories_hidden' => array_values($hiddenRaw)
    ];

    // Reassign any existing portfolio/client gallery items using the deleted category
    $reassignedCount = 0;
    if (function_exists('getPortfolioRepo')) {
        $items = getPortfolioRepo();
        $itemsChanged = false;
        foreach ($items as &$it) {
            $itCat = trim((string)($it['category'] ?? ''));
            if (strcasecmp($itCat, 'Event') === 0) $itCat = 'Events';
            if (strcasecmp($itCat, $clean) === 0) {
                $it['category'] = $cleanReassign;
                $itemsChanged = true;
                $reassignedCount++;
            }
        }
        unset($it);
        if ($itemsChanged) {
            $savePayload['portfolio_items'] = $items;
        }
    }

    saveSiteSettings($savePayload);

    return [
        'success'          => true,
        'deleted'          => $clean,
        'reassigned_to'    => $reassignedCount > 0 ? $cleanReassign : '',
        'reassigned_count' => $reassignedCount,
        'categories'       => getGalleryCategories(),
        'usage_counts'     => getGalleryCategoryUsageCounts()
    ];
}

/**
 * Detect deprecated hardcoded SEO boilerplate descriptions so they can be stripped cleanly
 */
function isLegacyBoilerplateSeoDesc(string $desc): bool
{
    $d = trim($desc);
    if ($d === '')
        return false;
    $legacyPatterns = [
        'Browse the exclusive photo gallery',
        'Editorial curation, proofs, and secure digital client access',
        'Explore private photography collection delivered in editorial high-resolution',
        '| Falhen'
    ];
    foreach ($legacyPatterns as $pat) {
        if (stripos($d, $pat) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Dynamic SEO & Metadata Generator (Backstory-First, Zero Hardcoded Boilerplate)
 */
function generateClientGallerySeo($title, $category = 'Gallery', $client = '', $desc = '', $location = '', $year = '')
{
    $cleanTitle = trim(strip_tags((string) $title));
    $cleanCat = trim(strip_tags((string) $category)) ?: 'Gallery';
    $cleanClient = trim(strip_tags((string) $client));
    $cleanDesc = trim(preg_replace('/\s+/', ' ', strip_tags((string) $desc)));
    $cleanLocation = trim(strip_tags((string) $location));
    $cleanYear = trim(strip_tags((string) $year));
    if (preg_match('/^(\d{4})-\d{2}-\d{2}$/', $cleanYear, $ym)) {
        $ts = @strtotime($cleanYear);
        $cleanYear = $ts ? date('F Y', $ts) : $ym[1];
    }
    $slug = generateSlug($cleanTitle);

    // 1. Title Tag: 50-60 chars optimal, primary keyword up front, no forced brand boilerplate
    $seoTitle = preg_replace('/\s*[\|\-]\s*Falhen\s*(Media|Productions)?\s*$/i', '', $cleanTitle);
    if (strlen($seoTitle) < 42 && stripos($seoTitle, $cleanCat) === false) {
        $candidate = "{$seoTitle} — {$cleanCat}";
        if (strlen($candidate) <= 60) {
            $seoTitle = $candidate;
        }
    }
    if (strlen($seoTitle) > 60) {
        $seoTitle = substr($seoTitle, 0, 60);
        $seoTitle = rtrim($seoTitle, ' -|');
    }

    // 2. Meta Description: Derive from actual Gallery Backstory first; otherwise synthesize cleanly from real shoot metadata
    $seoDesc = '';
    if ($cleanDesc !== '' && !isLegacyBoilerplateSeoDesc($cleanDesc)) {
        $seoDesc = $cleanDesc;
    } else {
        $parts = [];
        $lead = $cleanTitle !== '' ? $cleanTitle : ($cleanCat . ' Photography');
        if ($cleanCat !== '' && stripos($lead, $cleanCat) === false) {
            $lead .= " ({$cleanCat})";
        }
        $contextBits = [];
        if ($cleanClient !== '' && stripos($lead, $cleanClient) === false) {
            $contextBits[] = "for {$cleanClient}";
        }
        if ($cleanLocation !== '') {
            $contextBits[] = "in {$cleanLocation}";
        }
        if ($cleanYear !== '' && strpos($lead, $cleanYear) === false) {
            $contextBits[] = "({$cleanYear})";
        }
        $parts[] = $lead . (!empty($contextBits) ? ' ' . implode(' ', $contextBits) : '') . '.';
        $parts[] = 'View the full high-resolution photo gallery and download original images.';
        $seoDesc = trim(implode(' ', $parts));
    }

    if (strlen($seoDesc) > 160) {
        $cut = substr($seoDesc, 0, 157);
        $lastSpace = strrpos($cut, ' ');
        $seoDesc = ($lastSpace !== false && $lastSpace > 110) ? substr($cut, 0, $lastSpace) . '...' : rtrim($cut) . '...';
    }

    // 3. Semantic Keywords tailored to actual gallery metadata
    $keywords = array_filter([
        strtolower($cleanTitle),
        strtolower($cleanCat) . ' photography',
        $cleanLocation !== '' ? strtolower($cleanLocation) . ' ' . strtolower($cleanCat) . ' photographer' : '',
        $cleanClient !== '' ? strtolower($cleanClient) . ' gallery' : '',
        'high resolution photo gallery'
    ]);

    return [
        'slug' => $slug,
        'seo_title' => $seoTitle,
        'seo_desc' => $seoDesc,
        'seo_keywords' => implode(', ', array_unique($keywords)),
        'canonical_url' => "https://client.falhen.com/album/{$slug}",
        'og_type' => 'article'
    ];
}

/**
 * Resolve Portfolio / Client Gallery Item by Slug or ID
 */
function getPortfolioItemBySlug($slugOrId)
{
    $repo = getPortfolioRepo();
    if (empty($repo))
        return null;

    $query = strtolower(trim((string) $slugOrId));
    if (empty($query))
        return reset($repo);

    // Try matching numeric ID first
    if (is_numeric($query)) {
        $numericId = (int) $query;
        foreach ($repo as $item) {
            if ((int) ($item['id'] ?? 0) === $numericId) {
                return $item;
            }
        }
    }

    // Try matching exact slug or slugified title
    foreach ($repo as $item) {
        $itemSlug = strtolower(trim((string) ($item['slug'] ?? '')));
        if ($itemSlug === $query) {
            return $item;
        }
        if (generateSlug($item['title'] ?? '') === $query) {
            return $item;
        }
    }

    return null;
}

/**
 * Get Dynamic Master Portfolio Repository
 */
function getPortfolioRepo()
{
    $settings = getSiteSettings();
    $items = $settings['portfolio_items'] ?? [];

    if (empty($items)) {
        $items = [
            [
                'id' => 1,
                'title' => 'King David - Grad Shoot',
                'category' => 'Portrait',
                'media_type' => 'photo',
                'featured' => true,
                'client' => 'King David',
                'location' => 'Chicago',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791227208/falhen/portfolio/ycqetkqltbrf0xctnjoe.jpg',
                'desc' => 'Commemorative academic graduate portrait session capturing milestone achievements with editorial studio lighting.',
                'photosCount' => 25
            ],
            [
                'id' => 2,
                'title' => "Halima's 40th Birthday Shoot",
                'category' => 'Birthday',
                'media_type' => 'photo',
                'featured' => true,
                'client' => 'Halima Ogunde',
                'location' => 'Lagos',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg',
                'desc' => 'A golden-hour pre-wedding & birthday session set in a lush garden estate. Every frame tells the story of elegance, captured with cinematic warmth.',
                'photosCount' => 30
            ],
            [
                'id' => 3,
                'title' => 'Demola Violinist - Tour',
                'category' => 'Wedding',
                'media_type' => 'photo',
                'featured' => true,
                'client' => 'Demola The Violinist',
                'location' => 'London',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222750/falhen/portfolio/blpzc2fznaqr0czm3ji8.jpg',
                'desc' => 'Live concert and tour performance capturing electric stage energy, dramatic lighting, and musical virtuosity.',
                'photosCount' => 30
            ],
            [
                'id' => 4,
                'title' => 'Dex Million - Surprise 50th Birthday',
                'category' => 'Birthday',
                'media_type' => 'photo',
                'featured' => false,
                'client' => 'Dex Million',
                'location' => 'Atlanta',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222920/falhen/portfolio/c5k5xwoa1misejie2oxy.jpg',
                'desc' => 'Surprise milestone celebration featuring high-profile guests, live music, and candid moment capture.',
                'photosCount' => 30
            ],
            [
                'id' => 5,
                'title' => 'Jussoul — Winery Music Tour',
                'category' => 'Events',
                'media_type' => 'photo',
                'featured' => false,
                'client' => 'Jussoul',
                'location' => 'California',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791226024/falhen/portfolio/ldtm77cjygkwcgijkdqq.jpg',
                'desc' => 'Acoustic live sessions and winery tour performance captured in intimate 4K resolution.',
                'photosCount' => 30
            ],
            [
                'id' => 6,
                'title' => 'Halima Ogunde',
                'category' => 'Events',
                'media_type' => 'photo',
                'featured' => false,
                'client' => 'Halima Ogunde',
                'location' => 'Lagos',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224320/falhen/portfolio/qdkldutyaqhrena0mrza.jpg',
                'desc' => 'High-fashion portrait and luxury event coverage.',
                'photosCount' => 30
            ],
            [
                'id' => 7,
                'title' => 'Darasinmi - Studio Session',
                'category' => 'Portrait',
                'media_type' => 'photo',
                'featured' => false,
                'client' => 'Darasinmi',
                'location' => 'Oakbrook',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791226059/falhen/portfolio/lavtrjw84dyapshxdgpl.jpg',
                'desc' => 'Creative indoor studio portrait session with modern color tones and dramatic contrast.',
                'photosCount' => 30
            ],
            [
                'id' => 8,
                'title' => 'Darasinmi - 10th Birthday',
                'category' => 'Events',
                'media_type' => 'photo',
                'featured' => false,
                'client' => 'Darasinmi Family',
                'location' => 'Chicago',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791226059/falhen/portfolio/lavtrjw84dyapshxdgpl.jpg',
                'desc' => 'Vibrant milestone 10th birthday party photography and celebratory family moments.',
                'photosCount' => 30
            ],
            [
                'id' => 9,
                'title' => 'Adetutu - Burial Repass',
                'category' => 'Events',
                'media_type' => 'photo',
                'featured' => false,
                'client' => 'Adetutu Family',
                'location' => 'Lagos',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791226088/falhen/portfolio/sfa4gof0yfr0bc14r1eg.jpg',
                'desc' => 'Traditional cultural celebration and remembrance service photography.',
                'photosCount' => 30
            ],
            [
                'id' => 10,
                'title' => 'Luxe Fashion Week - Aftermovie',
                'category' => 'Commercial',
                'media_type' => 'video',
                'duration' => '02:30',
                'featured' => true,
                'client' => 'Falhen Runway',
                'location' => 'Paris',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg',
                'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerBlazes.mp4',
                'desc' => 'High-energy fashion week highlight reel featuring 4K slow-motion captures, backstage moments, and custom sound design.'
            ],
            [
                'id' => 11,
                'title' => 'Demola Live in Concert — Tour Film',
                'category' => 'Music Video',
                'media_type' => 'video',
                'duration' => '04:15',
                'featured' => true,
                'client' => 'Demola The Violinist',
                'location' => 'London',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222750/falhen/portfolio/blpzc2fznaqr0czm3ji8.jpg',
                'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerEscapes.mp4',
                'desc' => 'Cinematic live performance video capturing multi-camera stage coverage, dramatic arena lighting, and musical virtuosity.'
            ],
            [
                'id' => 12,
                'title' => 'The Ogunde Royal Wedding Film',
                'category' => 'Wedding',
                'media_type' => 'video',
                'duration' => '05:40',
                'featured' => true,
                'client' => 'Halima & Tunde Ogunde',
                'location' => 'Cape Town',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg',
                'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerFun.mp4',
                'desc' => 'Luxury destination wedding mini-documentary with aerial drone shots, emotional vows, and cinematic color grading.'
            ],
            [
                'id' => 13,
                'title' => 'Apex Tech Global Summit — 4K Stream',
                'category' => 'Events',
                'media_type' => 'video',
                'duration' => '03:10',
                'featured' => false,
                'client' => 'Apex Global',
                'location' => 'Tokyo',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222750/falhen/portfolio/blpzc2fznaqr0czm3ji8.jpg',
                'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerJoyflights.mp4',
                'desc' => 'Multi-camera live broadcast setup and highlight recap reel for an international corporate keynote.'
            ],
            [
                'id' => 14,
                'title' => 'Jussoul - Acoustic Sessions (Reel)',
                'category' => 'Reels',
                'media_type' => 'video',
                'duration' => '00:58',
                'featured' => false,
                'client' => 'Jussoul Media',
                'location' => 'Los Angeles',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791226024/falhen/portfolio/ldtm77cjygkwcgijkdqq.jpg',
                'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/ForBiggerMeltdowns.mp4',
                'desc' => 'Vertical 9:16 social media teaser reel optimized for Instagram and TikTok with dynamic typography.'
            ],
            [
                'id' => 15,
                'title' => 'Urban Stories — Short Documentary',
                'category' => 'Documentary',
                'media_type' => 'video',
                'duration' => '06:20',
                'featured' => false,
                'client' => 'Falhen Originals',
                'location' => 'Lagos',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222920/falhen/portfolio/c5k5xwoa1misejie2oxy.jpg',
                'video_url' => 'https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/Sintel.mp4',
                'desc' => 'Award-winning short documentary exploring street art, culture, and creative passion in modern urban cities.'
            ],
            [
                'id' => 16,
                'title' => 'Tech Innovation Summit 2024',
                'category' => 'Corporate',
                'media_type' => 'project',
                'featured' => true,
                'client' => 'TechCorp International',
                'location' => 'Chicago',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380693/falhen/bts/uc34zifoyzeyyqvsm5qj.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/tech-summit-2024',
                'desc' => 'Global technology conference keynote recording, stage visual direction, and corporate livestream coverage.'
            ],
            [
                'id' => 17,
                'title' => 'Luxury Brand Fashion Show',
                'category' => 'Events',
                'media_type' => 'project',
                'featured' => true,
                'client' => 'Elegance Fashion House',
                'location' => 'Paris & Lagos',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380709/falhen/bts/yqjuxtubd9ka0gyqw68c.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/fashion-show-2024',
                'desc' => 'High-fashion runway showcase, 4K slow-motion captures, and backstage model portraiture.'
            ],
            [
                'id' => 18,
                'title' => 'Electric Vehicle Launch Campaign',
                'category' => 'Commercial',
                'media_type' => 'project',
                'featured' => true,
                'client' => 'EcoMotors',
                'location' => 'Los Angeles',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380721/falhen/bts/gmw6x8ccznwrjbhsuhja.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/ecomotors-campaign',
                'desc' => 'Commercial launch campaign featuring cinematic night automotive tracking shots and digital ad spots.'
            ],
            [
                'id' => 19,
                'title' => 'Fitness Brand Social Campaign',
                'category' => 'Social',
                'media_type' => 'project',
                'featured' => false,
                'client' => 'FitLife Athletics',
                'location' => 'New York',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380756/falhen/bts/ufjkbvwtqxd5f15uxx5h.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/fitlife-social',
                'desc' => 'High-intensity athletic promotional reels and vertical social video asset package.'
            ],
            [
                'id' => 20,
                'title' => 'SoundWave Music Festival',
                'category' => 'Events',
                'media_type' => 'project',
                'featured' => false,
                'client' => 'SoundWave Festival',
                'location' => 'Lagos',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380765/falhen/bts/bqpxfuekjfuqrbq1sqed.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/soundwave-fest',
                'desc' => 'Multi-stage festival coverage, crowd energy captures, and mainstage headliner recap video.'
            ],
            [
                'id' => 21,
                'title' => 'Metro Morning News Show',
                'category' => 'Broadcast',
                'media_type' => 'project',
                'featured' => false,
                'client' => 'Metro News Network',
                'location' => 'London',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791380777/falhen/bts/hu9buzs1ccakow1eqsna.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/metro-news-show',
                'desc' => 'State-of-the-art studio set design, multi-camera live broadcast infrastructure, and news graphics package.'
            ],
            [
                'id' => 22,
                'title' => 'Coastal Wedding — Nichelle & Michael',
                'category' => 'Wedding',
                'media_type' => 'project',
                'featured' => false,
                'client' => 'Nichelle & Michael',
                'location' => 'Cape Town',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/nichelle-michael-wedding',
                'desc' => 'Luxury oceanfront destination wedding documentary film and comprehensive photo archive.'
            ],
            [
                'id' => 23,
                'title' => 'Artisan Coffee — Brand Story',
                'category' => 'Commercial',
                'media_type' => 'project',
                'featured' => true,
                'client' => 'Roast & Ritual',
                'location' => 'Seattle',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222920/falhen/portfolio/c5k5xwoa1misejie2oxy.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/roast-ritual-story',
                'desc' => 'Cinematic brand documentary profiling craft coffee roasters and ethical bean sourcing.'
            ],
            [
                'id' => 24,
                'title' => 'Falhen Brand Campaign 2026',
                'category' => 'Corporate',
                'media_type' => 'project',
                'featured' => true,
                'client' => 'Falhen Global',
                'location' => 'Lagos & Chicago',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786578372/falhen/uploads/r96mxsji9cdogqrkxwoe.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/falhen-brand-2026',
                'desc' => 'Complete visual rebrand, corporate media campaign, and multimedia brand guidelines production.'
            ],
            [
                'id' => 25,
                'title' => 'Demola World Tour Production',
                'category' => 'Events',
                'media_type' => 'project',
                'featured' => true,
                'client' => 'Demola Music',
                'location' => 'London & New York',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222750/falhen/portfolio/blpzc2fznaqr0czm3ji8.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/demola-tour-2026',
                'desc' => 'Stage LED visual curation, concert live recording setup, and international promotional assets.'
            ],
            [
                'id' => 26,
                'title' => 'Urban Culture Short Film',
                'category' => 'Documentary',
                'media_type' => 'project',
                'featured' => true,
                'client' => 'Falhen Originals',
                'location' => 'Lagos',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224320/falhen/portfolio/qdkldutyaqhrena0mrza.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/urban-culture-doc',
                'desc' => 'Award-winning short documentary exploring street art, urban music, and creative youth culture.'
            ],
            [
                'id' => 27,
                'title' => 'Global Apex Summit 2026',
                'category' => 'Broadcast',
                'media_type' => 'project',
                'featured' => false,
                'client' => 'Apex Tech',
                'location' => 'Tokyo',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791222750/falhen/portfolio/blpzc2fznaqr0czm3ji8.jpg',
                'gdrive_url' => 'https://drive.google.com/drive/folders/apex-summit-2026',
                'desc' => 'International tech conference hybrid broadcast stream and multi-lingual video production.'
            ]
        ];
    }

    // Auto-repair & enforce unique IDs
    $seenIds = [];
    $hasDuplicates = false;
    $maxId = 0;
    foreach ($items as $item) {
        $id = (int) ($item['id'] ?? 0);
        if ($id > $maxId) {
            $maxId = $id;
        }
        if (empty($id) || isset($seenIds[$id])) {
            $hasDuplicates = true;
        } else {
            $seenIds[$id] = true;
        }
    }

    if ($hasDuplicates) {
        $used = [];
        foreach ($items as &$item) {
            $id = (int) ($item['id'] ?? 0);
            if (empty($id) || isset($used[$id])) {
                $maxId++;
                $item['id'] = $maxId;
                $used[$maxId] = true;
            } else {
                $used[$id] = true;
            }
        }
        unset($item);
        $settings['portfolio_items'] = $items;
        saveSiteSettings($settings);
    }

    // Auto-ensure SEO slug exists for all items
    foreach ($items as &$it) {
        if (empty($it['slug']) && !empty($it['title'])) {
            $it['slug'] = generateSlug($it['title']);
        }
    }
    unset($it);

    return $items;
}

/**
 * Get Team Locations list
 */
function getTeamLocations()
{
    $settings = getSiteSettings();
    $defaults = ['USA', 'Nigeria', 'Canada', 'UK'];
    $saved = $settings['team_locations'] ?? [];

    if (!is_array($saved)) {
        $saved = [];
    }

    $all = array_values(array_unique(array_filter(array_map('trim', array_merge($defaults, $saved)))));
    return $all;
}

/**
 * Get Team Departments list
 */
function getTeamDepartments()
{
    $settings = getSiteSettings();
    $defaults = ['Creative', 'Operations', 'Strategy'];
    $saved = $settings['team_departments'] ?? [];

    if (!is_array($saved)) {
        $saved = [];
    }

    $all = array_values(array_unique(array_filter(array_map('trim', array_merge($defaults, $saved)))));
    return $all;
}

/**
 * Get Blog Repository (Dynamic array from settings.json)
 */
function getBlogRepo()
{
    $settings = getSiteSettings();
    $items = $settings['blog_items'] ?? null;

    if (empty($items) || !is_array($items)) {
        $items = [
            1 => [
                'id' => 1,
                'title' => '10 Essential Tips for Creating Engaging Social Media Videos',
                'category' => 'Social Media',
                'date' => 'March 12, 2024',
                'read_time' => '6 min read',
                'excerpt' => 'Learn the secrets to creating scroll-stopping social media content that captures attention and drives engagement.',
                'author' => 'Michael Chen',
                'role' => 'Creative Director',
                'image' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg',
                'content' => 'Creating engaging video content for social media platforms requires a strategic blend of visual storytelling, hook optimization, and crisp pacing. In this guide, we break down 10 actionable strategies to elevate your brand\'s video performance across Instagram Reels, TikTok, YouTube Shorts, and LinkedIn.',
                'featured' => true
            ],
            2 => [
                'id' => 2,
                'title' => 'Behind the Scenes: Our Award-Winning Commercial Production',
                'category' => 'Case Study',
                'date' => 'March 8, 2024',
                'read_time' => '10 min read',
                'excerpt' => 'Take an exclusive look at the making of our latest award-winning commercial. Discover the creative process, technical challenges...',
                'author' => 'Emily Rodriguez',
                'role' => 'Lead Producer',
                'image' => '/assets/img/services/service_video.png',
                'content' => 'Step inside the production studio as we pull back the curtain on our award-winning commercial campaign. From concept development and storyboarding to multi-camera lighting and sound design, here is how our creative team brought cinematic vision to life.',
                'featured' => false
            ],
            3 => [
                'id' => 3,
                'title' => 'Mastering Color Grading: A Comprehensive Guide',
                'category' => 'Tutorial',
                'date' => 'March 5, 2024',
                'read_time' => '12 min read',
                'excerpt' => 'Dive deep into the art and science of color grading. Learn professional techniques to enhance mood, create visual consistency...',
                'author' => 'David Park',
                'role' => 'Colorist & Editor',
                'image' => '/assets/img/services/service_post.png',
                'content' => 'Color grading is the secret sauce behind cinematic film production. Understand color spaces, tone curves, LUT application, and skin tone protection to create distinct visual identities for your commercial projects.',
                'featured' => false
            ],
            4 => [
                'id' => 4,
                'title' => 'The Power of Storytelling in Brand Videos',
                'category' => 'Strategy',
                'date' => 'March 1, 2024',
                'read_time' => '7 min read',
                'excerpt' => 'Discover how compelling narratives can transform your brand videos from forgettable to unforgettable. Storytelling framework...',
                'author' => 'Jessica Thompson',
                'role' => 'Brand Strategist',
                'image' => '/assets/img/services/service_creative.png',
                'content' => 'Audiences remember stories, not sales pitches. Learn how to structure brand video narratives around human emotion, tension, and resolution to build lasting brand affinity.',
                'featured' => false
            ],
            5 => [
                'id' => 5,
                'title' => 'Choosing the Right Equipment for Your Video Project',
                'category' => 'Equipment',
                'date' => 'February 28, 2024',
                'read_time' => '9 min read',
                'excerpt' => 'Navigate the world of video production equipment with confidence. From cameras and lenses to lighting and audio...',
                'author' => 'Alex Johnson',
                'role' => 'Technical Director',
                'image' => '/assets/img/services/service_photo.png',
                'content' => 'Selecting the right camera package, prime lenses, wireless audio, and lighting modifiers can make or break production efficiency. Here is our recommended equipment guide for various budget tiers.',
                'featured' => false
            ],
            6 => [
                'id' => 6,
                'title' => 'The Future of Video Production: Trends to Watch in 2024',
                'category' => 'Industry Trends',
                'date' => 'March 15, 2024',
                'read_time' => '8 min read',
                'excerpt' => 'Explore the latest trends shaping the video production industry, from AI-powered editing tools to immersive 360-degree...',
                'author' => 'Sarah Mitchell',
                'role' => 'Innovation Lead',
                'image' => '/assets/img/services/service_anim.png',
                'content' => 'Artificial intelligence, virtual LED volumes, real-time rendering, and interactive broadcasting are reshaping the production landscape. Discover the key innovations driving the next era of filmmaking.',
                'featured' => false
            ]
        ];

        $settings['blog_items'] = array_values($items);
        saveSiteSettings($settings);
    }

    $keyed = [];
    foreach ($items as $item) {
        $id = (int) ($item['id'] ?? 0);
        if ($id > 0) {
            $keyed[$id] = $item;
        }
    }
    return $keyed;
}

/**
 * Get Blog Categories list
 */
function getBlogCategories()
{
    $settings = getSiteSettings();
    $defaults = ['Social Media', 'Case Study', 'Tutorial', 'Strategy', 'Equipment', 'Industry Trends'];
    $saved = $settings['blog_categories'] ?? [];

    if (!is_array($saved)) {
        $saved = [];
    }

    $all = array_values(array_unique(array_filter(array_map('trim', array_merge($defaults, $saved)))));
    return $all;
}

/**
 * Get single blog post by ID
 */
function getBlogPostById($id)
{
    $repo = getBlogRepo();
    $id = (int) $id;
    return $repo[$id] ?? null;
}

/**
 * Get Careers & Job Openings Repository
 */
function getCareersRepo()
{
    $settings = getSiteSettings();
    $items = $settings['job_openings'] ?? [];

    if (empty($items) || !is_array($items)) {
        $items = [
            [
                'id' => 1,
                'title' => 'Senior Video Producer',
                'dept' => 'Production',
                'type' => 'Full-time',
                'status' => 'open',
                'posted' => 'Recently',
                'location' => 'Oakbrook, IL / Hybrid',
                'salary' => '$85,000 - $120,000',
                'overview' => 'Lead end-to-end commercial video productions from concept through final delivery. You will manage shoots, direct talent, and collaborate with editors and strategists to deliver premium content for top-tier brands.',
                'responsibilities' => "<ul><li>Lead and manage 8-12 video productions per month across commercial, brand, and social formats</li><li>Develop creative treatments, shot lists, and production schedules</li><li>Direct on-set talent, crew, and client stakeholders</li><li>Collaborate with post-production team on rough cuts, revisions, and final delivery</li><li>Manage production budgets and vendor relationships</li></ul>",
                'requirements' => "<ul><li>5+ years of professional video production experience in commercial or agency setting</li><li>Proficiency with professional cinema cameras (RED, Sony FX, Canon C-series)</li><li>Strong understanding of lighting, composition, and visual storytelling</li><li>Experience managing shoots with 5+ crew members</li></ul>",
                'benefits' => "<ul><li>Health, dental, and vision insurance</li><li>401(k) with 4% company match</li><li>Unlimited PTO (minimum 15 days encouraged)</li><li>Annual equipment stipend ($2,500)</li></ul>"
            ],
            [
                'id' => 2,
                'title' => 'Motion Graphics Designer',
                'dept' => 'Post Production',
                'type' => 'Full-time',
                'status' => 'open',
                'posted' => 'Recently',
                'location' => 'Oakbrook, IL / Remote',
                'salary' => '$65,000 - $95,000',
                'overview' => 'Craft 2D/3D visual effects, kinetic typography, lower thirds, and animated brand identity assets for high-impact commercial campaigns.',
                'responsibilities' => "<ul><li>Design dynamic 2D and 3D motion graphic packages for broadcast and digital platforms</li><li>Develop 3D product animations and procedural render assets in Cinema 4D / Blender</li><li>Collaborate with video editors to integrate visual effects seamlessly</li></ul>",
                'requirements' => "<ul><li>3+ years of professional motion design experience</li><li>Expert mastery of Adobe After Effects, Illustrator, Photoshop, and Cinema 4D / Blender</li><li>Strong portfolio showcasing 3D animation, kinetic typography, and VFX compositing</li></ul>",
                'benefits' => "<ul><li>Health, dental, and vision insurance</li><li>Remote work flexibility</li><li>$2,000 annual home studio hardware budget</li></ul>"
            ],
            [
                'id' => 3,
                'title' => 'Content Strategist',
                'dept' => 'Strategy',
                'type' => 'Full-time',
                'status' => 'open',
                'posted' => 'Recently',
                'location' => 'Oakbrook, IL / Hybrid',
                'salary' => '$70,000 - $100,000',
                'overview' => 'Develop multi-platform video distribution strategies, editorial storyboards, social media campaigns, and audience engagement architectures for global client brands.',
                'responsibilities' => "<ul><li>Formulate end-to-end video content strategies aligned with client KPIs</li><li>Conduct audience research, competitive analysis, and content performance audits</li><li>Write compelling creative briefs, story scripts, and video treatments</li></ul>",
                'requirements' => "<ul><li>4+ years experience in brand strategy, digital agency, or media planning</li><li>Deep understanding of YouTube, Instagram Reels, TikTok, and LinkedIn video algorithms</li></ul>",
                'benefits' => "<ul><li>Competitive health and dental coverage</li><li>Flexible hybrid work options</li><li>$3,000 annual learning & development stipend</li></ul>"
            ],
            [
                'id' => 4,
                'title' => 'Wedding & Events Cinematographer',
                'dept' => 'Production',
                'type' => 'Full-time',
                'status' => 'open',
                'posted' => 'Recently',
                'location' => 'Oakbrook, IL / On-Location',
                'salary' => '$60,000 - $85,000',
                'overview' => 'Capture luxury weddings, galas, and multi-cam live events with artistic framing, gimbal movements, and emotional depth.',
                'responsibilities' => "<ul><li>Operate main camera rigs on multi-camera event shoots</li><li>Set up portable lighting set-ups and wireless audio systems on location</li></ul>",
                'requirements' => "<ul><li>3+ years experience filming high-end weddings and live events</li><li>Mastery of camera stabilization (DJI Ronin), prime lenses, and audio recorders</li></ul>",
                'benefits' => "<ul><li>Travel per diem and luxury accommodations for destination events</li><li>Full health insurance & equipment maintenance support</li></ul>"
            ],
            [
                'id' => 5,
                'title' => 'Post-Production Editor',
                'dept' => 'Post Production',
                'type' => 'Full-time',
                'status' => 'open',
                'posted' => 'Recently',
                'location' => 'Oakbrook, IL / Remote',
                'salary' => '$55,000 - $80,000',
                'overview' => 'Cut documentary highlights, brand reels, and short-form social videos in Premiere Pro and DaVinci Resolve with precise pacing, sound design, and color grading.',
                'responsibilities' => "<ul><li>Assemble rough and fine cuts from multi-camera footage</li><li>Perform audio cleanup, sound design, and music mixing</li></ul>",
                'requirements' => "<ul><li>3+ years experience in video editing and post-production</li><li>Mastery of Adobe Premiere Pro, DaVinci Resolve, and Audition</li></ul>",
                'benefits' => "<ul><li>Remote editing rig provided by company</li><li>Flexible work hours and health benefits</li></ul>"
            ],
            [
                'id' => 6,
                'title' => 'Production Assistant (Intern)',
                'dept' => 'Production',
                'type' => 'Internship',
                'status' => 'open',
                'posted' => 'Recently',
                'location' => 'Oakbrook, IL',
                'salary' => '$18 - $22 / hour',
                'overview' => 'Assist on set with camera gear setup, lighting, media offloading, production logistics, and post-production organization.',
                'responsibilities' => "<ul><li>Support camera operators, gaffers, and sound engineers on set</li><li>Assist with equipment transport, inventory, and location setup</li></ul>",
                'requirements' => "<ul><li>Enrolled in or recent graduate of Film, Media, or Communications program</li><li>Strong passion for cinema, eagerness to learn, and reliable work ethic</li></ul>",
                'benefits' => "<ul><li>Direct mentorship from industry-leading producers and cinematographers</li><li>Paid internship with path to full-time career roles</li></ul>"
            ]
        ];

        $settings['job_openings'] = array_values($items);
        saveSiteSettings($settings);
    }

    $keyed = [];
    foreach ($items as $item) {
        $id = (int) ($item['id'] ?? 0);
        if ($id > 0) {
            $keyed[$id] = $item;
        }
    }
    return $keyed;
}

/**
 * Get single career position by ID
 */
function getCareerById($id)
{
    $repo = getCareersRepo();
    $id = (int) $id;
    return $repo[$id] ?? null;
}

/**
 * Get Job Applications Repository
 */
function getJobApplicationsRepo()
{
    $settings = getSiteSettings();
    $items = $settings['job_applications'] ?? [];
    if (!is_array($items)) {
        $items = [];
    }
    return array_values($items);
}

/**
 * Get Brand Logos Repository (Trusted by World-Class Brands)
 */
function getBrandLogosRepo()
{
    $settings = getSiteSettings();
    $items = $settings['brand_logos_items'] ?? [];

    if (empty($items) || !is_array($items)) {
        $items = [
            ['id' => 1, 'name' => 'WeatherTech', 'icon' => 'fa-solid fa-car', 'image' => '/assets/img/brands/weathertech.png', 'visible' => true],
            ['id' => 2, 'name' => 'Coventry Direct', 'icon' => 'fa-solid fa-building-columns', 'image' => '/assets/img/brands/coventry-direct.png', 'visible' => true],
            ['id' => 3, 'name' => 'WeatherTech Canada', 'icon' => 'fa-solid fa-leaf', 'image' => '/assets/img/brands/weathertech-ca.png', 'visible' => true],
            ['id' => 4, 'name' => 'Garrett Popcorn Shops', 'icon' => 'fa-solid fa-bowl-food', 'image' => '/assets/img/brands/garrett-popcorn.png', 'visible' => true],
            ['id' => 5, 'name' => 'Lumber Liquidators', 'icon' => 'fa-solid fa-hammer', 'image' => '/assets/img/brands/lumber-liquidators.png', 'visible' => true],
            ['id' => 6, 'name' => 'Parkway Bank', 'icon' => 'fa-solid fa-vault', 'image' => '/assets/img/brands/parkway-bank.png', 'visible' => true],
            ['id' => 7, 'name' => 'Skydeck The Ledge', 'icon' => 'fa-solid fa-city', 'image' => '/assets/img/brands/skydeck-chicago.png', 'visible' => true],
            ['id' => 8, 'name' => '4Real', 'icon' => 'fa-solid fa-bolt', 'image' => '/assets/img/brands/4real.png', 'visible' => true],
            ['id' => 9, 'name' => 'AES', 'icon' => 'fa-solid fa-industry', 'image' => '/assets/img/brands/aes.png', 'visible' => true],
            ['id' => 10, 'name' => 'GentleCure', 'icon' => 'fa-solid fa-heart-pulse', 'image' => '/assets/img/brands/gentlecure.png', 'visible' => true],
            ['id' => 11, 'name' => 'Warmies', 'icon' => 'fa-solid fa-paw', 'image' => '/assets/img/brands/warmies.png', 'visible' => true],
            ['id' => 12, 'name' => "Kate's Real Food", 'icon' => 'fa-solid fa-cookie-bite', 'image' => '/assets/img/brands/kates-real-food.png', 'visible' => true],
            ['id' => 13, 'name' => 'Shoreline Sightseeing', 'icon' => 'fa-solid fa-ship', 'image' => '/assets/img/brands/shoreline-sightseeing.png', 'visible' => true],
            ['id' => 14, 'name' => 'Litter Genie', 'icon' => 'fa-solid fa-cat', 'image' => '/assets/img/brands/litter-genie.png', 'visible' => true],
            ['id' => 15, 'name' => 'Diaper Genie', 'icon' => 'fa-solid fa-baby', 'image' => '/assets/img/brands/diaper-genie.png', 'visible' => true],
            ['id' => 16, 'name' => 'SkinCure Oncology', 'icon' => 'fa-solid fa-shield-halved', 'image' => '/assets/img/brands/skincure-oncology.png', 'visible' => true],
            ['id' => 17, 'name' => 'Better Business Bureau', 'icon' => 'fa-solid fa-award', 'image' => '/assets/img/brands/bbb.png', 'visible' => true],
            ['id' => 18, 'name' => 'Group 1', 'icon' => 'fa-solid fa-users', 'image' => '/assets/img/brands/group-1.png', 'visible' => true],
            ['id' => 19, 'name' => 'Cencora Triose', 'icon' => 'fa-solid fa-network-wired', 'image' => '/assets/img/brands/cencora-triose.png', 'visible' => true],
            ['id' => 20, 'name' => 'Weaver Consultants Group', 'icon' => 'fa-solid fa-compass-drafting', 'image' => '/assets/img/brands/weaver-consultants.png', 'visible' => true],
        ];

        $settings['brand_logos_items'] = array_values($items);
        saveSiteSettings($settings);
    }

    return array_values($items);
}

/**
 * Save Brand Logos Repository
 * Persists directly to MySQL site_settings and disk cache
 */
function saveBrandLogosRepo($items)
{
    if (!is_array($items))
        return false;
    return saveSiteSettings(['brand_logos_items' => array_values($items)]);
}

/**
 * Get Admin User Profile Settings (With distinct Access Role and Corporate Designation)
 */
function getAdminUserProfile()
{
    $settings = getSiteSettings();
    $profile = $settings['admin_profile'] ?? [];

    if (empty($profile) || !is_array($profile)) {
        $profile = [
            'full_name' => 'Henry Falonipe',
            'username' => 'admin',
            'email' => 'admin@falhen.com',
            'role' => 'Super Admin',
            'designation' => 'Creative Director & Founder',
            'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786712075/falhen/team/ctxjp9mymgqdh2ecg2hu.jpg',
            'bio' => 'Visionary Creative Director and founder of Falhen Productions.',
            'password_hash' => password_hash('Password123#', PASSWORD_DEFAULT)
        ];

        $settings['admin_profile'] = $profile;
        saveSiteSettings($settings);
    }

    // Ensure designation is populated
    if (empty($profile['designation'])) {
        $nameLower = strtolower($profile['full_name'] ?? '');
        if (strpos($nameLower, 'ligali') !== false || strpos($nameLower, 'oluwatosin') !== false) {
            $profile['designation'] = 'IT Support Specialist';
            $profile['role'] = 'Super Admin';
        } elseif (strpos($nameLower, 'henry') !== false) {
            $profile['designation'] = 'Creative Director & Founder';
            $profile['role'] = 'Super Admin';
        } else {
            $profile['designation'] = $profile['role'] ?? 'Creative Specialist';
            $profile['role'] = 'Super Admin';
        }
    }

    return $profile;
}

/**
 * Save Admin User Profile & Sync Active Session
 */
function saveAdminUserProfile($data)
{
    $settings = getSiteSettings();
    $current = getAdminUserProfile();
    $updated = array_merge($current, $data);

    $settings['admin_profile'] = $updated;

    if (!empty($data['avatar'])) {
        $adminNameLower = strtolower(trim($updated['full_name'] ?? 'admin'));
        $adminUserLower = strtolower(trim($updated['username'] ?? 'admin'));

        foreach (['team_items', 'team_members'] as $teamKey) {
            if (isset($settings[$teamKey]) && is_array($settings[$teamKey])) {
                foreach ($settings[$teamKey] as &$tm) {
                    $tmNameLower = strtolower(trim($tm['name'] ?? ''));
                    if (!empty($tmNameLower) && ($tmNameLower === $adminNameLower || $tmNameLower === $adminUserLower || strpos($adminNameLower, $tmNameLower) !== false || strpos($tmNameLower, $adminNameLower) !== false || strpos($tmNameLower, 'admin') !== false || strpos($tmNameLower, 'oluwatosin') !== false || strpos($tmNameLower, 'henry') !== false)) {
                        $tm['image'] = $data['avatar'];
                    }
                }
                unset($tm);
            }
        }
    }

    saveSiteSettings($settings);

    // Sync session variables ONLY if the currently active session belongs to this admin account
    $activeSessionUser = strtolower(trim($_SESSION['admin_username'] ?? ''));
    $activeSessionEmail = strtolower(trim($_SESSION['admin_email'] ?? ''));
    if ($activeSessionUser === 'admin' || $activeSessionUser === 'henry.falonipe' || $activeSessionEmail === 'admin@falhen.com' || $activeSessionUser === strtolower($updated['username'] ?? '')) {
        $_SESSION['admin_username'] = $updated['username'];
        $_SESSION['admin_email'] = $updated['email'];
        $_SESSION['admin_role'] = $updated['role'];
        $_SESSION['admin_designation'] = $updated['designation'] ?? ($updated['role'] ?? '');
        $_SESSION['admin_avatar'] = $updated['avatar'];
        $_SESSION['admin_full_name'] = $updated['full_name'];
    }

    return $updated;
}

/**
 * Universal Currency Symbol Mapper (Multi-Currency Support)
 */
function getCurrencySymbol($currency = 'NGN')
{
    $curr = strtoupper(trim((string) $currency));
    $symbols = [
        'NGN' => '₦',
        'USD' => '$',
        'GBP' => '£',
        'EUR' => '€',
        'CAD' => 'CA$',
        'AUD' => 'AU$',
        'GHS' => 'GH₵',
        'KES' => 'KSh',
        'ZAR' => 'R'
    ];
    return $symbols[$curr] ?? '₦';
}

/**
 * Get Staff Accounts Repository (Includes distinct Access Role, Multi-Currency, and Corporate Designation)
 */
function getStaffAccountsRepo()
{
    $settings = getSiteSettings();
    $items = $settings['staff_accounts'] ?? [];

    $knownAccessRoles = ['Owner / Super Admin', 'Super Admin', 'IT Administrator', 'IT Manager', 'HR Manager', 'Production Manager', 'Content Editor', 'Staff'];

    if (empty($items) || !is_array($items)) {
        $defaultPasswordHash = password_hash('Password123#', PASSWORD_DEFAULT);
        $items = [
            [
                'id' => 1,
                'full_name' => 'Henry Falonipe',
                'username' => 'henry.falonipe',
                'email' => 'henry.falonipe@falhen.com',
                'alt_email' => 'henry@falhen.com',
                'role' => 'Owner / Super Admin',
                'is_owner' => 1,
                'designation' => 'Creative Director & Founder',
                'currency' => 'USD',
                'base_salary' => 2700,
                'allowances' => 100,
                'deductions' => 200,
                'bank_name' => 'Zenith Bank PLC',
                'account_number' => '1012345678',
                'account_name' => 'Henry Falonipe',
                'raenest_email' => 'henry.falonipe@falhen.com',
                'raenest_id' => 'RAE-HFAL-01',
                'lemfi_tag' => '@henryfalhen',
                'taptap_account' => '01012345678',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786712075/falhen/team/ctxjp9mymgqdh2ecg2hu.jpg',
                'created_at' => '2024-01-10',
                'password_hash' => $defaultPasswordHash
            ],
            [
                'id' => 2,
                'full_name' => 'Kingsley Falonipe',
                'username' => 'kingsley.falonipe',
                'email' => 'kingsley.falonipe@falhen.com',
                'role' => 'Production Manager',
                'designation' => 'Operations Specialist',
                'currency' => 'NGN',
                'base_salary' => 350000,
                'allowances' => 30000,
                'deductions' => 15000,
                'bank_name' => 'Guaranty Trust Bank (GTBank)',
                'account_number' => '0123456789',
                'account_name' => 'Kingsley Falonipe',
                'raenest_email' => 'kingsley.falonipe@falhen.com',
                'raenest_id' => 'RAE-KFAL-02',
                'lemfi_tag' => '@kingsleyfalhen',
                'taptap_account' => '01023456789',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713360/falhen/team/ftmzlwwv1szlyurijyno.png',
                'created_at' => '2024-02-01',
                'password_hash' => $defaultPasswordHash
            ],
            [
                'id' => 3,
                'full_name' => 'Lisa Okoli',
                'username' => 'lisa.okoli',
                'email' => 'lisa.okoli@falhen.com',
                'role' => 'Content Editor',
                'designation' => 'Head of Marketing & Client Partnerships',
                'currency' => 'NGN',
                'base_salary' => 280000,
                'allowances' => 25000,
                'deductions' => 12000,
                'bank_name' => 'Access Bank PLC',
                'account_number' => '0691234567',
                'account_name' => 'Lisa Okoli',
                'raenest_email' => 'lisa.okoli@falhen.com',
                'raenest_id' => 'RAE-LOKO-03',
                'lemfi_tag' => '@lisaokoli',
                'taptap_account' => '01069123456',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713962/falhen/team/b5v6o8oirs95xihokmgc.jpg',
                'created_at' => '2024-02-15',
                'password_hash' => $defaultPasswordHash
            ],
            [
                'id' => 4,
                'full_name' => 'Mojisola Emjay',
                'username' => 'mojisola.emjay',
                'email' => 'mojisola.emjay@falhen.com',
                'role' => 'HR Manager',
                'designation' => 'Resource & HR Manager',
                'currency' => 'NGN',
                'base_salary' => 300000,
                'allowances' => 25000,
                'deductions' => 15000,
                'bank_name' => 'United Bank for Africa (UBA)',
                'account_number' => '2098765432',
                'account_name' => 'Mojisola Emjay',
                'raenest_email' => 'mojisola.emjay@falhen.com',
                'raenest_id' => 'RAE-MEMJ-04',
                'lemfi_tag' => '@mojisolaemjay',
                'taptap_account' => '02098765432',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714006/falhen/team/ini79za7jvbjokrf1dup.jpg',
                'created_at' => '2024-03-01',
                'password_hash' => $defaultPasswordHash
            ],
            [
                'id' => 5,
                'full_name' => 'Daniel Ifeoluwa',
                'username' => 'daniel.ifeoluwa',
                'email' => 'daniel.ifeoluwa@falhen.com',
                'role' => 'Staff',
                'designation' => 'Head of Creative Services',
                'currency' => 'NGN',
                'base_salary' => 260000,
                'allowances' => 20000,
                'deductions' => 10000,
                'bank_name' => 'First Bank of Nigeria',
                'account_number' => '3087654321',
                'account_name' => 'Daniel Ifeoluwa',
                'raenest_email' => 'daniel.ifeoluwa@falhen.com',
                'raenest_id' => 'RAE-DIFE-05',
                'lemfi_tag' => '@danielife',
                'taptap_account' => '03087654321',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714147/falhen/team/xba4ep38ewfdq3chfx1h.jpg',
                'created_at' => '2024-03-10',
                'password_hash' => $defaultPasswordHash
            ],
            [
                'id' => 6,
                'full_name' => 'Victoria Opemipo',
                'username' => 'victoria.opemipo',
                'email' => 'victoria.opemipo@falhen.com',
                'role' => 'Content Editor',
                'designation' => 'Social Media Manager',
                'currency' => 'NGN',
                'base_salary' => 220000,
                'allowances' => 20000,
                'deductions' => 10000,
                'bank_name' => 'Stanbic IBTC Bank',
                'account_number' => '0034567890',
                'account_name' => 'Victoria Opemipo',
                'raenest_email' => 'victoria.opemipo@falhen.com',
                'raenest_id' => 'RAE-VOPE-06',
                'lemfi_tag' => '@victoriaop',
                'taptap_account' => '00034567890',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714208/falhen/team/ri0fc0rdmjfvyzx1lihn.jpg',
                'created_at' => '2024-03-20',
                'password_hash' => $defaultPasswordHash
            ],
            [
                'id' => 7,
                'full_name' => 'Micheal Otuwho',
                'username' => 'micheal.otuwho',
                'email' => 'micheal.otuwho@falhen.com',
                'role' => 'Content Editor',
                'designation' => 'Content Manager',
                'currency' => 'NGN',
                'base_salary' => 220000,
                'allowances' => 20000,
                'deductions' => 10000,
                'bank_name' => 'Kuda Microfinance Bank',
                'account_number' => '2001234567',
                'account_name' => 'Micheal Otuwho',
                'raenest_email' => 'micheal.otuwho@falhen.com',
                'raenest_id' => 'RAE-MOTU-07',
                'lemfi_tag' => '@michealotu',
                'taptap_account' => '02001234567',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786713917/falhen/team/z0hyfbfy0z2g5m6q2t6f.jpg',
                'created_at' => '2024-04-18',
                'password_hash' => $defaultPasswordHash
            ],
            [
                'id' => 8,
                'full_name' => 'Ligali Oluwatosin',
                'username' => 'ligali.oluwatosin',
                'email' => 'ligali.oluwatosin@falhen.com',
                'role' => 'IT Administrator',
                'designation' => 'IT Support Specialist',
                'currency' => 'NGN',
                'base_salary' => 120000,
                'allowances' => 20000,
                'deductions' => 10000,
                'bank_name' => 'Zenith Bank PLC',
                'account_number' => '2089123456',
                'account_name' => 'Ligali Oluwatosin',
                'raenest_email' => 'ligali.oluwatosin@falhen.com',
                'raenest_id' => 'RAE-TLIG-08',
                'lemfi_tag' => '@tosinligali',
                'taptap_account' => '02089123456',
                'status' => 'active',
                'avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786753671/falhen/team/sptg6oyc6wudqirgzqxc.png',
                'created_at' => '2024-05-01',
                'password_hash' => $defaultPasswordHash
            ]
        ];

        $settings['staff_accounts'] = array_values($items);
        saveSiteSettings($settings);
    }

    // Normalize and auto-populate designation, real salary, and banking details for existing records
    $modified = false;
    foreach ($items as $idx => &$it) {
        $fn = $it['full_name'] ?? '';
        $fnLower = strtolower($fn);
        $currRole = $it['role'] ?? 'Staff';

        if (!isset($it['currency']) || empty($it['currency'])) {
            $it['currency'] = 'NGN';
            $modified = true;
        }

        // Auto-fix specific key personnel
        if (strpos($fnLower, 'henry') !== false) {
            if (empty($it['designation']) || $it['designation'] === 'Super Admin') {
                $it['designation'] = 'Creative Director & Founder';
                $modified = true;
            }
            if (!in_array($it['role'] ?? '', ['Owner / Super Admin', 'Super Admin'], true)) {
                $it['role'] = 'Owner / Super Admin';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '' || (($it['currency'] ?? '') === 'USD' && (float) ($it['deductions'] ?? 0) > 500)) {
                $it['base_salary'] = 2700;
                $it['allowances'] = 100;
                $it['deductions'] = 200;
                $it['currency'] = 'USD';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'Zenith Bank PLC';
                $it['account_number'] = '1012345678';
                $it['account_name'] = 'Henry Falonipe';
                $it['raenest_email'] = 'henry.falonipe@falhen.com';
                $it['raenest_id'] = 'RAE-HFAL-01';
                $it['lemfi_tag'] = '@henryfalhen';
                $it['taptap_account'] = '01012345678';
                $modified = true;
            }
        } elseif (strpos($fnLower, 'kingsley') !== false) {
            if (empty($it['designation'])) {
                $it['designation'] = 'Operations Specialist';
                $modified = true;
            }
            if (!in_array($it['role'], $knownAccessRoles, true)) {
                $it['role'] = 'Production Manager';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 350000;
                $it['allowances'] = 30000;
                $it['deductions'] = 15000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'Guaranty Trust Bank (GTBank)';
                $it['account_number'] = '0123456789';
                $it['account_name'] = 'Kingsley Falonipe';
                $it['raenest_email'] = 'kingsley.falonipe@falhen.com';
                $it['raenest_id'] = 'RAE-KFAL-02';
                $it['lemfi_tag'] = '@kingsleyfalhen';
                $it['taptap_account'] = '01023456789';
                $modified = true;
            }
        } elseif (strpos($fnLower, 'lisa') !== false) {
            if (empty($it['designation'])) {
                $it['designation'] = 'Head of Marketing & Client Partnerships';
                $modified = true;
            }
            if (!in_array($it['role'], $knownAccessRoles, true)) {
                $it['role'] = 'Content Editor';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 280000;
                $it['allowances'] = 25000;
                $it['deductions'] = 12000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'Access Bank PLC';
                $it['account_number'] = '0691234567';
                $it['account_name'] = 'Lisa Okoli';
                $it['raenest_email'] = 'lisa.okoli@falhen.com';
                $it['raenest_id'] = 'RAE-LOKO-03';
                $it['lemfi_tag'] = '@lisaokoli';
                $it['taptap_account'] = '01069123456';
                $modified = true;
            }
        } elseif (strpos($fnLower, 'mojisola') !== false) {
            if (empty($it['designation'])) {
                $it['designation'] = 'Resource & HR Manager';
                $modified = true;
            }
            if (!in_array($it['role'], $knownAccessRoles, true)) {
                $it['role'] = 'HR Manager';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 300000;
                $it['allowances'] = 25000;
                $it['deductions'] = 15000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'United Bank for Africa (UBA)';
                $it['account_number'] = '2098765432';
                $it['account_name'] = 'Mojisola Emjay';
                $it['raenest_email'] = 'mojisola.emjay@falhen.com';
                $it['raenest_id'] = 'RAE-MEMJ-04';
                $it['lemfi_tag'] = '@mojisolaemjay';
                $it['taptap_account'] = '02098765432';
                $modified = true;
            }
        } elseif (strpos($fnLower, 'daniel') !== false || strpos($fnLower, 'ifeoluwa') !== false) {
            if (empty($it['designation']) || $it['designation'] === 'Staff') {
                $it['designation'] = 'Head of Creative Services';
                $modified = true;
            }
            if (!in_array($it['role'], $knownAccessRoles, true)) {
                $it['role'] = 'Staff';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 260000;
                $it['allowances'] = 20000;
                $it['deductions'] = 10000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'First Bank of Nigeria';
                $it['account_number'] = '3087654321';
                $it['account_name'] = 'Daniel Ifeoluwa';
                $it['raenest_email'] = 'daniel.ifeoluwa@falhen.com';
                $it['raenest_id'] = 'RAE-DIFE-05';
                $it['lemfi_tag'] = '@danielife';
                $it['taptap_account'] = '03087654321';
                $modified = true;
            }
        } elseif (strpos($fnLower, 'victoria') !== false) {
            if (empty($it['designation'])) {
                $it['designation'] = 'Social Media Manager';
                $modified = true;
            }
            if (!in_array($it['role'], $knownAccessRoles, true)) {
                $it['role'] = 'Content Editor';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 220000;
                $it['allowances'] = 20000;
                $it['deductions'] = 10000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'Stanbic IBTC Bank';
                $it['account_number'] = '0034567890';
                $it['account_name'] = 'Victoria Opemipo';
                $it['raenest_email'] = 'victoria.opemipo@falhen.com';
                $it['raenest_id'] = 'RAE-VOPE-06';
                $it['lemfi_tag'] = '@victoriaop';
                $it['taptap_account'] = '00034567890';
                $modified = true;
            }
        } elseif (strpos($fnLower, 'micheal') !== false || strpos($fnLower, 'otuwho') !== false) {
            if (empty($it['designation'])) {
                $it['designation'] = 'Content Manager';
                $modified = true;
            }
            if (!in_array($it['role'], $knownAccessRoles, true)) {
                $it['role'] = 'Content Editor';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 220000;
                $it['allowances'] = 20000;
                $it['deductions'] = 10000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'Kuda Microfinance Bank';
                $it['account_number'] = '2001234567';
                $it['account_name'] = 'Micheal Otuwho';
                $it['raenest_email'] = 'micheal.otuwho@falhen.com';
                $it['raenest_id'] = 'RAE-MOTU-07';
                $it['lemfi_tag'] = '@michealotu';
                $it['taptap_account'] = '02001234567';
                $modified = true;
            }
        } elseif (strpos($fnLower, 'ligali') !== false || strpos($fnLower, 'oluwatosin') !== false) {
            if (empty($it['designation']) || $it['designation'] === 'Super Admin') {
                $it['designation'] = 'IT Support Specialist';
                $modified = true;
            }
            if (!in_array($it['role'] ?? '', ['IT Administrator', 'IT Manager'], true)) {
                $it['role'] = 'IT Administrator';
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 120000;
                $it['allowances'] = 20000;
                $it['deductions'] = 10000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'Zenith Bank PLC';
                $it['account_number'] = '2089123456';
                $it['account_name'] = 'Ligali Oluwatosin';
                $it['raenest_email'] = 'ligali.oluwatosin@falhen.com';
                $it['raenest_id'] = 'RAE-TLIG-08';
                $it['lemfi_tag'] = '@tosinligali';
                $it['taptap_account'] = '02089123456';
                $modified = true;
            }
        } else {
            if (empty($it['designation'])) {
                if (!in_array($currRole, $knownAccessRoles, true)) {
                    $it['designation'] = $currRole;
                    $it['role'] = 'Staff';
                } else {
                    $it['designation'] = $currRole;
                }
                $modified = true;
            }
            if (!isset($it['base_salary']) || $it['base_salary'] === '') {
                $it['base_salary'] = 250000;
                $it['allowances'] = 20000;
                $it['deductions'] = 10000;
                $it['currency'] = $it['currency'] ?? 'NGN';
                $modified = true;
            }
            if (empty($it['bank_name'])) {
                $it['bank_name'] = 'Zenith Bank PLC';
                $it['account_number'] = '10' . rand(10000000, 99999999);
                $it['account_name'] = $fn;
                $it['raenest_email'] = $it['email'] ?? '';
                $it['raenest_id'] = 'RAE-STAFF-' . rand(10, 99);
                $it['lemfi_tag'] = '@' . strtolower(str_replace(' ', '', $fn));
                $it['taptap_account'] = $it['account_number'];
                $modified = true;
            }
        }
    }
    unset($it);

    // Synchronize staff compensation and currency with active onboarding offer letters
    $allOnboarding = $settings['user_onboarding'] ?? [];
    if (!empty($allOnboarding) && is_array($allOnboarding)) {
        foreach ($items as &$it) {
            $uLower = strtolower($it['username'] ?? '');
            $onb = $allOnboarding[$uLower] ?? ($uLower === 'admin' ? ($allOnboarding['henry.falonipe'] ?? null) : null);
            if ($onb && (!empty($onb['offer_letter']['issued']) || in_array($onb['offer_letter']['status'] ?? '', ['Issued', 'Accepted', 'Approved'], true))) {
                $off = $onb['offer_letter'];
                $rawBase = (float) str_replace(',', '', preg_replace('/^[₦$€£\s]+/u', '', $off['base_salary'] ?? '0'));
                $rawTech = (float) str_replace(',', '', preg_replace('/^[₦$€£\s]+/u', '', $off['tech_allowance'] ?? '0'));
                $rawWell = (float) str_replace(',', '', preg_replace('/^[₦$€£\s]+/u', '', $off['wellness_allowance'] ?? '0'));
                $offCurr = $off['currency'] ?? ($it['currency'] ?? 'NGN');

                if ($rawBase > 0) {
                    $it['base_salary'] = $rawBase;
                    $it['allowances'] = $rawTech;
                    $it['deductions'] = $rawWell;
                    $it['currency'] = $offCurr;
                    if (!empty($off['job_title'])) {
                        $it['designation'] = $off['job_title'];
                    }
                    $modified = true;
                }
            }
        }
        unset($it);
    }

    // Fallback sync of initial avatars from Team (Content) menu if empty
    $teamMembers = getTeamMembers();
    $teamAvatarMap = [];
    foreach ($teamMembers as $tm) {
        if (!empty($tm['name']) && !empty($tm['image'])) {
            $fullNameLower = strtolower(trim($tm['name']));
            $firstNameLower = strtolower(explode(' ', trim($tm['name']))[0]);

            $teamAvatarMap[$fullNameLower] = $tm['image'];
            if (!isset($teamAvatarMap[$firstNameLower])) {
                $teamAvatarMap[$firstNameLower] = $tm['image'];
            }
        }
    }

    $keyed = [];
    $modified = false;
    foreach ($items as $idx => $item) {
        $id = (int) ($item['id'] ?? 0);
        $nameLower = strtolower(trim($item['full_name'] ?? ''));
        $firstNameLower = strtolower(explode(' ', $nameLower)[0]);

        if (empty($item['avatar'])) {
            $syncedAvatar = $teamAvatarMap[$nameLower] ?? ($teamAvatarMap[$firstNameLower] ?? '');
            if (!empty($syncedAvatar)) {
                $item['avatar'] = $syncedAvatar;
                $items[$idx]['avatar'] = $syncedAvatar;
                $modified = true;
            }
        }
    }

    // Hydrate alt_email and status from MySQL admin_users so admin edit forms and profiles stay strictly in sync
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                $dbRows = $pdo->query("SELECT username, email, alt_email, status FROM `admin_users`")->fetchAll(PDO::FETCH_ASSOC);
                $dbByEmail = [];
                $dbByUser = [];
                foreach ($dbRows as $dr) {
                    $dEm = strtolower(trim((string) ($dr['email'] ?? '')));
                    $dUs = strtolower(trim((string) ($dr['username'] ?? '')));
                    if ($dEm !== '') $dbByEmail[$dEm] = $dr;
                    if ($dUs !== '') $dbByUser[$dUs] = $dr;
                }
                foreach ($items as $idx => &$item) {
                    $iEm = strtolower(trim((string) ($item['email'] ?? '')));
                    $iUs = strtolower(trim((string) ($item['username'] ?? '')));
                    $matchDr = $dbByEmail[$iEm] ?? ($dbByUser[$iUs] ?? null);
                    if ($matchDr) {
                        $dbAlt = trim((string) ($matchDr['alt_email'] ?? ''));
                        $currAlt = trim((string) ($item['alt_email'] ?? ''));
                        if ($dbAlt !== '' && ($currAlt === '' || str_ends_with(strtolower($currAlt), '@falhen.com'))) {
                            $item['alt_email'] = $dbAlt;
                            $modified = true;
                        }
                    }
                }
                unset($item);
            } catch (Exception $e) {
            }
        }
    }

    foreach ($items as $item) {
        $id = (int) ($item['id'] ?? 0);
        if ($id > 0) {
            $keyed[$id] = $item;
        } else if (!empty($item['username'])) {
            $keyed[$item['username']] = $item;
        }
    }

    if ($modified) {
        $settings['staff_accounts'] = array_values($items);
        saveSiteSettings($settings);
    }

    return $keyed;
}

/**
 * Get Staff Account By ID
 */
function getStaffAccountById($id)
{
    $repo = getStaffAccountsRepo();
    $id = (int) $id;
    return $repo[$id] ?? null;
}

/**
 * Get Staff Account By Username
 */
function getStaffAccountByUsername($username)
{
    $repo = getStaffAccountsRepo();
    $uLower = strtolower(trim((string) $username));
    if ($uLower === '')
        return null;

    $uClean = preg_replace('/[^a-z0-9]/', '', $uLower);
    $matched = null;

    foreach ($repo as $st) {
        $stUser = strtolower(trim($st['username'] ?? ''));
        $stEmail = strtolower(trim($st['email'] ?? ''));
        $stFullName = strtolower(trim($st['full_name'] ?? ''));

        $stUserClean = preg_replace('/[^a-z0-9]/', '', $stUser);
        $stNameClean = preg_replace('/[^a-z0-9]/', '', $stFullName);

        // Check reverse names (e.g. oluwatosin.ligali vs ligali.oluwatosin)
        $parts = explode('.', $stUser);
        $stRevClean = (count($parts) === 2) ? ($parts[1] . $parts[0]) : '';

        if ($uLower === $stUser || $uLower === $stEmail || $uClean === $stUserClean || $uClean === $stNameClean || (!empty($stRevClean) && $uClean === $stRevClean)) {
            if ($matched === null) {
                $matched = $st;
            } else {
                foreach ($st as $k => $v) {
                    if ($v !== null && $v !== '') {
                        $matched[$k] = $v;
                    }
                }
            }
        }
    }
    return $matched;
}

/**
 * Update Staff Account Details By Username or Email
 */
function saveStaffAccountByUsername($username, $data)
{
    $settings = getSiteSettings();
    $items = $settings['staff_accounts'] ?? getStaffAccountsRepo();
    $updated = false;

    $uLower = strtolower(trim((string) $username));
    $uClean = preg_replace('/[^a-z0-9]/', '', $uLower);
    $matchedFullName = '';

    foreach ($items as &$st) {
        $stUser = strtolower(trim($st['username'] ?? ''));
        $stEmail = strtolower(trim($st['email'] ?? ''));
        $stFullName = strtolower(trim($st['full_name'] ?? ''));
        $stUserClean = preg_replace('/[^a-z0-9]/', '', $stUser);
        $stNameClean = preg_replace('/[^a-z0-9]/', '', $stFullName);

        $isMatch = ($uLower === $stUser || $uLower === $stEmail || ($uClean !== '' && ($uClean === $stUserClean || $uClean === $stNameClean)));
        if ($uLower === 'admin' && (strpos($stFullName, 'henry') !== false || $stUser === 'admin' || $stEmail === 'admin@falhen.com')) {
            $isMatch = true;
        }

        if ($isMatch) {
            foreach ($data as $k => $v) {
                if ($v !== null) {
                    $st[$k] = $v;
                }
            }
            if (!empty($st['full_name'])) {
                $matchedFullName = $st['full_name'];
            }
            $updated = true;
        }
    }
    unset($st);

    if ($updated) {
        // Sync avatar photo to team_items and team_members array if present
        if (!empty($data['avatar'])) {
            $targetNameLower = strtolower(trim($matchedFullName ?: $username));
            $targetUserLower = strtolower(trim($username));

            foreach (['team_items', 'team_members'] as $teamKey) {
                if (isset($settings[$teamKey]) && is_array($settings[$teamKey])) {
                    foreach ($settings[$teamKey] as &$tm) {
                        $tmNameLower = strtolower(trim($tm['name'] ?? ''));
                        if (!empty($tmNameLower) && ($tmNameLower === $targetNameLower || $tmNameLower === $targetUserLower || strpos($targetNameLower, $tmNameLower) !== false || strpos($tmNameLower, $targetNameLower) !== false)) {
                            $tm['image'] = $data['avatar'];
                        }
                    }
                    unset($tm);
                }
            }
        }

        $settings['staff_accounts'] = array_values($items);
        saveSiteSettings($settings);
    }
    return $updated;
}

/**
 * Generate 6-Digit Activation Code for Staff Account
 */
function generateStaffActivationCode()
{
    return sprintf("%06d", mt_rand(100000, 999999));
}

/**
 * Activate Staff Account with 6-Digit Code
 */
function activateStaffAccountWithCode($emailOrUser, $submittedCode)
{
    $settings = getSiteSettings();
    $items = $settings['staff_accounts'] ?? getStaffAccountsRepo();
    $activated = false;

    $inputLower = strtolower(trim($emailOrUser));
    $cleanCode = trim($submittedCode);

    foreach ($items as &$st) {
        $uName = strtolower($st['username'] ?? '');
        $uEmail = strtolower($st['email'] ?? '');
        if ($inputLower === $uName || $inputLower === $uEmail) {
            $expectedCode = trim((string)($st['activation_code'] ?? ''));
            $isPendingActivation = (($st['status'] ?? '') === 'pending_activation' || ($st['activation_status'] ?? '') === 'pending' || !empty($expectedCode));
            if ($isPendingActivation && !empty($expectedCode) && hash_equals((string)$expectedCode, (string)$cleanCode)) {
                $st['status'] = 'active';
                $st['activation_status'] = 'activated';
                $st['activation_code'] = '';
                $st['activated_at'] = date('Y-m-d H:i:s');
                $activated = true;
                break;
            }
        }
    }
    unset($st);

    if ($activated) {
        $settings['staff_accounts'] = $items;
        saveSiteSettings($settings);
    }
    return $activated;
}

/**
 * Mask Email Address for Security (e.g. j***n@gmail.com)
 */
function maskEmailForDisplay($email)
{
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $email;
    }
    $parts = explode('@', $email);
    $name = $parts[0];
    $domain = $parts[1];
    $len = strlen($name);
    if ($len <= 2) {
        $maskedName = substr($name, 0, 1) . '*';
    } else {
        $maskedName = substr($name, 0, 1) . str_repeat('*', min(5, $len - 2)) . substr($name, -1);
    }
    return $maskedName . '@' . $domain;
}

/**
 * Canonical Account Resolver across MySQL admin_users and settings.json staff_accounts.
 * Enforces strict @falhen.com firstname.lastname format (plus Henry Falonipe multi-mail
 * and Ligali Oluwatosin IT alias). Rejects @falhenmedia.com and non-Henry firstname@falhen.com.
 * When $allowAltEmailForRecovery is true, also resolves registered alt_email for recovery flows.
 */
function findStaffAccountByIdentifier($input, $allowAltEmailForRecovery = false)
{
    $norm = strtolower(trim((string) $input));
    if ($norm === '') {
        return null;
    }

    $henryEmails = ['henry.falonipe@falhen.com', 'henry@falhen.com', 'admin@falhen.com', 'info@falhen.com'];
    $henryUsernames = ['henry.falonipe', 'henry', 'admin'];
    $ligaliEmails = ['ligali.oluwatosin@falhen.com', 'oluwatosin.ligali@falhen.com'];
    $ligaliUsernames = ['ligali.oluwatosin', 'oluwatosin.ligali'];

    $isEmailInput = str_contains($norm, '@');
    if ($isEmailInput) {
        $parts = explode('@', $norm);
        if (count($parts) !== 2) {
            return null;
        }
        $domain = $parts[1];
        // Strictly reject legacy falhenmedia.com domain
        if ($domain === 'falhenmedia.com') {
            return null;
        }
        if ($domain === 'falhen.com') {
            // Strictly reject non-Henry firstname@falhen.com
            if (!isValidCorporateFalhenEmail($norm)) {
                return null;
            }
        } else {
            // External domains only permitted for recovery via registered alt_email
            if (!$allowAltEmailForRecovery) {
                return null;
            }
        }
    }

    $isHenryQuery = in_array($norm, $henryEmails, true) || in_array($norm, $henryUsernames, true);
    $isLigaliQuery = in_array($norm, $ligaliEmails, true) || in_array($norm, $ligaliUsernames, true);

    $dbRow = null;
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                if ($isHenryQuery) {
                    $stmt = $pdo->prepare("SELECT * FROM `admin_users` WHERE LOWER(`email`) IN ('henry.falonipe@falhen.com','henry@falhen.com','admin@falhen.com','info@falhen.com') OR LOWER(`username`) IN ('henry.falonipe','henry','admin') ORDER BY (LOWER(`email`) = ?) DESC, (LOWER(`email`) = 'henry.falonipe@falhen.com') DESC, `is_owner` DESC, `id` DESC LIMIT 1");
                    $stmt->execute([$norm]);
                    $dbRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } elseif ($isLigaliQuery) {
                    $stmt = $pdo->prepare("SELECT * FROM `admin_users` WHERE LOWER(`email`) IN ('ligali.oluwatosin@falhen.com','oluwatosin.ligali@falhen.com') OR LOWER(`username`) IN ('ligali.oluwatosin','oluwatosin.ligali') ORDER BY `id` ASC LIMIT 1");
                    $stmt->execute();
                    $dbRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } elseif ($allowAltEmailForRecovery) {
                    $stmt = $pdo->prepare("SELECT * FROM `admin_users` WHERE LOWER(`email`) = ? OR LOWER(`username`) = ? OR LOWER(`alt_email`) = ? LIMIT 1");
                    $stmt->execute([$norm, $norm, $norm]);
                    $dbRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                } else {
                    $stmt = $pdo->prepare("SELECT * FROM `admin_users` WHERE LOWER(`email`) = ? OR LOWER(`username`) = ? LIMIT 1");
                    $stmt->execute([$norm, $norm]);
                    $dbRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            } catch (Exception $e) {
            }
        }
    }

    // Reject DB row if it carries legacy falhenmedia.com email
    if ($dbRow && str_ends_with(strtolower(trim((string) ($dbRow['email'] ?? ''))), '@falhenmedia.com')) {
        $dbRow = null;
    }

    $staffRow = null;
    $repo = getStaffAccountsRepo();
    foreach ($repo as $st) {
        $stEmail = strtolower(trim((string) ($st['email'] ?? '')));
        $stUser = strtolower(trim((string) ($st['username'] ?? '')));
        $stAlt = strtolower(trim((string) ($st['alt_email'] ?? $st['alternative_email'] ?? '')));

        if (str_ends_with($stEmail, '@falhenmedia.com')) {
            continue;
        }

        $matched = false;
        if ($isHenryQuery && (in_array($stEmail, $henryEmails, true) || in_array($stUser, $henryUsernames, true) || !empty($st['is_owner']))) {
            $matched = true;
        } elseif ($isLigaliQuery && (in_array($stEmail, $ligaliEmails, true) || in_array($stUser, $ligaliUsernames, true))) {
            $matched = true;
        } elseif ($stEmail === $norm && isValidCorporateFalhenEmail($stEmail)) {
            $matched = true;
        } elseif (!$isEmailInput && $stUser !== '' && $stUser === $norm) {
            $matched = true;
        } elseif ($allowAltEmailForRecovery && $stAlt !== '' && $stAlt === $norm) {
            $matched = true;
        } elseif ($dbRow && (($stUser !== '' && $stUser === strtolower(trim((string) ($dbRow['username'] ?? '')))) || ($stEmail !== '' && $stEmail === strtolower(trim((string) ($dbRow['email'] ?? '')))))) {
            $matched = true;
        }

        if ($matched) {
            $staffRow = $st;
            break;
        }
    }

    // If matched only in staffRow, try resolving matching DB row by canonical email/username
    if ($staffRow && !$dbRow && function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM `admin_users` WHERE LOWER(`email`) = ? OR LOWER(`username`) = ? LIMIT 1");
                $stmt->execute([strtolower(trim((string) ($staffRow['email'] ?? ''))), strtolower(trim((string) ($staffRow['username'] ?? '')))]);
                $candidate = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($candidate && !str_ends_with(strtolower(trim((string) ($candidate['email'] ?? ''))), '@falhenmedia.com')) {
                    $dbRow = $candidate;
                }
            } catch (Exception $e) {
            }
        }
    }

    if (!$dbRow && !$staffRow) {
        return null;
    }

    $unified = [];
    if (is_array($staffRow)) {
        $unified = $staffRow;
    }
    if (is_array($dbRow)) {
        foreach ($dbRow as $k => $v) {
            if ($v !== null && $v !== '') {
                $unified[$k] = $v;
            }
        }
    }

    // Preserve critical fields cleanly across both stores
    $unified['id'] = $dbRow['id'] ?? $staffRow['id'] ?? 0;
    $unified['username'] = $dbRow['username'] ?? $staffRow['username'] ?? '';
    $unified['email'] = $dbRow['email'] ?? $staffRow['email'] ?? '';
    $unified['full_name'] = !empty($staffRow['full_name']) ? $staffRow['full_name'] : ($dbRow['full_name'] ?? $unified['username']);
    $unified['role'] = !empty($staffRow['role']) ? $staffRow['role'] : ($dbRow['role'] ?? 'Staff');
    $unified['status'] = !empty($dbRow['status']) ? $dbRow['status'] : ($staffRow['status'] ?? 'active');
    $unified['avatar'] = !empty($staffRow['avatar']) ? $staffRow['avatar'] : ($dbRow['avatar'] ?? '');
    $unified['alt_email'] = !empty($staffRow['alt_email'])
        ? $staffRow['alt_email']
        : (!empty($staffRow['alternative_email']) ? $staffRow['alternative_email'] : ($dbRow['alt_email'] ?? ''));
    $unified['password_hash'] = !empty($dbRow['password_hash'])
        ? $dbRow['password_hash']
        : ($staffRow['password_hash'] ?? '');
    $unified['is_owner'] = (!empty($dbRow['is_owner']) || !empty($staffRow['is_owner']) || isOwnerUser($unified['email'], $unified['username'])) ? 1 : 0;

    // Enforce single authoritative password hash per account (MySQL admin_users is authoritative;
    // if settings.json or admin_profile carries a stale divergent hash, auto-overwrite them with the authoritative hash)
    if (!empty($unified['password_hash'])) {
        if (!empty($staffRow['password_hash']) && $staffRow['password_hash'] !== $unified['password_hash']) {
            syncStaffPasswordAcrossStores($unified['email'], $unified['username'], (string) $unified['password_hash']);
        } elseif ($unified['is_owner']) {
            $adminProf = getAdminUserProfile();
            if (!empty($adminProf['password_hash']) && $adminProf['password_hash'] !== $unified['password_hash']) {
                syncStaffPasswordAcrossStores($unified['email'], $unified['username'], (string) $unified['password_hash']);
            }
        }
    } elseif ($unified['is_owner']) {
        $adminProf = getAdminUserProfile();
        if (!empty($adminProf['password_hash'])) {
            $unified['password_hash'] = (string) $adminProf['password_hash'];
        }
    }
    $unified['_alt_password_hashes'] = [];

    // Final corporate email sanity check
    if (!empty($unified['email']) && !isValidCorporateFalhenEmail($unified['email'])) {
        return null;
    }

    return $unified;
}

/**
 * Synchronize a user's password hash across MySQL admin_users, settings.json staff_accounts,
 * and admin_profile (for Owner) so one password works everywhere across main domain & subdomains.
 */
function syncStaffPasswordAcrossStores($email, $username, $newPasswordHash)
{
    $newPasswordHash = (string) $newPasswordHash;
    if ($newPasswordHash === '') {
        return false;
    }

    $emailLower = strtolower(trim((string) $email));
    $userLower = strtolower(trim((string) $username));
    $isOwner = isOwnerUser($emailLower, $userLower);

    $henryEmails = ['henry.falonipe@falhen.com', 'henry@falhen.com', 'admin@falhen.com', 'info@falhen.com'];
    $henryUsers = ['henry.falonipe', 'henry', 'admin'];
    $ligaliEmails = ['ligali.oluwatosin@falhen.com', 'oluwatosin.ligali@falhen.com'];
    $ligaliUsers = ['ligali.oluwatosin', 'oluwatosin.ligali'];
    $isLigali = in_array($emailLower, $ligaliEmails, true) || in_array($userLower, $ligaliUsers, true);

    // 1. Update settings.json staff_accounts
    $settings = getSiteSettings();
    $items = $settings['staff_accounts'] ?? array_values(getStaffAccountsRepo());
    $matchedRecord = null;
    $staffModified = false;

    foreach ($items as &$st) {
        $stE = strtolower(trim((string) ($st['email'] ?? '')));
        $stU = strtolower(trim((string) ($st['username'] ?? '')));
        $hit = ($emailLower !== '' && $stE === $emailLower)
            || ($userLower !== '' && $stU === $userLower)
            || ($isOwner && (in_array($stE, $henryEmails, true) || in_array($stU, $henryUsers, true) || !empty($st['is_owner'])))
            || ($isLigali && (in_array($stE, $ligaliEmails, true) || in_array($stU, $ligaliUsers, true)));

        if ($hit) {
            $st['password_hash'] = $newPasswordHash;
            $matchedRecord = $st;
            $staffModified = true;
        }
    }
    unset($st);

    if ($staffModified) {
        $settings['staff_accounts'] = array_values($items);
        saveSiteSettings($settings);
    }

    // 2. Update admin_profile if Owner / Henry
    if ($isOwner && function_exists('saveAdminUserProfile')) {
        saveAdminUserProfile(['password_hash' => $newPasswordHash]);
    }

    // 3. Update or upsert MySQL admin_users
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                $canonicalEmail = $matchedRecord['email'] ?? ($emailLower !== '' ? $emailLower : ($userLower . '@falhen.com'));
                $canonicalUser = $matchedRecord['username'] ?? ($userLower !== '' ? $userLower : explode('@', $canonicalEmail)[0]);
                $canonicalName = $matchedRecord['full_name'] ?? ucwords(str_replace('.', ' ', $canonicalUser));
                $canonicalRole = $matchedRecord['role'] ?? ($isOwner ? 'Owner / Super Admin' : 'Staff');
                $canonicalAlt = $matchedRecord['alt_email'] ?? ($isOwner ? 'henry@falhen.com' : null);
                $canonicalStatus = in_array($matchedRecord['status'] ?? 'active', ['active', 'pending_activation', 'suspended'], true)
                    ? $matchedRecord['status']
                    : 'active';

                if ($isOwner) {
                    $uStmt = $pdo->prepare("UPDATE `admin_users` SET `password_hash` = ? WHERE LOWER(`username`) IN ('henry.falonipe','henry','admin') OR LOWER(`email`) IN ('henry.falonipe@falhen.com','henry@falhen.com','admin@falhen.com','info@falhen.com')");
                    $uStmt->execute([$newPasswordHash]);
                } else {
                    $uStmt = $pdo->prepare("UPDATE `admin_users` SET `password_hash` = ? WHERE LOWER(`email`) = ? OR LOWER(`username`) = ?");
                    $uStmt->execute([$newPasswordHash, strtolower($canonicalEmail), strtolower($canonicalUser)]);
                }

                if ($uStmt->rowCount() === 0 && isValidCorporateFalhenEmail($canonicalEmail)) {
                    $insStmt = $pdo->prepare("INSERT INTO `admin_users` (`username`, `email`, `alt_email`, `password_hash`, `full_name`, `role`, `is_owner`, `status`)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE `password_hash` = VALUES(`password_hash`)");
                    $insStmt->execute([
                        $canonicalUser,
                        strtolower($canonicalEmail),
                        $canonicalAlt,
                        $newPasswordHash,
                        $canonicalName,
                        $canonicalRole,
                        $isOwner ? 1 : 0,
                        $canonicalStatus
                    ]);
                }
            } catch (Exception $e) {
                error_log('syncStaffPasswordAcrossStores DB sync error: ' . $e->getMessage());
            }
        }
    }

    return true;
}

/**
 * Synchronize Team (Content) Roster & Staff Accounts (plus MySQL admin_users)
 * Restricted to Super Admin, IT Manager/Administrator, and HR Manager unless $allowSystemBypass is true.
 */
function syncTeamAndStaffAccounts($allowSystemBypass = false)
{
    if (!$allowSystemBypass && !canManageStaffAccounts()) {
        return [
            'added' => 0,
            'updated' => 0,
            'error' => 'Unauthorized: Only Super Admin, IT Manager, and HR Manager can sync team accounts.'
        ];
    }

    $teamMembers = array_values(getTeamMembers());
    $staffAccounts = getStaffAccountsRepo();

    $addedCount = 0;
    $updatedCount = 0;

    $mapDesignationToRbacRole = function ($designation, $fullName = '') {
        $d = strtolower(trim((string) $designation));
        $n = strtolower(trim((string) $fullName));
        if (str_contains($n, 'henry') || str_contains($d, 'creative director') || str_contains($d, 'founder') || str_contains($d, 'owner')) {
            return 'Owner / Super Admin';
        }
        if (str_contains($n, 'ligali') || str_contains($n, 'oluwatosin') || str_contains($d, 'it support') || str_contains($d, 'it admin') || str_contains($d, 'it manager') || $d === 'it') {
            return 'IT Administrator';
        }
        if (str_contains($d, 'operations specialist') || str_contains($d, 'production')) {
            return 'Production Manager';
        }
        if (str_contains($d, 'hr manager') || str_contains($d, 'human resource') || str_contains($d, 'talent manager')) {
            return 'HR Manager';
        }
        if (str_contains($d, 'head of marketing') || str_contains($d, 'marketing') || str_contains($d, 'social media') || str_contains($d, 'content manager') || str_contains($d, 'editor')) {
            return 'Content Editor';
        }
        if (str_contains($d, 'graphics designer') || str_contains($d, 'graphic')) {
            return 'Staff';
        }
        return 'Staff';
    };

    $buildCanonicalSlug = function ($fullName) {
        $clean = strtolower(trim((string) $fullName));
        $parts = preg_split('/\s+/', preg_replace('/[^a-z0-9\s-]/', '', $clean));
        $parts = array_values(array_filter($parts));
        if (count($parts) >= 2) {
            return $parts[0] . '.' . $parts[1];
        }
        return $parts[0] ?? 'staff.member';
    };

    // Pass 1: Eradicate any legacy @falhenmedia.com or non-Henry firstname@falhen.com emails
    foreach ($staffAccounts as $stKey => &$st) {
        $stName = trim((string) ($st['full_name'] ?? ''));
        $stEmail = strtolower(trim((string) ($st['email'] ?? '')));
        $stUser = strtolower(trim((string) ($st['username'] ?? '')));
        $isHenry = isOwnerUser($stEmail, $stUser) || str_contains(strtolower($stName), 'henry');

        if ($stName !== '') {
            $canonicalUser = $buildCanonicalSlug($stName);
            $canonicalEmail = $canonicalUser . '@falhen.com';

            if ($isHenry) {
                $st['is_owner'] = 1;
                if (empty($stEmail) || str_ends_with($stEmail, '@falhenmedia.com') || !isValidCorporateFalhenEmail($stEmail)) {
                    $st['email'] = 'henry.falonipe@falhen.com';
                    $updatedCount++;
                }
                if (empty($stUser)) {
                    $st['username'] = 'henry.falonipe';
                    $updatedCount++;
                }
            } else {
                $needsEmailMigration = empty($stEmail)
                    || str_ends_with($stEmail, '@falhenmedia.com')
                    || !isValidCorporateFalhenEmail($stEmail);
                if ($needsEmailMigration) {
                    $st['email'] = $canonicalEmail;
                    $updatedCount++;
                }
                if (empty($stUser) || !str_contains($stUser, '.')) {
                    $st['username'] = $canonicalUser;
                    $updatedCount++;
                }
                // Also migrate legacy raenest_email if it carried falhenmedia.com or non-Henry firstname@falhen.com
                $rEmail = strtolower(trim((string) ($st['raenest_email'] ?? '')));
                if ($rEmail !== '' && (str_ends_with($rEmail, '@falhenmedia.com') || (str_ends_with($rEmail, '@falhen.com') && !isValidCorporateFalhenEmail($rEmail)))) {
                    $st['raenest_email'] = $st['email'];
                    $updatedCount++;
                }
            }
        }
    }
    unset($st);

    // Index existing staff accounts
    $staffByName = [];
    foreach ($staffAccounts as $stKey => $st) {
        $nameKey = strtolower(trim((string) ($st['full_name'] ?? '')));
        $firstNameKey = strtolower(explode(' ', $nameKey)[0]);
        $userKey = strtolower(trim((string) ($st['username'] ?? '')));
        if ($nameKey !== '') {
            $staffByName[$nameKey] = $stKey;
        }
        if ($userKey !== '') {
            $staffByName[$userKey] = $stKey;
        }
        if ($firstNameKey !== '' && !isset($staffByName[$firstNameKey])) {
            $staffByName[$firstNameKey] = $stKey;
        }
    }

    $defaultPasswordHash = password_hash('Password123#', PASSWORD_DEFAULT);
    $validRbacRoles = ['Owner / Super Admin', 'Super Admin', 'IT Administrator', 'IT Manager', 'Production Manager', 'HR Manager', 'Content Editor', 'Staff'];

    // Pass 2: Sync all website team members into staff_accounts (preserving password_hash & alt_email)
    foreach ($teamMembers as $tm) {
        $tmName = trim((string) ($tm['name'] ?? ''));
        if ($tmName === '') {
            continue;
        }

        $tmNameLower = strtolower($tmName);
        $tmFirstLower = strtolower(explode(' ', $tmNameLower)[0]);
        $tmImage = $tm['image'] ?? '';
        $tmDesignation = trim((string) ($tm['role'] ?? 'Staff'));
        $mappedRole = $mapDesignationToRbacRole($tmDesignation, $tmName);
        $canonicalUser = $buildCanonicalSlug($tmName);
        $canonicalEmail = $canonicalUser . '@falhen.com';
        $isHenry = str_contains($tmNameLower, 'henry');

        $matchedKey = $staffByName[$tmNameLower]
            ?? $staffByName[$canonicalUser]
            ?? $staffByName[$tmFirstLower]
            ?? null;

        if ($matchedKey !== null && isset($staffAccounts[$matchedKey])) {
            $acct = &$staffAccounts[$matchedKey];
            $changed = false;

            if (empty($acct['avatar']) && !empty($tmImage)) {
                $acct['avatar'] = $tmImage;
                $changed = true;
            }
            if (empty($acct['designation'])) {
                $acct['designation'] = $tmDesignation;
                $changed = true;
            }
            if (!$isHenry && (empty($acct['email']) || !isValidCorporateFalhenEmail($acct['email']) || str_ends_with(strtolower($acct['email']), '@falhenmedia.com'))) {
                $acct['email'] = $canonicalEmail;
                $changed = true;
            }
            if ($isHenry && (empty($acct['email']) || !isValidCorporateFalhenEmail($acct['email']))) {
                $acct['email'] = 'henry.falonipe@falhen.com';
                $changed = true;
            }
            if (empty($acct['username'])) {
                $acct['username'] = $canonicalUser;
                $changed = true;
            }
            if (!in_array($acct['role'] ?? '', $validRbacRoles, true) || ($mappedRole === 'IT Administrator' && ($acct['role'] ?? '') === 'Super Admin')) {
                $acct['role'] = $mappedRole;
                $changed = true;
            }
            if ($isHenry && empty($acct['is_owner'])) {
                $acct['is_owner'] = 1;
                $acct['role'] = 'Owner / Super Admin';
                $changed = true;
            }
            if ($changed) {
                $updatedCount++;
            }
            unset($acct);
        } else {
            // Auto-create matching staff account for website team member
            $maxId = 0;
            foreach ($staffAccounts as $st) {
                $id = (int) ($st['id'] ?? 0);
                if ($id > $maxId) {
                    $maxId = $id;
                }
            }
            $newId = $maxId + 1;

            $staffAccounts[$newId] = [
                'id' => $newId,
                'full_name' => $tmName,
                'username' => $canonicalUser,
                'email' => $canonicalEmail,
                'alt_email' => $isHenry ? 'henry@falhen.com' : '',
                'role' => $mappedRole,
                'is_owner' => $isHenry ? 1 : 0,
                'designation' => $tmDesignation,
                'status' => 'active',
                'avatar' => $tmImage,
                'created_at' => date('Y-m-d'),
                'password_hash' => $defaultPasswordHash
            ];
            $staffByName[$tmNameLower] = $newId;
            $staffByName[$canonicalUser] = $newId;
            $addedCount++;
        }
    }

    $finalList = array_values($staffAccounts);
    saveSiteSettings(['staff_accounts' => $finalList]);

    // Pass 3: Clean legacy/duplicate rows & upsert all synced staff accounts into MySQL admin_users (NEVER overwriting custom password_hash)
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            // 3a. Eradicate any legacy @falhenmedia.com rows from MySQL admin_users
            try {
                $pdo->exec("DELETE FROM `admin_users` WHERE LOWER(`email`) LIKE '%@falhenmedia.com'");
            } catch (Exception $exClean) {
            }

            // 3b. Upsert all canonical staff accounts first
            foreach ($finalList as $st) {
                $u = strtolower(trim((string) ($st['username'] ?? '')));
                $e = strtolower(trim((string) ($st['email'] ?? '')));
                if ($u === '' || $e === '' || !isValidCorporateFalhenEmail($e)) {
                    continue;
                }
                $alt = !empty($st['alt_email']) ? trim((string) $st['alt_email']) : null;
                $hash = !empty($st['password_hash']) ? (string) $st['password_hash'] : $defaultPasswordHash;
                $fullName = trim((string) ($st['full_name'] ?? $u));
                $role = trim((string) ($st['role'] ?? 'Staff'));
                $isOwnerFlag = (!empty($st['is_owner']) || isOwnerUser($e, $u)) ? 1 : 0;
                $status = in_array($st['status'] ?? 'active', ['active', 'pending_activation', 'suspended'], true)
                    ? $st['status']
                    : 'active';

                try {
                    $upsert = $pdo->prepare("INSERT INTO `admin_users` (`username`, `email`, `alt_email`, `password_hash`, `full_name`, `role`, `is_owner`, `status`)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            `email` = VALUES(`email`),
                            `full_name` = VALUES(`full_name`),
                            `role` = VALUES(`role`),
                            `is_owner` = VALUES(`is_owner`),
                            `status` = VALUES(`status`),
                            `alt_email` = COALESCE(NULLIF(VALUES(`alt_email`), ''), `alt_email`)");
                    $upsert->execute([$u, $e, $alt, $hash, $fullName, $role, $isOwnerFlag, $status]);
                } catch (Exception $ex) {
                    // Fallback update by username or email if unique constraint differs on legacy row
                    try {
                        $upd = $pdo->prepare("UPDATE `admin_users` SET `email` = ?, `full_name` = ?, `role` = ?, `is_owner` = ?, `status` = ?, `alt_email` = COALESCE(NULLIF(?, ''), `alt_email`) WHERE LOWER(`username`) = ? OR LOWER(`email`) = ?");
                        $upd->execute([$e, $fullName, $role, $isOwnerFlag, $status, $alt, $u, $e]);
                    } catch (Exception $ex2) {
                    }
                }
            }

            // 3c. Remove stale duplicate admin@falhen.com row once canonical henry.falonipe@falhen.com exists
            // (Henry's multi-mail aliases admin@falhen.com, henry@falhen.com, info@falhen.com resolve cleanly to henry.falonipe@falhen.com)
            try {
                $chkHenry = $pdo->query("SELECT `id` FROM `admin_users` WHERE LOWER(`email`) = 'henry.falonipe@falhen.com' LIMIT 1");
                if ($chkHenry && $chkHenry->fetchColumn()) {
                    $pdo->exec("DELETE FROM `admin_users` WHERE LOWER(`email`) IN ('admin@falhen.com', 'henry@falhen.com') AND LOWER(`email`) != 'henry.falonipe@falhen.com'");
                }
            } catch (Exception $exDedup) {
            }
        }
    }

    return ['added' => $addedCount, 'updated' => $updatedCount, 'total' => count($finalList)];
}

/**
 * Check if a user account is the Owner / Super Admin (Henry Falonipe)
 * Immutable primacy across all modules, authorization, and gating logic.
 */
function isOwnerUser($email = null, $username = null)
{
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }

    if ($email === ($_SESSION['admin_email'] ?? '') && $username === ($_SESSION['admin_username'] ?? '') && !empty($_SESSION['is_owner'])) {
        return true;
    }

    $e = strtolower(trim((string) $email));
    $u = strtolower(trim((string) $username));

    $ownerEmails = [
        'henry.falonipe@falhen.com',
        'henry@falhen.com',
        'admin@falhen.com',
        'info@falhen.com'
    ];
    $ownerUsernames = [
        'henry.falonipe',
        'henry',
        'admin'
    ];

    return in_array($e, $ownerEmails, true) || in_array($u, $ownerUsernames, true);
}

/**
 * Check if a user account is an Admin / Super Admin
 * Evaluates role title, staff email address, and username.
 */
function isAdminUser($role = null, $email = null, $username = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? '';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }

    // Owner always has absolute administration primacy
    if (isOwnerUser($email, $username)) {
        return true;
    }

    $r = strtolower(trim((string) $role));
    $e = strtolower(trim((string) $email));
    $u = strtolower(trim((string) $username));

    // Designated Admin Emails & Usernames (strictly @falhen.com)
    $adminEmails = [
        'henry.falonipe@falhen.com',
        'henry@falhen.com',
        'admin@falhen.com',
        'info@falhen.com',
        'ligali.oluwatosin@falhen.com',
        'oluwatosin.ligali@falhen.com'
    ];
    $adminUsernames = [
        'henry.falonipe',
        'henry',
        'admin',
        'ligali.oluwatosin',
        'oluwatosin.ligali'
    ];

    if (in_array($e, $adminEmails, true) || in_array($u, $adminUsernames, true)) {
        return true;
    }

    // Role title checks
    if ($r === 'owner / super admin' || str_contains($r, 'owner') || $r === 'super admin' || $r === 'administrator' || $r === 'admin' || str_contains($r, 'admin') || str_contains($r, 'director') || str_contains($r, 'manager') || str_contains($r, 'editor')) {
        return true;
    }

    return false;
}

function isTalentManager($role = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? '';
    }
    $r = strtolower(trim((string) $role));
    return $r === 'hr manager' || $r === 'talent manager';
}

function isHRManager($role = null)
{
    return isTalentManager($role);
}

function isContentEditor($role = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? '';
    }
    return strtolower(trim((string) $role)) === 'content editor';
}

function isAdminRole($role)
{
    return isAdminUser($role);
}

function isITUser($role = null, $email = null, $username = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? '';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }

    $r = strtolower(trim((string) $role));
    $u = strtolower(trim((string) $username));
    $e = strtolower(trim((string) $email));

    // Specific IT staff checks or designated IT roles
    if (
        $r === 'it' || $r === 'it manager' || $r === 'it administrator' || $r === 'it specialist' || $r === 'it support specialist' ||
        str_contains($r, 'it admin') || str_contains($r, 'it manager') || str_contains($r, 'developer') || str_contains($r, 'devops') ||
        str_contains($r, 'systems engineer') || str_contains($r, 'lead engineer') || str_contains($r, 'software engineer') ||
        $u === 'ligali.oluwatosin' || $u === 'oluwatosin.ligali' ||
        $e === 'ligali.oluwatosin@falhen.com' || $e === 'oluwatosin.ligali@falhen.com'
    ) {
        return true;
    }
    return false;
}

/**
 * Restricted Staff Account Update Authority:
 * Returns true ONLY for Super Admin / Owner, IT Manager / IT Administrator, and HR Manager.
 */
function canManageStaffAccounts($role = null, $email = null, $username = null)
{
    return isSuperAdminUser($role, $email, $username)
        || isITUser($role, $email, $username)
        || isHRManager($role);
}

function canManageModulePermissions($role = null, $email = null, $username = null)
{
    return isSuperAdminUser($role, $email, $username) || isITUser($role, $email, $username);
}

/**
 * Registry of all modular CMS and administrative sections with clean URL endpoints
 */
function getAvailableAdminModules()
{
    return [
        'hero' => [
            'key' => 'hero',
            'name' => 'Hero Stage & Showreel',
            'icon' => 'fa-solid fa-play',
            'category' => 'Homepage Studio',
            'url' => '/admin/hero',
            'description' => 'Main frontpage cinematic video hero, showreel modal & primary CTAs'
        ],
        'brands' => [
            'key' => 'brands',
            'name' => 'Brands Marquee',
            'icon' => 'fa-solid fa-gem',
            'category' => 'Homepage Studio',
            'url' => '/admin/brands',
            'description' => 'Client brand logos, partner marquee ticker and section heading'
        ],
        'services' => [
            'key' => 'services',
            'name' => 'Services Showcase',
            'icon' => 'fa-solid fa-briefcase',
            'category' => 'Homepage Studio',
            'url' => '/admin/services',
            'description' => 'Core production services, icons, descriptions and section title'
        ],
        'portfolio' => [
            'key' => 'portfolio',
            'name' => "Stories We've Told (Featured)",
            'icon' => 'fa-solid fa-film',
            'category' => 'Homepage Studio',
            'url' => '/admin/featured',
            'description' => 'Featured production videos, showreels, client films and category filter'
        ],
        'stats' => [
            'key' => 'stats',
            'name' => 'By The Numbers (Stats)',
            'icon' => 'fa-solid fa-chart-line',
            'category' => 'Homepage Studio',
            'url' => '/admin/stats',
            'description' => 'Impact metrics: total productions, client reach, watch time & retention'
        ],
        'testimonials' => [
            'key' => 'testimonials',
            'name' => 'Client Testimonials',
            'icon' => 'fa-solid fa-quote-left',
            'category' => 'Homepage Studio',
            'url' => '/admin/testimonials',
            'description' => 'Client reviews, headshots, project ratings and social proof'
        ],
        'bts' => [
            'key' => 'bts',
            'name' => 'Production BTS Gallery',
            'icon' => 'fa-solid fa-camera-retro',
            'category' => 'Homepage Studio',
            'url' => '/admin/bts',
            'description' => 'Behind-the-scenes cinematography gallery and film set stills'
        ],
        'discovery' => [
            'key' => 'discovery',
            'name' => 'Discovery Call & Booking',
            'icon' => 'fa-solid fa-calendar-check',
            'category' => 'Homepage Studio',
            'url' => '/admin/discovery',
            'description' => 'Discovery call booking hero image, value proposition cards & intake CTAs'
        ],
        'inquiries' => [
            'key' => 'inquiries',
            'name' => 'Inquiries & Quotes',
            'icon' => 'fa-solid fa-inbox',
            'category' => 'Operations',
            'url' => '/admin/inquiries',
            'description' => 'Inbound client production requests, budget estimates & status tracking'
        ],
        'contact' => [
            'key' => 'contact',
            'name' => 'Contact Page',
            'icon' => 'fa-solid fa-paper-plane',
            'category' => 'Operations',
            'url' => '/admin/contact',
            'description' => 'Contact & Discovery Call layout, studio coordinates, and Cloudflare Turnstile'
        ],
        'payment_gateways' => [
            'key' => 'payment_gateways',
            'name' => 'Remittance & Payments',
            'icon' => 'fa-solid fa-credit-card',
            'category' => 'Operations',
            'url' => '/admin/remittance',
            'description' => 'Multi-currency collection, Raenest, LemFi, Taptap Send & bank settlement'
        ],
        'client_galleries' => [
            'key' => 'client_galleries',
            'name' => 'Client Galleries & Albums',
            'icon' => 'fa-solid fa-images',
            'category' => 'Content & Business',
            'url' => '/admin/client_galleries',
            'description' => 'Private media deliverables and client-facing digital albums'
        ],
        'vendors' => [
            'key' => 'vendors',
            'name' => 'Vendor Directory & Gigs',
            'icon' => 'fa-solid fa-handshake',
            'category' => 'Operations',
            'url' => '/admin/vendors',
            'description' => 'External crew, production vendors, equipment rental houses and gigs'
        ],
        'directory' => [
            'key' => 'directory',
            'name' => 'Directory',
            'icon' => 'fa-solid fa-address-book',
            'category' => 'Employee Portal',
            'url' => '/admin/directory',
            'description' => 'Internal staff directory and studio contacts'
        ],
        'team' => [
            'key' => 'team',
            'name' => 'Team Roster',
            'icon' => 'fa-solid fa-users',
            'category' => 'Employee Portal',
            'url' => '/admin/team',
            'description' => 'Falhen production crew, cinematographers and creative talent'
        ],
        'careers' => [
            'key' => 'careers',
            'name' => 'Careers & Hiring',
            'icon' => 'fa-solid fa-briefcase',
            'category' => 'Employee Portal',
            'url' => '/admin/careers',
            'description' => 'Open roles, applicant tracking, and hiring workflows'
        ],
        'attendance' => [
            'key' => 'attendance',
            'name' => 'Attendance Management',
            'icon' => 'fa-solid fa-clock',
            'category' => 'Employee Portal',
            'url' => '/admin/attendance',
            'description' => 'Daily clock-in/out studio presence tracking and timesheet logs'
        ],
        'leaves' => [
            'key' => 'leaves',
            'name' => 'Leave Requests',
            'icon' => 'fa-solid fa-calendar-days',
            'category' => 'Employee Portal',
            'url' => '/admin/leaves',
            'description' => 'Staff leave balance and vacation scheduling'
        ],
        'payroll' => [
            'key' => 'payroll',
            'name' => 'Payroll & Compensation',
            'icon' => 'fa-solid fa-wallet',
            'category' => 'Employee Portal',
            'url' => '/admin/payroll',
            'description' => 'Staff monthly compensation, payslips and payout processing'
        ],
        'staff_accounts' => [
            'key' => 'staff_accounts',
            'name' => 'Staff Accounts & Permissions',
            'icon' => 'fa-solid fa-user-shield',
            'category' => 'Account',
            'url' => '/admin/staff_accounts',
            'description' => 'Role-based access control, account credentials and module delegations'
        ],
        'activity_log' => [
            'key' => 'activity_log',
            'name' => 'Activity Log',
            'icon' => 'fa-solid fa-list-check',
            'category' => 'Account',
            'url' => '/admin/activity_log',
            'description' => 'Studio-wide audit events, logins, and system updates'
        ],
        'cookie_report' => [
            'key' => 'cookie_report',
            'name' => 'Cookie & Consent Report',
            'icon' => 'fa-solid fa-cookie-bite',
            'category' => 'Account',
            'url' => '/admin/cookie_report',
            'description' => 'Visitor cookie acceptance, rejection rates, category preferences, and Clarity telemetry'
        ],
        'dev_logs' => [
            'key' => 'dev_logs',
            'name' => 'System & Dev Logs / Backups',
            'icon' => 'fa-solid fa-terminal',
            'category' => 'Account',
            'url' => '/admin/dev_logs',
            'description' => 'Codebase backup manifests, database snapshots and technical audit trails'
        ]
    ];
}

/**
 * Retrieve current dynamic module assignment registry from site_settings
 */
function getModulePermissionsRegistry()
{
    $settings = getSiteSettings();
    $perms = $settings['module_permissions'] ?? [];
    if (!is_array($perms)) {
        $perms = [];
    }
    return $perms;
}

/**
 * Get all modules assigned to an individual user account or role
 */
function getUserAssignedModules($username = null, $email = null, $role = null)
{
    if ($role === null)
        $role = $_SESSION['admin_role'] ?? 'Staff';
    if ($email === null)
        $email = $_SESSION['admin_email'] ?? '';
    if ($username === null)
        $username = $_SESSION['admin_username'] ?? '';

    // Super Admin & IT have universal access across ALL modules
    if (isSuperAdminUser($role, $email, $username) || isITUser($role, $email, $username)) {
        return ['*'];
    }

    $assigned = [];
    $perms = getModulePermissionsRegistry();
    $u = strtolower(trim((string) $username));
    $e = strtolower(trim((string) $email));
    $r = strtolower(trim((string) $role));

    // 1. Check module_permissions dictionary: [ 'hero' => ['henry.falonipe', 'staff'], ... ]
    foreach ($perms as $moduleKey => $assignees) {
        if (!is_array($assignees))
            continue;
        foreach ($assignees as $assignee) {
            $a = strtolower(trim((string) $assignee));
            if ($a === $u || $a === $e || $a === $r || $a === '*') {
                $assigned[] = strtolower(trim((string) $moduleKey));
                break;
            }
        }
    }

    // 2. Check individual staff_accounts record
    $staffList = getStaffAccountsRepo();
    foreach ($staffList as $st) {
        $stU = strtolower(trim((string) ($st['username'] ?? '')));
        $stE = strtolower(trim((string) ($st['email'] ?? '')));
        if ($stU === $u || $stE === $e) {
            if (!empty($st['assigned_modules']) && is_array($st['assigned_modules'])) {
                foreach ($st['assigned_modules'] as $m) {
                    $assigned[] = strtolower(trim((string) $m));
                }
            }
            break;
        }
    }

    // 3. Role-based fallback defaults
    if ($r === 'content editor' || str_contains($r, 'editor')) {
        $assigned = array_merge($assigned, ['hero', 'brands', 'services', 'portfolio', 'featured', 'stats', 'testimonials', 'bts', 'discovery', 'blog', 'client_galleries']);
    } elseif ($r === 'hr manager' || $r === 'talent manager') {
        $assigned = array_merge($assigned, ['attendance', 'leaves', 'directory', 'payslips', 'onboarding', 'team', 'careers', 'payroll']);
    } elseif ($r === 'production manager') {
        $assigned = array_merge($assigned, ['hero', 'portfolio', 'bts', 'vendors', 'client_galleries']);
    }

    return array_values(array_unique($assigned));
}

/**
 * Assign, unassign or transfer module ownership across team members
 */
function setModuleAssignment($module, $assignee, $action = 'add')
{
    $settings = getSiteSettings();
    $perms = $settings['module_permissions'] ?? [];
    if (!is_array($perms))
        $perms = [];

    $m = strtolower(trim((string) $module));
    $target = trim((string) (is_array($assignee) ? '' : $assignee));

    if (!isset($perms[$m]) || !is_array($perms[$m])) {
        $perms[$m] = [];
    }

    if ($action === 'add' || $action === 'assign') {
        if (!empty($target) && !in_array($target, $perms[$m], true)) {
            $perms[$m][] = $target;
        }
    } elseif ($action === 'remove' || $action === 'unassign') {
        if (!empty($target)) {
            $perms[$m] = array_values(array_filter($perms[$m], function ($x) use ($target) {
                return strcasecmp((string) $x, $target) !== 0;
            }));
        }
    } elseif ($action === 'replace' || $action === 'transfer') {
        // Exclusively move/transfer module across team members
        $perms[$m] = is_array($assignee) ? array_values(array_unique(array_filter($assignee))) : (!empty($target) ? [$target] : []);
    } elseif ($action === 'clear' || $action === 'reset') {
        $perms[$m] = [];
    }

    saveSiteSettings(['module_permissions' => $perms]);
    return $perms;
}

/**
 * Cleanly resolve current admin module from query parameter or URL path (/admin/<module>)
 */
function resolveAdminSection()
{
    $sec = $_GET['section'] ?? null;
    if ($sec === null || $sec === '') {
        $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if ($uriPath && preg_match('#^/admin/([a-zA-Z0-9_-]+)#', $uriPath, $matches)) {
            $candidate = strtolower(trim($matches[1]));
            if (!in_array($candidate, ['index', 'login', 'logout', 'api', 'ajax'], true)) {
                $sec = $candidate;
            }
        }
    }
    if ($sec === null || $sec === '') {
        return null;
    }
    $sec = strtolower(trim((string) $sec));

    // Normalize route aliases (keep featured, portfolio, and team distinct)
    $aliasMap = [
        'homepage' => 'hero',
        'featured-work' => 'featured',
        'featured' => 'featured',
        'discovery' => 'discovery',
        'lets-talk' => 'discovery',
        'staff' => 'staff_accounts',
        'clients' => 'client_galleries',
        'remittance' => 'payment_gateways',
        'payments' => 'payment_gateways',
        'profile' => 'my_profile',
        'home' => 'dashboard'
    ];
    return $aliasMap[$sec] ?? $sec;
}

/**
 * Convert text into a clean URL slug
 */
function falhenSlugify($text)
{
    $slug = strtolower(trim((string)$text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim((string)$slug, '-');
    return $slug !== '' ? substr($slug, 0, 72) : 'item';
}

/**
 * Build clean hierarchical frontend path for a portfolio item (/portfolio/{type}/{id}-{slug})
 */
function getPortfolioItemPath($item)
{
    $id = (int)($item['id'] ?? 0);
    $type = strtolower(trim((string)($item['media_type'] ?? 'photo')));
    if (!in_array($type, ['photo', 'video', 'project'], true)) {
        $type = 'photo';
    }
    $slug = falhenSlugify($item['title'] ?? $type);
    return '/portfolio/' . $type . '/' . $id . '-' . $slug;
}

/**
 * Build clean hierarchical frontend path for a blog article (/blog/{id}-{slug})
 */
function getBlogArticlePath($post)
{
    $id = (int)($post['id'] ?? 0);
    $slug = falhenSlugify($post['title'] ?? 'article');
    return '/blog/' . $id . '-' . $slug;
}

function isSuperAdminUser($role = null, $email = null, $username = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? '';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }

    if (isOwnerUser($email, $username)) {
        return true;
    }

    $r = strtolower(trim((string) $role));
    $e = strtolower(trim((string) $email));
    $u = strtolower(trim((string) $username));

    if (str_contains($r, 'owner') || $r === 'super admin' || $r === 'administrator' || $u === 'admin' || $u === 'henry' || $u === 'henry.falonipe' || $e === 'henry.falonipe@falhen.com' || $e === 'henry@falhen.com' || $e === 'admin@falhen.com' || $e === 'info@falhen.com') {
        return true;
    }
    return false;
}

/**
 * Role-Based Access Control (RBAC) Permission Registry
 * Maps role title and user credentials to authorized section keys.
 */
function getRolePermissions($role, $email = null, $username = null)
{
    if (isSuperAdminUser($role, $email, $username) || isITUser($role, $email, $username) || isAdminUser($role, $email, $username)) {
        return ['*'];
    }

    // Non-admin staff users get access to Employee Portal & Topbar Primary Menu sections
    return [
        'home',
        'dashboard',
        'mail',
        'comms',
        'assets',
        'onboarding',
        'directory',
        'announcements',
        'attendance',
        'leaves',
        'payslips',
        'profile',
        'my_profile'
    ];
}

/**
 * Check if a given user/role has permission to access a specific section
 */
/**
 * Decode legacy HTML-encoded inquiry strings once before escaping for output
 * (prevents double-escaped strings like "Music Video &amp; Creative Cinema").
 */
function decodeInquiryField($value)
{
    $str = (string) ($value ?? '');
    if ($str === '') {
        return '';
    }
    return html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Retrieve deduplicated list of active Falhen team / staff members eligible for inquiry assignment.
 * Merges `getStaffAccountsRepo()` and MySQL `admin_users`.
 */
function getAssignableTeamMembers()
{
    $membersByKey = [];

    if (function_exists('getStaffAccountsRepo')) {
        $staffRepo = getStaffAccountsRepo();
        if (is_array($staffRepo)) {
            foreach ($staffRepo as $st) {
                $status = strtolower(trim((string) ($st['status'] ?? 'active')));
                if ($status === 'suspended' || $status === 'disabled') {
                    continue;
                }
                $uname = strtolower(trim((string) ($st['username'] ?? '')));
                $email = strtolower(trim((string) ($st['email'] ?? '')));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                if ($uname === '') {
                    $uname = explode('@', $email)[0];
                }
                $membersByKey[$uname] = [
                    'username'    => $uname,
                    'full_name'   => trim((string) ($st['full_name'] ?? $uname)),
                    'email'       => $email,
                    'alt_email'   => strtolower(trim((string) ($st['alt_email'] ?? ''))),
                    'role'        => trim((string) ($st['role'] ?? 'Staff')),
                    'designation' => trim((string) ($st['designation'] ?? ($st['role'] ?? 'Team Member'))),
                    'avatar'      => trim((string) ($st['avatar'] ?? '')),
                ];
            }
        }
    }

    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                $stmt = $pdo->query("SELECT `username`, `email`, `alt_email`, `full_name`, `role`, `avatar`, `status` FROM `admin_users` WHERE `status` != 'suspended' ORDER BY `is_owner` DESC, `id` ASC");
                $dbUsers = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
                foreach ($dbUsers as $du) {
                    $uname = strtolower(trim((string) ($du['username'] ?? '')));
                    $email = strtolower(trim((string) ($du['email'] ?? '')));
                    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        continue;
                    }
                    if ($uname === '') {
                        $uname = explode('@', $email)[0];
                    }
                    // Skip duplicate email under a different username alias
                    $existingMatchKey = null;
                    if (isset($membersByKey[$uname])) {
                        $existingMatchKey = $uname;
                    } else {
                        foreach ($membersByKey as $k => $m) {
                            if ($m['email'] === $email || ($m['alt_email'] !== '' && $m['alt_email'] === $email)) {
                                $existingMatchKey = $k;
                                break;
                            }
                        }
                    }
                    if ($existingMatchKey !== null) {
                        if (empty($membersByKey[$existingMatchKey]['avatar']) && !empty($du['avatar'])) {
                            $membersByKey[$existingMatchKey]['avatar'] = trim((string) $du['avatar']);
                        }
                        continue;
                    }
                    $role = trim((string) ($du['role'] ?? 'Staff'));
                    $membersByKey[$uname] = [
                        'username'    => $uname,
                        'full_name'   => trim((string) ($du['full_name'] ?: $uname)),
                        'email'       => $email,
                        'alt_email'   => strtolower(trim((string) ($du['alt_email'] ?? ''))),
                        'role'        => $role,
                        'designation' => $role,
                        'avatar'      => trim((string) ($du['avatar'] ?? '')),
                    ];
                }
            } catch (Exception $e) {
            }
        }
    }

    return array_values($membersByKey);
}

/**
 * Determine if user has full manager access to view & assign ALL inquiries
 * (as opposed to scoped assignee-only access).
 */
function canManageAllInquiries($role = null, $email = null, $username = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? 'Staff';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }
    if (isSuperAdminUser($role, $email, $username) || isITUser($role, $email, $username)) {
        return true;
    }
    $assignedModules = getUserAssignedModules($username, $email, $role);
    if (in_array('*', $assignedModules, true) || in_array('inquiries', $assignedModules, true)) {
        return true;
    }
    $permissions = getRolePermissions($role, $email, $username);
    return in_array('*', $permissions, true) || in_array('inquiries', $permissions, true);
}

/**
 * Check whether a specific staff member has at least one inquiry assigned to them.
 */
function getUserAssignedInquiriesCount($username = null, $email = null)
{
    static $cache = [];
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    $u = strtolower(trim((string) $username));
    $e = strtolower(trim((string) $email));
    if ($u === '' && $e === '') {
        return 0;
    }
    $key = $u . '|' . $e;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $count = 0;
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        if ($pdo) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT COUNT(1) FROM `inquiries` WHERE (`assigned_to_username` != '' AND LOWER(`assigned_to_username`) = ?) OR (`assigned_to_email` != '' AND LOWER(`assigned_to_email`) = ?)"
                );
                $stmt->execute([$u, $e]);
                $count = (int) $stmt->fetchColumn();
            } catch (Exception $ex) {
                $count = 0;
            }
        }
    }
    $cache[$key] = $count;
    return $count;
}

function hasSectionAccess($section, $role = null, $email = null, $username = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? 'Staff';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }

    $role = trim((string) $role);
    $section = strtolower(trim((string) $section));

    // Normalize aliases
    $aliasMap = [
        'homepage' => 'hero',
        'featured-work' => 'portfolio',
        'featured' => 'portfolio',
        'lets-talk' => 'discovery',
        'staff' => 'staff_accounts',
        'clients' => 'client_galleries',
        'remittance' => 'payment_gateways',
        'payments' => 'payment_gateways',
        'profile' => 'my_profile',
        'home' => 'dashboard'
    ];
    if (isset($aliasMap[$section])) {
        $section = $aliasMap[$section];
    }

    // Base personal utilities accessible to all authenticated team members
    if (in_array($section, ['profile', 'my_profile', 'comms', 'tasks', 'feeds', 'channels'], true)) {
        return true;
    }

    // Staff Accounts Management: strictly restricted to Super Admin / Owner, IT Manager / Admin, and HR Manager
    if ($section === 'staff_accounts') {
        return canManageStaffAccounts($role, $email, $username);
    }

    // Super Admin (Owner) and IT have top-level unrestricted access across ALL modules
    if (isSuperAdminUser($role, $email, $username) || isITUser($role, $email, $username)) {
        return true;
    }

    // Technical audit logs & backups: strictly restricted to Super Admin & IT
    if ($section === 'dev_logs') {
        return false;
    }

    // Check dynamic module delegation registry & individual assignments
    $assignedModules = getUserAssignedModules($username, $email, $role);
    if (in_array('*', $assignedModules, true) || in_array($section, $assignedModules, true)) {
        return true;
    }

    // Fallback baseline role permissions
    $permissions = getRolePermissions($role, $email, $username);
    if (in_array('*', $permissions, true) || in_array($section, $permissions, true)) {
        return true;
    }

    if ($section === 'blog') {
        return in_array('blog', $permissions, true) || in_array('announcements', $permissions, true);
    }

    if ($section === 'about' || $section === 'contact') {
        return in_array($section, $permissions, true)
            || in_array('hero', $permissions, true)
            || in_array('services', $permissions, true)
            || in_array('portfolio', $permissions, true);
    }

    // Scoped inquiry access: allow any team member who has inquiries assigned to them
    if ($section === 'inquiries' && getUserAssignedInquiriesCount($username, $email) > 0) {
        return true;
    }

    return false;
}

/**
 * Get default fallback section for a user account
 */
function getUserFirstAllowedSection($role = null, $email = null, $username = null)
{
    if (isTalentManager($role)) {
        return 'dashboard';
    }
    if (isAdminUser($role, $email, $username)) {
        return 'hero';
    }
    return 'dashboard';
}

/**
 * Automatically clock out any attendance records from previous days that were left unclosed after midnight.
 */
function autoCloseStaleAttendanceLogs()
{
    $settings = getSiteSettings();
    $logs = $settings['attendance_logs'] ?? [];
    if (empty($logs))
        return;

    $today = date('Y-m-d');
    $modified = false;

    foreach ($logs as &$entry) {
        $entryDate = $entry['date'] ?? '';
        $isUnclosed = empty($entry['clock_out']) || ($entry['clock_out'] === 'In Progress') || ($entry['status'] ?? '') === 'Clocked In' || ($entry['status'] ?? '') === 'On Break' || ($entry['duration'] ?? '') === 'In Progress';

        // If the record date is earlier than today and it was left unclosed after midnight
        if (!empty($entryDate) && $entryDate < $today && $isUnclosed) {
            $clockInTimeStr = !empty($entry['clock_in']) && $entry['clock_in'] !== 'In Progress' ? $entry['clock_in'] : '09:00 AM';
            $clockInTs = strtotime($entryDate . ' ' . $clockInTimeStr);
            $autoClockOutTs = strtotime($entryDate . ' 11:59 PM');

            if ($clockInTs && $autoClockOutTs && $autoClockOutTs > $clockInTs) {
                $diffMins = max(1, round(($autoClockOutTs - $clockInTs) / 60));
                $hrs = floor($diffMins / 60);
                $mins = $diffMins % 60;
                $durationStr = ($hrs > 0 ? $hrs . ' hrs ' : '') . $mins . ' mins';
            } else {
                $durationStr = '8 hrs 00 mins';
            }

            $entry['clock_out'] = '11:59 PM';
            $entry['duration'] = $durationStr;
            $entry['status'] = 'Present';
            $entry['work_state'] = 'completed';
            $entry['auto_clocked_out'] = true;
            $modified = true;
        }
    }

    if ($modified) {
        $settings['attendance_logs'] = array_values($logs);
        saveSiteSettings($settings);
    }
}

/**
 * Check if a user role/account is authorized to view attendance logs of all staff members
 */
function canViewAllAttendanceLogs($role = null, $email = null, $username = null)
{
    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? '';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }

    if (isTalentManager($role) || canManageStaffAccounts($role, $email, $username)) {
        return true;
    }

    $r = strtolower(trim((string) $role));
    $e = strtolower(trim((string) $email));
    $u = strtolower(trim((string) $username));

    $adminEmails = [
        'henry.falonipe@falhen.com',
        'henry@falhen.com',
        'admin@falhen.com',
        'info@falhen.com',
        'ligali.oluwatosin@falhen.com',
        'oluwatosin.ligali@falhen.com'
    ];
    $adminUsernames = [
        'henry.falonipe',
        'henry',
        'admin',
        'ligali.oluwatosin',
        'oluwatosin.ligali'
    ];

    if (in_array($e, $adminEmails, true) || in_array($u, $adminUsernames, true)) {
        return true;
    }

    if ($r === 'super admin' || $r === 'administrator' || $r === 'admin') {
        return true;
    }

    return false;
}

/**
 * Get Attendance Logs Repository (Auto-cleans stale unclosed shifts)
 */
function getAttendanceLogs($username = null, $role = null, $email = null)
{
    autoCloseStaleAttendanceLogs();
    $settings = getSiteSettings();
    $logs = $settings['attendance_logs'] ?? [];

    if (empty($logs)) {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $prevDay = date('Y-m-d', strtotime('-2 days'));

        $logs = [
            [
                'id' => 1,
                'username' => 'daniel.ifeoluwa',
                'full_name' => 'Daniel Ifeoluwa',
                'date' => $yesterday,
                'clock_in' => '08:45 AM',
                'clock_out' => '05:30 PM',
                'duration' => '8 hrs 45 mins',
                'status' => 'Present'
            ],
            [
                'id' => 2,
                'username' => 'daniel.ifeoluwa',
                'full_name' => 'Daniel Ifeoluwa',
                'date' => $prevDay,
                'clock_in' => '08:50 AM',
                'clock_out' => '05:15 PM',
                'duration' => '8 hrs 25 mins',
                'status' => 'Present'
            ],
            [
                'id' => 3,
                'username' => 'admin',
                'full_name' => 'Oluwatosin Ligali',
                'date' => $yesterday,
                'clock_in' => '08:30 AM',
                'clock_out' => '06:00 PM',
                'duration' => '9 hrs 30 mins',
                'status' => 'Present'
            ]
        ];
        $settings['attendance_logs'] = $logs;
        saveSiteSettings($settings);
    }

    if ($role === null) {
        $role = $_SESSION['admin_role'] ?? '';
    }
    if ($email === null) {
        $email = $_SESSION['admin_email'] ?? '';
    }
    if ($username === null) {
        $username = $_SESSION['admin_username'] ?? '';
    }

    $canSeeAll = canViewAllAttendanceLogs($role, $email, $username);

    if (!$canSeeAll && !empty($username)) {
        $u = strtolower(trim((string) $username));
        $userLogs = array_filter($logs, function ($item) use ($u) {
            return strtolower(trim($item['username'] ?? '')) === $u;
        });
        return array_values($userLogs);
    }

    return array_values($logs);
}

/**
 * Get today's attendance record for a specific user
 */
function getUserTodayAttendance($username)
{
    $logs = getAttendanceLogs();
    $today = date('Y-m-d');
    $userLower = strtolower(trim($username));

    foreach ($logs as $entry) {
        if (($entry['date'] ?? '') === $today && strtolower(trim($entry['username'] ?? '')) === $userLower) {
            return $entry;
        }
    }
    return null;
}

/**
 * Perform Clock In Action
 */
function recordClockIn($username, $fullName)
{
    $settings = getSiteSettings();
    $logs = $settings['attendance_logs'] ?? [];
    $today = date('Y-m-d');
    $userLower = strtolower(trim($username));
    $now = date('h:i A');

    foreach ($logs as $idx => $entry) {
        if (($entry['date'] ?? '') === $today && strtolower(trim($entry['username'] ?? '')) === $userLower) {
            if (empty($entry['clock_out'])) {
                return ['success' => false, 'message' => 'You are already clocked in for today (at ' . ($entry['clock_in'] ?? 'earlier') . ')!'];
            }

            // Re-open active shift session for today
            $logs[$idx]['clock_in'] = $now;
            $logs[$idx]['clock_out'] = null;
            $logs[$idx]['break_start'] = null;
            $logs[$idx]['break_end'] = null;
            $logs[$idx]['duration'] = 'In Progress';
            $logs[$idx]['status'] = 'Clocked In';
            $logs[$idx]['work_state'] = 'working';

            $settings['attendance_logs'] = array_values($logs);
            saveSiteSettings($settings);

            return ['success' => true, 'message' => 'Clock-In recorded successfully at ' . $now . '! Have a productive work session.'];
        }
    }

    $newId = count($logs) + 1;
    $newEntry = [
        'id' => $newId,
        'username' => $username,
        'full_name' => $fullName,
        'date' => $today,
        'clock_in' => $now,
        'clock_out' => null,
        'break_start' => null,
        'break_end' => null,
        'duration' => 'In Progress',
        'status' => 'Clocked In',
        'work_state' => 'working'
    ];

    array_unshift($logs, $newEntry);
    $settings['attendance_logs'] = array_values($logs);
    saveSiteSettings($settings);

    return ['success' => true, 'message' => 'Clock-In recorded successfully at ' . $now . '! Have a productive work session.'];
}

/**
 * Perform Start Break Action
 */
function recordStartBreak($username)
{
    $settings = getSiteSettings();
    $logs = $settings['attendance_logs'] ?? [];
    $today = date('Y-m-d');
    $userLower = strtolower(trim($username));
    $now = date('h:i A');

    $found = false;
    foreach ($logs as $idx => $entry) {
        if (($entry['date'] ?? '') === $today && strtolower(trim($entry['username'] ?? '')) === $userLower) {
            if (!empty($entry['clock_out'])) {
                return ['success' => false, 'message' => 'You have already clocked out for today.'];
            }
            if (($entry['status'] ?? '') === 'On Break') {
                return ['success' => false, 'message' => 'You are already on break (started at ' . ($entry['break_start'] ?? 'earlier') . ').'];
            }

            $logs[$idx]['break_start'] = $now;
            $logs[$idx]['status'] = 'On Break';
            $logs[$idx]['work_state'] = 'on_break';
            $found = true;
            break;
        }
    }

    if (!$found) {
        return ['success' => false, 'message' => 'Please clock in before starting a break.'];
    }

    $settings['attendance_logs'] = array_values($logs);
    saveSiteSettings($settings);

    return ['success' => true, 'message' => 'Break started at ' . $now . '. Enjoy your rest!'];
}

/**
 * Perform End Break Action (Resume Work)
 */
function recordEndBreak($username)
{
    $settings = getSiteSettings();
    $logs = $settings['attendance_logs'] ?? [];
    $today = date('Y-m-d');
    $userLower = strtolower(trim($username));
    $now = date('h:i A');

    $found = false;
    foreach ($logs as $idx => $entry) {
        if (($entry['date'] ?? '') === $today && strtolower(trim($entry['username'] ?? '')) === $userLower) {
            if (($entry['status'] ?? '') !== 'On Break' && empty($entry['break_start'])) {
                return ['success' => false, 'message' => 'You are not currently on break.'];
            }

            $logs[$idx]['break_end'] = $now;
            $logs[$idx]['status'] = 'Clocked In';
            $logs[$idx]['work_state'] = 'working';
            $found = true;
            break;
        }
    }

    if (!$found) {
        return ['success' => false, 'message' => 'No active break record found for today.'];
    }

    $settings['attendance_logs'] = array_values($logs);
    saveSiteSettings($settings);

    return ['success' => true, 'message' => 'Break ended at ' . $now . '. Welcome back to work!'];
}

/**
 * Perform Clock Out Action
 */
function recordClockOut($username)
{
    $settings = getSiteSettings();
    $logs = $settings['attendance_logs'] ?? [];
    $today = date('Y-m-d');
    $userLower = strtolower(trim($username));
    $now = date('h:i A');

    $found = false;
    $durationStr = '8 hrs';

    foreach ($logs as $idx => $entry) {
        if (($entry['date'] ?? '') === $today && strtolower(trim($entry['username'] ?? '')) === $userLower) {
            if (!empty($entry['clock_out'])) {
                return ['success' => false, 'message' => 'You have already clocked out today at ' . $entry['clock_out'] . '.'];
            }

            $clockInTs = strtotime($today . ' ' . $entry['clock_in']);
            $clockOutTs = time();
            $diffMins = max(1, round(($clockOutTs - $clockInTs) / 60));
            $hrs = floor($diffMins / 60);
            $mins = $diffMins % 60;
            $durationStr = ($hrs > 0 ? $hrs . ' hrs ' : '') . $mins . ' mins';

            $logs[$idx]['clock_out'] = $now;
            $logs[$idx]['duration'] = $durationStr;
            $logs[$idx]['status'] = 'Present';
            $logs[$idx]['work_state'] = 'completed';
            $found = true;
            break;
        }
    }

    if (!$found) {
        return ['success' => false, 'message' => 'No active clock-in record found for today. Please clock in first.'];
    }

    $settings['attendance_logs'] = array_values($logs);
    saveSiteSettings($settings);

    return ['success' => true, 'message' => 'Clock-Out recorded successfully at ' . $now . '! Work session logged: ' . $durationStr . '.'];
}

/**
 * Get User Onboarding Data
 */
function getUserOnboardingData($username)
{
    $settings = getSiteSettings();
    $userLower = strtolower(trim((string) $username));
    $allOnboarding = $settings['user_onboarding'] ?? [];

    $staffObj = getStaffAccountByUsername($username);
    $canonicalUser = !empty($staffObj['username']) ? strtolower($staffObj['username']) : $userLower;

    $userData = $allOnboarding[$canonicalUser] ?? ($allOnboarding[$userLower] ?? null);

    $empFullName = $staffObj['full_name'] ?? ucwords(str_replace('.', ' ', $username));
    $empRole = $staffObj['designation'] ?? ($staffObj['role'] ?? 'Staff');
    $empPhone = $staffObj['phone'] ?? '08027487449';
    $empAddress = $staffObj['address'] ?? 'Lagos, Nigeria';

    $empCurr = $staffObj['currency'] ?? ($userData['offer_letter']['currency'] ?? 'NGN');
    $currSym = getCurrencySymbol($empCurr);

    $sal = (float) ($staffObj['base_salary'] ?? 120000);
    $allow = (float) ($staffObj['allowances'] ?? 20000);
    $tot = $sal + $allow;

    if (!$userData) {
        $userData = [
            'bank_details' => [
                'status' => 'Pending',
                'account_number' => $staffObj['account_number'] ?? '',
                'bank_name' => $staffObj['bank_name'] ?? 'Zenith Bank PLC',
                'account_name' => $staffObj['account_name'] ?? $empFullName
            ],
            'offer_letter' => [
                'status' => 'Pending',
                'accepted' => false,
                'document_url' => '',
                'currency' => $empCurr,
                'job_title' => $empRole,
                'salary' => $currSym . number_format($tot) . ' / month',
                'base_salary' => $currSym . number_format($sal),
                'tech_allowance' => $currSym . number_format($allow),
                'wellness_allowance' => $currSym . '0',
                'total_earnings' => $currSym . number_format($tot)
            ],
            'employment_agreement' => [
                'status' => 'Pending',
                'signed' => false,
                'signed_at' => null,
                'document_url' => '',
                'supervisor_name' => ($canonicalUser === 'admin' ? 'Ligali Oluwatosin' : 'Henry Falonipe'),
                'supervisor_role' => 'Super Admin & Executive Director',
                'work_location' => 'Remote / Studio Hybrid',
                'work_days' => 'Monday to Friday',
                'resumption_time' => '9:00 AM',
                'closing_time' => '5:00 PM',
                'address' => $empAddress,
                'phone' => $empPhone
            ],
            'reference_1' => [
                'status' => 'Pending',
                'ref_name' => '',
                'ref_contact' => '',
                'relationship' => ''
            ],
            'reference_2' => [
                'status' => 'Pending',
                'ref_name' => '',
                'ref_contact' => '',
                'relationship' => ''
            ],
            'sop' => [
                'status' => 'Pending',
                'acknowledged' => false
            ],
            'staff_handbook' => [
                'status' => 'Pending',
                'acknowledged' => false
            ],
            'id_verification' => [
                'status' => 'Pending',
                'document_type' => 'Government ID / Tax ID / Passport',
                'file_url' => ''
            ]
        ];
    } else {
        // Auto-fill bank details if empty in onboarding but set in staff accounts repo
        if (empty($userData['bank_details']['account_number']) && !empty($staffObj['account_number'])) {
            $userData['bank_details']['account_number'] = $staffObj['account_number'];
            $userData['bank_details']['bank_name'] = $staffObj['bank_name'] ?? 'Zenith Bank PLC';
            $userData['bank_details']['account_name'] = $staffObj['account_name'] ?? $empFullName;
        }
        if (empty($userData['offer_letter']['job_title'])) {
            $userData['offer_letter']['job_title'] = $empRole;
        }

        // If offer letter has NOT been issued yet, keep it synchronized with staff accounts
        $isOfferIssued = !empty($userData['offer_letter']['issued']) || in_array($userData['offer_letter']['status'] ?? '', ['Issued', 'Accepted', 'Approved'], true);
        if (!$isOfferIssued) {
            $userData['offer_letter']['currency'] = $empCurr;
            $userData['offer_letter']['salary'] = $currSym . number_format($tot) . ' / month';
            $userData['offer_letter']['base_salary'] = $currSym . number_format($sal);
            $userData['offer_letter']['tech_allowance'] = $currSym . number_format($allow);
            $userData['offer_letter']['total_earnings'] = $currSym . number_format($tot);
        } else {
            $savedCurr = $userData['offer_letter']['currency'] ?? $empCurr;
            $userData['offer_letter']['currency'] = $savedCurr;
        }
    }

    return $userData;
}

/**
 * Save User Onboarding Data Section
 */
function saveUserOnboardingSection($username, $sectionKey, $sectionData)
{
    $settings = getSiteSettings();
    $userLower = strtolower(trim((string) $username));
    $allOnboarding = $settings['user_onboarding'] ?? [];

    $staffObj = getStaffAccountByUsername($username);
    $canonicalUser = !empty($staffObj['username']) ? strtolower($staffObj['username']) : $userLower;

    $userData = getUserOnboardingData($username);
    $userData[$sectionKey] = array_merge($userData[$sectionKey] ?? [], $sectionData);

    $allOnboarding[$canonicalUser] = $userData;
    if ($canonicalUser !== $userLower) {
        $allOnboarding[$userLower] = $userData;
    }
    $settings['user_onboarding'] = $allOnboarding;
    saveSiteSettings($settings);

    return $userData;
}

/**
 * Calculate Onboarding Progress Metrics (X/8)
 */
function getOnboardingProgress($username)
{
    $data = getUserOnboardingData($username);
    $completedCount = 0;
    $totalTasks = 8;

    // 1. Bank Details (Approved by HR / Super Admin)
    if (($data['bank_details']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    // 2. Offer Letter (Approved by HR / Super Admin)
    if (($data['offer_letter']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    // 3. Employment Agreement (Approved by HR / Super Admin)
    if (($data['employment_agreement']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    // 4. Reference 1 (Approved by HR / Super Admin)
    if (($data['reference_1']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    // 5. Reference 2 (Approved by HR / Super Admin)
    if (($data['reference_2']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    // 6. Studio SOP (Approved by HR / Super Admin)
    if (($data['sop']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    // 7. Staff Handbook (Approved by HR / Super Admin)
    if (($data['staff_handbook']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    // 8. ID Verification (Approved by HR / Super Admin)
    if (($data['id_verification']['status'] ?? '') === 'Approved') {
        $completedCount++;
    }

    $percent = round(($completedCount / $totalTasks) * 100);

    return [
        'completed' => $completedCount,
        'total' => $totalTasks,
        'percent' => $percent
    ];
}

/**
 * Update Onboarding Task Status & Admin Action (HR & Admin Feature)
 */
function updateUserOnboardingTaskStatus($username, $taskKey, $newStatus, $extraData = [])
{
    $settings = getSiteSettings();
    $userLower = strtolower(trim((string) $username));
    $allOnboarding = $settings['user_onboarding'] ?? [];

    $staffObj = getStaffAccountByUsername($username);
    $canonicalUser = !empty($staffObj['username']) ? strtolower($staffObj['username']) : $userLower;

    $userData = getUserOnboardingData($username);
    if (!isset($userData[$taskKey])) {
        $userData[$taskKey] = [];
    }

    $userData[$taskKey]['status'] = $newStatus;
    if (!empty($extraData)) {
        $userData[$taskKey] = array_merge($userData[$taskKey], $extraData);
    }

    $allOnboarding[$canonicalUser] = $userData;
    if ($canonicalUser !== $userLower) {
        $allOnboarding[$userLower] = $userData;
    }
    $settings['user_onboarding'] = $allOnboarding;
    saveSiteSettings($settings);

    return $userData;
}

/**
 * Format Currency / Money Strings with Proper Thousands Comma (e.g. 250000 -> 250,000)
 */
function formatMoneyWithCommas($str)
{
    if (empty($str) || !is_string($str))
        return $str;
    return preg_replace_callback('/\b(\d{4,})\b/', function ($matches) {
        return number_format((float) $matches[1]);
    }, $str);
}

/**
 * Get Onboarding Overview for All Staff Members (HR & Admin View)
 */
function getAllStaffOnboardingSummary()
{
    $staffList = getStaffAccountsRepo();
    $summary = [];

    foreach ($staffList as $st) {
        $stUsername = $st['username'] ?? '';
        $progress = getOnboardingProgress($stUsername);
        $summary[] = [
            'username' => $stUsername,
            'full_name' => $st['full_name'] ?? 'Staff',
            'role' => $st['role'] ?? 'Staff',
            'email' => $st['email'] ?? '',
            'avatar' => $st['avatar'] ?? '',
            'completed' => $progress['completed'],
            'total' => $progress['total'],
            'percent' => $progress['percent']
        ];
    }

    return $summary;
}

/**
 * Get Celebration Settings & Curated Templates (Birthdays & Work Milestones)
 */
function getCelebrationSettings()
{
    $settings = getSiteSettings();
    $defaults = [
        'auto_announce' => true,
        'enable_birthdays' => true,
        'enable_45d' => true,
        'enable_90d' => true,
        'enable_6m' => true,
        'enable_anniversaries' => true,
        'author_title' => 'Falhen HR & Culture Team',
        'default_template' => "Wishing our fantastic {name} ({role}) a very Happy Birthday! 🎂🎉 May your year ahead be filled with boundless creativity, joy, and incredible milestones. We celebrate you today and appreciate everything you bring to the Falhen family! 🥳✨",
        'template_45d' => "Congratulations to {name} ({role}) on completing your first 45 days at Falhen Productions! 🚀🌟 We love having your creativity, dedication, and positive energy on the team. Keep shining and reaching higher! 👏✨",
        'template_90d' => "Huge congratulations to {name} ({role}) on reaching your 90-day milestone and successfully completing probation at Falhen Productions! 🏆🎉 Thank you for your hard work, impact, and brilliance. We are proud to have you on board! 🌟🚀",
        'template_6m' => "Happy 6-Month Anniversary to {name} ({role})! 💫🎊 Celebrating half a year of memorable moments, creative excellence, and great teamwork. Thank you for everything you bring to Falhen Productions! 🥂✨",
        'template_1y' => "Happy 1st Work Anniversary to our exceptional {name} ({role})! 🥂🎉 A whole year of remarkable achievements, inspiring teamwork, and dedication. We appreciate all you do for the Falhen family! 🥳🌟",
        'template_multi_year' => "Happy {years}-Year Work Anniversary to {name} ({role})! 🎖️🌟 Thank you for your continued loyalty, leadership, and outstanding contributions to Falhen Productions over the past {years} years! 🥂🎉",
        'custom_wishes' => []
    ];

    $celeb = $settings['celebration_settings'] ?? [];
    if (!is_array($celeb)) {
        $celeb = [];
    }
    return array_merge($defaults, $celeb);
}

/**
 * Save Celebration Settings
 */
function saveCelebrationSettings($data)
{
    $settings = getSiteSettings();
    $current = getCelebrationSettings();
    $updatedCeleb = array_merge($current, $data);
    $settings['celebration_settings'] = $updatedCeleb;
    saveSiteSettings($settings);
    return $updatedCeleb;
}

/**
 * Save or Update Employee Custom Celebration Wish (HR Curated)
 */
function saveEmployeeCustomBirthdayWish($username, $customWish)
{
    $celebSettings = getCelebrationSettings();
    $uKey = strtolower(trim($username));
    if (!isset($celebSettings['custom_wishes']) || !is_array($celebSettings['custom_wishes'])) {
        $celebSettings['custom_wishes'] = [];
    }
    $celebSettings['custom_wishes'][$uKey] = trim($customWish);
    saveCelebrationSettings($celebSettings);
    return true;
}

/**
 * Get Site Announcements with Optional Category Filtering (Includes Birthdays, 45d/90d Milestones & Work Anniversaries)
 */
function getSiteAnnouncements($category = 'all')
{
    $settings = getSiteSettings();
    $announcements = $settings['site_announcements'] ?? [
        [
            'id' => 1,
            'title' => 'Falhen Q3 Production Roadmap & 8K Cinema Gear Launch',
            'category' => 'Important',
            'posted_by' => 'Henry Falonipe (Creative Director)',
            'date_str' => 'Posted Today at 09:00 AM',
            'content' => 'We are excited to announce the arrival of our new RED V-Raptor and ARRI Alexa Mini LF camera packages. All cinematographers and production crews are requested to complete the gear orientation briefing before booking equipment for upcoming commercial shoots.'
        ],
        [
            'id' => 2,
            'title' => 'Updated Hybrid Work Policy & Health Stipend',
            'category' => 'General',
            'posted_by' => 'Resource & HR Management',
            'date_str' => 'Posted Yesterday',
            'content' => 'The monthly health & wellness reimbursement portal is now open for August submissions. Please ensure all receipts are uploaded under your profile before the 25th of the month.'
        ],
        [
            'id' => 3,
            'title' => 'Annual Studio End-of-Summer Gala & Awards',
            'category' => 'Events',
            'posted_by' => 'Studio Operations',
            'date_str' => 'Posted 3 days ago',
            'content' => 'Save the date! Falhen Productions will host our annual End-of-Summer Gala on August 30th at the Main Soundstage. Details and RSVP forms will be shared shortly.'
        ]
    ];

    // AUTOMATIC CELEBRATIONS CHECK (Birthdays, 45-Day, 90-Day, 6-Month, Work Anniversaries)
    $celebSettings = getCelebrationSettings();
    $autoAnnounce = !empty($celebSettings['auto_announce']);

    if ($autoAnnounce) {
        $todayMonthDay = date('m-d');
        $todayTs = strtotime(date('Y-m-d'));
        $todayYear = (int) date('Y');

        $allStaffAccounts = array_values(getStaffAccountsRepo());
        $adminProfile = getAdminUserProfile();

        $unifiedPeople = [];
        foreach ($allStaffAccounts as $st) {
            $fn = trim($st['full_name'] ?? ($st['name'] ?? ''));
            $un = trim($st['username'] ?? '');
            $em = trim($st['email'] ?? '');
            $key = strtolower($fn ?: $un);
            if (empty($key))
                continue;

            $unifiedPeople[$key] = [
                'username' => $un ?: strtolower(str_replace(' ', '.', $fn)),
                'name' => $fn ?: $un,
                'role' => $st['designation'] ?? ($st['role'] ?? 'Staff Member'),
                'access_role' => $st['role'] ?? 'Staff',
                'avatar' => $st['avatar'] ?? ($st['image'] ?? ''),
                'email' => $em,
                'dob' => $st['dob'] ?? '',
                'created_at' => $st['hire_date'] ?? ($st['created_at'] ?? '2024-01-10')
            ];
        }

        if (!empty($adminProfile) && is_array($adminProfile)) {
            $admFn = trim($adminProfile['full_name'] ?? '');
            $admUn = trim($adminProfile['username'] ?? 'admin');
            $admEm = trim($adminProfile['email'] ?? '');
            $admKey = strtolower($admFn ?: $admUn);

            $matchedKey = null;
            foreach ($unifiedPeople as $k => $p) {
                if ($k === $admKey || strtolower($p['username']) === strtolower($admUn) || (!empty($admEm) && strtolower($p['email']) === strtolower($admEm))) {
                    $matchedKey = $k;
                    break;
                }
            }

            if ($matchedKey) {
                if (!empty($adminProfile['dob']))
                    $unifiedPeople[$matchedKey]['dob'] = $adminProfile['dob'];
                if (!empty($adminProfile['avatar']))
                    $unifiedPeople[$matchedKey]['avatar'] = $adminProfile['avatar'];
                if (!empty($admFn))
                    $unifiedPeople[$matchedKey]['name'] = $admFn;
                if (!empty($adminProfile['designation']))
                    $unifiedPeople[$matchedKey]['role'] = $adminProfile['designation'];
                if (!empty($adminProfile['hire_date']))
                    $unifiedPeople[$matchedKey]['created_at'] = $adminProfile['hire_date'];
            } else {
                $unifiedPeople[$admKey] = [
                    'username' => $admUn,
                    'name' => $admFn ?: 'Admin User',
                    'role' => $adminProfile['designation'] ?? ($adminProfile['role'] ?? 'Super Admin'),
                    'access_role' => $adminProfile['role'] ?? 'Super Admin',
                    'avatar' => $adminProfile['avatar'] ?? '',
                    'email' => $admEm,
                    'dob' => $adminProfile['dob'] ?? '',
                    'created_at' => $adminProfile['hire_date'] ?? '2023-01-01'
                ];
            }
        }

        if (function_exists('getTeamMembers')) {
            $siteTeamMembers = array_values(getTeamMembers());
            foreach ($siteTeamMembers as $tm) {
                $tmName = trim($tm['name'] ?? '');
                if (empty($tmName))
                    continue;
                $tmKey = strtolower($tmName);

                if (isset($unifiedPeople[$tmKey])) {
                    if (empty($unifiedPeople[$tmKey]['dob']) && !empty($tm['dob'])) {
                        $unifiedPeople[$tmKey]['dob'] = $tm['dob'];
                    }
                    if (empty($unifiedPeople[$tmKey]['avatar']) && !empty($tm['image'])) {
                        $unifiedPeople[$tmKey]['avatar'] = $tm['image'];
                    }
                    if (!empty($tm['role']) && (empty($unifiedPeople[$tmKey]['role']) || in_array($unifiedPeople[$tmKey]['role'], ['Staff', 'Staff Member']))) {
                        $unifiedPeople[$tmKey]['role'] = $tm['role'];
                    }
                } else {
                    $unifiedPeople[$tmKey] = [
                        'username' => strtolower(str_replace(' ', '.', $tmName)),
                        'name' => $tmName,
                        'role' => $tm['role'] ?? ($tm['title'] ?? 'Team Member'),
                        'access_role' => 'Staff',
                        'avatar' => $tm['image'] ?? '',
                        'email' => strtolower(str_replace(' ', '.', $tmName)) . '@falhen.com',
                        'dob' => $tm['dob'] ?? '',
                        'created_at' => $tm['hire_date'] ?? ($tm['created_at'] ?? '2024-01-01')
                    ];
                }
            }
        }

        $celebrationAnnouncements = [];
        $celebIds = 9000;

        foreach ($unifiedPeople as $st) {
            $stName = $st['name'] ?? 'Team Member';
            $stRole = $st['role'] ?? 'Staff Member';
            $stAvatar = $st['avatar'] ?? '';
            $stUser = strtolower(trim($st['username'] ?? ''));
            $stEmail = strtolower(trim($st['email'] ?? ''));
            $firstName = explode(' ', trim($stName))[0] ?? $stName;
            $authorTitle = $celebSettings['author_title'] ?? 'Falhen HR & Culture Team';

            $customWishes = $celebSettings['custom_wishes'] ?? [];
            $userCustomWish = $customWishes[$stUser] ?? ($customWishes[$stEmail] ?? ($customWishes[strtolower(trim($stName))] ?? ''));

            // 1. BIRTHDAY CHECK
            $dob = $st['dob'] ?? '';
            if (!empty($dob) && !empty($celebSettings['enable_birthdays'])) {
                $dobTime = strtotime($dob);
                if ($dobTime && date('m-d', $dobTime) === $todayMonthDay) {
                    if (!empty($userCustomWish)) {
                        $content = str_replace(['{name}', '{role}', '{first_name}'], [$stName, $stRole, $firstName], $userCustomWish);
                    } else {
                        $template = $celebSettings['default_template'] ?? "Wishing our fantastic {name} ({role}) a very Happy Birthday! 🎂🎉 May your year ahead be filled with boundless creativity, joy, and incredible milestones. We celebrate you today and appreciate everything you bring to the Falhen family! 🥳✨";
                        $content = str_replace(['{name}', '{role}', '{first_name}'], [$stName, $stRole, $firstName], $template);
                    }

                    $celebIds++;
                    $celebrationAnnouncements[] = [
                        'id' => $celebIds,
                        'is_birthday' => true,
                        'is_celebration' => true,
                        'celebration_type' => 'birthday',
                        'employee_name' => $stName,
                        'employee_role' => $stRole,
                        'avatar' => $stAvatar,
                        'title' => '🎉 Happy Birthday, ' . $stName . '! 🎂',
                        'category' => 'Celebration',
                        'posted_by' => $authorTitle,
                        'date_str' => 'Birthday Today 🎈',
                        'content' => $content
                    ];
                }
            }

            // 2. WORK ANNIVERSARIES & MILESTONES CHECK (45d, 90d, 6m, 1y, 2y+)
            $startDate = $st['created_at'] ?? '';
            if (!empty($startDate)) {
                $startTs = strtotime(date('Y-m-d', strtotime($startDate)));
                if ($startTs && $todayTs >= $startTs) {
                    $daysEmployed = (int) round(($todayTs - $startTs) / 86400);

                    // 45-Day Milestone
                    if ($daysEmployed === 45 && !empty($celebSettings['enable_45d'])) {
                        $template = $celebSettings['template_45d'] ?? "Congratulations to {name} ({role}) on completing your first 45 days at Falhen Productions! 🚀🌟 We love having your creativity, dedication, and positive energy on the team. Keep shining and reaching higher! 👏✨";
                        $content = str_replace(['{name}', '{role}', '{first_name}'], [$stName, $stRole, $firstName], $template);
                        $celebIds++;
                        $celebrationAnnouncements[] = [
                            'id' => $celebIds,
                            'is_celebration' => true,
                            'celebration_type' => 'milestone_45d',
                            'employee_name' => $stName,
                            'employee_role' => $stRole,
                            'avatar' => $stAvatar,
                            'title' => '🌟 45-Day Milestone: Congratulations ' . $stName . '! 🚀',
                            'category' => 'Celebration',
                            'posted_by' => $authorTitle,
                            'date_str' => '45-Day Milestone 🌟',
                            'content' => $content
                        ];
                    }

                    // 90-Day Milestone (Probation Completion)
                    if ($daysEmployed === 90 && !empty($celebSettings['enable_90d'])) {
                        $template = $celebSettings['template_90d'] ?? "Huge congratulations to {name} ({role}) on reaching your 90-day milestone and successfully completing probation at Falhen Productions! 🏆🎉 Thank you for your hard work, impact, and brilliance. We are proud to have you on board! 🌟🚀";
                        $content = str_replace(['{name}', '{role}', '{first_name}'], [$stName, $stRole, $firstName], $template);
                        $celebIds++;
                        $celebrationAnnouncements[] = [
                            'id' => $celebIds,
                            'is_celebration' => true,
                            'celebration_type' => 'milestone_90d',
                            'employee_name' => $stName,
                            'employee_role' => $stRole,
                            'avatar' => $stAvatar,
                            'title' => '🏆 90-Day Milestone: Congratulations ' . $stName . '! 🎉',
                            'category' => 'Celebration',
                            'posted_by' => $authorTitle,
                            'date_str' => '90-Day Milestone 🏆',
                            'content' => $content
                        ];
                    }

                    // 6-Month / Half-Year Milestone (Day 182)
                    if ($daysEmployed === 182 && !empty($celebSettings['enable_6m'])) {
                        $template = $celebSettings['template_6m'] ?? "Happy 6-Month Anniversary to {name} ({role})! 💫🎊 Celebrating half a year of memorable moments, creative excellence, and great teamwork. Thank you for everything you bring to Falhen Productions! 🥂✨";
                        $content = str_replace(['{name}', '{role}', '{first_name}'], [$stName, $stRole, $firstName], $template);
                        $celebIds++;
                        $celebrationAnnouncements[] = [
                            'id' => $celebIds,
                            'is_celebration' => true,
                            'celebration_type' => 'milestone_6m',
                            'employee_name' => $stName,
                            'employee_role' => $stRole,
                            'avatar' => $stAvatar,
                            'title' => '💫 Happy 6-Month Anniversary, ' . $stName . '! 🎊',
                            'category' => 'Celebration',
                            'posted_by' => $authorTitle,
                            'date_str' => '6-Month Anniversary 💫',
                            'content' => $content
                        ];
                    }

                    // Annual Work Anniversaries (1 Year, 2 Years, 3 Years, etc.)
                    $startMonthDay = date('m-d', $startTs);
                    $startYear = (int) date('Y', $startTs);
                    if ($startMonthDay === $todayMonthDay && $todayYear > $startYear && !empty($celebSettings['enable_anniversaries'])) {
                        $years = $todayYear - $startYear;
                        if ($years === 1) {
                            $template = $celebSettings['template_1y'] ?? "Happy 1st Work Anniversary to our exceptional {name} ({role})! 🥂🎉 A whole year of remarkable achievements, inspiring teamwork, and dedication. We appreciate all you do for the Falhen family! 🥳🌟";
                            $content = str_replace(['{name}', '{role}', '{first_name}', '{years}'], [$stName, $stRole, $firstName, $years], $template);
                            $title = '🥂 Happy 1st Work Anniversary, ' . $stName . '! 🎉';
                            $dateTag = '1-Year Work Anniversary 🥂';
                        } else {
                            $template = $celebSettings['template_multi_year'] ?? "Happy {years}-Year Work Anniversary to {name} ({role})! 🎖️🌟 Thank you for your continued loyalty, leadership, and outstanding contributions to Falhen Productions over the past {years} years! 🥂🎉";
                            $content = str_replace(['{name}', '{role}', '{first_name}', '{years}'], [$stName, $stRole, $firstName, $years], $template);
                            $title = '🎖️ Happy ' . $years . '-Year Work Anniversary, ' . $stName . '! 🌟';
                            $dateTag = $years . '-Year Work Anniversary 🎖️';
                        }

                        $celebIds++;
                        $celebrationAnnouncements[] = [
                            'id' => $celebIds,
                            'is_celebration' => true,
                            'celebration_type' => 'work_anniversary',
                            'employee_name' => $stName,
                            'employee_role' => $stRole,
                            'avatar' => $stAvatar,
                            'title' => $title,
                            'category' => 'Celebration',
                            'posted_by' => $authorTitle,
                            'date_str' => $dateTag,
                            'content' => $content
                        ];
                    }
                }
            }
        }

        if (!empty($celebrationAnnouncements)) {
            $announcements = array_merge($celebrationAnnouncements, $announcements);
        }
    }

    if ($category !== 'all' && !empty($category)) {
        $categoryLower = strtolower(trim($category));
        $announcements = array_values(array_filter($announcements, function ($item) use ($categoryLower) {
            return strtolower(trim($item['category'] ?? '')) === $categoryLower;
        }));
    }

    return $announcements;
}

/**
 * Post New Site Announcement (HR & Admin)
 */
function postSiteAnnouncement($data)
{
    $settings = getSiteSettings();
    $announcements = getSiteAnnouncements('all');
    $newId = count($announcements) + 1;

    $newAnnouncement = [
        'id' => $newId,
        'title' => trim($data['title'] ?? 'Company Update'),
        'category' => ucfirst(trim($data['category'] ?? 'General')),
        'posted_by' => trim($data['posted_by'] ?? 'HR & Studio Ops'),
        'date_str' => 'Posted Today at ' . date('h:i A'),
        'content' => trim($data['content'] ?? '')
    ];

    array_unshift($announcements, $newAnnouncement);
    $settings['site_announcements'] = $announcements;
    saveSiteSettings($settings);

    return $newAnnouncement;
}

/**
 * Get all leave requests from JSON storage
 */
function getLeaveRequests()
{
    $filePath = __DIR__ . '/../config/leave_requests.json';
    if (!file_exists($filePath)) {
        // Default initial seed data if file does not exist yet
        $initialData = [
            [
                'id' => 1,
                'username' => 'mojisola',
                'staff_name' => 'Mojisola Emjay',
                'staff_role' => 'HR Manager',
                'type' => 'Annual Leave',
                'dates' => 'Sep 01, 2026 – Sep 03, 2026 (3 Days)',
                'reason' => 'End of Summer Studio Break',
                'status' => 'Pending HR Approval',
                'status_type' => 'pending',
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 2,
                'username' => 'mojisola',
                'staff_name' => 'Mojisola Emjay',
                'staff_role' => 'HR Manager',
                'type' => 'Annual Leave',
                'dates' => 'Aug 10, 2026 – Aug 12, 2026 (3 Days)',
                'reason' => 'Family Vacation & Personal Time',
                'status' => 'Approved',
                'status_type' => 'approved',
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 3,
                'username' => 'victoria',
                'staff_name' => 'Victoria Opemipo',
                'staff_role' => 'Creative Director',
                'type' => 'Casual Leave',
                'dates' => 'Aug 28, 2026 (1 Day)',
                'reason' => 'Personal Errand & Administrative Work',
                'status' => 'Pending HR Approval',
                'status_type' => 'pending',
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 4,
                'username' => 'oluwatosin',
                'staff_name' => 'Oluwatosin Ligali',
                'staff_role' => 'Lead Developer',
                'type' => 'Annual Leave',
                'dates' => 'Sep 15, 2026 – Sep 20, 2026 (5 Days)',
                'reason' => 'Annual Recess & Rest',
                'status' => 'Approved',
                'status_type' => 'approved',
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 5,
                'username' => 'daniel.ifeoluwa',
                'staff_name' => 'Daniel Ifeoluwa',
                'staff_role' => 'Staff',
                'type' => 'Sick Leave',
                'dates' => 'Jul 04, 2026 (1 Day)',
                'reason' => 'Medical Checkup',
                'status' => 'Approved',
                'status_type' => 'approved',
                'created_at' => date('Y-m-d H:i:s')
            ]
        ];
        @file_put_contents($filePath, json_encode($initialData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $initialData;
    }

    $content = @file_get_contents($filePath);
    $data = json_decode($content, true);
    return is_array($data) ? $data : [];
}

/**
 * Submit a new leave request with custom Start & End Dates
 */
function submitLeaveRequest($username, $fullName, $role, $type, $startDateInput = '', $endDateInput = '', $duration = 1, $reason = '')
{
    $requests = getLeaveRequests();

    $startTs = !empty($startDateInput) ? strtotime($startDateInput) : strtotime('+1 day');
    $days = max(1, (int) $duration);

    if (!empty($endDateInput)) {
        $endTs = strtotime($endDateInput);
        if ($endTs < $startTs) {
            $endTs = $startTs;
        }
        $calcDays = max(1, round(($endTs - $startTs) / 86400) + 1);
        $days = (int) $calcDays;
    } else {
        $endTs = strtotime('+' . ($days - 1) . ' days', $startTs);
    }

    $startStr = date('M d, Y', $startTs);
    $endStr = date('M d, Y', $endTs);

    $dateStr = ($startStr === $endStr || $days === 1)
        ? "{$startStr} (1 Day)"
        : "{$startStr} – {$endStr} ({$days} Days)";

    $newRequest = [
        'id' => time() . rand(100, 999),
        'username' => strtolower(trim($username)),
        'staff_name' => $fullName,
        'staff_role' => $role,
        'type' => trim($type),
        'start_date' => date('Y-m-d', $startTs),
        'end_date' => date('Y-m-d', $endTs),
        'duration' => $days,
        'dates' => $dateStr,
        'reason' => trim($reason),
        'status' => 'Pending HR Approval',
        'status_type' => 'pending',
        'created_at' => date('Y-m-d H:i:s')
    ];

    // Unshift so new request appears at top of history
    array_unshift($requests, $newRequest);

    $filePath = __DIR__ . '/../config/leave_requests.json';
    @file_put_contents($filePath, json_encode($requests, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $newRequest;
}

/**
 * Update Leave Request Status (HR & Admin)
 */
function updateLeaveRequestStatus($requestId, $newStatus)
{
    $requests = getLeaveRequests();
    $updated = false;

    foreach ($requests as &$req) {
        if ((string) ($req['id'] ?? '') === (string) $requestId) {
            $statusClean = ucfirst(strtolower(trim($newStatus)));
            if ($statusClean === 'Approved') {
                $req['status'] = 'Approved';
                $req['status_type'] = 'approved';
            } elseif ($statusClean === 'Rejected') {
                $req['status'] = 'Rejected';
                $req['status_type'] = 'rejected';
            } else {
                $req['status'] = $statusClean;
                $req['status_type'] = strtolower($statusClean);
            }
            $req['updated_at'] = date('Y-m-d H:i:s');
            $updated = true;
            break;
        }
    }
    unset($req);

    if ($updated) {
        $filePath = __DIR__ . '/../config/leave_requests.json';
        @file_put_contents($filePath, json_encode($requests, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    return $updated;
}

/**
 * Calculate dynamic leave balance statistics for a user
 */
function getUserLeaveStats($username)
{
    $allRequests = getLeaveRequests();
    $userRequests = array_filter($allRequests, function ($req) use ($username) {
        return strtolower(trim($req['username'] ?? '')) === strtolower(trim($username));
    });

    $allowanceMap = [
        'Annual Leave' => 20,
        'Sick Leave' => 7,
        'Casual Leave' => 5
    ];

    $usedMap = [
        'Annual Leave' => 0,
        'Sick Leave' => 0,
        'Casual Leave' => 0
    ];

    foreach ($userRequests as $req) {
        $statusType = strtolower(trim($req['status_type'] ?? ''));
        // Include approved and pending requests in used calculation
        if ($statusType === 'approved' || $statusType === 'pending') {
            $type = trim($req['type'] ?? '');
            $dur = max(1, intval($req['duration'] ?? 1));

            if (isset($usedMap[$type])) {
                $usedMap[$type] += $dur;
            } else if (stripos($type, 'annual') !== false) {
                $usedMap['Annual Leave'] += $dur;
            } else if (stripos($type, 'sick') !== false) {
                $usedMap['Sick Leave'] += $dur;
            } else if (stripos($type, 'casual') !== false) {
                $usedMap['Casual Leave'] += $dur;
            }
        }
    }

    $annualRemaining = max(0, $allowanceMap['Annual Leave'] - $usedMap['Annual Leave']);
    $sickRemaining = max(0, $allowanceMap['Sick Leave'] - $usedMap['Sick Leave']);
    $casualRemaining = max(0, $allowanceMap['Casual Leave'] - $usedMap['Casual Leave']);

    return [
        'annual' => [
            'total' => $allowanceMap['Annual Leave'],
            'used' => $usedMap['Annual Leave'],
            'remaining' => $annualRemaining
        ],
        'sick' => [
            'total' => $allowanceMap['Sick Leave'],
            'used' => $usedMap['Sick Leave'],
            'remaining' => $sickRemaining
        ],
        'casual' => [
            'total' => $allowanceMap['Casual Leave'],
            'used' => $usedMap['Casual Leave'],
            'remaining' => $casualRemaining
        ]
    ];
}

/**
 * Fetch persistent team comms messages
 */
function getCommsMessages($channel = 'general')
{
    $filePath = __DIR__ . '/../config/comms_messages.json';
    if (!file_exists($filePath)) {
        $initialData = [
            [
                'id' => 1,
                'channel' => 'general',
                'username' => 'henry',
                'sender_name' => 'Henry Falonipe',
                'sender_role' => 'Creative Director',
                'message' => 'Good morning team! Please remember to submit your weekly production briefing updates.',
                'time_str' => '09:00 AM',
                'created_at' => date('Y-m-d 09:00:00')
            ],
            [
                'id' => 2,
                'channel' => 'general',
                'username' => 'victoria',
                'sender_name' => 'Victoria Opemipo',
                'sender_role' => 'Creative Director',
                'message' => 'Reviewing the latest color grade drafts for the RED V-Raptor footage now.',
                'time_str' => '09:15 AM',
                'created_at' => date('Y-m-d 09:15:00')
            ],
            [
                'id' => 3,
                'channel' => 'general',
                'username' => 'daniel',
                'sender_name' => 'Daniel Ifeoluwa',
                'sender_role' => 'Operations Manager',
                'message' => 'Call sheets for next week\'s commercial shoot have been uploaded under Operations.',
                'time_str' => '10:30 AM',
                'created_at' => date('Y-m-d 10:30:00')
            ],
            [
                'id' => 4,
                'channel' => 'production',
                'username' => 'oluwatosin',
                'sender_name' => 'Oluwatosin Ligali',
                'sender_role' => 'Lead Developer',
                'message' => 'Gear orientation briefing scheduled for tomorrow at 2 PM.',
                'time_str' => '11:00 AM',
                'created_at' => date('Y-m-d 11:00:00')
            ],
            [
                'id' => 5,
                'channel' => 'hr-helpdesk',
                'username' => 'mojisola',
                'sender_name' => 'Mojisola Emjay',
                'sender_role' => 'HR Manager',
                'message' => 'Monthly health reimbursement claims are open until the 25th.',
                'time_str' => '11:30 AM',
                'created_at' => date('Y-m-d 11:30:00')
            ]
        ];
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        @file_put_contents($filePath, json_encode($initialData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $initialData;
    }

    $content = @file_get_contents($filePath);
    $data = json_decode($content, true);
    if (!is_array($data)) {
        return [];
    }
    if ($channel !== null && $channel !== 'all' && $channel !== '') {
        $data = array_values(array_filter($data, function ($m) use ($channel) {
            return strtolower($m['channel'] ?? '') === strtolower($channel);
        }));
    }
    return $data;
}

/**
 * Send a new comms message
 */
function sendCommsMessage($username, $senderName, $senderRole, $channel, $messageText)
{
    $messages = getCommsMessages();
    $newMsg = [
        'id' => time() . rand(100, 999),
        'channel' => strtolower(trim($channel)),
        'username' => strtolower(trim($username)),
        'sender_name' => trim($senderName),
        'sender_role' => trim($senderRole),
        'message' => trim($messageText),
        'time_str' => date('h:i A'),
        'created_at' => date('Y-m-d H:i:s')
    ];
    $messages[] = $newMsg;

    $filePath = __DIR__ . '/../config/comms_messages.json';
    @file_put_contents($filePath, json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $newMsg;
}

/**
 * Studio Calls Repository Functions
 */
function getStudioCallsFile()
{
    return __DIR__ . '/../config/studio_calls.json';
}

function getActiveStudioCalls()
{
    $file = getStudioCallsFile();
    if (!file_exists($file))
        return [];
    $data = json_decode(@file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function saveActiveStudioCalls($calls)
{
    $file = getStudioCallsFile();
    @file_put_contents($file, json_encode(array_values($calls), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function initiateStudioCallState($callerUser, $callerName, $callerAvatar, $receiverUser, $receiverName, $receiverAvatar, $callType = 'audio')
{
    $calls = getActiveStudioCalls();
    $callId = 'call_' . time() . '_' . rand(100, 999);

    $now = time();
    $calls = array_filter($calls, fn($c) => ($now - ($c['created_at'] ?? 0)) < 300);

    $newCall = [
        'call_id' => $callId,
        'caller_username' => getCanonicalUsername($callerUser),
        'caller_name' => $callerName,
        'caller_avatar' => $callerAvatar,
        'receiver_username' => getCanonicalUsername($receiverUser),
        'receiver_name' => $receiverName,
        'receiver_avatar' => $receiverAvatar,
        'type' => $callType,
        'status' => 'ringing',
        'created_at' => $now
    ];

    $calls[] = $newCall;
    saveActiveStudioCalls($calls);
    return $newCall;
}

function updateStudioCallStatus($callId, $status)
{
    $calls = getActiveStudioCalls();
    $updated = null;
    foreach ($calls as &$c) {
        if (($c['call_id'] ?? '') === $callId) {
            $c['status'] = $status;
            $updated = $c;
            break;
        }
    }
    saveActiveStudioCalls($calls);
    return $updated;
}

function checkUserStudioCallState($username)
{
    $userCanon = getCanonicalUsername($username);
    if (empty($userCanon))
        return null;

    $calls = getActiveStudioCalls();
    $now = time();

    // Check for incoming call targeted at this user
    foreach ($calls as $c) {
        if (($c['receiver_username'] ?? '') === $userCanon && ($c['status'] ?? '') === 'ringing' && ($now - ($c['created_at'] ?? 0)) < 60) {
            return [
                'role' => 'receiver',
                'call' => $c
            ];
        }
    }

    // Check for caller's active call status update
    foreach ($calls as $c) {
        if (($c['caller_username'] ?? '') === $userCanon && ($now - ($c['created_at'] ?? 0)) < 300) {
            return [
                'role' => 'caller',
                'call' => $c
            ];
        }
    }

    return null;
}

/**
 * Get Canonical Short Username for Consistent Channel Mapping
 */
function getCanonicalUsername($username)
{
    $u = strtolower(trim((string) $username));
    if (empty($u))
        return '';

    // If username is "admin", inspect active session full_name & email
    if ($u === 'admin') {
        $sessName = strtolower($_SESSION['admin_full_name'] ?? $_SESSION['admin_name'] ?? '');
        $sessEmail = strtolower($_SESSION['admin_email'] ?? '');
        if (str_contains($sessName, 'oluwatosin') || str_contains($sessName, 'ligali') || str_contains($sessEmail, 'ligali') || str_contains($sessEmail, 'oluwatosin')) {
            return 'oluwatosin';
        }
        if (str_contains($sessName, 'mojisola') || str_contains($sessEmail, 'mojisola')) {
            return 'mojisola';
        }
        if (str_contains($sessName, 'daniel') || str_contains($sessEmail, 'daniel')) {
            return 'daniel';
        }
        if (str_contains($sessName, 'victoria') || str_contains($sessEmail, 'victoria')) {
            return 'victoria';
        }
        if (str_contains($sessName, 'henry') || str_contains($sessEmail, 'henry')) {
            return 'henry';
        }
    }

    $aliasMap = [
        'kingsley.falonipe' => 'kingsley',
        'kingsley' => 'kingsley',
        'mojisola.emjay' => 'mojisola',
        'mojisola' => 'mojisola',
        'henry' => 'henry',
        'henry.falonipe' => 'henry',
        'daniel.ifeoluwa' => 'daniel',
        'daniel' => 'daniel',
        'victoria.opemipo' => 'victoria',
        'victoria' => 'victoria',
        'ligali.oluwatosin' => 'oluwatosin',
        'oluwatosin.king' => 'oluwatosin',
        'oluwatosin' => 'oluwatosin',
        'micheal.otuwho' => 'micheal',
        'micheal' => 'micheal',
        'lisa.okoli' => 'lisa',
        'lisa' => 'lisa'
    ];

    if (isset($aliasMap[$u])) {
        return $aliasMap[$u];
    }

    if (str_contains($u, '.')) {
        return explode('.', $u)[0];
    }

    return $u;
}

/**
 * Helper to generate consistent channel key for direct messages between two users
 */
function getDmChannelKey($user1, $user2)
{
    $c1 = getCanonicalUsername($user1);
    $c2 = getCanonicalUsername($user2);
    $arr = [$c1, $c2];
    sort($arr);
    return 'dm_' . implode('_', $arr);
}

/**
 * Dynamic calculation of staff contacts sorted by DM frequency and recency
 */
function getSortedRecentDmContacts($currentUsername)
{
    $repo = getStaffAccountsRepo();
    $allMessages = getCommsMessages();
    $userLower = strtolower(trim($currentUsername));
    $userEmail = strtolower(trim($_SESSION['admin_email'] ?? ''));
    $userFullName = strtolower(trim($_SESSION['admin_name'] ?? ''));

    // Extract current user's first name
    $currentUserFirstName = '';
    if (!empty($userFullName)) {
        $currentUserFirstName = strtolower(explode(' ', $userFullName)[0]);
    }

    $contactsMap = [];
    foreach ($repo as $staff) {
        $stUsername = strtolower(trim($staff['username'] ?? ''));
        $stEmail = strtolower(trim($staff['email'] ?? ''));
        $stFullName = strtolower(trim($staff['full_name'] ?? ''));

        if (empty($stUsername))
            continue;

        // Extract staff's first name
        $rawFullName = trim($staff['full_name'] ?? 'Staff Member');
        $nameParts = explode(' ', $rawFullName);
        $firstName = $nameParts[0] ?? $rawFullName;
        $stFirstNameLower = strtolower($firstName);

        // 1. Skip if username matches
        if ($stUsername === $userLower)
            continue;

        // 2. Skip if email matches
        if (!empty($userEmail) && $stEmail === $userEmail)
            continue;

        // 3. Skip if full name matches
        if (!empty($userFullName) && $stFullName === $userFullName)
            continue;

        // 4. Skip if first name matches current user's first name (prevents self-chatting under name variations)
        if (!empty($currentUserFirstName) && $stFirstNameLower === $currentUserFirstName)
            continue;

        $u1 = getCanonicalUsername($userLower);
        $u2 = getCanonicalUsername($stUsername);
        $dmKey = getDmChannelKey($userLower, $stUsername);

        // Calculate total messages exchanged & latest timestamp
        $msgCount = 0;
        $latestTime = 0;

        foreach ($allMessages as $msg) {
            $ch = strtolower(trim($msg['channel'] ?? ''));
            $isMatch = false;

            if ($ch === $dmKey) {
                $isMatch = true;
            } elseif (str_starts_with($ch, 'dm_')) {
                $parts = explode('_', substr($ch, 3));
                if (count($parts) === 2) {
                    $c1 = getCanonicalUsername($parts[0]);
                    $c2 = getCanonicalUsername($parts[1]);
                    if (($c1 === $u1 && $c2 === $u2) || ($c1 === $u2 && $c2 === $u1)) {
                        $isMatch = true;
                    }
                }
            }

            if ($isMatch) {
                $msgCount++;
                $ts = strtotime($msg['created_at'] ?? 'now');
                if ($ts > $latestTime) {
                    $latestTime = $ts;
                }
            }
        }

        $contactsMap[$stUsername] = [
            'username' => $stUsername,
            'first_name' => $firstName,
            'full_name' => $rawFullName,
            'role' => $staff['role'] ?? 'Staff',
            'avatar' => $staff['avatar'] ?? '',
            'msg_count' => $msgCount,
            'latest_time' => $latestTime
        ];
    }

    // Sort staff contacts: Most messages first, then latest message time, then name
    usort($contactsMap, function ($a, $b) {
        if ($a['msg_count'] !== $b['msg_count']) {
            return $b['msg_count'] <=> $a['msg_count'];
        }
        if ($a['latest_time'] !== $b['latest_time']) {
            return $b['latest_time'] <=> $a['latest_time'];
        }
        return strcmp($a['first_name'], $b['first_name']);
    });

    return $contactsMap;
}

/**
 * Studio Tasks (Zoho Style Kanban Board) Repository Functions
 */
function getStudioTasksFile()
{
    return __DIR__ . '/../config/studio_tasks.json';
}

function getStudioTasksRepo()
{
    $filePath = getStudioTasksFile();
    if (!file_exists($filePath)) {
        $initialTasks = [
            [
                'id' => 'task_1',
                'title' => 'Scout Locations',
                'description' => 'Find 2 indoor studio options with high ceilings and sound proofing.',
                'assignee_username' => 'oluwatosin',
                'assignee_name' => 'Oluwatosin Ligali',
                'assignee_avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/f_auto,q_auto/v1786714111/falhen/team/q4atws8zhxaogyzm8bgw.png',
                'stage' => 'concept',
                'due_date' => '2026-07-10',
                'due_date_str' => 'Jul 10',
                'priority' => 'High',
                'tags' => ['Location Scout', 'Indoor Studio'],
                'checklist' => [
                    ['id' => 'item_1', 'text' => 'Inspect Soundstage A ceiling height', 'completed' => true],
                    ['id' => 'item_2', 'text' => 'Verify acoustic dampening', 'completed' => false]
                ],
                'comments_count' => 0,
                'attachments_count' => 0,
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 'task_2',
                'title' => 'Draft Logo Concepts',
                'description' => 'Create 3 variations based on brief.',
                'assignee_username' => 'oluwatosin',
                'assignee_name' => 'Oluwatosin Ligali',
                'assignee_avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/f_auto,q_auto/v1786714111/falhen/team/q4atws8zhxaogyzm8bgw.png',
                'stage' => 'primary',
                'due_date' => '2026-07-05',
                'due_date_str' => 'Jul 5',
                'priority' => 'Medium',
                'tags' => ['Branding', 'Vector'],
                'checklist' => [
                    ['id' => 'item_1', 'text' => 'Monochrome sketch draft', 'completed' => true],
                    ['id' => 'item_2', 'text' => 'Full color presentation deck', 'completed' => true]
                ],
                'comments_count' => 0,
                'attachments_count' => 0,
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 'task_3',
                'title' => 'RED V-Raptor Gear Orientation Briefing',
                'description' => 'Review camera rig calibration and lens packages.',
                'assignee_username' => 'victoria',
                'assignee_name' => 'Victoria Opemipo',
                'assignee_avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/f_auto,q_auto/v1786714111/falhen/team/q4atws8zhxaogyzm8bgw.png',
                'stage' => 'ongoing',
                'due_date' => '2026-08-28',
                'due_date_str' => 'Aug 28',
                'priority' => 'Urgent',
                'tags' => ['Camera Gear', 'RED V-Raptor', '8K Cinema'],
                'checklist' => [
                    ['id' => 'item_1', 'text' => 'Calibrate V-Mount batteries', 'completed' => true],
                    ['id' => 'item_2', 'text' => 'Mount anamorphic prime lenses', 'completed' => false],
                    ['id' => 'item_3', 'text' => 'Test wireless follow focus unit', 'completed' => false]
                ],
                'comments_count' => 2,
                'attachments_count' => 1,
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 'task_4',
                'title' => 'Q3 Commercial Showreel Final Cut Sync',
                'description' => 'Master sound mixing and color grade output.',
                'assignee_username' => 'victoria',
                'assignee_name' => 'Victoria Opemipo',
                'assignee_avatar' => '',
                'stage' => 'pending_review',
                'due_date' => '2026-09-02',
                'due_date_str' => 'Sep 02',
                'priority' => 'Medium',
                'tags' => ['Showreel', 'Post Production'],
                'checklist' => [
                    ['id' => 'item_1', 'text' => 'Export ProRes 422 Master', 'completed' => false]
                ],
                'comments_count' => 1,
                'attachments_count' => 0,
                'created_at' => date('Y-m-d H:i:s')
            ],
            [
                'id' => 'task_5',
                'title' => 'August Health Stipend Audit & Verification',
                'description' => 'Verify receipts and disburse health reimbursements.',
                'assignee_username' => 'mojisola',
                'assignee_name' => 'Mojisola Emjay',
                'assignee_avatar' => 'https://res.cloudinary.com/pnabfi91/image/upload/v1786714006/falhen/team/ini79za7jvbjokrf1dup.jpg',
                'stage' => 'completed',
                'due_date' => '2026-08-25',
                'due_date_str' => 'Aug 25',
                'priority' => 'Low',
                'tags' => ['HR', 'Finance'],
                'checklist' => [
                    ['id' => 'item_1', 'text' => 'Audit 12 submitted receipts', 'completed' => true],
                    ['id' => 'item_2', 'text' => 'Process payroll transfers', 'completed' => true]
                ],
                'comments_count' => 4,
                'attachments_count' => 2,
                'created_at' => date('Y-m-d H:i:s')
            ]
        ];
        $dir = dirname($filePath);
        if (!is_dir($dir))
            @mkdir($dir, 0777, true);
        @file_put_contents($filePath, json_encode($initialTasks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $initialTasks;
    }
    $content = @file_get_contents($filePath);
    $data = json_decode($content, true);
    return is_array($data) ? $data : [];
}

function saveStudioTasksRepo($tasks)
{
    $filePath = getStudioTasksFile();
    @file_put_contents($filePath, json_encode(array_values($tasks), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function createStudioTask($data)
{
    $tasks = getStudioTasksRepo();
    $id = 'task_' . time() . '_' . rand(10, 99);
    $dueDateStr = !empty($data['due_date']) ? date('M d', strtotime($data['due_date'])) : 'No date';

    // Parse tags (comma separated)
    $tagsRaw = trim($data['tags'] ?? '');
    $tags = [];
    if (!empty($tagsRaw)) {
        $parts = explode(',', $tagsRaw);
        foreach ($parts as $p) {
            $t = trim($p);
            if (!empty($t))
                $tags[] = $t;
        }
    }

    // Parse checklist (newline separated lines or array)
    $checklistRaw = $data['checklist'] ?? '';
    $checklist = [];
    if (is_array($checklistRaw)) {
        $checklist = $checklistRaw;
    } else if (is_string($checklistRaw) && !empty(trim($checklistRaw))) {
        $lines = explode("\n", $checklistRaw);
        $idx = 1;
        foreach ($lines as $ln) {
            $txt = trim($ln);
            if (!empty($txt)) {
                $checklist[] = [
                    'id' => 'item_' . $idx++,
                    'text' => $txt,
                    'completed' => false
                ];
            }
        }
    }

    $attachments = [];
    if (!empty($data['attachment_url'])) {
        $attachments[] = [
            'name' => $data['attachment_name'] ?? 'Task Attachment',
            'url' => $data['attachment_url'],
            'uploaded_at' => date('Y-m-d H:i:s')
        ];
    }

    $assignees = $data['assignees'] ?? [];
    $primaryUser = !empty($assignees) ? ($assignees[0]['username'] ?? '') : ($data['assignee_username'] ?? '');
    $primaryName = !empty($assignees) ? implode(', ', array_column($assignees, 'name')) : ($data['assignee_name'] ?? 'Unassigned');
    $primaryAvatar = !empty($assignees) ? ($assignees[0]['avatar'] ?? '') : ($data['assignee_avatar'] ?? '');

    $newTask = [
        'id' => $id,
        'title' => trim($data['title'] ?? 'Untitled Task'),
        'client_org' => trim($data['client_org'] ?? ''),
        'description' => trim($data['description'] ?? ''),
        'assignees' => $assignees,
        'assignee_username' => $primaryUser,
        'assignee_name' => $primaryName,
        'assignee_avatar' => $primaryAvatar,
        'stage' => strtolower(trim($data['stage'] ?? 'ideas')),
        'due_date' => trim($data['due_date'] ?? date('Y-m-d')),
        'due_date_str' => $dueDateStr,
        'priority' => trim($data['priority'] ?? 'Medium'),
        'tags' => $tags,
        'checklist' => $checklist,
        'attachments' => $attachments,
        'comments_count' => 0,
        'attachments_count' => count($attachments),
        'created_at' => date('Y-m-d H:i:s')
    ];

    array_unshift($tasks, $newTask);
    saveStudioTasksRepo($tasks);
    return $newTask;
}

function toggleTaskChecklistItem($taskId, $itemId)
{
    $tasks = getStudioTasksRepo();
    $updated = null;
    foreach ($tasks as &$t) {
        if (($t['id'] ?? '') === $taskId && !empty($t['checklist'])) {
            foreach ($t['checklist'] as &$item) {
                if (($item['id'] ?? '') === $itemId) {
                    $item['completed'] = !($item['completed'] ?? false);
                    $updated = $t;
                    break 2;
                }
            }
        }
    }
    saveStudioTasksRepo($tasks);
    return $updated;
}

function updateStudioTask($taskId, $data)
{
    $tasks = getStudioTasksRepo();
    $updated = null;

    // Parse tags
    $tagsRaw = trim($data['tags'] ?? '');
    $tags = [];
    if (!empty($tagsRaw)) {
        $parts = explode(',', $tagsRaw);
        foreach ($parts as $p) {
            $t = trim($p);
            if (!empty($t))
                $tags[] = $t;
        }
    }

    // Parse checklist items
    $checklistRaw = $data['checklist'] ?? '';
    $checklist = [];
    if (is_array($checklistRaw)) {
        $checklist = $checklistRaw;
    } else if (is_string($checklistRaw) && !empty(trim($checklistRaw))) {
        $lines = explode("\n", $checklistRaw);
        $idx = 1;
        foreach ($lines as $ln) {
            $txt = trim($ln);
            if (!empty($txt)) {
                $checklist[] = [
                    'id' => 'item_' . $idx++,
                    'text' => $txt,
                    'completed' => false
                ];
            }
        }
    }

    $dueDateStr = !empty($data['due_date']) ? date('M d', strtotime($data['due_date'])) : 'No date';

    foreach ($tasks as &$t) {
        if (($t['id'] ?? '') === $taskId) {
            $t['title'] = trim($data['title'] ?? $t['title']);
            if (isset($data['client_org'])) {
                $t['client_org'] = trim($data['client_org']);
            }
            $t['description'] = trim($data['description'] ?? $t['description']);
            $t['stage'] = strtolower(trim($data['stage'] ?? $t['stage']));
            $t['priority'] = trim($data['priority'] ?? $t['priority']);
            $t['due_date'] = trim($data['due_date'] ?? $t['due_date']);
            $t['due_date_str'] = $dueDateStr;
            $t['tags'] = $tags;
            $t['checklist'] = $checklist;
            if (!empty($data['attachment_url'])) {
                if (!isset($t['attachments']) || !is_array($t['attachments'])) {
                    $t['attachments'] = [];
                }
                $t['attachments'][] = [
                    'name' => $data['attachment_name'] ?? 'Task Attachment',
                    'url' => $data['attachment_url'],
                    'uploaded_at' => date('Y-m-d H:i:s')
                ];
            }
            $t['attachments_count'] = count($t['attachments'] ?? []);
            if (isset($data['assignees'])) {
                $assignees = $data['assignees'];
                $t['assignees'] = $assignees;
                $t['assignee_username'] = !empty($assignees) ? implode(',', array_column($assignees, 'username')) : '';
                $t['assignee_name'] = !empty($assignees) ? implode(', ', array_column($assignees, 'name')) : 'Unassigned';
                $t['assignee_avatar'] = !empty($assignees) ? ($assignees[0]['avatar'] ?? '') : '';
            } else if (isset($data['assignee_username'])) {
                $t['assignee_username'] = getCanonicalUsername($data['assignee_username']);
                $t['assignee_name'] = trim($data['assignee_name'] ?? $t['assignee_name']);
                $t['assignee_avatar'] = trim($data['assignee_avatar'] ?? $t['assignee_avatar']);
            }
            $updated = $t;
            break;
        }
    }
    saveStudioTasksRepo($tasks);
    return $updated;
}

function updateStudioTaskStage($taskId, $newStage)
{
    $tasks = getStudioTasksRepo();
    $updated = null;
    foreach ($tasks as &$t) {
        if (($t['id'] ?? '') === $taskId) {
            $t['stage'] = strtolower(trim($newStage));
            $updated = $t;
            break;
        }
    }
    saveStudioTasksRepo($tasks);
    return $updated;
}

function deleteStudioTask($taskId)
{
    $tasks = getStudioTasksRepo();
    $filtered = array_filter($tasks, fn($t) => ($t['id'] ?? '') !== $taskId);
    saveStudioTasksRepo($filtered);
    return true;
}

function getStudioTaskStagesFile()
{
    return __DIR__ . '/../config/studio_task_stages.json';
}

function getStudioTaskStagesRepo()
{
    $filePath = getStudioTaskStagesFile();
    if (file_exists($filePath)) {
        $json = @file_get_contents($filePath);
        $data = json_decode($json, true);
        if (is_array($data) && !empty($data)) {
            return $data;
        }
    }
    return [
        ['key' => 'ideas', 'title' => 'Ideas', 'color' => '#a855f7', 'is_default' => true],
        ['key' => 'concept', 'title' => 'Concept Development', 'color' => '#0ea5e9', 'is_default' => true],
        ['key' => 'primary', 'title' => 'Primary Development', 'color' => '#f59e0b', 'is_default' => true],
        ['key' => 'ongoing', 'title' => 'On Going', 'color' => '#3b82f6', 'is_default' => true],
        ['key' => 'pending_review', 'title' => 'Pending Review', 'color' => '#ec4899', 'is_default' => true],
        ['key' => 'completed', 'title' => 'Completed', 'color' => '#22c55e', 'is_default' => true]
    ];
}

function saveStudioTaskStagesRepo($stages)
{
    $filePath = getStudioTaskStagesFile();
    @file_put_contents($filePath, json_encode(array_values($stages), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function createStudioTaskStage($title, $color = '#3b82f6')
{
    $stages = getStudioTaskStagesRepo();
    $key = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', trim($title)));
    if (empty($key))
        $key = 'stage_' . time();

    foreach ($stages as $s) {
        if (($s['key'] ?? '') === $key) {
            $key .= '_' . rand(10, 99);
            break;
        }
    }

    $newStage = [
        'key' => $key,
        'title' => trim($title),
        'color' => !empty($color) ? $color : '#3b82f6',
        'is_default' => false
    ];

    $stages[] = $newStage;
    saveStudioTaskStagesRepo($stages);
    return $newStage;
}

function deleteStudioTaskStage($stageKey)
{
    $stages = getStudioTaskStagesRepo();
    $filtered = [];
    foreach ($stages as $s) {
        if (($s['key'] ?? '') !== $stageKey) {
            $filtered[] = $s;
        }
    }
    saveStudioTaskStagesRepo($filtered);
    return true;
}

function updateStudioTaskStageLabel($stageKey, $title, $color = null)
{
    $stages = getStudioTaskStagesRepo();
    $updated = null;
    foreach ($stages as &$s) {
        if (($s['key'] ?? '') === $stageKey) {
            if (!empty($title)) {
                $s['title'] = trim($title);
            }
            if (!empty($color)) {
                $s['color'] = trim($color);
            }
            $updated = $s;
            break;
        }
    }
    saveStudioTaskStagesRepo($stages);
    return $updated;
}

/**
 * Get Payroll Disbursements Repository
 */
function getPayrollDisbursements($username = null, $month = null, $year = null)
{
    $settings = getSiteSettings();
    $items = $settings['payroll_disbursements'] ?? [];

    if (empty($items) || !is_array($items)) {
        // Default initial realistic disbursements for demonstration
        $items = [
            [
                'id' => 1,
                'username' => 'mojisola.emjay',
                'full_name' => 'Mojisola Emjay',
                'email' => 'mojisola.emjay@falhen.com',
                'role' => 'HR Manager',
                'pay_period' => 'April 2026',
                'period_month' => '04',
                'period_year' => '2026',
                'base_salary' => 140000,
                'allowances' => 10000,
                'deductions' => 10000,
                'net_pay' => 140000,
                'currency' => 'NGN',
                'status' => 'Paid',
                'payment_method' => 'Direct Bank Transfer',
                'tx_ref' => 'FAL-PAY-202604-001',
                'processed_at' => '2026-04-28 10:30:00',
                'processed_by' => 'Super Admin'
            ],
            [
                'id' => 2,
                'username' => 'mojisola.emjay',
                'full_name' => 'Mojisola Emjay',
                'email' => 'mojisola.emjay@falhen.com',
                'role' => 'HR Manager',
                'pay_period' => 'March 2026',
                'period_month' => '03',
                'period_year' => '2026',
                'base_salary' => 140000,
                'allowances' => 10000,
                'deductions' => 10000,
                'net_pay' => 140000,
                'currency' => 'NGN',
                'status' => 'Paid',
                'payment_method' => 'Direct Bank Transfer',
                'tx_ref' => 'FAL-PAY-202603-002',
                'processed_at' => '2026-03-28 11:15:00',
                'processed_by' => 'Super Admin'
            ],
            [
                'id' => 3,
                'username' => 'daniel.ifeoluwa',
                'full_name' => 'Daniel Ifeoluwa',
                'email' => 'daniel.ifeoluwa@falhen.com',
                'role' => 'Staff',
                'pay_period' => 'April 2026',
                'period_month' => '04',
                'period_year' => '2026',
                'base_salary' => 250000,
                'allowances' => 20000,
                'deductions' => 20000,
                'net_pay' => 250000,
                'currency' => 'NGN',
                'status' => 'Paid',
                'payment_method' => 'Direct Bank Transfer',
                'tx_ref' => 'FAL-PAY-202604-003',
                'processed_at' => '2026-04-28 14:20:00',
                'processed_by' => 'Mojisola Emjay'
            ]
        ];
        $settings['payroll_disbursements'] = $items;
        saveSiteSettings($settings);
    }

    if (!empty($username)) {
        $uLower = strtolower(trim($username));
        $items = array_values(array_filter($items, function ($it) use ($uLower) {
            return (strtolower($it['username'] ?? '') === $uLower || strtolower($it['email'] ?? '') === $uLower);
        }));
    }

    if (!empty($month)) {
        $mStr = sprintf('%02d', (int) $month);
        $items = array_values(array_filter($items, function ($it) use ($mStr) {
            return (($it['period_month'] ?? '') === $mStr);
        }));
    }

    if (!empty($year)) {
        $yStr = (string) $year;
        $items = array_values(array_filter($items, function ($it) use ($yStr) {
            return (($it['period_year'] ?? '') === $yStr);
        }));
    }

    return $items;
}

/**
 * Process Employee Payment & Persist Disbursement Record
 */
function processEmployeePayment($data)
{
    $settings = getSiteSettings();
    $items = $settings['payroll_disbursements'] ?? getPayrollDisbursements();

    $payPeriod = trim($data['pay_period'] ?? date('F Y'));
    $periodMonth = sprintf('%02d', (int) ($data['period_month'] ?? date('m')));
    $periodYear = (string) ($data['period_year'] ?? date('Y'));
    $uName = strtolower(trim($data['username'] ?? ''));
    $uEmail = strtolower(trim($data['email'] ?? ''));

    $newId = count($items) + 1;
    $disbursement = [
        'id' => $newId,
        'username' => trim($data['username'] ?? ''),
        'full_name' => trim($data['full_name'] ?? ''),
        'email' => trim($data['email'] ?? ''),
        'role' => trim($data['role'] ?? 'Staff'),
        'pay_period' => $payPeriod,
        'period_month' => $periodMonth,
        'period_year' => $periodYear,
        'base_salary' => (float) ($data['base_salary'] ?? 0),
        'allowances' => (float) ($data['allowances'] ?? 0),
        'deductions' => (float) ($data['deductions'] ?? 0),
        'net_pay' => (float) ($data['net_pay'] ?? 0),
        'currency' => trim($data['currency'] ?? 'NGN'),
        'status' => trim($data['status'] ?? 'Paid'),
        'payment_method' => trim($data['payment_method'] ?? 'Direct Bank Transfer'),
        'tx_ref' => trim($data['tx_ref'] ?? ('FAL-PAY-' . $periodYear . $periodMonth . '-' . sprintf('%03d', $newId))),
        'note' => trim($data['note'] ?? ''),
        'processed_at' => date('Y-m-d H:i:s'),
        'processed_by' => trim($data['processed_by'] ?? 'HR Manager')
    ];

    // Check if an existing disbursement exists for this staff member in this period
    $updatedExisting = false;
    foreach ($items as &$it) {
        $itUser = strtolower($it['username'] ?? '');
        $itEmail = strtolower($it['email'] ?? '');
        $itMonth = sprintf('%02d', (int) ($it['period_month'] ?? '0'));
        $itYear = (string) ($it['period_year'] ?? '');

        if (($itUser === $uName || $itEmail === $uEmail) && $itMonth === $periodMonth && $itYear === $periodYear) {
            $disbursement['id'] = $it['id'] ?? $newId;
            $it = $disbursement;
            $updatedExisting = true;
            break;
        }
    }
    unset($it);

    if (!$updatedExisting) {
        array_unshift($items, $disbursement);
    }

    $settings['payroll_disbursements'] = array_values($items);
    saveSiteSettings($settings);

    // Audit log
    $auditSym = getCurrencySymbol($disbursement['currency'] ?? 'NGN');
    logDatabaseAudit(
        $disbursement['processed_by'],
        'payroll_disbursement',
        'payroll',
        $disbursement['tx_ref'],
        "Salary payment of {$auditSym}" . number_format($disbursement['net_pay'], 2) . " processed for {$disbursement['full_name']} ({$disbursement['pay_period']}) via {$disbursement['payment_method']}."
    );

    return $disbursement;
}

/**
 * Calculate Employee YTD Metrics (Earnings, Taxes, Pension)
 */
function calculateEmployeeYTDMetrics($username = null, $year = '2026')
{
    $disbursements = getPayrollDisbursements($username, null, $year);

    $ytdNetEarnings = 0;
    $ytdTaxes = 0;
    $ytdPension = 0;

    foreach ($disbursements as $d) {
        if (($d['status'] ?? '') === 'Paid') {
            $net = (float) ($d['net_pay'] ?? 0);
            $ded = (float) ($d['deductions'] ?? 0);

            $ytdNetEarnings += $net;
            // 50% of deductions estimated as tax withholding, 50% pension
            $ytdTaxes += ($ded * 0.5);
            $ytdPension += ($ded * 0.5);
        }
    }

    return [
        'net_earnings' => $ytdNetEarnings,
        'taxes' => $ytdTaxes,
        'pension' => $ytdPension
    ];
}

/**
 * ============================================================
 * VENDORS & INDEPENDENT CONTRACTOR ONBOARDING HELPERS
 * ============================================================
 */

/**
 * Generate Unique Vendor Reference Code (e.g., FAL-VND-2026-4821)
 */
function generateVendorReference()
{
    return 'FAL-VND-' . date('Y') . '-' . str_pad((string) mt_rand(1000, 9999), 4, '0', STR_PAD_LEFT);
}

/**
 * Get All Onboarded Vendors (Database + Settings Fallback)
 */
function getVendorsList()
{
    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $stmt = $pdo->query("SELECT * FROM `vendors` WHERE `deleted_at` IS NULL ORDER BY `id` DESC");
            if ($stmt !== false) {
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Exception $e) {
            error_log("Failed to fetch vendors from DB: " . $e->getMessage());
        }
    }

    $settings = getSiteSettings();
    $vendors = $settings['vendors'] ?? [];
    if (!is_array($vendors)) {
        $vendors = [];
    }
    return array_values($vendors);
}

/**
 * Get Single Vendor by ID or Reference Code
 */
function getVendorById($idOrRef)
{
    if (empty($idOrRef))
        return null;

    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM `vendors` WHERE (`id` = ? OR `reference_code` = ?) AND `deleted_at` IS NULL LIMIT 1");
            $stmt->execute([$idOrRef, $idOrRef]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row)
                return $row;
        } catch (Exception $e) {
        }
    }

    $vendors = getVendorsList();
    foreach ($vendors as $v) {
        if ((string) ($v['id'] ?? '') === (string) $idOrRef || (string) ($v['reference_code'] ?? '') === (string) $idOrRef) {
            return $v;
        }
    }
    return null;
}

/**
 * Save Vendor Record (Onboarding Submission or Admin Edit)
 */
function saveVendorRecord($data)
{
    $pdo = getDBConnection();
    $refCode = !empty($data['reference_code']) ? $data['reference_code'] : generateVendorReference();
    $now = date('Y-m-d H:i:s');

    $role = $data['role'] ?? 'photographer_videographer';
    $roleLabels = [
        'photographer_videographer' => 'Photographer / Videographer',
        'contractor' => 'Photographer / Videographer',
        'intern' => 'Intern',
        'volunteer' => 'Volunteer'
    ];
    $roleLabel = $roleLabels[$role] ?? ucwords(str_replace('_', ' ', $role));

    $record = [
        'reference_code' => $refCode,
        'role' => $role,
        'role_label' => $roleLabel,
        'full_name' => trim($data['full_name'] ?? ''),
        'email' => trim(strtolower($data['email'] ?? '')),
        'phone' => trim($data['phone'] ?? ''),
        'address' => trim($data['address'] ?? ''),
        'street_address' => trim($data['street_address'] ?? ''),
        'city' => trim($data['city'] ?? ''),
        'state' => trim($data['state'] ?? ''),
        'zip' => trim($data['zip'] ?? ''),
        'id_type' => trim($data['id_type'] ?? 'W-9'),
        'tax_form_type' => trim($data['tax_form_type'] ?? 'W-9'),
        'tax_id' => trim($data['tax_id'] ?? ''),
        'additional_notes' => trim($data['additional_notes'] ?? ''),
        'id_document_url' => trim($data['id_document_url'] ?? ''),
        'currency' => trim($data['currency'] ?? 'NGN'),
        'bank_name' => trim($data['bank_name'] ?? ''),
        'account_number' => trim($data['account_number'] ?? ''),
        'account_name' => trim($data['account_name'] ?? ''),
        'emergency_name' => trim($data['emergency_name'] ?? ''),
        'emergency_relationship' => trim($data['emergency_relationship'] ?? ''),
        'emergency_phone' => trim($data['emergency_phone'] ?? ''),
        'workplace_policy_agreed' => !empty($data['workplace_policy_agreed']) ? 1 : 0,
        'nda_agreed' => !empty($data['nda_agreed']) ? 1 : 0,
        'msa_agreed' => !empty($data['msa_agreed']) ? 1 : 0,
        'signature_type' => !empty($data['signature_type']) ? trim($data['signature_type']) : 'typed',
        'signature_data' => !empty($data['signature_data']) ? trim($data['signature_data']) : '',
        'signature_name' => trim($data['signature_name'] ?? $data['full_name'] ?? ''),
        'signature_date' => !empty($data['signature_date']) ? $data['signature_date'] : date('Y-m-d'),
        'status' => !empty($data['status']) ? $data['status'] : 'active',
        'password_hash' => !empty($data['password_hash']) ? $data['password_hash'] : null,
        'created_at' => !empty($data['created_at']) ? $data['created_at'] : $now,
        'updated_at' => $now
    ];

    $recordId = $data['id'] ?? null;

    if ($pdo) {
        try {
            if ($recordId) {
                $stmt = $pdo->prepare("UPDATE `vendors` SET 
                    `role` = ?, `role_label` = ?, `full_name` = ?, `email` = ?, `phone` = ?, `address` = ?,
                    `id_type` = ?, `tax_id` = ?, `id_document_url` = ?, `currency` = ?, `bank_name` = ?,
                    `account_number` = ?, `account_name` = ?, `emergency_name` = ?, `emergency_relationship` = ?,
                    `emergency_phone` = ?, `status` = ?, `password_hash` = COALESCE(?, `password_hash`), `updated_at` = ?
                    WHERE `id` = ? OR `reference_code` = ?");
                $stmt->execute([
                    $record['role'],
                    $record['role_label'],
                    $record['full_name'],
                    $record['email'],
                    $record['phone'],
                    $record['address'],
                    $record['id_type'],
                    $record['tax_id'],
                    $record['id_document_url'],
                    $record['currency'],
                    $record['bank_name'],
                    $record['account_number'],
                    $record['account_name'],
                    $record['emergency_name'],
                    $record['emergency_relationship'],
                    $record['emergency_phone'],
                    $record['status'],
                    $record['password_hash'],
                    $record['updated_at'],
                    $recordId,
                    $refCode
                ]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO `vendors` (
                    `reference_code`, `role`, `role_label`, `full_name`, `email`, `phone`, `address`,
                    `id_type`, `tax_id`, `id_document_url`, `currency`, `bank_name`, `account_number`,
                    `account_name`, `emergency_name`, `emergency_relationship`, `emergency_phone`,
                    `workplace_policy_agreed`, `nda_agreed`, `msa_agreed`, `signature_name`, `signature_date`,
                    `status`, `created_at`, `updated_at`
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $record['reference_code'],
                    $record['role'],
                    $record['role_label'],
                    $record['full_name'],
                    $record['email'],
                    $record['phone'],
                    $record['address'],
                    $record['id_type'],
                    $record['tax_id'],
                    $record['id_document_url'],
                    $record['currency'],
                    $record['bank_name'],
                    $record['account_number'],
                    $record['account_name'],
                    $record['emergency_name'],
                    $record['emergency_relationship'],
                    $record['emergency_phone'],
                    $record['workplace_policy_agreed'],
                    $record['nda_agreed'],
                    $record['msa_agreed'],
                    $record['signature_name'],
                    $record['signature_date'],
                    $record['status'],
                    $record['created_at'],
                    $record['updated_at']
                ]);
                $record['id'] = (int) $pdo->lastInsertId();
            }
        } catch (Exception $e) {
            error_log("DB Vendor Save Error: " . $e->getMessage());
        }
    }

    // Always mirror to config/settings.json
    $settings = getSiteSettings();
    $vendors = $settings['vendors'] ?? [];
    if (!is_array($vendors)) {
        $vendors = [];
    }

    if (empty($record['id'])) {
        $record['id'] = time() + mt_rand(10, 99);
    }

    $foundIndex = -1;
    foreach ($vendors as $idx => $v) {
        if (
            (!empty($recordId) && (string) ($v['id'] ?? '') === (string) $recordId) ||
            (!empty($refCode) && (string) ($v['reference_code'] ?? '') === (string) $refCode)
        ) {
            $foundIndex = $idx;
            break;
        }
    }

    if ($foundIndex >= 0) {
        $vendors[$foundIndex] = array_merge($vendors[$foundIndex], $record);
    } else {
        array_unshift($vendors, $record);
    }

    $settings['vendors'] = $vendors;
    saveSiteSettings($settings);

    // Audit log
    $actor = $_SESSION['admin_username'] ?? $record['full_name'] ?? 'System';
    logDatabaseAudit($actor, 'vendor_onboarded', 'vendor', $refCode, "Vendor onboarded: {$record['full_name']} as {$record['role_label']} ({$refCode}).");

    return $record;
}

/**
 * Delete / Soft-Delete Vendor Record
 */
function deleteVendorRecord($idOrRef)
{
    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("UPDATE `vendors` SET `deleted_at` = NOW() WHERE `id` = ? OR `reference_code` = ?");
            $stmt->execute([$idOrRef, $idOrRef]);
        } catch (Exception $e) {
        }
    }

    $settings = getSiteSettings();
    $vendors = $settings['vendors'] ?? [];
    if (is_array($vendors)) {
        $vendors = array_values(array_filter($vendors, function ($v) use ($idOrRef) {
            return (string) ($v['id'] ?? '') !== (string) $idOrRef && (string) ($v['reference_code'] ?? '') !== (string) $idOrRef;
        }));
        $settings['vendors'] = $vendors;
        saveSiteSettings($settings);
    }

    $actor = $_SESSION['admin_username'] ?? 'Admin';
    logDatabaseAudit($actor, 'vendor_deleted', 'vendor', (string) $idOrRef, "Vendor #{$idOrRef} deleted.");
    return true;
}

/**
 * Clear All Vendor / Talent Records
 */
function clearAllVendors()
{
    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $pdo->exec("UPDATE `vendors` SET `deleted_at` = NOW() WHERE `deleted_at` IS NULL");
        } catch (Exception $e) {
            error_log("Failed to soft-delete all vendors in DB: " . $e->getMessage());
        }
    }

    $settings = getSiteSettings();
    $settings['vendors'] = [];
    saveSiteSettings($settings);

    $actor = $_SESSION['admin_username'] ?? 'Admin';
    logDatabaseAudit($actor, 'vendors_cleared_all', 'vendor', 'all', "All vendors / talent cleared.");
    return true;
}

/**
 * Update Vendor Status (active, under_review, suspended)
 */
function updateVendorStatus($idOrRef, $newStatus)
{
    $allowed = ['active', 'under_review', 'completed', 'suspended'];
    if (!in_array($newStatus, $allowed, true)) {
        return false;
    }

    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("UPDATE `vendors` SET `status` = ?, `updated_at` = NOW() WHERE `id` = ? OR `reference_code` = ?");
            $stmt->execute([$newStatus, $idOrRef, $idOrRef]);
        } catch (Exception $e) {
        }
    }

    $settings = getSiteSettings();
    $vendors = $settings['vendors'] ?? [];
    if (is_array($vendors)) {
        foreach ($vendors as &$v) {
            if ((string) ($v['id'] ?? '') === (string) $idOrRef || (string) ($v['reference_code'] ?? '') === (string) $idOrRef) {
                $v['status'] = $newStatus;
                $v['updated_at'] = date('Y-m-d H:i:s');
                break;
            }
        }
        unset($v);
        $settings['vendors'] = $vendors;
        saveSiteSettings($settings);
    }

    $actor = $_SESSION['admin_username'] ?? 'Admin';
    logDatabaseAudit($actor, 'vendor_status_update', 'vendor', (string) $idOrRef, "Vendor #{$idOrRef} status updated to {$newStatus}.");
    return true;
}

/**
 * Get Authorized Counter-Signer for Company Agreements & Legal Documents
 */
function getAuthorizedCounterSigner()
{
    $settings = getSiteSettings();
    if (!empty($settings['authorized_counter_signer']) && is_array($settings['authorized_counter_signer'])) {
        $savedSigner = $settings['authorized_counter_signer'];
        if (isOwnerUser('', $savedSigner['username'] ?? '')) {
            return $savedSigner;
        }
    }

    // Check immutable owner admin profile
    if (function_exists('getAdminUserProfile')) {
        $admin = getAdminUserProfile();
        return [
            'full_name' => $admin['full_name'] ?? 'Henry Falonipe',
            'designation' => $admin['counter_signer_title'] ?? ($admin['designation'] ?? 'Creative Director & Founder'),
            'signature_data' => $admin['signature_data'] ?? '',
            'signature_type' => $admin['signature_type'] ?? 'draw',
            'username' => $admin['username'] ?? 'henry.falonipe',
            'updated_at' => $admin['signature_updated_at'] ?? date('Y-m-d H:i:s')
        ];
    }

    // Default fallback to immutable owner
    return [
        'full_name' => 'Henry Falonipe',
        'designation' => 'Creative Director & Founder',
        'signature_data' => '',
        'signature_type' => 'typed',
        'username' => 'henry.falonipe',
        'updated_at' => date('Y-m-d H:i:s')
    ];
}

/**
 * Save Authorized Counter-Signer to Site Settings
 */
function saveAuthorizedCounterSigner(array $signerData)
{
    $settings = getSiteSettings();
    $settings['authorized_counter_signer'] = [
        'full_name' => trim($signerData['full_name'] ?? 'Oluwatosin Ligali'),
        'designation' => trim($signerData['designation'] ?? 'Executive Producer'),
        'signature_data' => trim($signerData['signature_data'] ?? ''),
        'signature_type' => trim($signerData['signature_type'] ?? 'draw'),
        'username' => trim($signerData['username'] ?? ''),
        'updated_at' => date('Y-m-d H:i:s')
    ];
    saveSiteSettings($settings);
    return $settings['authorized_counter_signer'];
}

/**
 * Get Vendor by Email Address
 */
function getVendorByEmail($email)
{
    if (empty($email))
        return null;
    $email = strtolower(trim($email));
    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM `vendors` WHERE LOWER(`email`) = ? AND `deleted_at` IS NULL LIMIT 1");
            $stmt->execute([$email]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row)
                return $row;
        } catch (Exception $e) {
        }
    }

    $vendors = getVendorsList();
    foreach ($vendors as $v) {
        if (strtolower(trim($v['email'] ?? '')) === $email) {
            return $v;
        }
    }
    return null;
}

/**
 * Authenticate Vendor by Email and Reference Code / Password
 */
function authenticateVendor($email, $refOrPassword)
{
    if (empty($email) || empty($refOrPassword)) {
        return ['success' => false, 'message' => 'Please provide both email address and reference code / password.'];
    }

    $email = strtolower(trim($email));
    $inputCred = trim($refOrPassword);

    $pdo = getDBConnection();
    $vendor = null;

    if ($pdo) {
        try {
            // Check direct reference code match
            $stmt = $pdo->prepare("SELECT * FROM `vendors` WHERE LOWER(`email`) = ? AND UPPER(`reference_code`) = ? AND `deleted_at` IS NULL ORDER BY `id` DESC LIMIT 1");
            $stmt->execute([$email, strtoupper($inputCred)]);
            $vendor = $stmt->fetch(PDO::FETCH_ASSOC);

            // If not found by ref code, check password
            if (!$vendor) {
                $stmt = $pdo->prepare("SELECT * FROM `vendors` WHERE LOWER(`email`) = ? AND `deleted_at` IS NULL ORDER BY `id` DESC");
                $stmt->execute([$email]);
                $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($candidates as $cand) {
                    if (!empty($cand['password_hash']) && password_verify($inputCred, $cand['password_hash'])) {
                        $vendor = $cand;
                        break;
                    }
                }
            }
        } catch (Exception $e) {
        }
    }

    // Fallback to JSON if not found via DB
    if (!$vendor) {
        $vendors = getVendorsList();
        foreach ($vendors as $cand) {
            if (strtolower(trim($cand['email'] ?? '')) === $email) {
                $cleanRef = strtoupper(trim($cand['reference_code'] ?? ''));
                if (!empty($cleanRef) && strtoupper($inputCred) === $cleanRef) {
                    $vendor = $cand;
                    break;
                }
                if (!empty($cand['password_hash']) && password_verify($inputCred, $cand['password_hash'])) {
                    $vendor = $cand;
                    break;
                }
            }
        }
    }

    if (!$vendor) {
        $exists = getVendorByEmail($email);
        if (!$exists) {
            return ['success' => false, 'message' => 'No vendor record found with this email address. Please ensure you have completed vendor onboarding.'];
        }
        return ['success' => false, 'message' => 'Invalid reference code or password. Please verify and try again.'];
    }

    // Check status
    if (in_array(strtolower($vendor['status'] ?? ''), ['suspended', 'inactive'], true)) {
        return ['success' => false, 'message' => 'Your vendor account is currently suspended. Please contact Falhen Productions management.'];
    }

    // Set vendor session
    falhenInitSession();
    $_SESSION['vendor_logged_in'] = true;
    $_SESSION['vendor_id'] = $vendor['id'];
    $_SESSION['vendor_ref'] = $vendor['reference_code'];
    $_SESSION['vendor_email'] = $vendor['email'];
    $_SESSION['vendor_name'] = $vendor['full_name'];
    $_SESSION['vendor_role'] = $vendor['role'];
    $_SESSION['vendor_role_label'] = $vendor['role_label'] ?? 'Vendor';

    logDatabaseAudit($vendor['full_name'], 'vendor_login', 'vendor', $vendor['reference_code'], "Vendor logged in: {$vendor['full_name']} ({$vendor['reference_code']}).");

    return ['success' => true, 'vendor' => $vendor];
}

/**
 * Check if a Vendor is Logged In
 */
function isVendorLoggedIn()
{
    falhenInitSession();
    return !empty($_SESSION['vendor_logged_in']) && (!empty($_SESSION['vendor_id']) || !empty($_SESSION['vendor_ref']));
}

/**
 * Get Current Logged-In Vendor Record
 */
function getLoggedInVendor()
{
    if (!isVendorLoggedIn())
        return null;
    $ref = $_SESSION['vendor_ref'] ?? $_SESSION['vendor_id'] ?? null;
    if (!$ref)
        return null;
    return getVendorById($ref);
}

/**
 * Clear Vendor Session (Logout)
 */
function clearVendorSession()
{
    falhenInitSession();
    unset(
        $_SESSION['vendor_logged_in'],
        $_SESSION['vendor_id'],
        $_SESSION['vendor_ref'],
        $_SESSION['vendor_email'],
        $_SESSION['vendor_name'],
        $_SESSION['vendor_role'],
        $_SESSION['vendor_role_label']
    );
}

/**
 * Update Vendor Profile Info
 */
function updateVendorProfile($idOrRef, $data)
{
    $vendor = getVendorById($idOrRef);
    if (!$vendor)
        return false;

    $fields = ['phone', 'address', 'street_address', 'city', 'state', 'zip', 'emergency_name', 'emergency_relationship', 'emergency_phone', 'bank_name', 'account_number', 'account_name', 'currency', 'avatar'];
    foreach ($fields as $f) {
        if (isset($data[$f])) {
            $vendor[$f] = trim($data[$f]);
        }
    }
    if (isset($data['street_address']) || isset($data['city']) || isset($data['state']) || isset($data['zip'])) {
        $parts = array_filter([$vendor['street_address'] ?? '', $vendor['city'] ?? '', trim(($vendor['state'] ?? '') . ' ' . ($vendor['zip'] ?? ''))]);
        if (!empty($parts)) {
            $vendor['address'] = implode(', ', $parts);
        }
    }

    return saveVendorRecord($vendor);
}

/**
 * Set or Change Vendor Password
 */
function setVendorPassword($idOrRef, $newPassword)
{
    if (strlen($newPassword) < 6)
        return false;
    $vendor = getVendorById($idOrRef);
    if (!$vendor)
        return false;

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $vendor['password_hash'] = $hash;

    $pdo = getDBConnection();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("UPDATE `vendors` SET `password_hash` = ?, `updated_at` = NOW() WHERE `id` = ? OR `reference_code` = ?");
            $stmt->execute([$hash, $idOrRef, $idOrRef]);
        } catch (Exception $e) {
            try {
                $pdo->exec("ALTER TABLE `vendors` ADD COLUMN `password_hash` VARCHAR(255) NULL AFTER `signature_date`");
                $stmt = $pdo->prepare("UPDATE `vendors` SET `password_hash` = ?, `updated_at` = NOW() WHERE `id` = ? OR `reference_code` = ?");
                $stmt->execute([$hash, $idOrRef, $idOrRef]);
            } catch (Exception $e2) {
            }
        }
    }

    return saveVendorRecord($vendor);
}

/**
 * Get Global Vendor Gigs Repository from settings.json
 */
function getVendorGigsRepository()
{
    $settings = getSiteSettings();
    if (array_key_exists('vendor_gigs', $settings) && is_array($settings['vendor_gigs'])) {
        return $settings['vendor_gigs'];
    }

    return [];
}

/**
 * Clear All Production Gigs from Repository
 */
function clearAllVendorGigs()
{
    saveSiteSettings(['vendor_gigs' => []]);
    $actor = $_SESSION['admin_username'] ?? 'Admin';
    logDatabaseAudit($actor, 'vendor_gigs_cleared_all', 'vendor_gig', 'all', "All production gigs cleared.");
    return true;
}

/**
 * Get Gigs Assigned to a Specific Vendor
 */
function getVendorGigs($vendorRefOrEmail)
{
    $allGigs = getVendorGigsRepository();
    $vendorKey = strtolower(trim($vendorRefOrEmail));

    $matched = [];
    $unassigned = [];

    foreach ($allGigs as $g) {
        $gRef = strtolower(trim($g['assigned_to_ref'] ?? ''));
        $gEmail = strtolower(trim($g['assigned_to_email'] ?? ''));

        if ((!empty($gRef) && $gRef === $vendorKey) || (!empty($gEmail) && $gEmail === $vendorKey)) {
            $matched[] = $g;
        } else if (empty($gRef) && empty($gEmail)) {
            $unassigned[] = $g;
        }
    }

    // If no specific gigs were mapped, attach default gigs to this vendor and save
    if (empty($matched) && !empty($unassigned)) {
        foreach ($allGigs as &$g) {
            if (empty($g['assigned_to_ref']) && empty($g['assigned_to_email'])) {
                $g['assigned_to_ref'] = $vendorRefOrEmail;
                $g['assigned_to_email'] = $vendorRefOrEmail;
                $matched[] = $g;
            }
        }
        unset($g);
        saveSiteSettings(['vendor_gigs' => $allGigs]);
    }

    // Sort: upcoming dates first, then done
    usort($matched, function ($a, $b) {
        $statusWeight = [
            'in_progress' => 1,
            'assigned' => 2,
            'confirmed' => 3,
            'done' => 4
        ];
        $wA = $statusWeight[$a['status'] ?? 'assigned'] ?? 5;
        $wB = $statusWeight[$b['status'] ?? 'assigned'] ?? 5;
        if ($wA !== $wB)
            return $wA <=> $wB;
        return strcmp($b['shoot_date'] ?? '', $a['shoot_date'] ?? '');
    });

    return $matched;
}

/**
 * Get Single Gig by ID
 */
function getVendorGigById($gigId)
{
    $allGigs = getVendorGigsRepository();
    foreach ($allGigs as $g) {
        if (($g['id'] ?? '') === $gigId) {
            return $g;
        }
    }
    return null;
}

/**
 * Save / Update Single Gig in Repository
 */
function saveVendorGig($gigData)
{
    $allGigs = getVendorGigsRepository();
    if (empty($gigData['id'])) {
        $gigData['id'] = 'GIG-' . date('Y') . '-' . str_pad((string) mt_rand(100, 999), 3, '0', STR_PAD_LEFT);
    }
    if (!empty($gigData['assigned_to_ref'])) {
        $vendor = getVendorById($gigData['assigned_to_ref']);
        if ($vendor) {
            $gigData['assigned_to_name'] = $vendor['full_name'];
            $gigData['assigned_to_email'] = $vendor['email'];
        }
    }
    $found = false;
    foreach ($allGigs as $idx => $g) {
        if (($g['id'] ?? '') === ($gigData['id'] ?? '')) {
            $allGigs[$idx] = array_merge($g, $gigData);
            $found = true;
            break;
        }
    }
    if (!$found) {
        array_unshift($allGigs, $gigData);
    }
    saveSiteSettings(['vendor_gigs' => $allGigs]);
    return $gigData;
}

/**
 * Delete Production Gig from Repository
 */
function deleteVendorGig($gigId)
{
    $allGigs = getVendorGigsRepository();
    $found = false;
    $filtered = [];
    foreach ($allGigs as $g) {
        if (($g['id'] ?? '') === $gigId) {
            $found = true;
        } else {
            $filtered[] = $g;
        }
    }
    if ($found) {
        saveSiteSettings(['vendor_gigs' => $filtered]);
        $actor = $_SESSION['admin_username'] ?? 'Admin';
        logDatabaseAudit($actor, 'vendor_gig_deleted', 'vendor_gig', (string) $gigId, "Production Gig #{$gigId} deleted.");
        return true;
    }
    return false;
}

/**
 * Update Gig Status (assigned -> confirmed -> done)
 */
function updateVendorGigStatus($gigId, $status, $extraNotes = '')
{
    $gig = getVendorGigById($gigId);
    if (!$gig)
        return false;

    $gig['status'] = $status;
    if (!empty($extraNotes)) {
        $gig['vendor_notes'] = $extraNotes;
    }
    if ($status === 'done') {
        $gig['completed_at'] = date('Y-m-d H:i:s');
        $gig['deliverables_status'] = 'Marked Done by Vendor (Ready for Handover)';
    } else if ($status === 'confirmed') {
        $gig['confirmed_at'] = date('Y-m-d H:i:s');
    }

    return saveVendorGig($gig);
}

/**
 * Save Vendor Uploaded Call Sheet / Wrap Report
 */
function saveVendorCallSheetUpload($gigId, $fileUrl, $fileName)
{
    $gig = getVendorGigById($gigId);
    if (!$gig)
        return false;

    $gig['uploaded_call_sheet'] = $fileUrl;
    $gig['uploaded_call_sheet_name'] = $fileName;
    $gig['uploaded_call_sheet_at'] = date('Y-m-d H:i:s');

    return saveVendorGig($gig);
}

/**
 * Get Vendor Calendar Bookings & Availability
 */
function getVendorAvailability($vendorRef)
{
    $settings = getSiteSettings();
    $availRepo = $settings['vendor_availability'] ?? [];
    return $availRepo[$vendorRef] ?? [
        'available_dates' => [],
        'unavailable_dates' => [],
        'availability_type' => 'Fully',
        'notes' => ''
    ];
}

/**
 * Save Vendor Calendar Availability
 */
function saveVendorAvailability($vendorRef, $availableDates, $unavailableDates = [], $notes = '', $availabilityType = 'Fully')
{
    $allowedTypes = ['Fully', 'Partially', 'Confirm with me first'];
    $cleanType = in_array($availabilityType, $allowedTypes, true) ? $availabilityType : 'Fully';
    $settings = getSiteSettings();
    $availRepo = $settings['vendor_availability'] ?? [];
    $availRepo[$vendorRef] = [
        'available_dates' => array_values(array_unique($availableDates)),
        'unavailable_dates' => array_values(array_unique($unavailableDates)),
        'availability_type' => $cleanType,
        'notes' => trim($notes),
        'updated_at' => date('Y-m-d H:i:s')
    ];
    saveSiteSettings(['vendor_availability' => $availRepo]);
    return true;
}
