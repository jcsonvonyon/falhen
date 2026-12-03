<?php
/**
 * includes/anti_spam.php
 * Multi-Layer Anti-Spam, Anti-Crawling & Cloudflare Turnstile / Human Verification
 *
 * 1. Email & Contact Obfuscation: Zero plaintext @falhen.com or mailto: in raw HTML.
 *    XOR-encoded per-request; hydrated in real browsers and mailto: bound on human interaction.
 * 2. Form Protection: Dual honeypots, HMAC-signed timing token, bot UA/Referer guard,
 *    URL-stuffing & disposable domain filter, client auto-reply backscatter cap,
 *    and Cloudflare Turnstile (with built-in signed interactive human check fallback).
 */

if (!function_exists('falhenAntiSpamSecret')) {
    function falhenAntiSpamSecret()
    {
        static $secret = null;
        if ($secret !== null) {
            return $secret;
        }
        $envSecret = getenv('FALHEN_APP_SECRET') ?: (getenv('FALHEN_DEPLOY_KEY') ?: (getenv('FALHEN_CRON_TOKEN') ?: ''));
        if ($envSecret !== '') {
            $secret = hash('sha256', 'falhen_as_' . $envSecret);
            return $secret;
        }
        $settingsFile = __DIR__ . '/../config/settings.json';
        $salt = file_exists($settingsFile) ? (string)fileinode($settingsFile) : __DIR__;
        $secret = hash('sha256', 'falhen_as_v2_' . __FILE__ . '_' . $salt);
        return $secret;
    }
}

if (!function_exists('falhenGetTurnstileConfig')) {
    function falhenGetTurnstileConfig()
    {
        $settings = function_exists('getSiteSettings') ? getSiteSettings() : [];
        $siteKey = trim((string)(getenv('TURNSTILE_SITE_KEY') ?: ($settings['turnstile_site_key'] ?? '')));
        $secretKey = trim((string)(getenv('TURNSTILE_SECRET_KEY') ?: ($settings['turnstile_secret_key'] ?? '')));
        $enabled = ($siteKey !== '' && $secretKey !== '');
        return [
            'enabled'    => $enabled,
            'site_key'   => $siteKey,
            'secret_key' => $secretKey
        ];
    }
}

if (!function_exists('falhenEncodeXorHex')) {
    function falhenEncodeXorHex($plain)
    {
        $plain = (string)$plain;
        try {
            $key = random_int(17, 239);
        } catch (Throwable $e) {
            $key = 73;
        }
        $hex = '';
        $len = strlen($plain);
        for ($i = 0; $i < $len; $i++) {
            $hex .= sprintf('%02x', ord($plain[$i]) ^ (($key + $i * 7) & 0xFF));
        }
        return ['m' => $hex, 'k' => $key];
    }
}

if (!function_exists('falhenProtectedEmailLink')) {
    function falhenProtectedEmailLink($email, array $opts = [])
    {
        $GLOBALS['falhen_needs_antispam_script'] = true;
        $email = trim((string)$email);
        $enc = falhenEncodeXorHex($email);
        $class = trim((string)($opts['class'] ?? ''));
        $label = trim((string)($opts['label'] ?? ''));
        $subject = trim((string)($opts['subject'] ?? ''));
        $icon = (string)($opts['icon'] ?? '');
        $fallbackText = trim((string)($opts['fallback'] ?? 'Contact Studio'));
        $aria = trim((string)($opts['aria_label'] ?? 'Email Falhen Productions'));

        $attrs = 'href="/contact"';
        if ($class !== '') {
            $attrs .= ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"';
        }
        $attrs .= ' data-fp-m="' . htmlspecialchars($enc['m'], ENT_QUOTES, 'UTF-8') . '"';
        $attrs .= ' data-fp-k="' . (int)$enc['k'] . '"';
        if ($subject !== '') {
            $attrs .= ' data-fp-s="' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '"';
        }
        if ($label !== '') {
            $attrs .= ' data-fp-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '"';
        }
        $attrs .= ' aria-label="' . htmlspecialchars($aria, ENT_QUOTES, 'UTF-8') . '" rel="nofollow"';

        $display = $label !== '' ? htmlspecialchars($label, ENT_QUOTES, 'UTF-8') : htmlspecialchars($fallbackText, ENT_QUOTES, 'UTF-8');
        return '<a ' . $attrs . '>' . $icon . '<span class="fp-em-text">' . $display . '</span></a>';
    }
}

if (!function_exists('falhenProtectedEmailText')) {
    function falhenProtectedEmailText($email, array $opts = [])
    {
        $GLOBALS['falhen_needs_antispam_script'] = true;
        $email = trim((string)$email);
        $enc = falhenEncodeXorHex($email);
        $class = trim((string)($opts['class'] ?? ''));
        $style = trim((string)($opts['style'] ?? ''));
        $fallbackText = trim((string)($opts['fallback'] ?? 'our studio team'));

        $attrs = 'data-fp-m="' . htmlspecialchars($enc['m'], ENT_QUOTES, 'UTF-8') . '" data-fp-k="' . (int)$enc['k'] . '" data-fp-text="1"';
        if ($class !== '') {
            $attrs .= ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"';
        }
        if ($style !== '') {
            $attrs .= ' style="' . htmlspecialchars($style, ENT_QUOTES, 'UTF-8') . '"';
        }
        return '<span ' . $attrs . '>' . htmlspecialchars($fallbackText, ENT_QUOTES, 'UTF-8') . '</span>';
    }
}

if (!function_exists('falhenRenderAntiSpamScript')) {
    function falhenRenderAntiSpamScript()
    {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;
        ?>
        <script>
        (function() {
            function decodeFp(hex, key) {
                var out = '';
                for (var i = 0; i < hex.length; i += 2) {
                    var byteVal = parseInt(hex.substr(i, 2), 16);
                    var idx = i / 2;
                    out += String.fromCharCode(byteVal ^ ((key + idx * 7) & 255));
                }
                return out;
            }
            function hydrateContacts() {
                var nodes = document.querySelectorAll('[data-fp-m][data-fp-k]');
                for (var i = 0; i < nodes.length; i++) {
                    var el = nodes[i];
                    if (el.getAttribute('data-fp-done') === '1') continue;
                    var hex = el.getAttribute('data-fp-m') || '';
                    var key = parseInt(el.getAttribute('data-fp-k') || '0', 10);
                    if (!hex || !key) continue;
                    var addr = decodeFp(hex, key);
                    if (!addr || addr.indexOf('@') === -1) continue;
                    el.setAttribute('data-fp-done', '1');
                    if (el.getAttribute('data-fp-text') === '1') {
                        el.textContent = addr;
                    } else {
                        var lbl = el.getAttribute('data-fp-label');
                        var span = el.querySelector('.fp-em-text');
                        if (!lbl && span) {
                            span.textContent = addr;
                        }
                        var bindHref = function(targetEl, emailAddr) {
                            if (targetEl.getAttribute('data-fp-bound') === '1') return;
                            targetEl.setAttribute('data-fp-bound', '1');
                            var subj = targetEl.getAttribute('data-fp-s') || '';
                            targetEl.setAttribute('href', 'mail' + 'to:' + emailAddr + (subj ? ('?subject=' + encodeURIComponent(subj)) : ''));
                        };
                        (function(targetEl, emailAddr) {
                            targetEl.addEventListener('pointerenter', function() { bindHref(targetEl, emailAddr); }, { once: true });
                            targetEl.addEventListener('focus', function() { bindHref(targetEl, emailAddr); }, { once: true });
                            targetEl.addEventListener('click', function() { bindHref(targetEl, emailAddr); });
                        })(el, addr);
                    }
                }
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', hydrateContacts);
            } else {
                hydrateContacts();
            }
        })();
        </script>
        <?php
    }
}

if (!function_exists('falhenRenderAntiSpamFields')) {
    function falhenRenderAntiSpamFields($scope = 'inquiry', $theme = 'dark')
    {
        $scope = preg_replace('/[^a-z0-9_-]/i', '', (string)$scope) ?: 'inquiry';
        $ts = time();
        try {
            $nonce = bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            $nonce = substr(md5((string)microtime(true)), 0, 16);
        }

        // Built-in interactive human verification challenge (used when Turnstile keys are not configured)
        try {
            $a = random_int(2, 9);
            $b = random_int(1, 8);
        } catch (Throwable $e) {
            $a = 4;
            $b = 3;
        }
        $sum = $a + $b;

        $payload = $scope . '|' . $ts . '|' . $nonce . '|' . $sum;
        $sig = hash_hmac('sha256', $payload, falhenAntiSpamSecret());
        $tok = base64_encode($payload . '|' . $sig);

        $tsCfg = falhenGetTurnstileConfig();
        $html = '';

        // Dual Honeypot Fields (off-screen, never visible to humans)
        $html .= '<div style="position:absolute;left:-9999px;top:-9999px;opacity:0;height:0;width:0;overflow:hidden;pointer-events:none;" aria-hidden="true">';
        $html .= '<label for="fp_hp_url_' . htmlspecialchars($scope) . '">Website</label>';
        $html .= '<input type="text" name="website_url" id="fp_hp_url_' . htmlspecialchars($scope) . '" value="" tabindex="-1" autocomplete="off">';
        $html .= '<label for="fp_hp_fax_' . htmlspecialchars($scope) . '">Fax</label>';
        $html .= '<input type="text" name="company_fax" id="fp_hp_fax_' . htmlspecialchars($scope) . '" value="" tabindex="-1" autocomplete="off">';
        $html .= '</div>';
        $html .= '<input type="hidden" name="_fp_tok" value="' . htmlspecialchars($tok, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<input type="hidden" name="_fp_scope" value="' . htmlspecialchars($scope, ENT_QUOTES, 'UTF-8') . '">';

        if ($tsCfg['enabled']) {
            if (empty($GLOBALS['falhen_turnstile_script_loaded'])) {
                $GLOBALS['falhen_turnstile_script_loaded'] = true;
                $html .= '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
            }
            $html .= '<div class="fp-human-verify fp-turnstile-wrap" style="margin:12px 0 16px;">';
            $html .= '<div class="cf-turnstile" data-sitekey="' . htmlspecialchars($tsCfg['site_key'], ENT_QUOTES, 'UTF-8') . '" data-theme="' . ($theme === 'light' ? 'light' : 'dark') . '"></div>';
            $html .= '</div>';
        } else {
            // Compact, accessible built-in Human Verification Gate (zero third-party dependency)
            $isLight = ($theme === 'light');
            $boxBg = $isLight ? '#f8fafc' : 'rgba(255,255,255,0.03)';
            $boxBd = $isLight ? '#cbd5e1' : 'rgba(255,255,255,0.14)';
            $txtCol = $isLight ? '#0f172a' : '#e4e4e7';
            $subCol = $isLight ? '#64748b' : '#a1a1aa';
            $inpBg = $isLight ? '#ffffff' : 'rgba(9,9,11,0.85)';
            $uid = $scope . '_' . substr($nonce, 0, 6);

            $html .= '<div class="fp-human-verify" style="margin:12px 0 16px;padding:11px 14px;border-radius:8px;background:' . $boxBg . ';border:1px solid ' . $boxBd . ';display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">';
            $html .= '<div style="display:flex;align-items:center;gap:10px;min-width:0;">';
            $html .= '<i class="fa-solid fa-shield-halved" style="color:#ef4444;font-size:0.95rem;flex-shrink:0;" aria-hidden="true"></i>';
            $html .= '<div>';
            $html .= '<div style="font-size:0.78rem;font-weight:700;color:' . $txtCol . ';line-height:1.2;">Human Verification</div>';
            $html .= '<div style="font-size:0.72rem;color:' . $subCol . ';margin-top:2px;">Quick check: what is <strong>' . $a . ' + ' . $b . '</strong>?</div>';
            $html .= '</div></div>';
            $html .= '<input type="number" inputmode="numeric" min="0" max="99" name="_fp_human_ans" id="fp_ans_' . htmlspecialchars($uid) . '" required placeholder="?" aria-label="Human verification: ' . $a . ' + ' . $b . '" style="width:68px;height:36px;padding:0 10px;text-align:center;font-weight:700;font-size:0.92rem;border-radius:6px;background:' . $inpBg . ';border:1px solid ' . $boxBd . ';color:' . $txtCol . ';outline:none;">';
            $html .= '</div>';
        }

        return $html;
    }
}

if (!function_exists('falhenVerifyFormSubmission')) {
    /**
     * Validate anti-spam signals + Cloudflare Turnstile / human check.
     * Returns ['ok' => bool, 'silent_drop' => bool, 'message' => string]
     */
    function falhenVerifyFormSubmission($scope, array $post, array $opts = [])
    {
        $scope = preg_replace('/[^a-z0-9_-]/i', '', (string)$scope) ?: 'inquiry';

        // 1. Honeypot traps (bots auto-fill hidden fields -> silent success drop)
        $hp1 = trim((string)($post['website_url'] ?? ''));
        $hp2 = trim((string)($post['company_fax'] ?? ''));
        if ($hp1 !== '' || $hp2 !== '') {
            return ['ok' => false, 'silent_drop' => true, 'message' => 'Thank you! Your request has been received.'];
        }

        // 2. Automated scraper / headless bot User-Agent guard
        $ua = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($ua === '' || preg_match('/\b(curl|wget|python-requests|python-urllib|go-http-client|scrapy|httpclient|java\/|libwww-perl|nikto|sqlmap|masscan|headlesschrome)\b/i', $ua)) {
            return ['ok' => false, 'silent_drop' => false, 'message' => 'Automated submissions are not permitted. Please submit from a standard web browser.'];
        }

        // 3. Same-origin Referer / Origin check when header is present
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        if ($origin !== '' && $host !== '') {
            $originHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
            $cleanHost = preg_replace('/:\d+$/', '', $host);
            if ($originHost !== '' && $originHost !== $cleanHost && !str_ends_with($originHost, '.falhen.com')) {
                return ['ok' => false, 'silent_drop' => false, 'message' => 'Invalid request origin. Please refresh and try again.'];
            }
        }

        // 4. Signed timing token verification
        $rawTok = trim((string)($post['_fp_tok'] ?? ''));
        $decoded = base64_decode($rawTok, true);
        if ($rawTok === '' || $decoded === false) {
            return ['ok' => false, 'silent_drop' => false, 'message' => 'Security verification expired. Please refresh the page and try again.'];
        }
        $parts = explode('|', $decoded);
        if (count($parts) !== 5) {
            return ['ok' => false, 'silent_drop' => false, 'message' => 'Invalid verification token. Please refresh the page and try again.'];
        }
        list($tokScope, $tokTs, $tokNonce, $tokSum, $tokSig) = $parts;
        $expectedSig = hash_hmac('sha256', $tokScope . '|' . $tokTs . '|' . $tokNonce . '|' . $tokSum, falhenAntiSpamSecret());
        if (!hash_equals($expectedSig, $tokSig) || $tokScope !== $scope) {
            return ['ok' => false, 'silent_drop' => false, 'message' => 'Verification check failed. Please refresh the page and try again.'];
        }
        $age = time() - (int)$tokTs;
        if ($age < 2) {
            return ['ok' => false, 'silent_drop' => true, 'message' => 'Thank you! Your request has been received.'];
        }
        if ($age > 43200) {
            return ['ok' => false, 'silent_drop' => false, 'message' => 'Your form session timed out. Please refresh the page and submit again.'];
        }

        // 5. Cloudflare Turnstile OR Built-in Human Math Challenge
        $tsCfg = falhenGetTurnstileConfig();
        if ($tsCfg['enabled']) {
            $cfResp = trim((string)($post['cf-turnstile-response'] ?? ''));
            if ($cfResp === '') {
                return ['ok' => false, 'silent_drop' => false, 'message' => 'Please complete the human verification check before submitting.'];
            }
            if (function_exists('curl_init')) {
                $remoteIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
                $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => http_build_query([
                        'secret'   => $tsCfg['secret_key'],
                        'response' => $cfResp,
                        'remoteip' => $remoteIp
                    ]),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_SSL_VERIFYPEER => true
                ]);
                $rawJson = curl_exec($ch);
                $curlErr = curl_error($ch);
                curl_close($ch);
                if ($curlErr === '' && is_string($rawJson)) {
                    $verifyData = json_decode($rawJson, true);
                    if (empty($verifyData['success'])) {
                        return ['ok' => false, 'silent_drop' => false, 'message' => 'Human verification failed. Please retry the Cloudflare check.'];
                    }
                }
            }
        } else {
            $userAns = trim((string)($post['_fp_human_ans'] ?? ''));
            if ($userAns === '' || !ctype_digit($userAns) || (int)$userAns !== (int)$tokSum) {
                return ['ok' => false, 'silent_drop' => false, 'message' => 'Please solve the quick human verification check correctly.'];
            }
        }

        // 6. Content spam & header-injection heuristics
        $email = strtolower(trim((string)($opts['email'] ?? ($post['email'] ?? ''))));
        if ($email !== '') {
            if (preg_match('/[\r\n]/', $email)) {
                return ['ok' => false, 'silent_drop' => true, 'message' => 'Thank you! Your request has been received.'];
            }
            $domain = substr(strrchr($email, '@') ?: '', 1);
            $disposable = ['mailinator.com', 'guerrillamail.com', 'tempmail.com', '10minutemail.com', 'yopmail.com', 'trashmail.com', 'sharklasers.com', 'getnada.com', 'throwawaymail.com'];
            if (in_array($domain, $disposable, true)) {
                return ['ok' => false, 'silent_drop' => false, 'message' => 'Please use a valid business or personal email address rather than a temporary inbox.'];
            }
        }

        $bodyText = (string)($opts['body'] ?? ($post['project_details'] ?? ($post['cover_note'] ?? '')));
        if ($bodyText !== '') {
            if (preg_match('/(\[url=|<\s*a\s+href=|\bviagra\b|\bcialis\b|\bcrypto\s*signals\b|\bseo\s+backlinks\b)/i', $bodyText)) {
                return ['ok' => false, 'silent_drop' => true, 'message' => 'Thank you! Your request has been received.'];
            }
            if (preg_match_all('/https?:\/\//i', $bodyText) > 3) {
                return ['ok' => false, 'silent_drop' => false, 'message' => 'Please limit your message to at most 3 links.'];
            }
        }

        return ['ok' => true, 'silent_drop' => false, 'message' => 'OK'];
    }
}

if (!function_exists('falhenShouldSendAutoReply')) {
    /**
     * Prevents backscatter email abuse by capping confirmation auto-replies per recipient email.
     */
    function falhenShouldSendAutoReply($email, $maxPerHour = 2)
    {
        $email = strtolower(trim((string)$email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $dir = __DIR__ . '/../storage/ratelimits';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $file = $dir . '/autoreply_' . hash('sha256', $email) . '.json';
        $now = time();
        $cutoff = $now - 3600;
        $hits = [];
        if (file_exists($file)) {
            $raw = @json_decode((string)@file_get_contents($file), true);
            if (is_array($raw)) {
                foreach ($raw as $t) {
                    if ((int)$t >= $cutoff) {
                        $hits[] = (int)$t;
                    }
                }
            }
        }
        if (count($hits) >= $maxPerHour) {
            return false;
        }
        $hits[] = $now;
        @file_put_contents($file, json_encode($hits), LOCK_EX);
        return true;
    }
}
