<?php
// contact.php — Start a Project (Editorial Contact & Discovery)
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/page_header.php';

$settings = function_exists('getSiteSettings') ? getSiteSettings() : [];

$rawService = trim((string)($_GET['service'] ?? ''));
$serviceSlugMap = [
    'video-production'             => 'Video Production',
    'live-streaming'               => 'Live Streaming',
    'post-production'              => 'Post Production',
    'animation-motion-graphics'    => 'Animation & Motion Graphics',
    'animation-and-motion-graphics'=> 'Animation & Motion Graphics',
    'content-strategy'             => 'Content Strategy',
    'creative-services'            => 'Content Strategy',
    'commercial-photography'       => 'Photography',
    'photography'                  => 'Photography',
    'wedding-events'               => 'Wedding & Events',
    'wedding-and-events'           => 'Wedding & Events'
];
$selectedService = $serviceSlugMap[strtolower($rawService)] ?? $rawService;

$servicesList = [
    'Video Production',
    'Live Streaming',
    'Post Production',
    'Animation & Motion Graphics',
    'Content Strategy',
    'Photography',
    'Wedding & Events'
];

$contactEmail   = trim((string)($settings['contact_email'] ?? 'mail@falhen.com')) ?: 'mail@falhen.com';
$contactPhone   = trim((string)($settings['contact_phone'] ?? '+1 (331) 465-1119')) ?: '+1 (331) 465-1119';
$contactAddress = trim((string)($settings['contact_address'] ?? '611 Enterprise Dr. Suite 4, Oakbrook IL 60523')) ?: '611 Enterprise Dr. Suite 4, Oakbrook IL 60523';

$headerCfg = getPageHeaderConfig('contact', [
    'bg'       => '/assets/img/contact.jpeg',
    'title'    => 'Start a Project',
    'subtitle' => 'Oakbrook studio and mobile cinema units across North America and worldwide.',
    'position' => 'center',
    'scrim'    => 'medium',
    'height'   => 'large',
    'blur'     => 'ambient'
]);

$pageTitle       = 'Contact Falhen Productions | Start Your Production Today';
$pageDescription = 'Ready to bring your vision to screen? Contact Falhen Productions for commercial video, multicam live streaming, or creative consultation.';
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
        grid-template-columns: 0.88fr 1.12fr;
        gap: 48px;
        align-items: start;
        padding: 28px 0 40px;
    }

    .cnt-h2 {
        margin: 0 0 8px;
        font-size: clamp(1.5rem, 2.6vw, 2.1rem);
        font-weight: 800;
        letter-spacing: -0.025em;
        color: var(--pf-ink);
    }

    .cnt-desc {
        margin: 0 0 24px;
        font-size: 0.94rem;
        line-height: 1.6;
        color: var(--pf-ink-muted);
    }

    .cnt-coords {
        display: flex;
        flex-direction: column;
        gap: 12px;
        margin-bottom: 24px;
    }

    .cnt-coord-card {
        padding: 15px 18px;
        background: var(--pf-surface);
        border: 1px solid var(--pf-border);
        border-radius: 8px;
        transition: border-color 160ms ease;
    }

    .cnt-coord-label {
        font-size: 0.72rem;
        font-weight: 700;
        color: var(--pf-ink-subtle);
        margin-bottom: 3px;
    }

    .cnt-coord-val,
    .cnt-coord-val a {
        font-size: 0.94rem;
        font-weight: 600;
        color: var(--pf-ink);
        text-decoration: none;
    }

    /* Quick-Select Service Chips */
    .cnt-service-box {
        padding: 18px;
        background: var(--pf-surface);
        border: 1px solid var(--pf-border);
        border-radius: 8px;
    }

    .cnt-service-label {
        font-size: 0.76rem;
        font-weight: 700;
        color: #d4d4d8;
        margin-bottom: 10px;
    }

    .cnt-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .cnt-chip {
        appearance: none;
        background: rgba(255, 255, 255, 0.04);
        border: 1px solid var(--pf-border-strong);
        color: var(--pf-ink-muted);
        border-radius: 6px;
        padding: 7px 12px;
        font-family: inherit;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        touch-action: manipulation;
        transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, transform 110ms var(--pf-ease-press);
    }

    .cnt-chip:active { transform: scale(0.97); }

    .cnt-chip.active {
        background: var(--pf-accent);
        border-color: var(--pf-accent);
        color: #ffffff;
    }

    /* Form Card */
    .cnt-form-card {
        background: var(--pf-surface);
        border: 1px solid var(--pf-border);
        border-radius: 10px;
        padding: 30px 32px;
    }

    .cnt-form-title {
        margin: 0 0 18px;
        font-size: 1.2rem;
        font-weight: 800;
        letter-spacing: -0.02em;
        color: var(--pf-ink);
    }

    .cnt-row-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
    }

    .cnt-field { margin-bottom: 14px; text-align: left; }

    .cnt-field label {
        display: block;
        font-size: 0.78rem;
        font-weight: 600;
        color: #d4d4d8;
        margin-bottom: 6px;
    }

    .cnt-field input,
    .cnt-field select,
    .cnt-field textarea {
        width: 100%;
        background: rgba(9, 9, 11, 0.78);
        border: 1px solid var(--pf-border-strong);
        border-radius: 6px;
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

    .cnt-submit-btn {
        width: 100%;
        background: var(--pf-accent);
        color: #ffffff;
        border: none;
        border-radius: 6px;
        padding: 12px 20px;
        font-family: inherit;
        font-size: 0.92rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        touch-action: manipulation;
        transition: background-color 160ms ease, transform 120ms var(--pf-ease-press);
    }

    .cnt-submit-btn:active { transform: scale(0.985); }

    @media (hover: hover) and (pointer: fine) {
        .cnt-coord-card:hover { border-color: var(--pf-border-strong); }
        .cnt-coord-val a:hover { color: #ffffff; }
        .cnt-chip:hover:not(.active) { color: var(--pf-ink); border-color: rgba(255,255,255,0.3); }
        .cnt-submit-btn:hover { background: var(--pf-accent-hover); }
    }

    @media (max-width: 991px) {
        .cnt-grid { grid-template-columns: 1fr; gap: 28px; }
    }

    @media (max-width: 767px) {
        .cnt-form-card { padding: 20px 16px; }
        .cnt-row-2 { grid-template-columns: 1fr; gap: 0; }
    }
</style>

<?php
$rightHeroMeta = '<div class="cnt-meta-pills">'
    . '<span><i class="fa-regular fa-clock" aria-hidden="true"></i> 24–48hr Direct Response</span>'
    . '<span><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Chicago &amp; Worldwide</span>'
    . '</div>';
renderSharedPageHero($headerCfg, $rightHeroMeta, false);
?>

<main class="pf-main">
    <div class="cnt-grid">
        <div>
            <h2 class="cnt-h2">Direct Coordinates</h2>
            <p class="cnt-desc">Speak directly with our production team for commercial films, live broadcasts, or photography bookings.</p>

            <div class="cnt-coords">
                <div class="cnt-coord-card">
                    <div class="cnt-coord-label">Studio Email</div>
                    <div class="cnt-coord-val"><a href="mailto:<?php echo htmlspecialchars($contactEmail); ?>"><?php echo htmlspecialchars($contactEmail); ?></a></div>
                </div>
                <div class="cnt-coord-card">
                    <div class="cnt-coord-label">Direct Line</div>
                    <div class="cnt-coord-val"><a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/', '', $contactPhone)); ?>"><?php echo htmlspecialchars($contactPhone); ?></a></div>
                </div>
                <div class="cnt-coord-card">
                    <div class="cnt-coord-label">Studio</div>
                    <div class="cnt-coord-val"><?php echo htmlspecialchars($contactAddress); ?></div>
                </div>
            </div>

            <div class="cnt-service-box">
                <div class="cnt-service-label">Quick-Select Service</div>
                <div class="cnt-chips" id="servicesTagCloud">
                    <?php foreach ($servicesList as $srv):
                        $isActive = (strcasecmp($selectedService, $srv) === 0);
                    ?>
                        <button type="button" class="cnt-chip <?php echo $isActive ? 'active' : ''; ?>" data-service="<?php echo htmlspecialchars($srv); ?>">
                            <?php echo htmlspecialchars($srv); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="cnt-form-card">
            <h3 class="cnt-form-title">Send an Inquiry</h3>
            <div id="contactFormAlert" style="display: none; margin-bottom: 16px; padding: 12px 14px; border-radius: 6px; font-size: 0.88rem; text-align: left;"></div>

            <form id="contactPageForm" action="/api/submit_inquiry.php" method="POST">
                <input type="text" name="website_url" value="" tabindex="-1" autocomplete="off" style="position: absolute; left: -9999px;" aria-hidden="true">

                <div class="cnt-row-2">
                    <div class="cnt-field">
                        <label for="contactFullName">Full Name *</label>
                        <input type="text" name="full_name" id="contactFullName" autocomplete="name" required placeholder="Jane Smith">
                    </div>
                    <div class="cnt-field">
                        <label for="contactEmail">Email Address *</label>
                        <input type="email" name="email" id="contactEmail" autocomplete="email" required placeholder="jane@company.com">
                    </div>
                </div>

                <div class="cnt-row-2">
                    <div class="cnt-field">
                        <label for="contactPhone">Phone Number</label>
                        <input type="tel" name="phone" id="contactPhone" autocomplete="tel" placeholder="+1 (331) 465-1119">
                    </div>
                    <div class="cnt-field">
                        <label for="contactCompany">Company / Organization</label>
                        <input type="text" name="company" id="contactCompany" autocomplete="organization" placeholder="Your Company">
                    </div>
                </div>

                <div class="cnt-field">
                    <label for="serviceTypeSelect">Service Interested In *</label>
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

                <div class="cnt-field">
                    <label for="projectDetailsTextarea">Project Details *</label>
                    <textarea name="project_details" id="projectDetailsTextarea" rows="5" maxlength="1000" required placeholder="Tell us about your project, timeline, and location..."></textarea>
                    <div style="font-size: 0.74rem; color: var(--pf-ink-subtle); margin-top: 4px; text-align: right; font-variant-numeric: tabular-nums;" id="charCounterText">0 / 1000</div>
                </div>

                <button type="submit" class="cnt-submit-btn" id="contactSubmitBtn">
                    Send Inquiry <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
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
    var serviceSelect = document.getElementById('serviceTypeSelect');
    var chips = Array.prototype.slice.call(document.querySelectorAll('.cnt-chip'));

    if (textarea && charCounter) {
        textarea.addEventListener('input', function() {
            charCounter.textContent = textarea.value.length + ' / 1000';
        });
    }

    function syncChips(val) {
        chips.forEach(function(chip) {
            var cVal = chip.getAttribute('data-service') || '';
            chip.classList.toggle('active', Boolean(val) && cVal.toLowerCase() === val.toLowerCase());
        });
    }

    chips.forEach(function(chip) {
        chip.addEventListener('click', function() {
            var val = chip.getAttribute('data-service') || '';
            if (serviceSelect) {
                for (var i = 0; i < serviceSelect.options.length; i++) {
                    if (serviceSelect.options[i].value.toLowerCase() === val.toLowerCase()) {
                        serviceSelect.selectedIndex = i;
                        break;
                    }
                }
            }
            syncChips(val);
        });
    });

    if (serviceSelect) {
        serviceSelect.addEventListener('change', function() { syncChips(this.value); });
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Sending...'; }
            var fd = new FormData(form);
            var company = (fd.get('company') || '').toString().trim();
            if (company) {
                var origDetails = (fd.get('project_details') || '').toString();
                fd.set('project_details', 'Company: ' + company + '\n' + origDetails);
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
                        alertBox.textContent = data.message || 'Thank you! Your inquiry has been received.';
                        form.reset();
                        syncChips('');
                        if (charCounter) charCounter.textContent = '0 / 1000';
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
                    alertBox.textContent = 'Network error. Please email <?php echo htmlspecialchars($contactEmail, ENT_QUOTES); ?> directly.';
                })
                .finally(function() {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = 'Send Inquiry <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>';
                    }
                });
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
