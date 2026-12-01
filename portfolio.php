<?php
// portfolio.php — Falhen Productions Portfolio Showcase
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo_helper.php';

$settings = function_exists('getSiteSettings') ? getSiteSettings() : [];

$seo = getSeoConfig('portfolio', [
    'title'       => 'The Portfolio — Twelve Years of Stories, Brands & Cinema',
    'description' => 'Explore 12+ years of award-winning commercial video production, concert cinematography, brand documentaries, and photography crafted by Falhen Productions.',
    'canonical'   => getSiteBaseUrl() . '/portfolio',
    'keywords'    => 'video production portfolio, concert cinematography showcase, commercial films, brand storytelling, Falhen Productions work'
]);

/**
 * Resize Cloudinary or Google Drive thumbnail URLs without cropping (c_limit).
 */
function formatPortfolioThumbUrl($url, $width = 760)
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

/**
 * Resolve HD 16:9 YouTube thumbnail (maxresdefault.jpg) with clean fallback URLs.
 */
function resolvePortfolioVideoMedia($item)
{
    $rawImg = trim((string)($item['image'] ?? ''));
    $rawVid = trim((string)($item['video_url'] ?? ''));
    $ytId   = '';

    if ($rawVid !== '' && function_exists('extractYouTubeId')) {
        $ytId = (string)extractYouTubeId($rawVid);
    }
    if ($ytId === '' && preg_match('#i\.ytimg\.com/vi/([a-zA-Z0-9_-]{11})/#', $rawImg, $m)) {
        $ytId = $m[1];
    }

    if ($rawImg !== '' && stripos($rawImg, 'i.ytimg.com') === false) {
        return [
            'src'    => formatPortfolioThumbUrl($rawImg, 840),
            'sd'     => '',
            'hq'     => ''
        ];
    }

    if ($ytId !== '') {
        return [
            'src' => 'https://i.ytimg.com/vi/' . $ytId . '/maxresdefault.jpg',
            'sd'  => 'https://i.ytimg.com/vi/' . $ytId . '/sddefault.jpg',
            'hq'  => 'https://i.ytimg.com/vi/' . $ytId . '/hqdefault.jpg'
        ];
    }

    return [
        'src' => formatPortfolioThumbUrl($rawImg, 840),
        'sd'  => '',
        'hq'  => ''
    ];
}

// Partition portfolio repository by media type
$masterPortfolioItems = getPortfolioRepo();
$portfolioAlbums   = [];
$portfolioVideos   = [];
$portfolioProjects = [];

foreach ($masterPortfolioItems as $item) {
    $mediaType = $item['media_type'] ?? 'photo';
    if ($mediaType === 'video') {
        $portfolioVideos[] = $item;
    } elseif ($mediaType === 'project') {
        $portfolioProjects[] = $item;
    } else {
        $portfolioAlbums[] = $item;
    }
}

// Prioritize featured items first inside each gallery without duplicating them
$sortFeaturedFirst = function ($a, $b) {
    $fa = !empty($a['featured']) ? 1 : 0;
    $fb = !empty($b['featured']) ? 1 : 0;
    return $fb <=> $fa;
};
usort($portfolioAlbums, $sortFeaturedFirst);
usort($portfolioVideos, $sortFeaturedFirst);
usort($portfolioProjects, $sortFeaturedFirst);

// Normalize photo categories
$photoCategories = [];
$seenPhotoCats   = [];
$hasFeaturedAlbums = false;
foreach ($portfolioAlbums as $pAlb) {
    if (!empty($pAlb['featured'])) {
        $hasFeaturedAlbums = true;
    }
    $rawCat = trim((string)($pAlb['category'] ?? ''));
    if ($rawCat === '') continue;
    if (strcasecmp($rawCat, 'Event') === 0) $rawCat = 'Events';
    $cKey = strtolower($rawCat);
    if (!isset($seenPhotoCats[$cKey])) {
        $seenPhotoCats[$cKey] = true;
        $photoCategories[] = $rawCat;
    }
}

// Normalize video categories
$videoCategories = [];
$seenVideoCats   = [];
foreach ($portfolioVideos as $vItem) {
    $rawCat = trim((string)($vItem['category'] ?? ''));
    if ($rawCat === '') continue;
    $cKey = strtolower($rawCat);
    if (!isset($seenVideoCats[$cKey])) {
        $seenVideoCats[$cKey] = true;
        $videoCategories[] = $rawCat;
    }
}

// Normalize project categories
$projectCategories = [];
$seenProjectCats   = [];
foreach ($portfolioProjects as $pItem) {
    $rawCat = trim((string)($pItem['category'] ?? ''));
    if ($rawCat === '') continue;
    if (strcasecmp($rawCat, 'Event') === 0) $rawCat = 'Events';
    $cKey = strtolower($rawCat);
    if (!isset($seenProjectCats[$cKey])) {
        $seenProjectCats[$cKey] = true;
        $projectCategories[] = $rawCat;
    }
}

// Admin-configured Portfolio Header Background, Banner Size, Ambient Blur & Copy
$rawHeaderBg     = trim((string)($settings['portfolio_header_bg'] ?? ''));
$headerBgBase    = $rawHeaderBg !== '' ? $rawHeaderBg : '/assets/img/portfolio/portfolio-hero.jpg';
$headerBgDesk    = formatPortfolioThumbUrl($headerBgBase, 1920);
$headerBgMob     = formatPortfolioThumbUrl($headerBgBase, 960);
$headerBgAmbient = formatPortfolioThumbUrl($headerBgBase, 480);

$headerPosRaw  = strtolower(trim((string)($settings['portfolio_header_position'] ?? 'center')));
$headerPos     = in_array($headerPosRaw, ['top', 'center', 'bottom'], true) ? $headerPosRaw : 'center';

$headerScrimRaw = strtolower(trim((string)($settings['portfolio_header_scrim'] ?? 'medium')));
$scrimTopMap    = ['light' => '0.22', 'medium' => '0.36', 'deep' => '0.54'];
$scrimMidMap    = ['light' => '0.46', 'medium' => '0.64', 'deep' => '0.82'];
$scrimTop       = $scrimTopMap[$headerScrimRaw] ?? '0.36';
$scrimMid       = $scrimMidMap[$headerScrimRaw] ?? '0.64';

$headerHeightRaw = strtolower(trim((string)($settings['portfolio_header_height'] ?? 'large')));
$heroDeskMap     = [
    'compact'   => 'clamp(240px, 34vh, 340px)',
    'large'     => 'clamp(330px, 46vh, 470px)',
    'cinematic' => 'clamp(410px, 58vh, 580px)'
];
$heroMobMap      = [
    'compact'   => 'clamp(175px, 26vh, 220px)',
    'large'     => 'clamp(215px, 34vh, 275px)',
    'cinematic' => 'clamp(260px, 42vh, 330px)'
];
$heroDeskMinH    = $heroDeskMap[$headerHeightRaw] ?? $heroDeskMap['large'];
$heroMobMinH     = $heroMobMap[$headerHeightRaw] ?? $heroMobMap['large'];

$headerBlurRaw   = strtolower(trim((string)($settings['portfolio_header_ambient_blur'] ?? 'ambient')));
$ambientAlphaMap = ['off' => '0', 'subtle' => '0.07', 'ambient' => '0.11', 'moody' => '0.16'];
$ambientOpacity  = $ambientAlphaMap[$headerBlurRaw] ?? '0.11';

$headerTitle    = trim((string)($settings['portfolio_header_title'] ?? ''));
if ($headerTitle === '') $headerTitle = 'The Portfolio';
$headerSubtitle = trim((string)($settings['portfolio_header_subtitle'] ?? ''));
if ($headerSubtitle === '') $headerSubtitle = 'Twelve years of commercial films, live productions, and photography.';

// Initial active tab from clean path (/portfolio/photo, /portfolio/video, /portfolio/projects) or legacy query param
$reqTab = strtolower(trim((string)($_GET['tab'] ?? ($_GET['type'] ?? 'photo'))));
$tabNormalizeMap = [
    'photos'   => 'photo',
    'videos'   => 'video',
    'projects' => 'project',
    'all'      => 'project'
];
if (isset($tabNormalizeMap[$reqTab])) {
    $reqTab = $tabNormalizeMap[$reqTab];
}
if (!in_array($reqTab, ['photo', 'video', 'project'], true)) $reqTab = 'photo';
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
        'canonical' => getSiteBaseUrl() . '/portfolio',
        'breadcrumbs' => [
            ['name' => 'Home', 'url' => getSiteBaseUrl() . '/'],
            ['name' => 'Portfolio', 'url' => getSiteBaseUrl() . '/portfolio']
        ]
    ]);
    ?>

    <link rel="icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="shortcut icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="apple-touch-icon" href="/assets/img/icons/favicon.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://res.cloudinary.com" crossorigin>
    <link rel="preconnect" href="https://i.ytimg.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="preload" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" as="style" crossorigin="anonymous" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous"></noscript>
    <link rel="stylesheet" href="/assets/css/style.css">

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
            --pf-hero-min-h: <?php echo $heroDeskMinH; ?>;
            --pf-hero-min-h-mob: <?php echo $heroMobMinH; ?>;
            --pf-ambient-opacity: <?php echo $ambientOpacity; ?>;
            --pf-ease-enter: cubic-bezier(0.22, 1, 0.36, 1);
            --pf-ease-move: cubic-bezier(0.25, 1, 0.5, 1);
            --pf-ease-press: cubic-bezier(0.25, 0.46, 0.45, 0.94);
        }

        *, *::before, *::after {
            box-sizing: border-box;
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

        /* Full-Page Low-Opacity Ambient Blur Layer (Synced Automatically to Admin Header BG) */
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
            object-position: center <?php echo htmlspecialchars($headerPos); ?>;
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

        /* Sticky Top Bar (Auto-hides on scroll down per modern-web-guidance) */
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

        .pf-back-link:focus-visible,
        .pf-contact-btn:focus-visible,
        .pf-tab-btn:focus-visible,
        .pf-filter-btn:focus-visible,
        .pf-card:focus-visible,
        .pf-cta-btn:focus-visible {
            outline: 2px solid var(--pf-accent);
            outline-offset: 2px;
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

        /* Dynamic Admin-Configurable Portfolio Hero Banner */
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
            object-position: center <?php echo htmlspecialchars($headerPos); ?>;
            display: block;
            transform: scale(1.03);
        }

        @keyframes pfHeroSettle {
            from {
                opacity: 0.72;
                transform: scale(1.08);
            }
            to {
                opacity: 1;
                transform: scale(1.03);
            }
        }

        @keyframes pfHeroParallax {
            from {
                transform: translateY(0%) scale(1.03);
            }
            to {
                transform: translateY(14%) scale(1.10);
            }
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

        /* Seamless multi-stop readability scrim melting into the full-page blurred canvas */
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
            max-width: 640px;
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
            max-width: 54ch;
        }

        .pf-main {
            position: relative;
            z-index: 1;
        }

        /* Sliding Mode Switcher (Photo / Video / Projects) */
        .pf-mode-switcher {
            position: relative;
            display: inline-grid;
            grid-template-columns: repeat(3, auto);
            align-items: center;
            background: rgba(17, 17, 21, 0.92);
            border: 1px solid var(--pf-border-strong);
            border-radius: 8px;
            padding: 4px;
            gap: 4px;
            flex-shrink: 0;
        }

        .pf-tab-indicator {
            position: absolute;
            top: 4px;
            left: 0;
            height: calc(100% - 8px);
            background: var(--pf-accent);
            border-radius: 5px;
            z-index: 0;
            pointer-events: none;
            transform-origin: left center;
            opacity: 0;
            transition: transform 240ms var(--pf-ease-move), opacity 140ms ease;
        }

        .pf-tab-btn {
            position: relative;
            z-index: 1;
            appearance: none;
            background: transparent;
            border: none;
            color: var(--pf-ink-muted);
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 700;
            padding: 9px 16px;
            border-radius: 5px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            white-space: nowrap;
            touch-action: manipulation;
            transition: color 180ms ease, transform 110ms var(--pf-ease-press);
        }

        .pf-tab-btn:active {
            transform: scale(0.97);
        }

        .pf-tab-btn.active {
            color: #ffffff;
        }

        .pf-tab-count {
            font-size: 0.74rem;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            opacity: 0.72;
        }

        .pf-tab-btn.active .pf-tab-count {
            opacity: 0.92;
        }

        /* Main Workspace */
        .pf-main {
            max-width: 1320px;
            margin: 0 auto;
            padding: 20px 24px 64px;
        }

        /* Category Filter Bar with Sliding Underline */
        .pf-filter-bar-wrap {
            position: relative;
            margin-bottom: 22px;
            border-bottom: 1px solid var(--pf-border);
        }

        .pf-filter-bar {
            position: relative;
            display: flex;
            align-items: center;
            gap: 20px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            padding-bottom: 10px;
        }

        .pf-filter-bar::-webkit-scrollbar {
            display: none;
        }

        .pf-filter-indicator {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 2px;
            background: var(--pf-accent);
            transform-origin: left center;
            pointer-events: none;
            opacity: 0;
            transition: transform 220ms var(--pf-ease-move), opacity 140ms ease;
        }

        .pf-filter-btn {
            appearance: none;
            background: transparent;
            border: none;
            color: var(--pf-ink-muted);
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 600;
            padding: 6px 2px;
            cursor: pointer;
            white-space: nowrap;
            flex-shrink: 0;
            touch-action: manipulation;
            transition: color 160ms ease, transform 110ms var(--pf-ease-press);
        }

        .pf-filter-btn:active {
            transform: scale(0.96);
        }

        .pf-filter-btn.active {
            color: var(--pf-ink);
        }

        /* View Panel Transitions */
        .pf-panel {
            display: none;
        }

        .pf-panel.active {
            display: block;
        }

        @keyframes pfPanelEnter {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .pf-panel.is-entering {
            animation: pfPanelEnter 240ms var(--pf-ease-enter) both;
        }

        @keyframes pfCardReveal {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .pf-card-reveal {
            animation: pfCardReveal 260ms var(--pf-ease-enter) both;
            animation-delay: var(--stagger, 0ms);
        }

        /* Compact Full-Picture Photo Masonry (4 cols desktop / 3 tablet / 2 mobile) */
        .pf-photo-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            align-items: start;
        }

        .pf-masonry-col {
            display: flex;
            flex-direction: column;
            gap: 14px;
            min-width: 0;
        }

        .pf-card {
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

        .pf-card:active {
            transform: scale(0.985);
        }

        .pf-photo-media {
            position: relative;
            width: 100%;
            background: #0c0c10;
            overflow: hidden;
        }

        /* Full uncropped image — natural aspect ratio preserved on every device */
        .pf-photo-media img {
            width: 100%;
            height: auto;
            display: block;
            transition: transform 320ms var(--pf-ease-enter);
        }

        .pf-card-body {
            padding: 10px 12px 11px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            min-width: 0;
        }

        .pf-card-text {
            min-width: 0;
            flex: 1;
        }

        .pf-card-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--pf-ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            transition: color 160ms ease;
        }

        .pf-card-meta {
            margin-top: 2px;
            font-size: 0.76rem;
            font-weight: 500;
            color: var(--pf-ink-subtle);
            display: flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pf-feat-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--pf-accent);
            flex-shrink: 0;
        }

        .pf-card-arrow {
            color: var(--pf-ink-subtle);
            font-size: 0.75rem;
            flex-shrink: 0;
            transition: transform 180ms var(--pf-ease-enter), color 160ms ease;
        }

        /* Video Reels Grid (Crisp 16:9 HD Frames) */
        .pf-video-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .pf-video-media {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 9;
            background: #000000;
            overflow: hidden;
        }

        .pf-video-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 320ms var(--pf-ease-enter);
        }

        .pf-video-scrim {
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, transparent 55%, rgba(0, 0, 0, 0.58) 100%);
            pointer-events: none;
        }

        .pf-video-duration {
            position: absolute;
            right: 8px;
            bottom: 8px;
            padding: 2px 7px;
            border-radius: 4px;
            background: rgba(9, 9, 11, 0.86);
            color: #ffffff;
            font-size: 0.72rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            line-height: 1.4;
        }

        .pf-play-glyph {
            position: absolute;
            left: 50%;
            top: 50%;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: rgba(220, 38, 38, 0.92);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding-left: 2px;
            font-size: 0.95rem;
            opacity: 0;
            transform: translate(-50%, -50%) scale(0.88);
            transition: opacity 180ms ease, transform 220ms var(--pf-ease-enter);
            pointer-events: none;
        }

        /* Projects Adaptive Full-Picture Grid */
        .pf-projects-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 16px;
            align-items: start;
        }

        .pf-projects-grid.is-compact-pair {
            max-width: 940px;
        }

        .pf-project-media {
            position: relative;
            width: 100%;
            background: #0c0c10;
            overflow: hidden;
        }

        .pf-project-media img {
            width: 100%;
            height: auto;
            display: block;
            transition: transform 320ms var(--pf-ease-enter);
        }

        .pf-search-wrap {
            margin-bottom: 18px;
            max-width: 380px;
        }

        .pf-search-field {
            display: flex;
            align-items: center;
            gap: 10px;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border-strong);
            border-radius: 8px;
            padding: 9px 14px;
            transition: border-color 160ms ease;
        }

        .pf-search-field:focus-within {
            border-color: var(--pf-accent);
        }

        .pf-search-field i {
            color: var(--pf-ink-subtle);
            font-size: 0.85rem;
        }

        .pf-search-field input {
            width: 100%;
            background: transparent;
            border: none;
            outline: none;
            color: var(--pf-ink);
            font-family: inherit;
            font-size: 0.88rem;
        }

        .pf-search-field input::placeholder {
            color: var(--pf-ink-subtle);
        }

        /* Quiet Empty State */
        .pf-empty-state {
            display: none;
            padding: 40px 20px;
            text-align: center;
            color: var(--pf-ink-muted);
            font-size: 0.92rem;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 8px;
        }

        /* Closing CTA Band (Positioned AFTER work — zero AI slop) */
        .pf-closing-cta {
            margin-top: 56px;
            padding: 28px 32px;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
        }

        .pf-closing-cta h2 {
            margin: 0 0 4px;
            font-size: 1.25rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--pf-ink);
        }

        .pf-closing-cta p {
            margin: 0;
            font-size: 0.9rem;
            color: var(--pf-ink-muted);
        }

        .pf-cta-btn {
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
            white-space: nowrap;
            touch-action: manipulation;
            transition: background-color 160ms ease, transform 120ms var(--pf-ease-press);
        }

        .pf-cta-btn:active {
            transform: scale(0.97);
        }

        /* Clean Footer */
        .pf-footer {
            margin-top: 40px;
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

        .pf-footer-links {
            display: flex;
            align-items: center;
            gap: 22px;
            flex-wrap: wrap;
        }

        .pf-footer-links a {
            color: var(--pf-ink-muted);
            text-decoration: none;
            transition: color 160ms ease;
        }

        /* Pointer-only Hover Effects (Prevents Sticky Touch Hover on Mobile) */
        @media (hover: hover) and (pointer: fine) {
            .pf-back-link:hover,
            .pf-footer-links a:hover,
            .pf-filter-btn:hover,
            .pf-tab-btn:hover {
                color: var(--pf-ink);
            }

            .pf-contact-btn:hover,
            .pf-cta-btn:hover {
                background: var(--pf-accent-hover);
            }

            .pf-card:hover {
                border-color: var(--pf-border-strong);
                background: var(--pf-surface-hover);
            }

            .pf-card:hover .pf-photo-media img,
            .pf-card:hover .pf-video-media img,
            .pf-card:hover .pf-project-media img {
                transform: scale(1.028);
            }

            .pf-card:hover .pf-card-title {
                color: #ffffff;
            }

            .pf-card:hover .pf-card-arrow {
                color: var(--pf-accent-hover);
                transform: translateX(3px);
            }

            .pf-card:hover .pf-play-glyph {
                opacity: 1;
                transform: translate(-50%, -50%) scale(1);
            }
        }

        /* Tablet Breakpoint */
        @media (max-width: 1179px) {
            .pf-photo-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 1023px) {
            .pf-video-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        /* Tight Mobile Breakpoint */
        @media (max-width: 767px) {
            .pf-topbar-inner {
                height: 54px;
                padding: 0 12px;
            }

            .pf-back-link,
            .pf-contact-btn {
                width: 44px;
                height: 44px;
                padding: 0;
                justify-content: center;
                border-radius: 8px;
            }

            .pf-back-link {
                background: var(--pf-surface);
                border: 1px solid var(--pf-border);
                color: var(--pf-ink);
            }

            .pf-nav-label {
                display: none;
            }

            .pf-logo img {
                height: 26px;
            }

            .pf-hero {
                min-height: var(--pf-hero-min-h-mob);
            }

            .pf-hero-inner {
                padding: 36px 14px 20px;
                gap: 16px;
                flex-direction: column;
                align-items: stretch;
            }

            .pf-hero-title {
                font-size: 1.9rem;
                margin-bottom: 6px;
            }

            .pf-hero-subtitle {
                font-size: 0.86rem;
                line-height: 1.42;
            }

            .pf-mode-switcher {
                width: 100%;
                grid-template-columns: repeat(3, 1fr);
            }

            .pf-tab-btn {
                padding: 9px 8px;
                font-size: 0.8rem;
                gap: 5px;
            }

            .pf-tab-count {
                font-size: 0.68rem;
            }

            .pf-main {
                padding: 12px 12px calc(92px + env(safe-area-inset-bottom));
            }

            .pf-filter-bar-wrap {
                margin-bottom: 14px;
                -webkit-mask-image: linear-gradient(90deg, #000 88%, transparent 100%);
                mask-image: linear-gradient(90deg, #000 88%, transparent 100%);
            }

            .pf-filter-bar-wrap:focus-within {
                -webkit-mask-image: none;
                mask-image: none;
            }

            .pf-filter-bar {
                gap: 16px;
                padding-right: 24px;
                padding-bottom: 8px;
            }

            .pf-filter-btn {
                font-size: 0.8rem;
                padding: 4px 2px;
            }

            .pf-photo-grid,
            .pf-video-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .pf-masonry-col {
                gap: 10px;
            }

            .pf-projects-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .pf-card {
                border-radius: 6px;
            }

            .pf-card-body {
                padding: 7px 9px 8px;
                gap: 6px;
            }

            .pf-card-title {
                font-size: 0.78rem;
                line-height: 1.25;
            }

            .pf-card-meta {
                font-size: 0.68rem;
                margin-top: 1px;
            }

            .pf-card-arrow {
                display: none;
            }

            .pf-video-duration {
                right: 6px;
                bottom: 6px;
                font-size: 0.64rem;
                padding: 1px 5px;
            }

            .pf-closing-cta {
                margin-top: 32px;
                padding: 18px 16px;
                gap: 12px;
            }

            .pf-closing-cta h2 {
                font-size: 1.05rem;
            }

            .pf-closing-cta p {
                font-size: 0.82rem;
            }

            .pf-cta-btn {
                width: 100%;
                justify-content: center;
                padding: 11px 16px;
            }

            .pf-footer {
                margin-top: 28px;
                justify-content: center;
                text-align: center;
                gap: 10px;
                font-size: 0.78rem;
            }

            .pf-footer-links {
                justify-content: center;
                gap: 14px;
            }
        }

        /* Reduced Motion Support: disable spatial movement/scaling while preserving non-motion state feedback */
        @media (prefers-reduced-motion: reduce) {
            .pf-panel.is-entering,
            .pf-card-reveal {
                animation: none;
            }

            .pf-topbar,
            .pf-tab-indicator,
            .pf-filter-indicator,
            .pf-photo-media img,
            .pf-video-media img,
            .pf-project-media img,
            .pf-card-arrow,
            .pf-play-glyph {
                transition-property: opacity, color, background-color, border-color;
            }

            .pf-card:active,
            .pf-contact-btn:active,
            .pf-cta-btn:active,
            .pf-tab-btn:active,
            .pf-filter-btn:active {
                transform: none;
            }
        }
    </style>
</head>
<body>

    <?php if ($ambientOpacity !== '0'): ?>
    <!-- Full-Page Low-Opacity Ambient Blurred Background (Driven by Admin Header Image) -->
    <div class="pf-page-ambient" aria-hidden="true">
        <img src="<?php echo htmlspecialchars($headerBgAmbient); ?>" alt="" fetchpriority="low" decoding="async" onerror="this.style.display='none';">
    </div>
    <?php endif; ?>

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

    <section class="pf-hero" aria-label="Portfolio Header">
        <div class="pf-hero-media" aria-hidden="true">
            <picture>
                <source media="(max-width: 767px)" srcset="<?php echo htmlspecialchars($headerBgMob); ?>">
                <img src="<?php echo htmlspecialchars($headerBgDesk); ?>" alt="" fetchpriority="high" decoding="async" onerror="this.src='/assets/img/portfolio/portfolio-hero.jpg';">
            </picture>
        </div>
        <div class="pf-hero-scrim" aria-hidden="true"></div>

        <div class="pf-hero-inner">
            <div class="pf-hero-copy">
                <h1 class="pf-hero-title"><?php echo htmlspecialchars($headerTitle); ?></h1>
                <p class="pf-hero-subtitle"><?php echo htmlspecialchars($headerSubtitle); ?></p>
            </div>

            <div class="pf-mode-switcher" id="pfModeSwitcher" role="tablist" aria-label="Portfolio media types">
                <div class="pf-tab-indicator" id="pfTabIndicator" aria-hidden="true"></div>
                <button type="button" role="tab" class="pf-tab-btn <?php echo $reqTab === 'photo' ? 'active' : ''; ?>" id="btnTypePhoto" data-tab="photo" aria-selected="<?php echo $reqTab === 'photo' ? 'true' : 'false'; ?>" aria-controls="photoGalleryView">
                    Photo <span class="pf-tab-count"><?php echo count($portfolioAlbums); ?></span>
                </button>
                <button type="button" role="tab" class="pf-tab-btn <?php echo $reqTab === 'video' ? 'active' : ''; ?>" id="btnTypeVideo" data-tab="video" aria-selected="<?php echo $reqTab === 'video' ? 'true' : 'false'; ?>" aria-controls="videoGalleryView">
                    Video <span class="pf-tab-count"><?php echo count($portfolioVideos); ?></span>
                </button>
                <button type="button" role="tab" class="pf-tab-btn <?php echo $reqTab === 'project' ? 'active' : ''; ?>" id="btnTypeProject" data-tab="project" aria-selected="<?php echo $reqTab === 'project' ? 'true' : 'false'; ?>" aria-controls="projectsGalleryView">
                    Projects <span class="pf-tab-count"><?php echo count($portfolioProjects); ?></span>
                </button>
            </div>
        </div>
    </section>

    <main class="pf-main">

        <!-- PHOTO ALBUMS VIEW -->
        <section id="photoGalleryView" class="pf-panel <?php echo $reqTab === 'photo' ? 'active' : ''; ?>" role="tabpanel" aria-labelledby="btnTypePhoto">
            <?php if (!empty($photoCategories)): ?>
                <div class="pf-filter-bar-wrap">
                    <div class="pf-filter-bar" data-filter-group="photo" role="tablist" aria-label="Filter photo albums">
                        <div class="pf-filter-indicator" aria-hidden="true"></div>
                        <button type="button" class="pf-filter-btn active" data-filter="all" aria-selected="true">All</button>
                        <?php if ($hasFeaturedAlbums): ?>
                            <button type="button" class="pf-filter-btn" data-filter="featured" aria-selected="false">Featured</button>
                        <?php endif; ?>
                        <?php foreach ($photoCategories as $pCat): ?>
                            <button type="button" class="pf-filter-btn" data-filter="<?php echo htmlspecialchars(strtolower($pCat)); ?>" aria-selected="false"><?php echo htmlspecialchars($pCat); ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="pf-photo-grid" id="photoMasonryGrid">
                <?php foreach ($portfolioAlbums as $idx => $item):
                    $normCat = trim((string)($item['category'] ?? 'Photography'));
                    if (strcasecmp($normCat, 'Event') === 0) $normCat = 'Events';
                    $thumbSrc = formatPortfolioThumbUrl($item['image'] ?? '', 760);
                    $isFeat   = !empty($item['featured']);
                ?>
                    <a class="pf-card pf-photo-card"
                       href="<?php echo htmlspecialchars(getPortfolioItemPath($item)); ?>"
                       data-cat="<?php echo htmlspecialchars(strtolower($normCat)); ?>"
                       data-featured="<?php echo $isFeat ? '1' : '0'; ?>">
                        <div class="pf-photo-media">
                            <img src="<?php echo htmlspecialchars($thumbSrc); ?>"
                                 alt="<?php echo htmlspecialchars($item['title'] ?? 'Photo album'); ?>"
                                 loading="<?php echo $idx < 6 ? 'eager' : 'lazy'; ?>"
                                 decoding="async">
                        </div>
                        <div class="pf-card-body">
                            <div class="pf-card-text">
                                <h2 class="pf-card-title"><?php echo htmlspecialchars($item['title'] ?? ''); ?></h2>
                                <div class="pf-card-meta">
                                    <?php if ($isFeat): ?><span class="pf-feat-dot" title="Featured"></span><?php endif; ?>
                                    <span><?php echo htmlspecialchars($normCat); ?></span>
                                </div>
                            </div>
                            <i class="fa-solid fa-arrow-right pf-card-arrow" aria-hidden="true"></i>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="pf-empty-state" id="photoEmptyState">No photo albums in this category yet.</div>
        </section>

        <!-- VIDEO REELS VIEW -->
        <section id="videoGalleryView" class="pf-panel <?php echo $reqTab === 'video' ? 'active' : ''; ?>" role="tabpanel" aria-labelledby="btnTypeVideo">
            <?php if (count($videoCategories) > 1): ?>
                <div class="pf-filter-bar-wrap">
                    <div class="pf-filter-bar" data-filter-group="video" role="tablist" aria-label="Filter video reels">
                        <div class="pf-filter-indicator" aria-hidden="true"></div>
                        <button type="button" class="pf-filter-btn active" data-filter="all" aria-selected="true">All</button>
                        <?php foreach ($videoCategories as $vCat): ?>
                            <button type="button" class="pf-filter-btn" data-filter="<?php echo htmlspecialchars(strtolower($vCat)); ?>" aria-selected="false"><?php echo htmlspecialchars($vCat); ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="pf-video-grid" id="allVideosGrid">
                <?php foreach ($portfolioVideos as $vItem):
                    $vMedia  = resolvePortfolioVideoMedia($vItem);
                    $vCat    = trim((string)($vItem['category'] ?? 'Film'));
                    $vClient = trim((string)($vItem['client'] ?? ''));
                    $vMeta   = $vClient !== '' && strcasecmp($vClient, (string)($vItem['title'] ?? '')) !== 0 ? $vClient : $vCat;
                ?>
                    <a class="pf-card pf-video-card"
                       href="<?php echo htmlspecialchars(getPortfolioItemPath($vItem)); ?>"
                       data-cat="<?php echo htmlspecialchars(strtolower($vCat)); ?>">
                        <div class="pf-video-media">
                            <img src="<?php echo htmlspecialchars($vMedia['src']); ?>"
                                 <?php if ($vMedia['sd'] !== ''): ?>data-fallback-sd="<?php echo htmlspecialchars($vMedia['sd']); ?>"<?php endif; ?>
                                 <?php if ($vMedia['hq'] !== ''): ?>data-fallback-hq="<?php echo htmlspecialchars($vMedia['hq']); ?>"<?php endif; ?>
                                 alt="<?php echo htmlspecialchars($vItem['title'] ?? 'Video production'); ?>"
                                 width="640"
                                 height="360"
                                 <?php echo $reqTab !== 'video' ? 'fetchpriority="low"' : ''; ?>
                                 loading="lazy"
                                 decoding="async">
                            <div class="pf-video-scrim" aria-hidden="true"></div>
                            <span class="pf-play-glyph" aria-hidden="true"><i class="fa-solid fa-play"></i></span>
                            <?php if (!empty($vItem['duration'])): ?>
                                <span class="pf-video-duration"><?php echo htmlspecialchars($vItem['duration']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="pf-card-body">
                            <div class="pf-card-text">
                                <h2 class="pf-card-title"><?php echo htmlspecialchars($vItem['title'] ?? ''); ?></h2>
                                <div class="pf-card-meta">
                                    <?php if (!empty($vItem['featured'])): ?><span class="pf-feat-dot" title="Featured"></span><?php endif; ?>
                                    <span><?php echo htmlspecialchars($vMeta); ?></span>
                                </div>
                            </div>
                            <i class="fa-solid fa-arrow-right pf-card-arrow" aria-hidden="true"></i>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="pf-empty-state" id="videoEmptyState">No video reels in this category yet.</div>
        </section>

        <!-- PROJECTS / CASE STUDIES VIEW -->
        <section id="projectsGalleryView" class="pf-panel <?php echo $reqTab === 'project' ? 'active' : ''; ?>" role="tabpanel" aria-labelledby="btnTypeProject">
            <?php if (count($portfolioProjects) > 4): ?>
                <?php if (count($projectCategories) > 1): ?>
                    <div class="pf-filter-bar-wrap">
                        <div class="pf-filter-bar" data-filter-group="project" role="tablist" aria-label="Filter projects">
                            <div class="pf-filter-indicator" aria-hidden="true"></div>
                            <button type="button" class="pf-filter-btn active" data-filter="all" aria-selected="true">All</button>
                            <?php foreach ($projectCategories as $prCat): ?>
                                <button type="button" class="pf-filter-btn" data-filter="<?php echo htmlspecialchars(strtolower($prCat)); ?>" aria-selected="false"><?php echo htmlspecialchars($prCat); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="pf-search-wrap">
                    <label class="pf-search-field" for="projectSearchInput">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="search" id="projectSearchInput" placeholder="Search projects..." autocomplete="off">
                    </label>
                </div>
            <?php endif; ?>

            <div class="pf-projects-grid <?php echo count($portfolioProjects) <= 2 ? 'is-compact-pair' : ''; ?>" id="projectsGrid">
                <?php foreach ($portfolioProjects as $pItem):
                    $pCat    = trim((string)($pItem['category'] ?? 'Production'));
                    if (strcasecmp($pCat, 'Event') === 0) $pCat = 'Events';
                    $pClient = trim((string)($pItem['client'] ?? ''));
                    $pImg    = formatPortfolioThumbUrl($pItem['image'] ?? '', 900);
                ?>
                    <a class="pf-card pf-project-card"
                       href="<?php echo htmlspecialchars(getPortfolioItemPath($pItem)); ?>"
                       data-cat="<?php echo htmlspecialchars(strtolower($pCat)); ?>"
                       data-search="<?php echo htmlspecialchars(strtolower(($pItem['title'] ?? '') . ' ' . $pCat . ' ' . $pClient)); ?>">
                        <div class="pf-project-media">
                            <img src="<?php echo htmlspecialchars($pImg); ?>"
                                 alt="<?php echo htmlspecialchars($pItem['title'] ?? 'Project case study'); ?>"
                                 <?php echo $reqTab !== 'project' ? 'fetchpriority="low"' : ''; ?>
                                 loading="lazy"
                                 decoding="async">
                        </div>
                        <div class="pf-card-body">
                            <div class="pf-card-text">
                                <h2 class="pf-card-title"><?php echo htmlspecialchars($pItem['title'] ?? ''); ?></h2>
                                <div class="pf-card-meta">
                                    <?php if (!empty($pItem['featured'])): ?><span class="pf-feat-dot" title="Featured"></span><?php endif; ?>
                                    <span><?php echo htmlspecialchars($pClient !== '' ? ($pCat . ' · ' . $pClient) : $pCat); ?></span>
                                </div>
                            </div>
                            <i class="fa-solid fa-arrow-right pf-card-arrow" aria-hidden="true"></i>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="pf-empty-state" id="projectsEmptyState">No matching projects found.</div>
        </section>

        <!-- Quiet Closing CTA (After Work) -->
        <aside class="pf-closing-cta" aria-label="Book a production">
            <div>
                <h2>Planning a shoot or live production?</h2>
                <p>Commercial films, brand campaigns, concerts, and editorial photography.</p>
            </div>
            <a href="/#lets-talk" class="pf-cta-btn">
                Book a Discovery Call <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </aside>

        <footer class="pf-footer">
            <div>&copy; <?php echo date('Y'); ?> Falhen Productions. All rights reserved.</div>
            <nav class="pf-footer-links" aria-label="Footer navigation">
                <a href="/">Home</a>
                <a href="/about">About</a>
                <a href="/services">Services</a>
                <a href="/portfolio">Portfolio</a>
                <a href="/careers">Careers</a>
                <a href="/contact">Contact</a>
            </nav>
        </footer>
    </main>

    <!-- Fixed Mobile Bottom Dock -->
    <nav class="mobile-bottom-dock" aria-label="Mobile navigation">
        <a href="/" class="dock-item">
            <div class="dock-icon-box"><i class="fa-solid fa-house" aria-hidden="true"></i></div>
            <span class="dock-label">HOME</span>
        </a>
        <a href="/services" class="dock-item">
            <div class="dock-icon-box"><i class="fa-solid fa-briefcase" aria-hidden="true"></i></div>
            <span class="dock-label">SERVICES</span>
        </a>
        <a href="/portfolio" class="dock-item active" aria-current="page">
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

        var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var switcher = document.getElementById('pfModeSwitcher');
        var tabIndicator = document.getElementById('pfTabIndicator');
        var tabButtons = Array.prototype.slice.call(document.querySelectorAll('.pf-tab-btn'));
        var panels = {
            photo: document.getElementById('photoGalleryView'),
            video: document.getElementById('videoGalleryView'),
            project: document.getElementById('projectsGalleryView')
        };

        // Store original photo card order for balanced responsive masonry reflow
        var photoGrid = document.getElementById('photoMasonryGrid');
        var photoCards = photoGrid ? Array.prototype.slice.call(photoGrid.querySelectorAll('.pf-photo-card')) : [];
        var currentPhotoFilter = 'all';

        function getTargetPhotoColumns() {
            var w = window.innerWidth;
            if (w >= 1180) return 4;
            if (w >= 768) return 3;
            return 2;
        }

        function layoutPhotoMasonry(animate) {
            if (!photoGrid) return;
            var visible = photoCards.filter(function(card) {
                var cat = card.getAttribute('data-cat') || '';
                var feat = card.getAttribute('data-featured') === '1';
                if (currentPhotoFilter === 'all') return true;
                if (currentPhotoFilter === 'featured') return feat;
                return cat === currentPhotoFilter;
            });

            var emptyEl = document.getElementById('photoEmptyState');
            if (emptyEl) emptyEl.style.display = visible.length === 0 ? 'block' : 'none';

            var targetCols = getTargetPhotoColumns();
            var colCount = Math.max(1, Math.min(targetCols, visible.length || 1));
            photoGrid.style.gridTemplateColumns = 'repeat(' + colCount + ', minmax(0, 1fr))';
            photoGrid.innerHTML = '';

            var cols = [];
            var colHeights = [];
            for (var c = 0; c < colCount; c++) {
                var colEl = document.createElement('div');
                colEl.className = 'pf-masonry-col';
                photoGrid.appendChild(colEl);
                cols.push(colEl);
                colHeights.push(0);
            }

            visible.forEach(function(card, idx) {
                // Place left-to-right across shortest column using natural aspect ratio when available
                var bestCol = 0;
                for (var i = 1; i < colCount; i++) {
                    if (colHeights[i] < colHeights[bestCol]) bestCol = i;
                }
                var img = card.querySelector('img');
                var ratio = (img && img.naturalWidth > 0 && img.naturalHeight > 0)
                    ? (img.naturalHeight / img.naturalWidth)
                    : 1.25;
                colHeights[bestCol] += ratio + 0.18;

                card.classList.remove('pf-card-reveal');
                if (animate && !reducedMotion) {
                    card.style.setProperty('--stagger', Math.min(idx * 26, 200) + 'ms');
                    void card.offsetWidth;
                    card.classList.add('pf-card-reveal');
                }
                cols[bestCol].appendChild(card);
            });
        }

        // Rebalance masonry once portraits/landscapes report natural dimensions
        var rebalanceTimer = null;
        photoCards.forEach(function(card) {
            var img = card.querySelector('img');
            if (img && !img.complete) {
                img.addEventListener('load', function() {
                    clearTimeout(rebalanceTimer);
                    rebalanceTimer = setTimeout(function() { layoutPhotoMasonry(false); }, 90);
                }, { once: true });
            }
        });

        // Sliding indicator helper (GPU transform only — no layout animation)
        function moveIndicator(container, indicator, activeEl, immediate) {
            if (!container || !indicator || !activeEl) return;
            var left = activeEl.offsetLeft;
            var width = activeEl.offsetWidth;
            if (!width) return;
            if (immediate) indicator.style.transition = 'none';
            indicator.style.width = '1px';
            indicator.style.transform = 'translateX(' + left + 'px) scaleX(' + width + ')';
            indicator.style.opacity = '1';
            if (immediate) {
                void indicator.offsetWidth;
                indicator.style.transition = '';
            }
        }

        function syncFilterIndicators(immediate) {
            document.querySelectorAll('.pf-filter-bar').forEach(function(bar) {
                var ind = bar.querySelector('.pf-filter-indicator');
                var active = bar.querySelector('.pf-filter-btn.active');
                moveIndicator(bar, ind, active, immediate);
            });
        }

        function switchGalleryType(type, updateUrl) {
            if (type === 'all') type = 'project';
            if (!panels[type]) type = 'photo';

            tabButtons.forEach(function(btn) {
                var isMatch = btn.getAttribute('data-tab') === type;
                btn.classList.toggle('active', isMatch);
                btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                if (isMatch) {
                    moveIndicator(switcher, tabIndicator, btn, !updateUrl);
                }
            });

            Object.keys(panels).forEach(function(key) {
                var panel = panels[key];
                if (!panel) return;
                var isMatch = key === type;
                panel.classList.toggle('active', isMatch);
                panel.classList.remove('is-entering');
                if (isMatch && updateUrl && !reducedMotion) {
                    void panel.offsetWidth;
                    panel.classList.add('is-entering');
                }
            });

            if (type === 'photo') {
                layoutPhotoMasonry(Boolean(updateUrl));
            }
            syncFilterIndicators(!updateUrl);

            if (updateUrl) {
                try {
                    var cleanSegment = (type === 'project') ? 'projects' : type;
                    window.history.replaceState({}, '', '/portfolio/' + cleanSegment);
                } catch (e) {}
            }
        }

        tabButtons.forEach(function(btn) {
            btn.addEventListener('click', function() {
                switchGalleryType(btn.getAttribute('data-tab'), true);
            });
        });

        // Filter bar handlers (Photo, Video, Projects)
        document.querySelectorAll('.pf-filter-bar').forEach(function(bar) {
            var group = bar.getAttribute('data-filter-group');
            var indicator = bar.querySelector('.pf-filter-indicator');
            var buttons = Array.prototype.slice.call(bar.querySelectorAll('.pf-filter-btn'));

            buttons.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var filter = (btn.getAttribute('data-filter') || 'all').toLowerCase();
                    buttons.forEach(function(b) {
                        var isAct = b === btn;
                        b.classList.toggle('active', isAct);
                        b.setAttribute('aria-selected', isAct ? 'true' : 'false');
                    });
                    moveIndicator(bar, indicator, btn, false);
                    btn.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', inline: 'nearest', block: 'nearest' });

                    if (group === 'photo') {
                        currentPhotoFilter = filter;
                        layoutPhotoMasonry(true);
                    } else if (group === 'video') {
                        var vCards = Array.prototype.slice.call(document.querySelectorAll('#allVideosGrid .pf-video-card'));
                        var vShown = 0;
                        vCards.forEach(function(card) {
                            var cat = (card.getAttribute('data-cat') || '').toLowerCase();
                            var match = (filter === 'all' || cat === filter);
                            card.style.display = match ? 'flex' : 'none';
                            card.classList.remove('pf-card-reveal');
                            if (match) {
                                if (!reducedMotion) {
                                    card.style.setProperty('--stagger', Math.min(vShown * 26, 180) + 'ms');
                                    void card.offsetWidth;
                                    card.classList.add('pf-card-reveal');
                                }
                                vShown++;
                            }
                        });
                        var vEmpty = document.getElementById('videoEmptyState');
                        if (vEmpty) vEmpty.style.display = vShown === 0 ? 'block' : 'none';
                    } else if (group === 'project') {
                        filterProjects(filter, (document.getElementById('projectSearchInput') || {}).value || '');
                    }
                });
            });
        });

        // Projects category + keyword search (active when >4 projects)
        var currentProjectFilter = 'all';
        function filterProjects(catFilter, query) {
            if (catFilter !== null) currentProjectFilter = catFilter;
            var q = (query || '').toLowerCase().trim();
            var cards = Array.prototype.slice.call(document.querySelectorAll('#projectsGrid .pf-project-card'));
            var shown = 0;
            cards.forEach(function(card) {
                var cat = (card.getAttribute('data-cat') || '').toLowerCase();
                var text = (card.getAttribute('data-search') || '').toLowerCase();
                var catMatch = (currentProjectFilter === 'all' || cat === currentProjectFilter);
                var qMatch = (!q || text.indexOf(q) !== -1);
                var match = catMatch && qMatch;
                card.style.display = match ? 'flex' : 'none';
                if (match) shown++;
            });
            var pEmpty = document.getElementById('projectsEmptyState');
            if (pEmpty) pEmpty.style.display = shown === 0 ? 'block' : 'none';
        }

        var searchInput = document.getElementById('projectSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                filterProjects(null, this.value);
            });
        }

        // YouTube maxresdefault -> sddefault -> hqdefault fallback for any older 480p upload
        document.querySelectorAll('#allVideosGrid img[data-fallback-sd]').forEach(function(img) {
            function upgradeOrFallback() {
                if (img.naturalWidth <= 120) {
                    if (img.dataset.step !== 'sd' && img.dataset.fallbackSd) {
                        img.dataset.step = 'sd';
                        img.src = img.dataset.fallbackSd;
                    } else if (img.dataset.step !== 'hq' && img.dataset.fallbackHq) {
                        img.dataset.step = 'hq';
                        img.src = img.dataset.fallbackHq;
                    }
                }
            }
            img.addEventListener('error', upgradeOrFallback);
            img.addEventListener('load', upgradeOrFallback);
            if (img.complete) upgradeOrFallback();
        });

        // Initial render + responsive resize reflow
        var lastCols = getTargetPhotoColumns();
        var resizeTimer = null;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function() {
                var activeTab = document.querySelector('.pf-tab-btn.active');
                moveIndicator(switcher, tabIndicator, activeTab, true);
                syncFilterIndicators(true);
                var newCols = getTargetPhotoColumns();
                if (newCols !== lastCols) {
                    lastCols = newCols;
                    layoutPhotoMasonry(false);
                }
            }, 80);
        }, { passive: true });

        // Scroll-direction auto-hide fallback for browsers without CSS scroll-state container queries
        if (typeof CSS === 'undefined' || !CSS.supports('container-type', 'scroll-state')) {
            var topbarEl = document.querySelector('.pf-topbar');
            if (topbarEl) {
                var lastScrollY = window.scrollY || 0;
                window.addEventListener('scroll', function() {
                    var maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
                    var y = Math.max(0, Math.min(window.scrollY || 0, maxScroll));
                    if (y === lastScrollY) return;
                    topbarEl.classList.toggle('is-hidden', y > lastScrollY && y > topbarEl.offsetHeight);
                    lastScrollY = y;
                }, { passive: true });
            }
        }

        var initialTab = '<?php echo $reqTab; ?>';
        layoutPhotoMasonry(false);
        requestAnimationFrame(function() {
            switchGalleryType(initialTab, false);
        });
    })();
    </script>

    <?php require_once __DIR__ . '/includes/cookie-banner.php'; ?>
    <script src="/assets/js/main.js"></script>
</body>
</html>
