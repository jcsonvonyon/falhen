<?php
/**
 * includes/page_header.php
 * Zero-Extra-Query Shared Page Header & Full-Page Ambient Blur Engine
 * Powers Frontend dynamic banners + low-opacity blurred canvases and
 * Admin split-pane Header Banner inspectors across Portfolio, Blog, About, and Contact.
 */

if (!function_exists('falhenFormatMediaUrl')) {
    function falhenFormatMediaUrl($url, $width = 760)
    {
        $url = trim((string)$url);
        if ($url === '') {
            return 'https://res.cloudinary.com/pnabfi91/image/upload/f_auto,q_auto:good,w_' . (int)$width . ',c_limit/v1791224271/falhen/portfolio/ysfriy8jlhhkcuzl8j16.jpg';
        }
        if (stripos($url, 'res.cloudinary.com') !== false && function_exists('getCloudinaryUrl')) {
            return getCloudinaryUrl($url, 'f_auto,q_auto:good,w_' . (int)$width . ',c_limit');
        }
        if (stripos($url, 'lh3.googleusercontent.com') !== false) {
            if (preg_match('/=w\d+[^&]*$/i', $url)) {
                return preg_replace('/=w\d+[^&]*$/i', '=w' . (int)$width, $url);
            }
            return $url . '=w' . (int)$width;
        }
        return $url;
    }
}

/**
 * Resolve page header configuration from cached site_settings (0 extra SQL queries).
 */
function getPageHeaderConfig($slug, array $defaults = [])
{
    $settings   = function_exists('getSiteSettings') ? getSiteSettings() : [];
    $slug       = preg_replace('/[^a-z0-9_]/', '', strtolower($slug));
    $defaultBg  = $defaults['bg'] ?? '/assets/img/portfolio/portfolio-hero.jpg';
    $defaultTit = $defaults['title'] ?? ucfirst($slug);
    $defaultSub = $defaults['subtitle'] ?? '';
    $defaultPos = $defaults['position'] ?? 'center';
    $defaultScr = $defaults['scrim'] ?? 'medium';
    $defaultH   = $defaults['height'] ?? 'large';
    $defaultBlr = $defaults['blur'] ?? 'ambient';

    $rawBg  = trim((string)($settings[$slug . '_header_bg'] ?? ''));
    $bgBase = $rawBg !== '' ? $rawBg : $defaultBg;

    $posRaw = strtolower(trim((string)($settings[$slug . '_header_position'] ?? $defaultPos)));
    $pos    = in_array($posRaw, ['top', 'center', 'bottom'], true) ? $posRaw : 'center';

    $scrRaw = strtolower(trim((string)($settings[$slug . '_header_scrim'] ?? $defaultScr)));
    $scr    = in_array($scrRaw, ['light', 'medium', 'deep'], true) ? $scrRaw : 'medium';
    $topMap = ['light' => '0.22', 'medium' => '0.36', 'deep' => '0.54'];
    $midMap = ['light' => '0.46', 'medium' => '0.64', 'deep' => '0.82'];

    $hRaw    = strtolower(trim((string)($settings[$slug . '_header_height'] ?? $defaultH)));
    $hKey    = in_array($hRaw, ['compact', 'large', 'cinematic'], true) ? $hRaw : 'large';
    $deskMap = [
        'compact'   => 'clamp(240px, 34vh, 340px)',
        'large'     => 'clamp(330px, 46vh, 470px)',
        'cinematic' => 'clamp(410px, 58vh, 580px)'
    ];
    $mobMap  = [
        'compact'   => 'clamp(175px, 26vh, 220px)',
        'large'     => 'clamp(215px, 34vh, 275px)',
        'cinematic' => 'clamp(260px, 42vh, 330px)'
    ];

    $blrRaw  = strtolower(trim((string)($settings[$slug . '_header_ambient_blur'] ?? $defaultBlr)));
    $blrKey  = in_array($blrRaw, ['off', 'subtle', 'ambient', 'moody'], true) ? $blrRaw : 'ambient';
    $blrMap  = ['off' => '0', 'subtle' => '0.07', 'ambient' => '0.11', 'moody' => '0.16'];

    $title    = trim((string)($settings[$slug . '_header_title'] ?? ''));
    $subtitle = trim((string)($settings[$slug . '_header_subtitle'] ?? ''));

    return [
        'slug'            => $slug,
        'raw_bg'          => $rawBg,
        'default_bg'      => $defaultBg,
        'bg_base'         => $bgBase,
        'bg_desktop'      => falhenFormatMediaUrl($bgBase, 1920),
        'bg_mobile'       => falhenFormatMediaUrl($bgBase, 960),
        'bg_ambient'      => falhenFormatMediaUrl($bgBase, 480),
        'position'        => $pos,
        'scrim'           => $scr,
        'scrim_top'       => $topMap[$scr] ?? '0.36',
        'scrim_mid'       => $midMap[$scr] ?? '0.64',
        'height_key'      => $hKey,
        'hero_min_h'      => $deskMap[$hKey],
        'hero_min_h_mob'  => $mobMap[$hKey],
        'blur_key'        => $blrKey,
        'ambient_opacity' => $blrMap[$blrKey] ?? '0.11',
        'title'           => $title !== '' ? $title : $defaultTit,
        'subtitle'        => $subtitle !== '' ? $subtitle : $defaultSub
    ];
}

/**
 * Output shared CSS rules for Dynamic Hero Banner, Sticky Auto-Hide Topbar, and Full-Page Ambient Blur.
 */
function renderSharedPageHeaderStyles(array $cfg)
{
    $pos      = htmlspecialchars($cfg['position'], ENT_QUOTES);
    $scrimTop = $cfg['scrim_top'];
    $scrimMid = $cfg['scrim_mid'];
    $minH     = $cfg['hero_min_h'];
    $minHMob  = $cfg['hero_min_h_mob'];
    $ambOp    = $cfg['ambient_opacity'];
    ?>
    <style>
        :root {
            --pf-ground: #09090b;
            --pf-surface: rgba(16, 16, 20, 0.78);
            --pf-surface-hover: rgba(24, 24, 30, 0.88);
            --pf-ink: #fafafa;
            --pf-ink-muted: #a1a1aa;
            --pf-ink-subtle: #71717a;
            --pf-accent: #dc2626;
            --pf-accent-hover: #ef4444;
            --pf-border: rgba(255, 255, 255, 0.09);
            --pf-border-strong: rgba(255, 255, 255, 0.18);
            --pf-hero-min-h: <?php echo $minH; ?>;
            --pf-hero-min-h-mob: <?php echo $minHMob; ?>;
            --pf-ambient-opacity: <?php echo $ambOp; ?>;
            --pf-ease-enter: cubic-bezier(0.22, 1, 0.36, 1);
            --pf-ease-move: cubic-bezier(0.25, 1, 0.5, 1);
            --pf-ease-press: cubic-bezier(0.25, 0.46, 0.45, 0.94);
        }

        html {
            container-type: scroll-state;
        }

        body {
            background-color: var(--pf-ground);
            color: var(--pf-ink);
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            margin: 0;
            padding: 0;
            position: relative;
            -webkit-font-smoothing: antialiased;
        }

        /* Full-Page Low-Opacity Ambient Blurred Background */
        .pf-page-ambient {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
        }

        .pf-page-ambient img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center <?php echo $pos; ?>;
            opacity: var(--pf-ambient-opacity);
            filter: blur(64px) saturate(1.22);
            transform: scale(1.16);
            display: block;
        }

        .pf-page-ambient::after {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(ellipse 90% 70% at 50% 15%, rgba(9, 9, 11, 0.12) 0%, rgba(9, 9, 11, 0.62) 100%);
        }

        /* Auto-hiding Sticky Sub-Topbar */
        .pf-topbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(9, 9, 11, 0.84);
            border-bottom: 1px solid var(--pf-border);
            transition: transform 220ms var(--pf-ease-move);
        }

        @container scroll-state((scrolled: bottom) and (scrollable: top)) {
            .pf-topbar:not(:focus-within) {
                transform: translateY(-100%);
            }
        }

        .pf-topbar.is-hidden:not(:focus-within) {
            transform: translateY(-100%);
        }

        .pf-topbar-inner {
            max-width: 1320px;
            margin: 0 auto;
            height: 62px;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .pf-back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--pf-ink-muted);
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 600;
            padding: 8px 2px;
            touch-action: manipulation;
            transition: color 180ms ease;
        }

        .pf-logo {
            display: inline-flex;
            align-items: center;
            text-decoration: none;
        }

        .pf-logo img {
            height: 32px;
            width: auto;
            display: block;
            object-fit: contain;
        }

        .pf-contact-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: var(--pf-accent);
            color: #ffffff;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 700;
            padding: 9px 18px;
            border-radius: 6px;
            touch-action: manipulation;
            transition: background-color 160ms ease, transform 120ms var(--pf-ease-press);
        }

        .pf-contact-btn:active {
            transform: scale(0.97);
        }

        /* Dynamic Admin-Configurable Hero Banner */
        .pf-hero {
            position: relative;
            z-index: 1;
            min-height: var(--pf-hero-min-h);
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            overflow: hidden;
            isolation: isolate;
        }

        .pf-hero.has-global-nav {
            padding-top: 76px;
        }

        .pf-hero-media {
            position: absolute;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
            -webkit-mask-image: linear-gradient(180deg, #000 0%, #000 68%, transparent 100%);
            mask-image: linear-gradient(180deg, #000 0%, #000 68%, transparent 100%);
        }

        .pf-hero-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center <?php echo $pos; ?>;
            display: block;
            transform: scale(1.03);
        }

        @keyframes pfHeroSettle {
            from { opacity: 0.72; transform: scale(1.08); }
            to { opacity: 1; transform: scale(1.03); }
        }

        @keyframes pfHeroParallax {
            from { transform: translateY(0%) scale(1.03); }
            to { transform: translateY(14%) scale(1.09); }
        }

        @media (prefers-reduced-motion: no-preference) {
            .pf-hero-media img {
                animation: pfHeroSettle 820ms var(--pf-ease-enter) both;
            }
            @supports (animation-timeline: view()) {
                .pf-hero-media img {
                    animation: pfHeroParallax linear both;
                    animation-timeline: view();
                    animation-range: exit-crossing 0% exit 100%;
                }
            }
        }

        .pf-hero-scrim {
            position: absolute;
            inset: 0;
            z-index: 1;
            pointer-events: none;
            background: linear-gradient(
                180deg,
                rgba(9, 9, 11, <?php echo $scrimTop; ?>) 0%,
                rgba(9, 9, 11, <?php echo $scrimMid; ?>) 68%,
                rgba(9, 9, 11, 0) 100%
            );
        }

        .pf-hero-inner {
            position: relative;
            z-index: 2;
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 88px 24px 44px;
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 28px;
            flex-wrap: wrap;
        }

        .pf-hero-copy {
            max-width: 660px;
        }

        .pf-hero-title {
            margin: 0 0 12px;
            font-size: clamp(2.35rem, 5.2vw, 4.1rem);
            font-weight: 800;
            line-height: 1.02;
            letter-spacing: -0.035em;
            color: var(--pf-ink);
        }

        .pf-hero-subtitle {
            margin: 0;
            font-size: clamp(0.98rem, 1.4vw, 1.12rem);
            line-height: 1.5;
            color: #e4e4e7;
            font-weight: 400;
            max-width: 56ch;
        }

        .pf-main {
            position: relative;
            z-index: 1;
            max-width: 1320px;
            margin: 0 auto;
            padding: 20px 24px 64px;
        }

        @media (hover: hover) and (pointer: fine) {
            .pf-back-link:hover { color: var(--pf-ink); }
            .pf-contact-btn:hover { background: var(--pf-accent-hover); }
        }

        @media (max-width: 767px) {
            .pf-topbar-inner { height: 54px; padding: 0 12px; }
            .pf-back-link, .pf-contact-btn {
                width: 44px; height: 44px; padding: 0; justify-content: center; border-radius: 8px;
            }
            .pf-back-link { background: var(--pf-surface); border: 1px solid var(--pf-border); color: var(--pf-ink); }
            .pf-nav-label { display: none; }
            .pf-logo img { height: 26px; }
            .pf-hero { min-height: var(--pf-hero-min-h-mob); }
            .pf-hero-inner { padding: 36px 14px 20px; gap: 16px; flex-direction: column; align-items: stretch; }
            .pf-hero-title { font-size: 1.9rem; margin-bottom: 6px; }
            .pf-hero-subtitle { font-size: 0.86rem; line-height: 1.42; }
            .pf-main { padding: 14px 12px calc(92px + env(safe-area-inset-bottom)); }
        }
    </style>
    <?php
}

/**
 * Render Full-Page Ambient Blur + Optional Topbar + Dynamic Hero Banner.
 */
function renderSharedPageHero(array $cfg, $rightSlotHtml = '', $showTopbar = true)
{
    $fallbackBg = htmlspecialchars($cfg['default_bg'], ENT_QUOTES);
    ?>
    <?php if ($cfg['ambient_opacity'] !== '0'): ?>
    <div class="pf-page-ambient" aria-hidden="true">
        <img src="<?php echo htmlspecialchars($cfg['bg_ambient']); ?>" alt="" fetchpriority="low" decoding="async" onerror="this.style.display='none';">
    </div>
    <?php endif; ?>

    <?php if ($showTopbar): ?>
    <header class="pf-topbar">
        <div class="pf-topbar-inner">
            <a href="/" class="pf-back-link" aria-label="Back to Home">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                <span class="pf-nav-label">Home</span>
            </a>
            <a href="/" class="pf-logo" aria-label="Falhen Productions Home">
                <img src="/assets/img/icons/logo.png" alt="Falhen Productions" width="108" height="32">
            </a>
            <a href="/contact" class="pf-contact-btn" aria-label="Contact Us">
                <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                <span class="pf-nav-label">Contact</span>
            </a>
        </div>
    </header>
    <script>
    (function() {
        if (typeof CSS === 'undefined' || !CSS.supports('container-type', 'scroll-state')) {
            var bar = document.querySelector('.pf-topbar');
            if (!bar) return;
            var lastY = window.scrollY || 0;
            window.addEventListener('scroll', function() {
                var maxS = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
                var y = Math.max(0, Math.min(window.scrollY || 0, maxS));
                if (y === lastY) return;
                bar.classList.toggle('is-hidden', y > lastY && y > bar.offsetHeight);
                lastY = y;
            }, { passive: true });
        }
    })();
    </script>
    <?php endif; ?>

    <section class="pf-hero <?php echo !$showTopbar ? 'has-global-nav' : ''; ?>" aria-label="<?php echo htmlspecialchars($cfg['title']); ?>">
        <div class="pf-hero-media" aria-hidden="true">
            <picture>
                <source media="(max-width: 767px)" srcset="<?php echo htmlspecialchars($cfg['bg_mobile']); ?>">
                <img src="<?php echo htmlspecialchars($cfg['bg_desktop']); ?>" alt="" fetchpriority="high" decoding="async" onerror="this.src='<?php echo $fallbackBg; ?>';">
            </picture>
        </div>
        <div class="pf-hero-scrim" aria-hidden="true"></div>

        <div class="pf-hero-inner">
            <div class="pf-hero-copy">
                <h1 class="pf-hero-title"><?php echo htmlspecialchars($cfg['title']); ?></h1>
                <?php if ($cfg['subtitle'] !== ''): ?>
                    <p class="pf-hero-subtitle"><?php echo htmlspecialchars($cfg['subtitle']); ?></p>
                <?php endif; ?>
            </div>
            <?php if ($rightSlotHtml !== '') echo $rightSlotHtml; ?>
        </div>
    </section>
    <?php
}

/**
 * Render Unified Admin Top Bar + Collapsible Split-Pane Header Banner Inspector.
 */
function renderAdminPageHeaderSection(array $opts)
{
    $slug       = preg_replace('/[^a-z0-9_]/', '', strtolower($opts['slug'] ?? 'portfolio'));
    $pageTitle  = $opts['page_title'] ?? ucfirst($slug);
    $statsText  = $opts['stats_text'] ?? '';
    $livePath   = $opts['live_path'] ?? ('/' . $slug);
    $addUrl     = $opts['add_url'] ?? '';
    $addLabel   = $opts['add_label'] ?? 'Add Item';
    $hideDrawer = !empty($opts['hide_drawer']);
    $defaults   = $opts['defaults'] ?? [];
    $picks      = $opts['quick_picks'] ?? [];

    $cfg        = getPageHeaderConfig($slug, $defaults);
    $prevImg    = falhenFormatMediaUrl($cfg['bg_base'], 960);
    $scrimMap   = ['light' => '0.45', 'medium' => '0.65', 'deep' => '0.82'];
    $blurMap    = ['off' => '0', 'subtle' => '0.14', 'ambient' => '0.24', 'moody' => '0.36'];
    $heightMap  = ['compact' => '112px', 'large' => '152px', 'cinematic' => '188px'];
    $scrimA     = $scrimMap[$cfg['scrim']] ?? '0.65';
    $blurA      = $blurMap[$cfg['blur_key']] ?? '0.24';
    $prevH      = $heightMap[$cfg['height_key']] ?? '152px';
    $openDef    = isset($_GET['header_saved']);

    static $stylesPrinted = false;
    if (!$stylesPrinted):
        $stylesPrinted = true;
    ?>
    <style>
        .pf-adm-topbar { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
        .pf-adm-title { font-size: 1.4rem; font-weight: 800; color: #0f172a; letter-spacing: -0.02em; margin: 0 0 2px; }
        .pf-adm-stats { font-size: 0.8rem; color: #64748b; font-variant-numeric: tabular-nums; margin: 0; }
        .pf-adm-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .pf-adm-btn-ghost {
            display: inline-flex; align-items: center; gap: 7px; height: 36px; padding: 0 12px;
            background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; color: #334155;
            font-size: 0.8rem; font-weight: 600; text-decoration: none; cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease;
        }
        .pf-adm-btn-ghost:hover, .pf-adm-btn-ghost.is-open { background: #f8fafc; border-color: #94a3b8; color: #0f172a; }
        .pf-adm-btn-ghost.is-open .pf-adm-chevron { transform: rotate(180deg); }
        .pf-adm-chevron { font-size: 0.68rem; color: #64748b; transition: transform 0.18s ease; }
        .pf-adm-swatch { width: 22px; height: 14px; border-radius: 3px; object-fit: cover; border: 1px solid #cbd5e1; background: #0f172a; }
        .pf-hdr-drawer { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px 20px; margin-bottom: 18px; }
        .pf-hdr-drawer-grid { display: grid; grid-template-columns: minmax(280px, 0.92fr) minmax(320px, 1.08fr); gap: 20px; align-items: start; }
        @media (max-width: 1024px) { .pf-hdr-drawer-grid { grid-template-columns: 1fr; } }
        .pf-hdr-stage-shell { position: relative; border-radius: 10px; overflow: hidden; background: #09090b; border: 1px solid #1e293b; }
        .pf-hdr-ambient-preview { position: absolute; inset: 0; pointer-events: none; overflow: hidden; }
        .pf-hdr-ambient-preview img { width: 100%; height: 100%; object-fit: cover; filter: blur(22px) saturate(1.25); transform: scale(1.16); transition: opacity 0.2s ease; }
        .pf-hdr-banner-preview { position: relative; z-index: 2; display: flex; align-items: flex-end; padding: 16px 18px; overflow: hidden; transition: height 0.2s ease; }
        .pf-hdr-banner-preview img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .pf-hdr-mini-canvas { position: relative; z-index: 2; padding: 10px 14px 14px; display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .pf-hdr-mini-card { height: 34px; border-radius: 4px; background: rgba(17, 17, 22, 0.78); border: 1px solid rgba(255, 255, 255, 0.1); }
        .pf-hdr-row-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
        @media (max-width: 760px) { .pf-hdr-row-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .pf-hdr-field-label { display: block; font-size: 0.74rem; font-weight: 700; color: #475569; margin-bottom: 4px; }
    </style>
    <?php endif; ?>

    <?php if (isset($_GET['header_saved'])): ?>
        <div style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 11px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 0.85rem; font-weight: 600; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-circle-check" style="color: #22c55e;"></i> <?php echo htmlspecialchars($pageTitle); ?> header banner &amp; page blur published live!
        </div>
    <?php endif; ?>

    <div class="pf-adm-topbar">
        <div>
            <h1 class="pf-adm-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
            <?php if ($statsText !== ''): ?>
                <p class="pf-adm-stats"><?php echo $statsText; ?></p>
            <?php endif; ?>
        </div>
        <div class="pf-adm-actions">
            <?php if (!$hideDrawer): ?>
                <button type="button" id="hdrToggle_<?php echo $slug; ?>" class="pf-adm-btn-ghost <?php echo $openDef ? 'is-open' : ''; ?>" aria-expanded="<?php echo $openDef ? 'true' : 'false'; ?>" onclick="toggleSharedHeaderDrawer('<?php echo $slug; ?>')">
                    <img id="hdrMini_<?php echo $slug; ?>" class="pf-adm-swatch" src="<?php echo htmlspecialchars($prevImg); ?>" alt="" style="object-position: center <?php echo htmlspecialchars($cfg['position']); ?>;">
                    <span>Header Banner</span>
                    <i class="fa-solid fa-chevron-down pf-adm-chevron" aria-hidden="true"></i>
                </button>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($livePath); ?>" target="_blank" rel="noopener noreferrer" class="pf-adm-btn-ghost">
                <i class="fa-solid fa-arrow-up-right-from-square" style="font-size: 0.72rem; color: #64748b;"></i>
                <span>View Live</span>
            </a>
            <?php if ($addUrl !== ''): ?>
                <a href="<?php echo htmlspecialchars($addUrl); ?>" class="btn-save-primary" style="text-decoration: none; height: 36px; padding: 0 14px; font-size: 0.82rem; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-plus"></i> <?php echo htmlspecialchars($addLabel); ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$hideDrawer): ?>
    <div id="hdrPanel_<?php echo $slug; ?>" class="pf-hdr-drawer" data-default-bg="<?php echo htmlspecialchars($cfg['default_bg']); ?>" style="display: <?php echo $openDef ? 'block' : 'none'; ?>;">
        <form action="/admin/<?php echo htmlspecialchars($slug); ?>" method="POST" enctype="multipart/form-data" style="margin: 0;">
            <input type="hidden" name="action" value="save_page_header">
            <input type="hidden" name="page_slug" value="<?php echo htmlspecialchars($slug); ?>">

            <div class="pf-hdr-drawer-grid">
                <div>
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                        <span style="font-size: 0.78rem; font-weight: 700; color: #0f172a;">Live Banner &amp; Page Blur Preview</span>
                        <span id="hdrBadge_<?php echo $slug; ?>" style="display: none; font-size: 0.72rem; font-weight: 600; padding: 2px 8px; border-radius: 6px;"></span>
                    </div>
                    <div class="pf-hdr-stage-shell">
                        <div class="pf-hdr-ambient-preview">
                            <img id="hdrAmb_<?php echo $slug; ?>" src="<?php echo htmlspecialchars($prevImg); ?>" alt="" style="opacity: <?php echo $blurA; ?>;">
                        </div>
                        <div id="hdrBanner_<?php echo $slug; ?>" class="pf-hdr-banner-preview" style="height: <?php echo $prevH; ?>;">
                            <img id="hdrPrev_<?php echo $slug; ?>" src="<?php echo htmlspecialchars($prevImg); ?>" alt="" style="object-position: center <?php echo htmlspecialchars($cfg['position']); ?>;">
                            <div id="hdrScrim_<?php echo $slug; ?>" style="position: absolute; inset: 0; background: linear-gradient(180deg, rgba(9,9,11,0.32) 0%, rgba(9,9,11,<?php echo $scrimA; ?>) 70%, rgba(9,9,11,0.92) 100%);"></div>
                            <div style="position: relative; z-index: 2;">
                                <div id="hdrTitlePrev_<?php echo $slug; ?>" style="color: #ffffff; font-size: 1.25rem; font-weight: 800; letter-spacing: -0.02em; line-height: 1.1; margin-bottom: 3px;"><?php echo htmlspecialchars($cfg['title']); ?></div>
                                <div id="hdrSubPrev_<?php echo $slug; ?>" style="color: #d4d4d8; font-size: 0.74rem; line-height: 1.35;"><?php echo htmlspecialchars($cfg['subtitle']); ?></div>
                            </div>
                        </div>
                        <div class="pf-hdr-mini-canvas" aria-hidden="true">
                            <div class="pf-hdr-mini-card"></div>
                            <div class="pf-hdr-mini-card"></div>
                            <div class="pf-hdr-mini-card"></div>
                            <div class="pf-hdr-mini-card"></div>
                        </div>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <div>
                        <label class="pf-hdr-field-label">Background Image</label>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 6px;">
                            <button type="button" id="hdrUpBtn_<?php echo $slug; ?>" onclick="document.getElementById('hdrFile_<?php echo $slug; ?>').click()" style="background: #0f172a; color: #ffffff; border: none; border-radius: 7px; height: 34px; padding: 0 12px; font-size: 0.78rem; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0;">
                                <i class="fa-solid fa-cloud-arrow-up"></i> Upload
                            </button>
                            <?php if (!empty($picks)): ?>
                            <select class="form-text-input" style="flex: 1; min-width: 170px; height: 34px; padding: 0 10px; font-size: 0.78rem;" onchange="if(this.value){ applySharedHeaderBgUrl('<?php echo $slug; ?>', this.value); }">
                                <option value="">Or pick existing studio image...</option>
                                <?php foreach ($picks as $pk):
                                    $pkImg = trim((string)($pk['image'] ?? ''));
                                    if ($pkImg === '' || strpos($pkImg, 'ytimg.com') !== false) continue;
                                ?>
                                    <option value="<?php echo htmlspecialchars($pkImg); ?>" <?php echo ($cfg['raw_bg'] === $pkImg) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(mb_strimwidth((string)($pk['title'] ?? 'Image'), 0, 48, '…')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php endif; ?>
                        </div>
                        <input type="file" id="hdrFile_<?php echo $slug; ?>" name="header_bg_file" accept="image/*" style="display: none;" onchange="uploadSharedHeaderBgFile('<?php echo $slug; ?>', this)">
                        <input type="text" id="hdrUrl_<?php echo $slug; ?>" name="header_bg" class="form-text-input" style="font-size: 0.78rem; height: 34px; padding: 0 10px; color: #475569;" value="<?php echo htmlspecialchars($cfg['raw_bg']); ?>" placeholder="Paste Cloudinary or /assets/img/... URL" oninput="applySharedHeaderBgUrl('<?php echo $slug; ?>', this.value)">
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1.6fr; gap: 10px;">
                        <div>
                            <label class="pf-hdr-field-label">Headline</label>
                            <input type="text" name="header_title" class="form-text-input" style="height: 34px; padding: 0 10px; font-size: 0.8rem;" maxlength="90" value="<?php echo htmlspecialchars($cfg['title']); ?>" oninput="document.getElementById('hdrTitlePrev_<?php echo $slug; ?>').textContent = this.value;">
                        </div>
                        <div>
                            <label class="pf-hdr-field-label">Subtitle</label>
                            <input type="text" name="header_subtitle" class="form-text-input" style="height: 34px; padding: 0 10px; font-size: 0.8rem;" maxlength="200" value="<?php echo htmlspecialchars($cfg['subtitle']); ?>" oninput="document.getElementById('hdrSubPrev_<?php echo $slug; ?>').textContent = this.value;">
                        </div>
                    </div>

                    <div class="pf-hdr-row-4">
                        <div>
                            <label class="pf-hdr-field-label">Focal Point</label>
                            <select id="hdrPos_<?php echo $slug; ?>" name="header_position" class="form-text-input" style="height: 34px; padding: 0 8px; font-size: 0.78rem;" onchange="updateSharedHeaderStyle('<?php echo $slug; ?>')">
                                <option value="top" <?php echo $cfg['position'] === 'top' ? 'selected' : ''; ?>>Top</option>
                                <option value="center" <?php echo $cfg['position'] === 'center' ? 'selected' : ''; ?>>Center</option>
                                <option value="bottom" <?php echo $cfg['position'] === 'bottom' ? 'selected' : ''; ?>>Bottom</option>
                            </select>
                        </div>
                        <div>
                            <label class="pf-hdr-field-label">Scrim</label>
                            <select id="hdrScrimSel_<?php echo $slug; ?>" name="header_scrim" class="form-text-input" style="height: 34px; padding: 0 8px; font-size: 0.78rem;" onchange="updateSharedHeaderStyle('<?php echo $slug; ?>')">
                                <option value="light" <?php echo $cfg['scrim'] === 'light' ? 'selected' : ''; ?>>Light</option>
                                <option value="medium" <?php echo $cfg['scrim'] === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                <option value="deep" <?php echo $cfg['scrim'] === 'deep' ? 'selected' : ''; ?>>Deep</option>
                            </select>
                        </div>
                        <div>
                            <label class="pf-hdr-field-label">Banner Size</label>
                            <select id="hdrHeightSel_<?php echo $slug; ?>" name="header_height" class="form-text-input" style="height: 34px; padding: 0 8px; font-size: 0.78rem;" onchange="updateSharedHeaderStyle('<?php echo $slug; ?>')">
                                <option value="compact" <?php echo $cfg['height_key'] === 'compact' ? 'selected' : ''; ?>>Compact</option>
                                <option value="large" <?php echo $cfg['height_key'] === 'large' ? 'selected' : ''; ?>>Large</option>
                                <option value="cinematic" <?php echo $cfg['height_key'] === 'cinematic' ? 'selected' : ''; ?>>Cinematic</option>
                            </select>
                        </div>
                        <div>
                            <label class="pf-hdr-field-label">Page Blur</label>
                            <select id="hdrBlurSel_<?php echo $slug; ?>" name="header_ambient_blur" class="form-text-input" style="height: 34px; padding: 0 8px; font-size: 0.78rem;" onchange="updateSharedHeaderStyle('<?php echo $slug; ?>')">
                                <option value="off" <?php echo $cfg['blur_key'] === 'off' ? 'selected' : ''; ?>>Off</option>
                                <option value="subtle" <?php echo $cfg['blur_key'] === 'subtle' ? 'selected' : ''; ?>>Subtle (7%)</option>
                                <option value="ambient" <?php echo $cfg['blur_key'] === 'ambient' ? 'selected' : ''; ?>>Ambient (11%)</option>
                                <option value="moody" <?php echo $cfg['blur_key'] === 'moody' ? 'selected' : ''; ?>>Moody (16%)</option>
                            </select>
                        </div>
                    </div>

                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-top: 8px; border-top: 1px solid #f1f5f9;">
                        <button type="submit" name="reset_header_bg" value="1" style="background: none; border: none; color: #64748b; font-size: 0.78rem; font-weight: 600; cursor: pointer; padding: 4px 2px;" onclick="return confirm('Reset header background to default?');">
                            <i class="fa-solid fa-rotate-left"></i> Reset Default
                        </button>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <button type="button" class="pf-adm-btn-ghost" style="height: 34px;" onclick="toggleSharedHeaderDrawer('<?php echo $slug; ?>')">Close</button>
                            <button type="submit" class="btn-save-primary" style="height: 34px; padding: 0 16px; font-size: 0.8rem; border-radius: 7px;">
                                <i class="fa-solid fa-floppy-disk"></i> Save Header
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
    <?php
    static $scriptPrinted = false;
    if (!$scriptPrinted):
        $scriptPrinted = true;
    ?>
    <script>
    function toggleSharedHeaderDrawer(slug) {
        var p = document.getElementById('hdrPanel_' + slug);
        var b = document.getElementById('hdrToggle_' + slug);
        if (!p) return;
        var open = p.style.display === 'none';
        p.style.display = open ? 'block' : 'none';
        if (b) {
            b.classList.toggle('is-open', open);
            b.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }
    function applySharedHeaderBgUrl(slug, url) {
        var panel = document.getElementById('hdrPanel_' + slug);
        var defBg = panel ? (panel.getAttribute('data-default-bg') || '/assets/img/portfolio/portfolio-hero.jpg') : '/assets/img/portfolio/portfolio-hero.jpg';
        var inp = document.getElementById('hdrUrl_' + slug);
        var src = (url && url.trim()) ? url.trim() : defBg;
        if (inp && inp.value !== url) inp.value = url;
        ['hdrPrev_', 'hdrAmb_', 'hdrMini_'].forEach(function(prefix) {
            var el = document.getElementById(prefix + slug);
            if (el) el.src = src;
        });
    }
    function updateSharedHeaderStyle(slug) {
        var pos = (document.getElementById('hdrPos_' + slug) || {}).value || 'center';
        var scr = (document.getElementById('hdrScrimSel_' + slug) || {}).value || 'medium';
        var hgt = (document.getElementById('hdrHeightSel_' + slug) || {}).value || 'large';
        var blr = (document.getElementById('hdrBlurSel_' + slug) || {}).value || 'ambient';
        var alphaMap = { light: '0.45', medium: '0.65', deep: '0.82' };
        var hMap = { compact: '112px', large: '152px', cinematic: '188px' };
        var bMap = { off: '0', subtle: '0.14', ambient: '0.24', moody: '0.36' };
        var prev = document.getElementById('hdrPrev_' + slug);
        var mini = document.getElementById('hdrMini_' + slug);
        var scrimEl = document.getElementById('hdrScrim_' + slug);
        var banEl = document.getElementById('hdrBanner_' + slug);
        var ambEl = document.getElementById('hdrAmb_' + slug);
        if (prev) prev.style.objectPosition = 'center ' + pos;
        if (mini) mini.style.objectPosition = 'center ' + pos;
        if (scrimEl) scrimEl.style.background = 'linear-gradient(180deg, rgba(9,9,11,0.32) 0%, rgba(9,9,11,' + (alphaMap[scr] || '0.65') + ') 70%, rgba(9,9,11,0.92) 100%)';
        if (banEl) banEl.style.height = hMap[hgt] || '152px';
        if (ambEl) ambEl.style.opacity = bMap[blr] || '0.24';
    }
    async function uploadSharedHeaderBgFile(slug, input) {
        if (!input || !input.files || !input.files[0]) return;
        var btn = document.getElementById('hdrUpBtn_' + slug);
        var badge = document.getElementById('hdrBadge_' + slug);
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Uploading...'; }
        if (badge) { badge.style.display = 'inline-flex'; badge.style.background = '#eff6ff'; badge.style.color = '#1d4ed8'; badge.textContent = 'Uploading...'; }
        try {
            var fd = new FormData();
            fd.append('action', 'upload_cloudinary_ajax');
            fd.append('folder', 'falhen/page-headers');
            fd.append('persist_setting', slug + '_header_bg');
            fd.append('file', input.files[0]);
            var resp = await fetch('/admin/index.php?ajax=upload_cloudinary', { method: 'POST', body: fd });
            var data = await resp.json();
            if (data && data.success && data.url) {
                applySharedHeaderBgUrl(slug, data.url);
                if (badge) { badge.style.background = '#f0fdf4'; badge.style.color = '#166534'; badge.textContent = 'Uploaded & live'; }
            } else {
                if (badge) { badge.style.background = '#fef2f2'; badge.style.color = '#991b1b'; badge.textContent = (data && data.message) ? data.message : 'Upload failed'; }
            }
        } catch (err) {
            if (badge) { badge.style.background = '#fef2f2'; badge.style.color = '#991b1b'; badge.textContent = 'Network error'; }
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-cloud-arrow-up"></i> Upload'; }
            input.value = '';
        }
    }
    </script>
    <?php endif; ?>
    <?php endif; ?>
    <?php
}
