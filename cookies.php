<?php
// cookies.php - Cookie Policy Page
require_once __DIR__ . '/includes/seo_helper.php';
require_once __DIR__ . '/includes/anti_spam.php';

$seo = getSeoConfig('cookies', [
    'title'       => 'Cookie Policy | Falhen Productions',
    'description' => 'Cookie Policy explaining how Falhen Productions uses cookies, local storage, Microsoft Clarity, Google Analytics Consent Mode v2, and preference controls.',
    'canonical'   => getSiteBaseUrl() . '/cookies'
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

    <?php require_once __DIR__ . '/includes/analytics.php'; ?>
    <?php renderSeoHeadTags($seo); ?>

    <link rel="icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="shortcut icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="apple-touch-icon" href="/assets/img/icons/favicon.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="preload" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"></noscript>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/legal.css">
</head>
<body class="legal-page">

    <nav class="legal-nav" aria-label="Legal Navigation">
        <div class="legal-nav-inner">
            <a href="/" class="legal-back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to Home</a>
            <a href="/" class="legal-brand-link" aria-label="Falhen Productions Home"><img src="/assets/img/icons/logo.png" alt="Falhen Productions"></a>
            <div class="legal-nav-links">
                <a href="/privacy">Privacy</a>
                <a href="/terms">Terms</a>
                <a href="/cookies" class="is-active" aria-current="page">Cookies</a>
                <a href="/dpa">DPA</a>
            </div>
        </div>
        <div class="legal-progress-track" aria-hidden="true"><div class="legal-progress-bar"></div></div>
    </nav>

    <header class="legal-hero">
        <div class="legal-shell">
            <div class="legal-eyebrow-row">
                <span class="legal-pill is-accent">Legal</span>
                <span class="legal-pill is-green">GDPR &amp; Consent Mode v2</span>
                <span class="legal-pill">ePrivacy &amp; CCPA/CPRA</span>
            </div>
            <h1 class="legal-title">Cookie Policy</h1>
            <p class="legal-subtitle">How Falhen Productions uses HTTP cookies, browser storage, Google Analytics Consent Mode v2, and Microsoft Clarity—plus live controls to review or withdraw your consent at any time.</p>
            <div class="legal-meta">
                <span><i class="fa-regular fa-calendar" aria-hidden="true"></i> Effective: 1 January 2024</span>
                <span><i class="fa-solid fa-rotate" aria-hidden="true"></i> Last updated: 9 December 2026</span>
                <span><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Jurisdiction: United States (IL) &amp; EEA/UK</span>
            </div>
        </div>
    </header>

    <div class="legal-shell">
        <div class="legal-layout">
            <aside class="legal-toc" aria-label="Cookie Policy Contents">
                <h2 class="legal-toc-title">On This Page</h2>
                <ul class="legal-toc-list">
                    <li><a href="#cookie-inventory" class="legal-toc-link">Cookie Inventory</a></li>
                    <li><a href="#sec-1" class="legal-toc-link">1. What Are Cookies?</a></li>
                    <li><a href="#sec-2" class="legal-toc-link">2. Legal Basis (GDPR)</a></li>
                    <li><a href="#sec-3" class="legal-toc-link">3. How We Use Cookies</a></li>
                    <li><a href="#sec-4" class="legal-toc-link">4. Third-Party Transfers</a></li>
                    <li><a href="#sec-5" class="legal-toc-link">5. Managing Preferences</a></li>
                    <li><a href="#sec-6" class="legal-toc-link">6. Browser Settings</a></li>
                    <li><a href="#sec-7" class="legal-toc-link">7. DNT &amp; Global Privacy Control</a></li>
                    <li><a href="#sec-8" class="legal-toc-link">8. Retention</a></li>
                    <li><a href="#sec-9" class="legal-toc-link">9. Your Rights</a></li>
                    <li><a href="#sec-10" class="legal-toc-link">10. Policy Updates</a></li>
                    <li><a href="#sec-11" class="legal-toc-link">11. Contact Us</a></li>
                </ul>
            </aside>

            <main class="legal-main">
                <!-- Live Consent Control Callout -->
                <div class="legal-callout">
                    <div class="legal-callout-body">
                        <div class="legal-callout-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></div>
                        <div>
                            <h2>Your Current Consent Status: <span id="cookieStatusReadout" style="color:#10b981;">Checking...</span></h2>
                            <p>Non-essential analytics and marketing tags remain disabled until you opt in. You can update or withdraw your consent at any time.</p>
                        </div>
                    </div>
                    <button type="button" id="openCookiePrefsFromPolicy" class="legal-btn-primary">
                        <i class="fa-solid fa-sliders" aria-hidden="true"></i> Manage Cookie Preferences
                    </button>
                </div>

                <!-- Cookie Categories Accordion -->
                <section id="cookie-inventory" class="legal-section" style="border-bottom: none; padding-bottom: 8px; margin-bottom: 24px;">
                    <h2>Cookie &amp; Storage Inventory</h2>
                    <p>Below is the complete list of first-party and third-party cookies and browser storage keys used on falhen.com, including optional technologies that only activate when you opt in or when specific features run.</p>
                </section>

                <div class="cookie-cat-list">
                    <!-- 1. Strictly Necessary -->
                    <div class="cookie-cat-card is-open">
                        <button type="button" class="cookie-cat-trigger" aria-expanded="true">
                            <span class="cookie-cat-title-wrap">
                                <i class="fa-solid fa-lock cookie-cat-icon" aria-hidden="true"></i>
                                <span class="cookie-cat-name">Strictly Necessary</span>
                            </span>
                            <span class="cookie-cat-right">
                                <span class="cookie-status-pill is-required">Always Active</span>
                                <i class="fa-solid fa-chevron-down cookie-cat-chevron" aria-hidden="true"></i>
                            </span>
                        </button>
                        <div class="cookie-cat-panel">
                            <div class="cookie-cat-panel-inner">
                                <div class="cookie-cat-body">
                                    <p class="cookie-cat-desc">Essential for session security, CSRF protection, bot verification, and remembering your consent choices. Exempt from consent under ePrivacy Directive Recital 25.</p>
                                    <div class="cookie-table-wrap">
                                        <table class="cookie-table">
                                            <thead>
                                                <tr>
                                                    <th>Name / Key</th>
                                                    <th>Provider</th>
                                                    <th>Purpose</th>
                                                    <th>Storage</th>
                                                    <th>Duration</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="cookie-code">PHPSESSID</td>
                                                    <td>Falhen Productions</td>
                                                    <td>Maintains authenticated admin/client portal session state and CSRF tokens</td>
                                                    <td>HTTP Cookie (HttpOnly)</td>
                                                    <td>Session</td>
                                                    <td><span class="cookie-state-tag is-active">Active</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">falhen_cookie_consent</td>
                                                    <td>Falhen Productions</td>
                                                    <td>Stores your overall cookie consent decision (accepted, rejected, custom)</td>
                                                    <td>localStorage</td>
                                                    <td>Persistent</td>
                                                    <td><span class="cookie-state-tag is-active">Active</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">falhen_cookie_prefs</td>
                                                    <td>Falhen Productions</td>
                                                    <td>Stores granular opt-in toggles (analytics, functional, marketing)</td>
                                                    <td>localStorage</td>
                                                    <td>Persistent</td>
                                                    <td><span class="cookie-state-tag is-active">Active</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">__cf_bm / cf_clearance</td>
                                                    <td>Cloudflare, Inc.</td>
                                                    <td>Bot mitigation and Turnstile human verification on public inquiry forms</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>30 mins – 24 hrs</td>
                                                    <td><span class="cookie-state-tag is-active">Active</span></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Analytics & Performance -->
                    <div class="cookie-cat-card">
                        <button type="button" class="cookie-cat-trigger" aria-expanded="false">
                            <span class="cookie-cat-title-wrap">
                                <i class="fa-solid fa-chart-line cookie-cat-icon" aria-hidden="true"></i>
                                <span class="cookie-cat-name">Analytics &amp; Performance (GA4 &amp; Microsoft Clarity)</span>
                            </span>
                            <span class="cookie-cat-right">
                                <span class="cookie-status-pill is-consent">Requires Consent</span>
                                <i class="fa-solid fa-chevron-down cookie-cat-chevron" aria-hidden="true"></i>
                            </span>
                        </button>
                        <div class="cookie-cat-panel">
                            <div class="cookie-cat-panel-inner">
                                <div class="cookie-cat-body">
                                    <p class="cookie-cat-desc">Helps us understand page performance and usability. Governed by Google Consent Mode v2 and Microsoft Clarity <code>consentv2</code>. Sensitive inquiry, career, onboarding, and DSAR forms are masked via <code>data-clarity-mask="true"</code>.</p>
                                    <div class="cookie-table-wrap">
                                        <table class="cookie-table">
                                            <thead>
                                                <tr>
                                                    <th>Name / Key</th>
                                                    <th>Provider</th>
                                                    <th>Purpose</th>
                                                    <th>Storage</th>
                                                    <th>Duration</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="cookie-code">_ga</td>
                                                    <td>Google LLC (GA4)</td>
                                                    <td>Distinguishes unique visitors with pseudonymised identifiers</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>2 years</td>
                                                    <td><span class="cookie-state-tag is-active">Consent-Gated</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">_ga_*</td>
                                                    <td>Google LLC (GA4)</td>
                                                    <td>Persists session state for Google Analytics 4</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>2 years</td>
                                                    <td><span class="cookie-state-tag is-active">Consent-Gated</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">_gid</td>
                                                    <td>Google LLC (GA4)</td>
                                                    <td>Groups visitor session behavior over a 24-hour window</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>24 hours</td>
                                                    <td><span class="cookie-state-tag is-active">Consent-Gated</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">_clck</td>
                                                    <td>Microsoft Clarity</td>
                                                    <td>Persists the Clarity User ID and preferences across visits</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>1 year</td>
                                                    <td><span class="cookie-state-tag is-active">Consent-Gated</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">_clsk</td>
                                                    <td>Microsoft Clarity</td>
                                                    <td>Connects multiple page views into a single Clarity session recording</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>1 day</td>
                                                    <td><span class="cookie-state-tag is-active">Consent-Gated</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">CLID / ANONCHK / MR / SM</td>
                                                    <td>Microsoft Clarity</td>
                                                    <td>Identifies first-time Clarity visitors and synchronizes session telemetry</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>Session – 1 year</td>
                                                    <td><span class="cookie-state-tag is-active">Consent-Gated</span></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Functional (Optional) -->
                    <div class="cookie-cat-card">
                        <button type="button" class="cookie-cat-trigger" aria-expanded="false">
                            <span class="cookie-cat-title-wrap">
                                <i class="fa-solid fa-sliders cookie-cat-icon" aria-hidden="true"></i>
                                <span class="cookie-cat-name">Functional Preferences</span>
                            </span>
                            <span class="cookie-cat-right">
                                <span class="cookie-status-pill is-consent">Optional · Consent</span>
                                <i class="fa-solid fa-chevron-down cookie-cat-chevron" aria-hidden="true"></i>
                            </span>
                        </button>
                        <div class="cookie-cat-panel">
                            <div class="cookie-cat-panel-inner">
                                <div class="cookie-cat-body">
                                    <p class="cookie-cat-desc">Remembers optional UI and media playback preferences when you interact with embedded players or localization controls.</p>
                                    <div class="cookie-table-wrap">
                                        <table class="cookie-table">
                                            <thead>
                                                <tr>
                                                    <th>Name / Key</th>
                                                    <th>Provider</th>
                                                    <th>Purpose</th>
                                                    <th>Storage</th>
                                                    <th>Duration</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="cookie-code">lang_pref</td>
                                                    <td>Falhen Productions</td>
                                                    <td>Remembers preferred display language when selected</td>
                                                    <td>HTTP / Storage</td>
                                                    <td>12 months</td>
                                                    <td><span class="cookie-state-tag is-optional">Optional</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">theme_preference</td>
                                                    <td>Falhen Productions</td>
                                                    <td>Stores interface theme preference if toggled</td>
                                                    <td>HTTP / Storage</td>
                                                    <td>12 months</td>
                                                    <td><span class="cookie-state-tag is-optional">Optional</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">video_quality</td>
                                                    <td>Media Player / CDN</td>
                                                    <td>Remembers preferred portfolio playback resolution (1080p / 4K)</td>
                                                    <td>localStorage</td>
                                                    <td>12 months</td>
                                                    <td><span class="cookie-state-tag is-optional">Optional</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">player_volume</td>
                                                    <td>Media Player / CDN</td>
                                                    <td>Saves mute and volume level between reel previews</td>
                                                    <td>localStorage</td>
                                                    <td>Persistent</td>
                                                    <td><span class="cookie-state-tag is-optional">Optional</span></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Marketing & Targeting (Optional / Campaign-Dependent) -->
                    <div class="cookie-cat-card">
                        <button type="button" class="cookie-cat-trigger" aria-expanded="false">
                            <span class="cookie-cat-title-wrap">
                                <i class="fa-solid fa-bullhorn cookie-cat-icon" aria-hidden="true"></i>
                                <span class="cookie-cat-name">Marketing &amp; Attribution</span>
                            </span>
                            <span class="cookie-cat-right">
                                <span class="cookie-status-pill is-consent">Optional · Consent</span>
                                <i class="fa-solid fa-chevron-down cookie-cat-chevron" aria-hidden="true"></i>
                            </span>
                        </button>
                        <div class="cookie-cat-panel">
                            <div class="cookie-cat-panel-inner">
                                <div class="cookie-cat-body">
                                    <p class="cookie-cat-desc">Set only when you explicitly opt in to Marketing cookies and an active advertising campaign or embedded third-party media player is loaded. Governed by <code>ad_storage</code> and <code>ad_user_data</code> consent signals.</p>
                                    <div class="cookie-table-wrap">
                                        <table class="cookie-table">
                                            <thead>
                                                <tr>
                                                    <th>Name / Key</th>
                                                    <th>Provider</th>
                                                    <th>Purpose</th>
                                                    <th>Storage</th>
                                                    <th>Duration</th>
                                                    <th>Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="cookie-code">_fbp</td>
                                                    <td>Meta Platforms, Inc.</td>
                                                    <td>Campaign attribution and conversion measurement when Meta campaigns run</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>3 months</td>
                                                    <td><span class="cookie-state-tag is-optional">Campaign / Opt-In</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">li_fat_id</td>
                                                    <td>LinkedIn Corporation</td>
                                                    <td>B2B campaign conversion tracking when LinkedIn ads are active</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>30 days</td>
                                                    <td><span class="cookie-state-tag is-optional">Campaign / Opt-In</span></td>
                                                </tr>
                                                <tr>
                                                    <td class="cookie-code">IDE / NID</td>
                                                    <td>Google LLC</td>
                                                    <td>Ad personalization and embedded YouTube player preferences</td>
                                                    <td>HTTP Cookie</td>
                                                    <td>6 – 13 months</td>
                                                    <td><span class="cookie-state-tag is-optional">Campaign / Opt-In</span></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Articles 1 to 11 -->
                <section id="sec-1" class="legal-section">
                    <h2>1. What Are Cookies &amp; Browser Storage?</h2>
                    <p>Cookies are small text files placed on your computer or mobile device when you visit a website. Alongside HTTP cookies, modern browsers provide <code>localStorage</code> and <code>sessionStorage</code>, which we use to remember your consent preferences without transmitting unnecessary data on every network request. Neither cookies nor local storage can execute code or install malware.</p>
                </section>

                <section id="sec-2" class="legal-section">
                    <h2>2. Legal Basis Under GDPR &amp; ePrivacy</h2>
                    <p>Under the General Data Protection Regulation (EU) 2016/679, the UK GDPR, and the ePrivacy Directive (2002/58/EC as amended), we obtain your prior, freely given, specific, informed, and unambiguous consent before loading non-essential analytics or marketing technologies. Strictly necessary cookies and security tokens are exempt under Recital 25 of the ePrivacy Directive. We log anonymized consent decisions (without storing raw IP addresses) to demonstrate compliance under GDPR Article 7.</p>
                </section>

                <section id="sec-3" class="legal-section">
                    <h2>3. How We Use Cookies &amp; Session Telemetry</h2>
                    <p>We use cookies and browser storage to: (a) keep sessions and inquiry forms secure against CSRF and automated spam; (b) remember your consent choices; (c) measure traffic and usability via Google Analytics 4 and Microsoft Clarity (with form fields masked via <code>data-clarity-mask="true"</code>); and (d) support optional media player preferences or campaign attribution when you opt in.</p>
                </section>

                <section id="sec-4" class="legal-section">
                    <h2>4. Third-Party Providers &amp; International Transfers</h2>
                    <p>When consented or required for security, cookies may be set by third-party providers including Google LLC (Google Analytics), Microsoft Corporation (Microsoft Clarity), Cloudflare, Inc. (WAF &amp; Turnstile security), and—where active campaigns run—Meta Platforms, Inc. and LinkedIn Corporation. Transfers outside the EEA/UK are safeguarded by Standard Contractual Clauses (SCCs), the UK International Data Transfer Agreement (IDTA), or the EU-US Data Privacy Framework.</p>
                </section>

                <section id="sec-5" class="legal-section">
                    <h2>5. Managing or Withdrawing Your Consent</h2>
                    <p>You can change or withdraw your consent at any time using the <strong>Manage Cookie Preferences</strong> button at the top of this page, or via browser controls and industry opt-out portals including <a href="https://tools.google.com/dlpage/gaoptout" target="_blank" rel="noopener noreferrer">Google Analytics Opt-out</a>, <a href="https://optout.aboutads.info" target="_blank" rel="noopener noreferrer">DAA Opt-Out</a>, and <a href="https://youronlinechoices.eu" target="_blank" rel="noopener noreferrer">EDAA Your Online Choices</a>.</p>
                </section>

                <section id="sec-6" class="legal-section">
                    <h2>6. Browser Settings</h2>
                    <p>Most browsers allow you to block or delete cookies through their privacy settings. Disabling strictly necessary cookies may prevent client gallery authentication or form verification from working properly. Refer to official documentation for Chrome, Firefox, Safari, or Edge for instructions.</p>
                </section>

                <section id="sec-7" class="legal-section">
                    <h2>7. Do Not Track (DNT) &amp; Global Privacy Control (GPC)</h2>
                    <p>Under California privacy law (CCPA/CPRA) and Colorado/Connecticut regulations, we recognize browser-level <strong>Global Privacy Control (GPC)</strong> signals (<code>navigator.globalPrivacyControl</code>) as a valid opt-out of any advertising or cross-context behavioral sharing. Legacy "Do Not Track" (DNT) headers are not standardized across browsers and do not automatically override explicit banner selections.</p>
                </section>

                <section id="sec-8" class="legal-section">
                    <h2>8. Retention of Cookie &amp; Analytics Data</h2>
                    <p>Cookies expire according to the durations listed in the tables above. Google Analytics event data is retained for up to 26 months, and anonymized consent logs are retained for compliance auditability. You may request deletion of any personal data associated with your visits by contacting <?php echo falhenProtectedEmailText('privacy@falhen.com', ['fallback' => 'our Privacy Desk']); ?>.</p>
                </section>

                <section id="sec-9" class="legal-section">
                    <h2>9. Your Rights</h2>
                    <p>Under GDPR, UK GDPR, and US state privacy laws, you have the right to access, correct, or delete personal data, withdraw consent at any time, and lodge a complaint with your supervisory authority. You can submit a formal request using the interactive form on our <a href="/privacy#exercise-rights">Privacy Policy</a> page.</p>
                </section>

                <section id="sec-10" class="legal-section">
                    <h2>10. Updates to This Policy</h2>
                    <p>We review and update this Cookie Policy whenever we add or retire cookies, update third-party processors, or respond to regulatory guidance. Material updates will be reflected in the "Last updated" date above.</p>
                </section>

                <section id="sec-11" class="legal-section">
                    <h2>11. Contact Us</h2>
                    <p>Questions about our use of cookies or privacy practices? Contact our Privacy Desk at <strong><?php echo falhenProtectedEmailText('privacy@falhen.com', ['fallback' => 'Privacy Desk']); ?></strong> or <strong><?php echo falhenProtectedEmailText('hello@falhen.com', ['fallback' => 'Studio Desk']); ?></strong>.</p>
                </section>

                <footer class="legal-footer">
                    <div class="legal-footer-links">
                        <a href="/privacy"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Privacy Policy</a>
                        <a href="/terms"><i class="fa-solid fa-file-contract" aria-hidden="true"></i> Terms of Service</a>
                        <a href="/dpa"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> Data Processing Agreement</a>
                    </div>
                    <a href="/"><i class="fa-solid fa-house" aria-hidden="true"></i> Back to Home</a>
                </footer>
            </main>
        </div>
    </div>

    <nav class="mobile-bottom-dock" aria-label="Mobile Quick Navigation">
        <a href="/" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-house"></i></div><span class="dock-label">HOME</span></a>
        <a href="/services" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-briefcase"></i></div><span class="dock-label">SERVICES</span></a>
        <a href="/portfolio" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-film"></i></div><span class="dock-label">WORK</span></a>
        <a href="/contact" class="dock-item"><div class="dock-icon-box"><i class="fa-solid fa-envelope"></i></div><span class="dock-label">CONTACT</span></a>
        <button type="button" class="dock-item dock-top-btn" onclick="window.scrollTo({top: 0, behavior: 'smooth'})"><div class="dock-icon-box"><i class="fa-solid fa-arrow-up"></i></div><span class="dock-label">TOP</span></button>
    </nav>

    <?php require_once __DIR__ . '/includes/cookie-banner.php'; ?>
    <?php falhenRenderAntiSpamScript(); ?>
    <script src="/assets/js/main.js"></script>
    <script src="/assets/js/legal.js"></script>
</body>
</html>
