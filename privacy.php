<?php
// privacy.php - Privacy Policy Page
require_once __DIR__ . '/includes/seo_helper.php';
require_once __DIR__ . '/includes/anti_spam.php';

$seo = getSeoConfig('privacy', [
    'title'       => 'Privacy Policy | Falhen Productions',
    'description' => 'Privacy Policy explaining how Falhen Productions collects, uses, stores, and protects personal data under GDPR, UK GDPR, CCPA/CPRA, and US privacy laws.',
    'canonical'   => getSiteBaseUrl() . '/privacy'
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
                <a href="/privacy" class="is-active" aria-current="page">Privacy</a>
                <a href="/terms">Terms</a>
                <a href="/cookies">Cookies</a>
                <a href="/dpa">DPA</a>
            </div>
        </div>
        <div class="legal-progress-track" aria-hidden="true"><div class="legal-progress-bar"></div></div>
    </nav>

    <header class="legal-hero">
        <div class="legal-shell">
            <div class="legal-eyebrow-row">
                <span class="legal-pill is-accent">Legal</span>
                <span class="legal-pill is-green">GDPR &amp; UK GDPR</span>
                <span class="legal-pill">CCPA / CPRA</span>
            </div>
            <h1 class="legal-title">Privacy Policy</h1>
            <p class="legal-subtitle">How Falhen Productions collects, processes, safeguards, and honours your rights regarding personal information across our website, client portal, and production engagements.</p>
            <div class="legal-meta">
                <span><i class="fa-regular fa-calendar" aria-hidden="true"></i> Effective: 1 January 2024</span>
                <span><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Last updated: 9 December 2026</span>
                <span><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Jurisdiction: United States (IL) &amp; EEA/UK</span>
            </div>
        </div>
    </header>

    <div class="legal-shell">
        <div class="legal-layout">
            <aside class="legal-toc" aria-label="Privacy Policy Contents">
                <h2 class="legal-toc-title">Sections</h2>
                <ul class="legal-toc-list">
                    <li><a href="#sec-1" class="legal-toc-link">1. Data Controller</a></li>
                    <li><a href="#sec-2" class="legal-toc-link">2. Data We Collect</a></li>
                    <li><a href="#sec-3" class="legal-toc-link">3. Lawful Basis (GDPR)</a></li>
                    <li><a href="#sec-4" class="legal-toc-link">4. Purposes of Processing</a></li>
                    <li><a href="#sec-5" class="legal-toc-link">5. Third-Party Processors</a></li>
                    <li><a href="#sec-6" class="legal-toc-link">6. International Transfers</a></li>
                    <li><a href="#sec-7" class="legal-toc-link">7. Data Retention</a></li>
                    <li><a href="#sec-8" class="legal-toc-link">8. Your Rights &amp; GPC</a></li>
                    <li><a href="#sec-9" class="legal-toc-link">9. Security &amp; Breaches</a></li>
                    <li><a href="#sec-10" class="legal-toc-link">10. Children's Privacy</a></li>
                    <li><a href="#sec-11" class="legal-toc-link">11. Policy Changes</a></li>
                    <li><a href="#sec-12" class="legal-toc-link">12. Contact &amp; Privacy Desk</a></li>
                    <li><a href="#exercise-rights" class="legal-toc-link">Submit a DSAR</a></li>
                </ul>
            </aside>

            <main class="legal-main">
                <div class="legal-callout">
                    <div class="legal-callout-body">
                        <div class="legal-callout-icon"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></div>
                        <div>
                            <h2>GDPR, UK GDPR &amp; CCPA/CPRA Compliance</h2>
                            <p>We do not sell personal information, we honour Global Privacy Control (GPC) signals, and we mask sensitive form fields in session analytics. Review our <a href="/cookies" style="color:#10b981;">Cookie Policy</a> or <a href="/dpa" style="color:#10b981;">Data Processing Agreement</a> anytime.</p>
                        </div>
                    </div>
                    <a href="#exercise-rights" class="legal-btn-secondary">
                        <i class="fa-solid fa-user-shield" aria-hidden="true"></i> Exercise Your Rights
                    </a>
                </div>

                <section class="legal-section" id="sec-1">
                    <h2>1. Introduction &amp; Identity of the Data Controller</h2>
                    <h3>1.1 Who We Are</h3>
                    <p>Falhen Productions ("we," "us," or "our") is the data controller responsible for personal data collected through falhen.com and in connection with our services. We process personal data in accordance with the General Data Protection Regulation (EU) 2016/679 ("GDPR"), the UK GDPR, the California Consumer Privacy Act as amended by the CPRA, and applicable US state privacy laws.</p>

                    <h3>1.2 Contact Details</h3>
                    <p>Data Controller: Falhen Productions. Privacy Desk: <?php echo falhenProtectedEmailText('privacy@falhen.com', ['fallback' => 'Privacy Desk']); ?>. We respond to all verified privacy enquiries within 30 days.</p>

                    <h3>1.3 Scope</h3>
                    <p>This Privacy Policy covers personal data collected via our website, discovery call forms, client download portals, and studio communications. Where we process client-supplied production footage or event rosters on a client's behalf, our <a href="/dpa">Data Processing Agreement (DPA)</a> applies.</p>
                </section>

                <section class="legal-section" id="sec-2">
                    <h2>2. Personal Data We Collect</h2>
                    <h3>2.1 Data You Provide Directly</h3>
                    <p>We collect personal data you voluntarily submit when you book a discovery call, request a quote, apply for a role, onboard as a vendor, or access a client gallery—including your name, email address, phone number, company/organisation, and project brief details.</p>

                    <h3>2.2 Data Collected Automatically</h3>
                    <p>When you visit our site, we collect technical request metadata (IP address for rate-limiting and security, browser user-agent, device type, and referring page). Non-essential behavioral analytics (Google Analytics 4 and Microsoft Clarity heatmaps/session replays) only run after you grant consent. See our <a href="/cookies">Cookie Policy</a> for details.</p>

                    <h3>2.3 Communications &amp; Production Media</h3>
                    <p>We retain correspondence records and, during active productions, image/audio/video likenesses covered by written client contracts and talent releases.</p>

                    <h3>2.4 Special Categories of Data</h3>
                    <p>We do not intentionally collect sensitive or special-category personal data (health, biometric, racial/ethnic, or political data) through our website. Please do not submit such information in public forms.</p>
                </section>

                <section class="legal-section" id="sec-3">
                    <h2>3. Lawful Basis for Processing (GDPR Article 6)</h2>
                    <h3>3.1 Contractual Necessity (Art. 6(1)(b))</h3>
                    <p>Processing required to prepare quotes, fulfil production agreements, or verify client gallery downloads.</p>

                    <h3>3.2 Legitimate Interests (Art. 6(1)(f))</h3>
                    <p>Maintaining site security, preventing form spam and abuse, and improving service delivery—balanced against your fundamental rights.</p>

                    <h3>3.3 Consent (Art. 6(1)(a))</h3>
                    <p>Non-essential analytics cookies (Google Analytics 4, Microsoft Clarity), marketing tags, and optional communications. You may withdraw consent at any time via <a href="/cookies">Cookie Preferences</a> or by emailing <?php echo falhenProtectedEmailText('privacy@falhen.com', ['fallback' => 'our Privacy Desk']); ?>.</p>

                    <h3>3.4 Legal Obligation (Art. 6(1)(c))</h3>
                    <p>Tax, accounting, statutory record-keeping, and responding to verified Data Subject Access Requests.</p>
                </section>

                <section class="legal-section" id="sec-4">
                    <h2>4. Purposes of Processing</h2>
                    <ul>
                        <li><strong>Service Delivery:</strong> Responding to discovery calls, quoting projects, and delivering film/photo assets.</li>
                        <li><strong>Security &amp; Anti-Abuse:</strong> Rate-limiting, Cloudflare Turnstile verification, and protecting client download portals.</li>
                        <li><strong>Consent-Gated Analytics:</strong> Measuring site performance and UX with form inputs masked (`data-clarity-mask="true"`).</li>
                        <li><strong>Legal &amp; Financial Compliance:</strong> Invoicing, tax reporting, and enforcing our <a href="/terms">Terms of Service</a>.</li>
                    </ul>
                </section>

                <section class="legal-section" id="sec-5">
                    <h2>5. Data Sharing &amp; Third-Party Processors</h2>
                    <h3>5.1 Service Providers (Data Processors)</h3>
                    <p>We share data only with vetted processors bound by Data Processing Agreements (GDPR Art. 28):</p>
                    <ul>
                        <li><strong>Cloud Hosting &amp; MySQL Infrastructure:</strong> Application hosting and encrypted database storage.</li>
                        <li><strong>Cloudflare, Inc.:</strong> DNS, Web Application Firewall (WAF), and Turnstile human verification.</li>
                        <li><strong>Cloudinary Ltd.:</strong> Media asset delivery and responsive portfolio CDN.</li>
                        <li><strong>Email Delivery (MXroute / Resend):</strong> Transactional inquiry confirmations, OTP gallery verification, and studio correspondence.</li>
                        <li><strong>Analytics (Consent-Gated):</strong> Google LLC (Google Analytics 4) and Microsoft Corporation (Microsoft Clarity).</li>
                        <li><strong>Payment Gateways:</strong> Invoice settlement and remittance partners where applicable.</li>
                    </ul>

                    <h3>5.2 Business Transfers &amp; Legal Disclosure</h3>
                    <p>We may disclose data if required by court order or law, or in connection with a merger or asset transfer with advance notice.</p>

                    <h3>5.3 No Sale or Sharing of Personal Information</h3>
                    <p>We do not sell, rent, or trade personal information, nor do we "share" personal information for cross-context behavioral advertising as defined under CCPA/CPRA.</p>
                </section>

                <section class="legal-section" id="sec-6">
                    <h2>6. International Data Transfers</h2>
                    <p>Where personal data is transferred outside the EEA or UK to the United States or other jurisdictions, we rely on European Commission Standard Contractual Clauses (SCCs), the UK International Data Transfer Agreement (IDTA), or the EU-US Data Privacy Framework. You may request transfer documentation via <?php echo falhenProtectedEmailText('privacy@falhen.com', ['fallback' => 'our Privacy Desk']); ?>.</p>
                </section>

                <section class="legal-section" id="sec-7">
                    <h2>7. Data Retention</h2>
                    <p>We retain personal data only as long as necessary: client project &amp; financial records for 7 years; inquiry &amp; discovery call submissions for up to 2 years from last contact; consent-gated analytics for up to 26 months; and anonymized consent audit logs for compliance verification.</p>
                </section>

                <section class="legal-section" id="sec-8">
                    <h2>8. Your Rights Under GDPR, UK GDPR &amp; US Privacy Laws</h2>
                    <h3>8.1 GDPR &amp; UK GDPR Rights</h3>
                    <p>You have the right to request <strong>Access</strong> (Art. 15), <strong>Rectification</strong> (Art. 16), <strong>Erasure</strong> (Art. 17), <strong>Restriction</strong> (Art. 18), <strong>Data Portability</strong> (Art. 20), and to <strong>Object</strong> (Art. 21) to processing based on legitimate interests or direct marketing. We do not make solely automated decisions producing legal effects (Art. 22).</p>

                    <h3>8.2 California (CCPA/CPRA) &amp; US State Rights</h3>
                    <p>California and eligible US state residents have the right to know, delete, correct, opt out of sale/sharing, and be free from discrimination for exercising privacy rights. You may also submit requests through an <strong>authorized agent</strong> with signed written permission. We honour browser-level <strong>Global Privacy Control (GPC)</strong> signals.</p>

                    <h3>8.3 Supervisory Authorities</h3>
                    <p>EEA/UK residents may lodge complaints with their local supervisory authority (such as the UK ICO at ico.org.uk). US residents may contact the FTC or their state Attorney General.</p>
                </section>

                <section class="legal-section" id="sec-9">
                    <h2>9. Security &amp; Breach Notification</h2>
                    <p>We implement technical and organisational measures under GDPR Article 32, including TLS encryption in transit, hashed visitor identifiers for telemetry, role-based admin access controls, OTP verification on client downloads, and anti-spam rate limiting. If a personal data breach poses a risk to your rights, we notify relevant supervisory authorities within 72 hours (Art. 33) and affected individuals without undue delay where high risk exists (Art. 34).</p>
                </section>

                <section class="legal-section" id="sec-10">
                    <h2>10. Children's Privacy</h2>
                    <p>Our website and services are not directed to individuals under 16 (or 13 in the US under COPPA). If you believe we inadvertently collected data from a child, contact <?php echo falhenProtectedEmailText('privacy@falhen.com', ['fallback' => 'our Privacy Desk']); ?> for prompt deletion.</p>
                </section>

                <section class="legal-section" id="sec-11">
                    <h2>11. Changes to This Policy</h2>
                    <p>We update this Privacy Policy periodically to reflect regulatory or operational changes and update the "Last updated" date at the top of the page.</p>
                </section>

                <section class="legal-section" id="sec-12">
                    <h2>12. Contact &amp; Privacy Desk</h2>
                    <p>For privacy questions or DPA requests: <strong><?php echo falhenProtectedEmailText('privacy@falhen.com', ['fallback' => 'Privacy Desk']); ?></strong> | General Studio Desk: <strong><?php echo falhenProtectedEmailText('hello@falhen.com', ['fallback' => 'Studio Desk']); ?></strong>.</p>
                </section>

                <!-- Real DSAR Form Box -->
                <section class="dsar-panel" id="exercise-rights" aria-labelledby="dsarHeading">
                    <div class="dsar-header">
                        <div class="dsar-icon-box"><i class="fa-solid fa-user-shield" aria-hidden="true"></i></div>
                        <div>
                            <h2 id="dsarHeading" style="margin:0 0 4px 0; font-size:1.25rem; color:#ffffff;">Submit a Data Subject Request (DSAR)</h2>
                            <p style="margin:0; font-size:0.86rem; color:var(--legal-muted);">Exercise your GDPR, UK GDPR, or CCPA/CPRA rights — verified response within 30 days.</p>
                        </div>
                    </div>

                    <div id="dsarFeedback" class="dsar-feedback" role="status" aria-live="polite"></div>

                    <form id="dsarForm" data-clarity-mask="true" novalidate>
                        <!-- Honeypot -->
                        <div style="position:absolute;left:-9999px;opacity:0;pointer-events:none;" aria-hidden="true">
                            <input type="text" name="website_url" tabindex="-1" autocomplete="off">
                        </div>

                        <div class="dsar-field">
                            <span class="dsar-label">Request Type <span style="color:var(--legal-accent);">*</span></span>
                            <div class="dsar-types" role="radiogroup" aria-label="DSAR Request Type">
                                <button type="button" class="dsar-type-btn is-selected" data-dsar-type="Right of Access (Art. 15)" role="radio" aria-checked="true">
                                    <span class="dsar-type-ico"><i class="fa-solid fa-eye" aria-hidden="true"></i></span>
                                    <span><strong style="display:block;color:#fff;font-size:0.9rem;">Right of Access (Art. 15)</strong><span style="color:var(--legal-dim);font-size:0.79rem;">Request a copy of personal data we hold about you.</span></span>
                                </button>
                                <button type="button" class="dsar-type-btn" data-dsar-type="Right to Rectification (Art. 16)" role="radio" aria-checked="false">
                                    <span class="dsar-type-ico"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></span>
                                    <span><strong style="display:block;color:#fff;font-size:0.9rem;">Right to Rectification (Art. 16)</strong><span style="color:var(--legal-dim);font-size:0.79rem;">Correct inaccurate or incomplete personal data.</span></span>
                                </button>
                                <button type="button" class="dsar-type-btn" data-dsar-type="Right to Erasure (Art. 17)" role="radio" aria-checked="false">
                                    <span class="dsar-type-ico"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></span>
                                    <span><strong style="display:block;color:#fff;font-size:0.9rem;">Right to Erasure (Art. 17)</strong><span style="color:var(--legal-dim);font-size:0.79rem;">Request deletion of your personal data.</span></span>
                                </button>
                                <button type="button" class="dsar-type-btn" data-dsar-type="Right to Restriction / Object (Art. 18 & 21)" role="radio" aria-checked="false">
                                    <span class="dsar-type-ico"><i class="fa-solid fa-ban" aria-hidden="true"></i></span>
                                    <span><strong style="display:block;color:#fff;font-size:0.9rem;">Restriction or Objection (Art. 18 / 21)</strong><span style="color:var(--legal-dim);font-size:0.79rem;">Restrict or object to processing of your data.</span></span>
                                </button>
                                <button type="button" class="dsar-type-btn" data-dsar-type="Right to Portability (Art. 20)" role="radio" aria-checked="false">
                                    <span class="dsar-type-ico"><i class="fa-solid fa-download" aria-hidden="true"></i></span>
                                    <span><strong style="display:block;color:#fff;font-size:0.9rem;">Data Portability (Art. 20)</strong><span style="color:var(--legal-dim);font-size:0.79rem;">Receive your data in a machine-readable format.</span></span>
                                </button>
                                <button type="button" class="dsar-type-btn" data-dsar-type="CCPA / CPRA Request (California)" role="radio" aria-checked="false">
                                    <span class="dsar-type-ico"><i class="fa-solid fa-location-dot" aria-hidden="true"></i></span>
                                    <span><strong style="display:block;color:#fff;font-size:0.9rem;">CCPA / CPRA Request (California)</strong><span style="color:var(--legal-dim);font-size:0.79rem;">Exercise California or US state privacy rights.</span></span>
                                </button>
                            </div>
                            <input type="hidden" name="request_type" id="selectedRequestTypeInput" value="Right of Access (Art. 15)">
                        </div>

                        <div class="dsar-grid-2">
                            <div class="dsar-field">
                                <label class="dsar-label" for="dsarName">Full Name <span style="color:var(--legal-accent);">*</span></label>
                                <input type="text" id="dsarName" name="name" required class="dsar-input" placeholder="Jane Smith">
                            </div>
                            <div class="dsar-field">
                                <label class="dsar-label" for="dsarEmail">Email Address <span style="color:var(--legal-accent);">*</span></label>
                                <input type="email" id="dsarEmail" name="email" required class="dsar-input" placeholder="jane@example.com">
                            </div>
                        </div>

                        <div class="dsar-field">
                            <label class="dsar-label" for="dsarVerify">Identity Verification Context <span style="color:var(--legal-accent);">*</span></label>
                            <input type="text" id="dsarVerify" name="verification_info" required class="dsar-input" placeholder="e.g. Email used for past inquiry or project reference number">
                        </div>

                        <div class="dsar-field">
                            <label class="dsar-label" for="dsarDetails">Additional Details <span style="color:var(--legal-dim);font-weight:500;">(optional)</span></label>
                            <textarea id="dsarDetails" name="details" rows="3" maxlength="1000" class="dsar-textarea" placeholder="Any specific records or timeframe..."></textarea>
                        </div>

                        <button type="submit" id="dsarSubmitBtn" class="legal-btn-primary" style="width:100%;padding:13px;">
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Submit Privacy Request
                        </button>
                    </form>
                </section>

                <footer class="legal-footer">
                    <div class="legal-footer-links">
                        <a href="/terms"><i class="fa-solid fa-file-contract" aria-hidden="true"></i> Terms of Service</a>
                        <a href="/cookies"><i class="fa-solid fa-cookie" aria-hidden="true"></i> Cookie Policy</a>
                        <a href="/dpa"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> Data Processing Agreement</a>
                        <a href="/contact?topic=unsubscribe#contactPageForm"><i class="fa-regular fa-envelope" aria-hidden="true"></i> Contact / Unsubscribe</a>
                    </div>
                    <a href="/"><i class="fa-solid fa-house" aria-hidden="true"></i> Back to Home</a>
                </footer>
            </main>
        </div>
    </div>

    <script>
        (() => {
            const typeButtons = document.querySelectorAll('.dsar-type-btn');
            const typeInput = document.getElementById('selectedRequestTypeInput');
            typeButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    typeButtons.forEach((b) => {
                        b.classList.remove('is-selected');
                        b.setAttribute('aria-checked', 'false');
                    });
                    btn.classList.add('is-selected');
                    btn.setAttribute('aria-checked', 'true');
                    if (typeInput) typeInput.value = btn.dataset.dsarType || '';
                });
            });

            const form = document.getElementById('dsarForm');
            const feedback = document.getElementById('dsarFeedback');
            const submitBtn = document.getElementById('dsarSubmitBtn');
            if (!form) return;

            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (feedback) {
                    feedback.className = 'dsar-feedback';
                    feedback.textContent = '';
                }
                const fd = new FormData(form);
                const payload = Object.fromEntries(fd.entries());
                if (!payload.name || !payload.email || !payload.verification_info) {
                    if (feedback) {
                        feedback.className = 'dsar-feedback is-error';
                        feedback.textContent = 'Please complete all required fields before submitting.';
                    }
                    return;
                }
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Submitting...';
                }
                try {
                    const res = await fetch('/api/submit_dsar.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (res.ok && data && data.success) {
                        if (feedback) {
                            feedback.className = 'dsar-feedback is-success';
                            feedback.textContent = data.message || 'Your privacy request has been received.';
                        }
                        form.reset();
                        if (typeButtons[0]) typeButtons[0].click();
                    } else {
                        throw new Error((data && data.message) || 'Submission failed.');
                    }
                } catch (err) {
                    if (feedback) {
                        feedback.className = 'dsar-feedback is-error';
                        feedback.textContent = err.message || 'Unable to submit request. Please try again.';
                    }
                } finally {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Submit Privacy Request';
                    }
                }
            });
        })();
    </script>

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
