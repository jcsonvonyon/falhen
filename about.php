<?php
// about.php — About Falhen Productions
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo_helper.php';
require_once __DIR__ . '/includes/page_header.php';

$settings = function_exists('getSiteSettings') ? getSiteSettings() : [];

$seo = getSeoConfig('about', [
    'title'       => 'About Falhen Productions | Vision, Team & Storytelling',
    'description' => 'Meet the directors, cinematographers, and creative producers behind Falhen Productions. Over 12 years of crafting high-impact visual narratives globally.',
    'canonical'   => getSiteBaseUrl() . '/about',
    'keywords'    => 'about Falhen Productions, video production team, cinematography crew, film directors, media production agency'
]);

$headerCfg = getPageHeaderConfig('about', [
    'bg'       => '/assets/img/about.jpg',
    'title'    => 'About Falhen Productions',
    'subtitle' => 'Directors, cinematographers, and producers crafting commercial cinema, live broadcasts, and photography across twelve years.',
    'position' => 'center',
    'scrim'    => 'medium',
    'height'   => 'large',
    'blur'     => 'ambient'
]);

// Admin-configurable Story & Pillars (zero extra SQL queries — reads from cached site_settings)
$storyTitle = trim((string)($settings['about_story_title'] ?? ''));
if ($storyTitle === '') $storyTitle = 'Creating Impact Through Visual Storytelling';

$storyP1 = trim((string)($settings['about_story_p1'] ?? ''));
if ($storyP1 === '') {
    $storyP1 = 'Founded to elevate modern commercial and live event production, Falhen Productions operates out of Oakbrook, Illinois with mobile cinema crews across North America and West Africa.';
}
$storyP2 = trim((string)($settings['about_story_p2'] ?? ''));
if ($storyP2 === '') {
    $storyP2 = 'Every brand, stage, and celebration carries a distinct story. From pre-production concepting and multi-camera direction to HDR color grading and broadcast sound, we build work designed to hold attention.';
}
$storyP3 = trim((string)($settings['about_story_p3'] ?? ''));
if ($storyP3 === '') {
    $storyP3 = 'Over twelve years, global enterprises, cultural institutions, and families have trusted our team to capture defining moments with technical precision and editorial restraint.';
}

$storyImageRaw = trim((string)($settings['about_story_image'] ?? ''));
$storyImage    = falhenFormatMediaUrl($storyImageRaw !== '' ? $storyImageRaw : '/assets/img/team/team.jpeg', 960);

$defaultPillars = [
    ['title' => 'Vision-First Direction', 'desc' => 'Every production starts with story architecture — listening closely before a single lens goes up.'],
    ['title' => 'Cinema-Grade Craft', 'desc' => '4K/8K cinema optics, multi-cam broadcast switching, precision lighting, and calibrated color pipelines.'],
    ['title' => 'True Collaboration', 'desc' => 'We work beside agencies, founders, and event producers as an extension of their creative team.'],
    ['title' => 'Dependable Delivery', 'desc' => 'Structured call sheets, clear milestone reviews, and on-schedule turnaround without surprises.']
];
$pillars = (!empty($settings['about_pillars']) && is_array($settings['about_pillars'])) ? $settings['about_pillars'] : $defaultPillars;

$contactEmail   = trim((string)($settings['contact_email'] ?? 'mail@falhen.com')) ?: 'mail@falhen.com';
$contactPhone   = trim((string)($settings['contact_phone'] ?? '+1 (331) 465-1119')) ?: '+1 (331) 465-1119';
$contactAddress = trim((string)($settings['contact_address'] ?? '611 Enterprise Dr. Suite 4, Oakbrook IL 60523')) ?: '611 Enterprise Dr. Suite 4, Oakbrook IL 60523';

$rawMembers  = getTeamMembers();
$teamMembers = [];
foreach ($rawMembers as $m) {
    $teamMembers[] = [
        'id'   => (int)($m['id'] ?? 0),
        'name' => $m['name'] ?? '',
        'role' => $m['role'] ?? '',
        'dept' => $m['department'] ?? '',
        'exp'  => $m['experience'] ?? '',
        'img'  => falhenFormatMediaUrl($m['image'] ?? '', 560)
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

    <?php require_once __DIR__ . '/includes/analytics.php'; ?>
    <?php renderSeoHeadTags($seo); ?>
    <?php
    renderSchemaJsonLd('global', [
        'canonical'   => getSiteBaseUrl() . '/about',
        'breadcrumbs' => [
            ['name' => 'Home', 'url' => getSiteBaseUrl() . '/'],
            ['name' => 'About', 'url' => getSiteBaseUrl() . '/about']
        ]
    ]);
    ?>

    <link rel="icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="shortcut icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="apple-touch-icon" href="/assets/img/icons/favicon.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://res.cloudinary.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="preload" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" as="style" crossorigin="anonymous" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous"></noscript>
    <link rel="stylesheet" href="/assets/css/style.css">

    <?php renderSharedPageHeaderStyles($headerCfg); ?>

    <style>
        *, *::before, *::after { box-sizing: border-box; }

        .abt-section {
            padding: 64px 0;
            border-bottom: 1px solid var(--pf-border);
        }

        .abt-section:last-of-type { border-bottom: none; }

        /* Story Split */
        .abt-story-grid {
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            gap: 56px;
            align-items: center;
        }

        .abt-h2 {
            margin: 0 0 18px;
            font-size: clamp(1.65rem, 3vw, 2.35rem);
            font-weight: 800;
            line-height: 1.12;
            letter-spacing: -0.03em;
            color: var(--pf-ink);
        }

        .abt-lead-p {
            margin: 0 0 16px;
            font-size: 1rem;
            line-height: 1.68;
            color: #d4d4d8;
        }

        .abt-actions {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 28px;
        }

        .abt-btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--pf-accent);
            color: #ffffff;
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 700;
            padding: 11px 22px;
            border-radius: 6px;
            touch-action: manipulation;
            transition: background-color 160ms ease, transform 120ms var(--pf-ease-press);
        }

        .abt-btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border-strong);
            color: var(--pf-ink);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 600;
            padding: 11px 20px;
            border-radius: 6px;
            touch-action: manipulation;
            transition: border-color 160ms ease, background-color 160ms ease, transform 120ms var(--pf-ease-press);
        }

        .abt-btn-primary:active,
        .abt-btn-secondary:active { transform: scale(0.97); }

        .abt-story-media {
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid var(--pf-border);
            background: #0c0c10;
        }

        .abt-story-media img {
            width: 100%;
            height: auto;
            display: block;
        }

        /* Editorial Studio Pillars (Replaces AI-slop tinted icon boxes) */
        .abt-section-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 32px;
        }

        .abt-section-sub {
            margin: 0;
            font-size: 0.96rem;
            line-height: 1.55;
            color: var(--pf-ink-muted);
            max-width: 52ch;
        }

        .abt-pillars-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .abt-pillar-card {
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-top: 2px solid var(--pf-accent);
            border-radius: 8px;
            padding: 24px 22px;
            transition: border-color 180ms ease, background-color 180ms ease;
        }

        .abt-pillar-title {
            margin: 0 0 10px;
            font-size: 1.02rem;
            font-weight: 700;
            color: var(--pf-ink);
            letter-spacing: -0.015em;
        }

        .abt-pillar-desc {
            margin: 0;
            font-size: 0.86rem;
            line-height: 1.58;
            color: var(--pf-ink-muted);
        }

        /* Team Preview Grid */
        .abt-team-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .abt-team-card {
            display: flex;
            flex-direction: column;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 8px;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
            touch-action: manipulation;
            transition: border-color 180ms ease, background-color 180ms ease, transform 140ms var(--pf-ease-press);
        }

        .abt-team-card:active { transform: scale(0.985); }

        .abt-team-media {
            aspect-ratio: 4 / 4.4;
            background: #0c0c10;
            overflow: hidden;
        }

        .abt-team-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center top;
            display: block;
            transition: transform 320ms var(--pf-ease-enter);
        }

        .abt-team-body {
            padding: 13px 14px 15px;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .abt-team-name {
            margin: 0;
            font-size: 0.94rem;
            font-weight: 700;
            color: var(--pf-ink);
        }

        .abt-team-role {
            font-size: 0.78rem;
            color: var(--pf-ink-muted);
        }

        /* Inquiry Split Section */
        .abt-inquiry-grid {
            display: grid;
            grid-template-columns: 0.9fr 1.1fr;
            gap: 48px;
            align-items: start;
        }

        .abt-coords-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
            margin-top: 24px;
        }

        .abt-coord-row {
            padding: 14px 16px;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 8px;
        }

        .abt-coord-lbl {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--pf-ink-subtle);
            margin-bottom: 3px;
        }

        .abt-coord-val,
        .abt-coord-val a {
            font-size: 0.92rem;
            font-weight: 600;
            color: var(--pf-ink);
            text-decoration: none;
        }

        .abt-form-card {
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 10px;
            padding: 28px;
        }

        .abt-form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .abt-field { margin-bottom: 14px; }

        .abt-field label {
            display: block;
            font-size: 0.78rem;
            font-weight: 600;
            color: #d4d4d8;
            margin-bottom: 6px;
        }

        .abt-field input,
        .abt-field select,
        .abt-field textarea {
            width: 100%;
            background: rgba(9, 9, 11, 0.75);
            border: 1px solid var(--pf-border-strong);
            border-radius: 6px;
            padding: 10px 12px;
            color: var(--pf-ink);
            font-family: inherit;
            font-size: 0.9rem;
            outline: none;
            transition: border-color 160ms ease;
        }

        .abt-field input:focus,
        .abt-field select:focus,
        .abt-field textarea:focus {
            border-color: var(--pf-accent);
        }

        .abt-submit-btn {
            width: 100%;
            background: var(--pf-accent);
            color: #ffffff;
            border: none;
            border-radius: 6px;
            padding: 12px 20px;
            font-family: inherit;
            font-size: 0.9rem;
            font-weight: 700;
            cursor: pointer;
            touch-action: manipulation;
            transition: background-color 160ms ease, transform 120ms var(--pf-ease-press);
        }

        .abt-submit-btn:active { transform: scale(0.985); }

        .pf-footer {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--pf-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 0.84rem;
            color: var(--pf-ink-subtle);
        }

        .pf-footer-links { display: flex; align-items: center; gap: 22px; flex-wrap: wrap; }
        .pf-footer-links a { color: var(--pf-ink-muted); text-decoration: none; transition: color 160ms ease; }

        @media (hover: hover) and (pointer: fine) {
            .abt-btn-primary:hover, .abt-submit-btn:hover { background: var(--pf-accent-hover); }
            .abt-btn-secondary:hover { background: var(--pf-surface-hover); }
            .abt-team-card:hover { border-color: var(--pf-border-strong); background: var(--pf-surface-hover); }
            .abt-team-card:hover .abt-team-media img { transform: scale(1.03); }
            .pf-footer-links a:hover, .abt-coord-val a:hover { color: var(--pf-ink); }
        }

        @media (max-width: 1024px) {
            .abt-story-grid, .abt-inquiry-grid { grid-template-columns: 1fr; gap: 28px; }
            .abt-pillars-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .abt-team-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }

        @media (max-width: 767px) {
            .abt-section { padding: 36px 0; }
            .abt-pillars-grid, .abt-team-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
            .abt-pillar-card { padding: 16px 14px; }
            .abt-pillar-title { font-size: 0.9rem; margin-bottom: 6px; }
            .abt-pillar-desc { font-size: 0.78rem; }
            .abt-team-body { padding: 9px 10px 11px; }
            .abt-team-name { font-size: 0.82rem; }
            .abt-team-role { font-size: 0.7rem; }
            .abt-form-card { padding: 18px 16px; }
            .abt-form-row { grid-template-columns: 1fr; gap: 0; }
            .pf-footer { justify-content: center; text-align: center; }
            .pf-footer-links { justify-content: center; gap: 14px; }
        }
    </style>
</head>
<body>

    <?php renderSharedPageHero($headerCfg); ?>

    <main class="pf-main">
        <!-- 1. Studio Story -->
        <section class="abt-section">
            <div class="abt-story-grid">
                <div>
                    <h2 class="abt-h2"><?php echo htmlspecialchars($storyTitle); ?></h2>
                    <p class="abt-lead-p"><?php echo htmlspecialchars($storyP1); ?></p>
                    <p class="abt-lead-p"><?php echo htmlspecialchars($storyP2); ?></p>
                    <?php if ($storyP3 !== ''): ?>
                        <p class="abt-lead-p" style="margin-bottom: 0;"><?php echo htmlspecialchars($storyP3); ?></p>
                    <?php endif; ?>

                    <div class="abt-actions">
                        <a href="/contact" class="abt-btn-primary">Start a Project <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        <a href="/portfolio" class="abt-btn-secondary">View Portfolio</a>
                        <a href="/team" class="abt-btn-secondary">Full Team</a>
                    </div>
                </div>
                <div class="abt-story-media">
                    <img src="<?php echo htmlspecialchars($storyImage); ?>" alt="Falhen Productions Studio Crew" width="800" height="533" loading="lazy" decoding="async">
                </div>
            </div>
        </section>

        <!-- 2. Studio Principles -->
        <section class="abt-section">
            <div class="abt-section-head">
                <div>
                    <h2 class="abt-h2" style="margin-bottom: 6px;">How We Work</h2>
                    <p class="abt-section-sub">The standards behind every shoot, broadcast, and editorial cut.</p>
                </div>
            </div>

            <div class="abt-pillars-grid">
                <?php foreach ($pillars as $pil): ?>
                    <article class="abt-pillar-card">
                        <h3 class="abt-pillar-title"><?php echo htmlspecialchars($pil['title'] ?? ''); ?></h3>
                        <p class="abt-pillar-desc"><?php echo htmlspecialchars($pil['desc'] ?? ''); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- 3. Production Crew -->
        <section class="abt-section">
            <div class="abt-section-head">
                <div>
                    <h2 class="abt-h2" style="margin-bottom: 6px;">The Crew</h2>
                    <p class="abt-section-sub">Directors, producers, cinematographers, and post-production specialists.</p>
                </div>
                <a href="/team" class="abt-btn-secondary" style="padding: 8px 16px; font-size: 0.82rem;">Meet Everyone <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>

            <div class="abt-team-grid">
                <?php foreach ($teamMembers as $member): ?>
                    <a href="/team-single?id=<?php echo (int)$member['id']; ?>" class="abt-team-card">
                        <div class="abt-team-media">
                            <img src="<?php echo htmlspecialchars($member['img']); ?>" alt="<?php echo htmlspecialchars($member['name']); ?>" width="400" height="440" loading="lazy" decoding="async">
                        </div>
                        <div class="abt-team-body">
                            <h3 class="abt-team-name"><?php echo htmlspecialchars($member['name']); ?></h3>
                            <span class="abt-team-role"><?php echo htmlspecialchars($member['role']); ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- 4. Direct Inquiry -->
        <section class="abt-section">
            <div class="abt-inquiry-grid">
                <div>
                    <h2 class="abt-h2" style="margin-bottom: 8px;">Start a Conversation</h2>
                    <p class="abt-section-sub">Share your timeline, location, or brief — our producers respond within 24 hours.</p>

                    <div class="abt-coords-list">
                        <div class="abt-coord-row">
                            <div class="abt-coord-lbl">Studio Email</div>
                            <div class="abt-coord-val"><a href="mailto:<?php echo htmlspecialchars($contactEmail); ?>"><?php echo htmlspecialchars($contactEmail); ?></a></div>
                        </div>
                        <div class="abt-coord-row">
                            <div class="abt-coord-lbl">Direct Line</div>
                            <div class="abt-coord-val"><a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/', '', $contactPhone)); ?>"><?php echo htmlspecialchars($contactPhone); ?></a></div>
                        </div>
                        <div class="abt-coord-row">
                            <div class="abt-coord-lbl">Studio</div>
                            <div class="abt-coord-val"><?php echo htmlspecialchars($contactAddress); ?></div>
                        </div>
                    </div>
                </div>

                <div class="abt-form-card">
                    <div id="aboutFormAlert" style="display: none; margin-bottom: 16px; padding: 12px 14px; border-radius: 6px; font-size: 0.86rem;"></div>
                    <form id="aboutInquiryForm" action="/api/submit_inquiry.php" method="POST">
                        <input type="text" name="website_url" value="" tabindex="-1" autocomplete="off" style="position: absolute; left: -9999px;" aria-hidden="true">

                        <div class="abt-form-row">
                            <div class="abt-field">
                                <label for="aboutFullName">Full Name *</label>
                                <input type="text" name="full_name" id="aboutFullName" autocomplete="name" required placeholder="Jane Smith">
                            </div>
                            <div class="abt-field">
                                <label for="aboutEmail">Email Address *</label>
                                <input type="email" name="email" id="aboutEmail" autocomplete="email" required placeholder="jane@company.com">
                            </div>
                        </div>

                        <div class="abt-field">
                            <label for="aboutServiceType">Service *</label>
                            <select name="service_type" id="aboutServiceType" required>
                                <option value="">Select a service...</option>
                                <option value="Video Production">Video Production</option>
                                <option value="Live Streaming">Live Streaming</option>
                                <option value="Post Production">Post Production</option>
                                <option value="Animation & Motion Graphics">Animation &amp; Motion Graphics</option>
                                <option value="Content Strategy">Content Strategy</option>
                                <option value="Photography">Photography</option>
                                <option value="Wedding & Events">Wedding &amp; Events</option>
                            </select>
                        </div>

                        <div class="abt-field">
                            <label for="aboutMsgTextarea">Project Details *</label>
                            <textarea name="project_details" id="aboutMsgTextarea" rows="4" maxlength="1000" required placeholder="Tell us about your production, dates, and location..."></textarea>
                            <div style="font-size: 0.74rem; color: var(--pf-ink-subtle); margin-top: 4px; text-align: right; font-variant-numeric: tabular-nums;" id="aboutCharCounter">0 / 1000</div>
                        </div>

                        <button type="submit" class="abt-submit-btn" id="aboutSubmitBtn">Send Inquiry</button>
                    </form>
                </div>
            </div>
        </section>

        <footer class="pf-footer">
            <div>&copy; <?php echo date('Y'); ?> Falhen Productions. All rights reserved.</div>
            <nav class="pf-footer-links" aria-label="Footer navigation">
                <a href="/">Home</a>
                <a href="/about">About</a>
                <a href="/services">Services</a>
                <a href="/portfolio">Portfolio</a>
                <a href="/blog">Blog</a>
                <a href="/contact">Contact</a>
            </nav>
        </footer>
    </main>

    <nav class="mobile-bottom-dock" aria-label="Mobile navigation">
        <a href="/" class="dock-item">
            <div class="dock-icon-box"><i class="fa-solid fa-house" aria-hidden="true"></i></div>
            <span class="dock-label">HOME</span>
        </a>
        <a href="/services" class="dock-item">
            <div class="dock-icon-box"><i class="fa-solid fa-briefcase" aria-hidden="true"></i></div>
            <span class="dock-label">SERVICES</span>
        </a>
        <a href="/portfolio" class="dock-item">
            <div class="dock-icon-box"><i class="fa-solid fa-film" aria-hidden="true"></i></div>
            <span class="dock-label">WORK</span>
        </a>
        <a href="/contact" class="dock-item">
            <div class="dock-icon-box"><i class="fa-solid fa-envelope" aria-hidden="true"></i></div>
            <span class="dock-label">CONTACT</span>
        </a>
        <button type="button" class="dock-item dock-top-btn" onclick="window.scrollTo({top: 0, behavior: 'smooth'})" aria-label="Back to top">
            <div class="dock-icon-box"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></div>
            <span class="dock-label">TOP</span>
        </button>
    </nav>

    <script>
    (function() {
        'use strict';
        var ta = document.getElementById('aboutMsgTextarea');
        var counter = document.getElementById('aboutCharCounter');
        var form = document.getElementById('aboutInquiryForm');
        var alertEl = document.getElementById('aboutFormAlert');
        var btn = document.getElementById('aboutSubmitBtn');

        if (ta && counter) {
            ta.addEventListener('input', function() {
                counter.textContent = ta.value.length + ' / 1000';
            });
        }

        if (form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                if (btn) { btn.disabled = true; btn.textContent = 'Sending...'; }
                var fd = new FormData(form);
                fetch('/api/submit_inquiry.php', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!alertEl) return;
                        alertEl.style.display = 'block';
                        if (data && data.success) {
                            alertEl.style.background = 'rgba(16, 185, 129, 0.14)';
                            alertEl.style.border = '1px solid rgba(16, 185, 129, 0.4)';
                            alertEl.style.color = '#6ee7b7';
                            alertEl.textContent = data.message || 'Thank you! Your inquiry has been received.';
                            form.reset();
                            if (counter) counter.textContent = '0 / 1000';
                        } else {
                            alertEl.style.background = 'rgba(239, 68, 68, 0.14)';
                            alertEl.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                            alertEl.style.color = '#fca5a5';
                            alertEl.textContent = (data && data.message) ? data.message : 'Please check your details and try again.';
                        }
                    })
                    .catch(function() {
                        if (!alertEl) return;
                        alertEl.style.display = 'block';
                        alertEl.style.background = 'rgba(239, 68, 68, 0.14)';
                        alertEl.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                        alertEl.style.color = '#fca5a5';
                        alertEl.textContent = 'Network error. Please email <?php echo htmlspecialchars($contactEmail, ENT_QUOTES); ?> directly.';
                    })
                    .finally(function() {
                        if (btn) { btn.disabled = false; btn.textContent = 'Send Inquiry'; }
                    });
            });
        }
    })();
    </script>

    <?php require_once __DIR__ . '/includes/cookie-banner.php'; ?>
    <script src="/assets/js/main.js"></script>
</body>
</html>
