<?php
// contact.php — Book a Discovery Call (Editorial Contact & Consultation)
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/page_header.php';
require_once __DIR__ . '/includes/anti_spam.php';

$settings = function_exists('getSiteSettings') ? getSiteSettings() : [];

$rawService = trim((string)($_GET['service'] ?? ($_GET['topic'] ?? '')));
$serviceSlugMap = [
    'video-production'              => 'Commercial Video & Ad Campaign',
    'commercial-video'              => 'Commercial Video & Ad Campaign',
    'live-streaming'                => 'Event Cinema & Live Coverage',
    'post-production'               => 'Post-Production & Color Grading',
    'animation-motion-graphics'     => 'Animation & Motion Graphics',
    'animation-and-motion-graphics' => 'Animation & Motion Graphics',
    'content-strategy'              => 'Social Media Content Retainer',
    'creative-services'             => 'Brand Story & Documentary',
    'commercial-photography'        => 'Commercial & Editorial Photography',
    'photography'                   => 'Commercial & Editorial Photography',
    'wedding-events'                => 'Event Cinema & Live Coverage',
    'wedding-and-events'            => 'Event Cinema & Live Coverage',
    'dpa'                           => 'DPA / Legal Compliance Request',
    'signed-dpa'                    => 'DPA / Legal Compliance Request',
    'unsubscribe'                   => 'Unsubscribe / Email Opt-Out',
    'opt-out'                       => 'Unsubscribe / Email Opt-Out',
    'other'                         => 'Other'
];
$selectedService = $serviceSlugMap[strtolower($rawService)] ?? $rawService;
$topicKey = strtolower(trim((string)($_GET['topic'] ?? '')));

$servicesList = [
    'Commercial Video & Ad Campaign',
    'Brand Story & Documentary',
    'Music Video & Creative Cinema',
    'Post-Production & Color Grading',
    'Event Cinema & Live Coverage',
    'Commercial & Editorial Photography',
    'Social Media Content Retainer',
    'Animation & Motion Graphics',
    'DPA / Legal Compliance Request',
    'Unsubscribe / Email Opt-Out',
    'Other'
];

$contactEmail   = trim((string)($settings['contact_email'] ?? 'mail@falhen.com')) ?: 'mail@falhen.com';
$contactPhone   = trim((string)($settings['contact_phone'] ?? '+1 (331) 465-1119')) ?: '+1 (331) 465-1119';
$contactAddress = trim((string)($settings['contact_address'] ?? '611 Enterprise Dr. Suite 4, Oakbrook IL 60523')) ?: '611 Enterprise Dr. Suite 4, Oakbrook IL 60523';

$stageImgRaw    = trim((string)($settings['contact_stage_image'] ?? '')) ?: trim((string)($settings['discovery_hero_image'] ?? '/assets/img/discovery_call.jpg'));
$stageImgUrl    = falhenFormatMediaUrl($stageImgRaw, 1200);
$availText      = trim((string)($settings['contact_available_text'] ?? '')) ?: trim((string)($settings['discovery_available_text'] ?? 'Available — Book your slot now'));
$formTitle      = trim((string)($settings['contact_form_title'] ?? '')) ?: trim((string)($settings['discovery_form_title'] ?? 'Request a Discovery Call'));
$formSubtitle   = trim((string)($settings['contact_form_subtitle'] ?? 'Direct producer response within 2 hours.'));
$submitBtnLabel = trim((string)($settings['contact_button_text'] ?? '')) ?: trim((string)($settings['discovery_button_text'] ?? 'Schedule Consultation'));
$defaultBrief   = '';

if ($topicKey === 'dpa' || $topicKey === 'signed-dpa') {
    $formTitle      = 'Request a Signed DPA';
    $formSubtitle   = 'Enterprise compliance copy countersigned within 5 business days.';
    $submitBtnLabel = 'Submit DPA Request';
    $defaultBrief   = 'Please provide a countersigned copy of the Falhen Productions Data Processing Agreement (GDPR Art. 28) for our organization.';
} elseif ($topicKey === 'unsubscribe' || $topicKey === 'opt-out') {
    $formTitle      = 'Unsubscribe & Email Preferences';
    $formSubtitle   = 'Opt out of studio updates or marketing emails immediately.';
    $submitBtnLabel = 'Confirm Unsubscribe';
    $defaultBrief   = 'Please unsubscribe my email address from marketing and studio update communications.';
}

$headerCfg = getPageHeaderConfig('contact', [
    'bg'       => '/assets/img/contact.jpeg',
    'title'    => 'Book a Discovery Call',
    'subtitle' => 'Schedule a direct consultation with our creative directors to discuss your production, timeline, and vision.',
    'position' => 'center',
    'scrim'    => 'medium',
    'height'   => 'large',
    'blur'     => 'ambient'
]);

$pageTitle       = 'Book a Discovery Call | Contact Falhen Productions';
$pageDescription = 'Schedule a discovery call with Falhen Productions for commercial films, multicam live streaming, brand documentaries, and editorial photography.';
require_once __DIR__ . '/includes/header.php';
?>

<?php renderSharedPageHeaderStyles($headerCfg); ?>

<style>
    .cnt-meta-pills {
        display: flex;
        align-items: center;
        gap: 18px;
        flex-wrap: wrap;
        font-size: 0.84rem;
        font-weight: 600;
        color: #d4d4d8;
    }

    .cnt-meta-pills span {
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }

    .cnt-meta-pills i { color: var(--pf-accent-hover); }

    .cnt-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.02fr) minmax(0, 0.98fr);
        gap: 36px;
        align-items: stretch;
        padding: 26px 0 48px;
    }

    .cnt-left-stack {
        display: flex;
        flex-direction: column;
        gap: 18px;
        min-width: 0;
    }

    .cnt-stage-box {
        position: relative;
        width: 100%;
        aspect-ratio: 16 / 9;
        border-radius: 14px;
        overflow: hidden;
        border: 1px solid rgba(255, 255, 255, 0.11);
        background: #0d0e12;
    }

    .cnt-stage-box img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center;
        display: block;
    }

    .cnt-stage-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(180deg, rgba(8, 8, 10, 0.04) 42%, rgba(8, 8, 10, 0.9) 100%);
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding: 16px 18px;
    }

    .cnt-avail-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: rgba(12, 13, 18, 0.88);
        backdrop-filter: blur(8px);
        border: 1px solid rgba(255, 255, 255, 0.14);
        color: #f8fafc;
        font-size: 0.78rem;
        font-weight: 600;
        padding: 6px 12px;
        border-radius: 9999px;
    }

    .cnt-mail-pill {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        color: #e4e4e7;
        font-size: 0.78rem;
        font-weight: 600;
        text-decoration: none;
        padding: 6px 12px;
        border-radius: 9999px;
        background: rgba(12, 13, 18, 0.78);
        border: 1px solid rgba(255, 255, 255, 0.14);
        transition: border-color 160ms ease, color 160ms ease;
    }

    /* Architectural Studio Ledger (Zero Tinted Icon Squares, Zero Filler Highlights) */
    .cnt-ledger {
        border: 1px solid var(--pf-border);
        border-radius: 14px;
        overflow: hidden;
        background: rgba(255, 255, 255, 0.08);
        display: grid;
        grid-template-columns: 1fr;
        gap: 1px;
    }

    .cnt-ledger-row {
        background: rgba(13, 14, 18, 0.92);
        padding: 15px 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
    }

    .cnt-ledger-key {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: var(--pf-ink-subtle);
    }

    .cnt-ledger-val,
    .cnt-ledger-val a {
        font-size: 0.9rem;
        font-weight: 600;
        color: var(--pf-ink);
        text-decoration: none;
    }

    /* Right Column: Request a Discovery Call Card */
    .cnt-form-card {
        background: rgba(14, 15, 20, 0.9);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-top: 2px solid #dc2626;
        border-radius: 14px;
        padding: 28px 30px;
    }

    .cnt-form-title {
        margin: 0 0 4px;
        font-size: 1.32rem;
        font-weight: 800;
        letter-spacing: -0.025em;
        color: var(--pf-ink);
    }

    .cnt-form-sub {
        margin: 0 0 20px;
        font-size: 0.84rem;
        color: var(--pf-ink-muted);
    }

    .cnt-row-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
    }

    .cnt-field { margin-bottom: 14px; text-align: left; }

    .cnt-field label {
        display: block;
        font-size: 0.76rem;
        font-weight: 600;
        color: #d4d4d8;
        margin-bottom: 6px;
    }

    .cnt-field .req-star { color: #ef4444; }

    .cnt-field input,
    .cnt-field select,
    .cnt-field textarea {
        width: 100%;
        background: rgba(9, 9, 11, 0.82);
        border: 1px solid var(--pf-border-strong);
        border-radius: 7px;
        padding: 10px 12px;
        color: var(--pf-ink);
        font-family: inherit;
        font-size: 0.9rem;
        outline: none;
        transition: border-color 160ms ease;
    }

    .cnt-field input:focus,
    .cnt-field select:focus,
    .cnt-field textarea:focus {
        border-color: var(--pf-accent);
    }

    .cnt-label-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 6px;
    }

    .cnt-submit-btn {
        width: 100%;
        background: var(--pf-accent);
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 13px 20px;
        font-family: inherit;
        font-size: 0.94rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 9px;
        touch-action: manipulation;
        transition: background-color 160ms ease, transform 120ms var(--pf-ease-press);
    }

    .cnt-submit-btn:active { transform: scale(0.985); }

    @media (hover: hover) and (pointer: fine) {
        .cnt-mail-pill:hover { border-color: rgba(239, 68, 68, 0.6); color: #ffffff; }
        .cnt-ledger-val a:hover { color: #ef4444; }
        .cnt-submit-btn:hover { background: var(--pf-accent-hover); }
    }

    @media (max-width: 960px) {
        .cnt-grid { grid-template-columns: 1fr; gap: 24px; }
    }

    @media (max-width: 767px) {
        .cnt-form-card { padding: 22px 18px; }
        .cnt-row-2 { grid-template-columns: 1fr; gap: 0; }
    }
</style>

<?php
$rightHeroMeta = '<div class="cnt-meta-pills">'
    . '<span><i class="fa-regular fa-clock" aria-hidden="true"></i> 2hr Producer Response</span>'
    . '<span><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Chicago &amp; Worldwide</span>'
    . '</div>';
renderSharedPageHero($headerCfg, $rightHeroMeta, false);
?>

<main class="pf-main">
    <div class="cnt-grid">
        <!-- Left Column: Framed Discovery Visual + Direct Studio Ledger -->
        <div class="cnt-left-stack">
            <div class="cnt-stage-box">
                <img src="<?php echo htmlspecialchars($stageImgUrl); ?>" alt="Book a Discovery Call — Falhen Productions"
                    width="1200" height="675" loading="eager" decoding="async" onerror="this.src='/assets/img/discovery_call.jpg';">
                <div class="cnt-stage-overlay">
                    <span class="cnt-avail-pill">
                        <span class="pulse-green-dot" aria-hidden="true"></span> <?php echo htmlspecialchars($availText); ?>
                    </span>
                    <?php
                    echo falhenProtectedEmailLink($contactEmail, [
                        'class'      => 'cnt-mail-pill',
                        'icon'       => '<i class="fa-regular fa-envelope" aria-hidden="true"></i> ',
                        'fallback'   => 'Direct Studio Email',
                        'aria_label' => 'Email Falhen Productions Studio'
                    ]);
                    ?>
                </div>
            </div>

            <div class="cnt-ledger">
                <div class="cnt-ledger-row">
                    <span class="cnt-ledger-key">Studio Inbox</span>
                    <span class="cnt-ledger-val">
                        <?php
                        echo falhenProtectedEmailLink($contactEmail, [
                            'fallback'   => 'Click to Email Studio',
                            'aria_label' => 'Email Falhen Studio'
                        ]);
                        ?>
                    </span>
                </div>
                <div class="cnt-ledger-row">
                    <span class="cnt-ledger-key">Direct Line</span>
                    <span class="cnt-ledger-val">
                        <a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/', '', $contactPhone)); ?>"><?php echo htmlspecialchars($contactPhone); ?></a>
                    </span>
                </div>
                <div class="cnt-ledger-row">
                    <span class="cnt-ledger-key">Oakbrook Studio</span>
                    <span class="cnt-ledger-val"><?php echo htmlspecialchars($contactAddress); ?></span>
                </div>
            </div>
        </div>

        <!-- Right Column: Request a Discovery Call Card -->
        <div class="cnt-form-card">
            <h2 class="cnt-form-title"><?php echo htmlspecialchars($formTitle); ?></h2>
            <p class="cnt-form-sub"><?php echo htmlspecialchars($formSubtitle); ?></p>

            <div id="contactFormAlert" style="display: none; margin-bottom: 16px; padding: 12px 14px; border-radius: 7px; font-size: 0.88rem; text-align: left;" role="status" aria-live="polite"></div>

            <form id="contactPageForm" action="/api/submit_inquiry.php" method="POST" data-clarity-mask="true" novalidate>
                <div class="cnt-row-2">
                    <div class="cnt-field">
                        <label for="contactFullName">Full Name <span class="req-star">*</span></label>
                        <input type="text" name="full_name" id="contactFullName" autocomplete="name" required placeholder="Jane Smith">
                    </div>
                    <div class="cnt-field">
                        <label for="contactEmail">Email Address <span class="req-star">*</span></label>
                        <input type="email" name="email" id="contactEmail" autocomplete="email" required placeholder="jane@yourbrand.com">
                    </div>
                </div>

                <div class="cnt-row-2">
                    <div class="cnt-field">
                        <label for="contactPhone">Phone Number</label>
                        <input type="tel" name="phone" id="contactPhone" autocomplete="tel" placeholder="+1 (331) 465-1119">
                    </div>
                    <div class="cnt-field">
                        <label for="contactCompany">Company / Organization</label>
                        <input type="text" name="company" id="contactCompany" autocomplete="organization" placeholder="Your Brand">
                    </div>
                </div>

                <div class="cnt-field">
                    <label for="serviceTypeSelect">Service <span class="req-star">*</span></label>
                    <select name="service_type" id="serviceTypeSelect" required>
                        <option value="">Select a service...</option>
                        <?php foreach ($servicesList as $srv):
                            $isOptSelected = (strcasecmp($selectedService, $srv) === 0);
                        ?>
                            <option value="<?php echo htmlspecialchars($srv); ?>" <?php echo $isOptSelected ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($srv); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cnt-field" id="otherTopicFieldWrap" style="<?php echo ($selectedService === 'Other') ? '' : 'display:none;'; ?>">
                    <label for="otherTopicInput">Please Specify Topic</label>
                    <input type="text" id="otherTopicInput" placeholder="e.g. Press inquiry, partnership, legal request...">
                </div>

                <div class="cnt-field" style="margin-bottom: 10px;">
                    <div class="cnt-label-row">
                        <label for="projectDetailsTextarea" style="margin-bottom: 0;">Project Brief / Message <span class="req-star">*</span></label>
                        <span style="font-size: 0.74rem; color: var(--pf-ink-subtle); font-variant-numeric: tabular-nums;" id="charCounterText">0/500</span>
                    </div>
                    <textarea name="project_details" id="projectDetailsTextarea" rows="4" maxlength="500" required placeholder="Timeline, shoot location, deliverables, or creative goals..."><?php echo htmlspecialchars($defaultBrief); ?></textarea>
                </div>

                <?php echo falhenRenderAntiSpamFields('contact', 'dark'); ?>

                <button type="submit" class="cnt-submit-btn" id="contactSubmitBtn">
                    <i class="fa-regular fa-calendar-check" aria-hidden="true"></i>
                    <span><?php echo htmlspecialchars($submitBtnLabel); ?></span>
                </button>
            </form>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    'use strict';
    var textarea = document.getElementById('projectDetailsTextarea');
    var charCounter = document.getElementById('charCounterText');
    var form = document.getElementById('contactPageForm');
    var alertBox = document.getElementById('contactFormAlert');
    var submitBtn = document.getElementById('contactSubmitBtn');
    var originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';

    var serviceSelect = document.getElementById('serviceTypeSelect');
    var otherWrap = document.getElementById('otherTopicFieldWrap');
    var otherInput = document.getElementById('otherTopicInput');

    if (serviceSelect && otherWrap) {
        var toggleOther = function() {
            otherWrap.style.display = (serviceSelect.value === 'Other') ? '' : 'none';
        };
        serviceSelect.addEventListener('change', toggleOther);
        toggleOther();
    }

    if (textarea && charCounter) {
        charCounter.textContent = textarea.value.length + '/500';
        textarea.addEventListener('input', function() {
            charCounter.textContent = textarea.value.length + '/500';
        });
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Submitting...';
            }
            var fd = new FormData(form);
            if (serviceSelect && serviceSelect.value === 'Other' && otherInput && otherInput.value.trim() !== '') {
                var baseDetails = String(fd.get('project_details') || '');
                fd.set('project_details', ('[Topic: ' + otherInput.value.trim() + ']\n' + baseDetails).slice(0, 500));
            }
            fetch('/api/submit_inquiry.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!alertBox) return;
                    alertBox.style.display = 'block';
                    if (data && data.success) {
                        alertBox.style.background = 'rgba(16, 185, 129, 0.14)';
                        alertBox.style.border = '1px solid rgba(16, 185, 129, 0.4)';
                        alertBox.style.color = '#6ee7b7';
                        alertBox.textContent = data.message || 'Thank you! Your discovery call request has been received.';
                        form.reset();
                        if (charCounter) charCounter.textContent = '0/500';
                        if (window.turnstile && typeof window.turnstile.reset === 'function') {
                            try { window.turnstile.reset(); } catch (err) {}
                        }
                    } else {
                        alertBox.style.background = 'rgba(239, 68, 68, 0.14)';
                        alertBox.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                        alertBox.style.color = '#fca5a5';
                        alertBox.textContent = (data && data.message) ? data.message : 'Please check your details and try again.';
                    }
                })
                .catch(function() {
                    if (!alertBox) return;
                    alertBox.style.display = 'block';
                    alertBox.style.background = 'rgba(239, 68, 68, 0.14)';
                    alertBox.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                    alertBox.style.color = '#fca5a5';
                    alertBox.textContent = 'Network error. Please retry in a moment.';
                })
                .finally(function() {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalBtnHtml;
                    }
                });
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
