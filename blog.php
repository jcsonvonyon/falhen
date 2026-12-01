<?php
// blog.php — The Falhen Blog (Editorial Production Insights)
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/seo_helper.php';
require_once __DIR__ . '/includes/page_header.php';

$seo = getSeoConfig('blog', [
    'title'       => 'Production Insights & Industry News | Falhen Productions',
    'description' => 'Behind-the-scenes insights, filmmaking gear breakdowns, live broadcast workflows, and creative direction trends from the team at Falhen Productions.',
    'canonical'   => getSiteBaseUrl() . '/blog',
    'keywords'    => 'filmmaking blog, video production tips, camera gear reviews, live streaming tech, cinematic lighting, Falhen Productions'
]);

$blogPosts      = array_values(getBlogRepo());
$blogCategories = getBlogCategories();

// Resolve clean category route (/blog/category/{slug})
$reqCatSlug = falhenSlugify($_GET['cat'] ?? '');
$activeCategorySlug = 'all';
foreach ($blogCategories as $bCat) {
    if ($reqCatSlug !== '' && $reqCatSlug !== 'item' && falhenSlugify($bCat) === $reqCatSlug) {
        $activeCategorySlug = $reqCatSlug;
        break;
    }
}

$filteredFeatured = array_filter($blogPosts, fn($p) => !empty($p['featured']));
$featuredPost     = !empty($filteredFeatured) ? reset($filteredFeatured) : (!empty($blogPosts) ? reset($blogPosts) : null);
$gridPosts        = array_values(array_filter($blogPosts, fn($p) => !$featuredPost || (int)($p['id'] ?? 0) !== (int)($featuredPost['id'] ?? -1)));

// Default background: pick a real studio frame from blog posts or fallback
$defaultBlogBg = '/assets/img/about.jpg';
foreach ($blogPosts as $bp) {
    if (!empty($bp['image']) && stripos($bp['category'] ?? '', 'Case Study') !== false) {
        $defaultBlogBg = $bp['image'];
        break;
    }
}

$headerCfg = getPageHeaderConfig('blog', [
    'bg'       => $defaultBlogBg,
    'title'    => 'The Falhen Blog',
    'subtitle' => 'Behind the lens and beyond the frame — production workflows, gear breakdowns, and visual direction.',
    'position' => 'center',
    'scrim'    => 'medium',
    'height'   => 'large',
    'blur'     => 'ambient'
]);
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
        'canonical'   => getSiteBaseUrl() . '/blog',
        'breadcrumbs' => [
            ['name' => 'Home', 'url' => getSiteBaseUrl() . '/'],
            ['name' => 'Blog', 'url' => getSiteBaseUrl() . '/blog']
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

        /* Controls Bar: Sliding Underline Categories + Clean Search */
        .blg-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 28px;
            border-bottom: 1px solid var(--pf-border);
            padding-bottom: 10px;
        }

        .blg-filter-wrap {
            position: relative;
            flex: 1;
            min-width: 240px;
            overflow: hidden;
        }

        .blg-filter-bar {
            position: relative;
            display: flex;
            align-items: center;
            gap: 22px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            padding-bottom: 4px;
        }

        .blg-filter-bar::-webkit-scrollbar { display: none; }

        .blg-filter-indicator {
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

        .blg-filter-btn {
            appearance: none;
            background: transparent;
            border: none;
            color: var(--pf-ink-muted);
            font-family: inherit;
            font-size: 0.86rem;
            font-weight: 600;
            padding: 6px 2px;
            cursor: pointer;
            white-space: nowrap;
            flex-shrink: 0;
            touch-action: manipulation;
            transition: color 160ms ease, transform 110ms var(--pf-ease-press);
        }

        .blg-filter-btn:active { transform: scale(0.96); }
        .blg-filter-btn.active { color: var(--pf-ink); }

        .blg-search-box {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 260px;
            max-width: 100%;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border-strong);
            border-radius: 8px;
            padding: 8px 13px;
            transition: border-color 160ms ease;
        }

        .blg-search-box:focus-within { border-color: var(--pf-accent); }
        .blg-search-box i { color: var(--pf-ink-subtle); font-size: 0.84rem; }

        .blg-search-box input {
            width: 100%;
            background: transparent;
            border: none;
            outline: none;
            color: var(--pf-ink);
            font-family: inherit;
            font-size: 0.86rem;
        }

        .blg-search-box input::placeholder { color: var(--pf-ink-subtle); }

        /* Featured Article Split Showcase */
        .blg-featured-card {
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 10px;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
            margin-bottom: 32px;
            touch-action: manipulation;
            transition: border-color 180ms ease, background-color 180ms ease, transform 140ms var(--pf-ease-press);
        }

        .blg-featured-card:active,
        .blg-card:active {
            transform: scale(0.99);
        }

        .blg-featured-media {
            position: relative;
            background: #0c0c10;
            overflow: hidden;
            min-height: 290px;
        }

        .blg-featured-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 340ms var(--pf-ease-enter);
        }

        .blg-featured-body {
            padding: 32px 36px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 20px;
        }

        .blg-meta-line {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--pf-ink-subtle);
            margin-bottom: 10px;
        }

        .blg-cat-label {
            color: var(--pf-accent-hover);
            font-weight: 700;
        }

        .blg-featured-title {
            margin: 0 0 12px;
            font-size: clamp(1.35rem, 2.2vw, 1.85rem);
            font-weight: 800;
            line-height: 1.2;
            letter-spacing: -0.025em;
            color: var(--pf-ink);
            transition: color 160ms ease;
        }

        .blg-featured-excerpt {
            margin: 0;
            font-size: 0.94rem;
            line-height: 1.6;
            color: var(--pf-ink-muted);
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .blg-card-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-top: 14px;
            border-top: 1px solid var(--pf-border);
            font-size: 0.8rem;
            color: var(--pf-ink-muted);
        }

        .blg-read-cta {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-weight: 700;
            color: var(--pf-ink);
            transition: color 160ms ease;
        }

        .blg-read-cta i {
            font-size: 0.75rem;
            transition: transform 180ms var(--pf-ease-enter);
        }

        /* 3-Column Editorial Article Grid */
        .blg-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .blg-card {
            display: flex;
            flex-direction: column;
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 10px;
            overflow: hidden;
            text-decoration: none;
            color: inherit;
            touch-action: manipulation;
            transition: border-color 180ms ease, background-color 180ms ease, transform 140ms var(--pf-ease-press);
        }

        .blg-card-media {
            position: relative;
            aspect-ratio: 16 / 10;
            background: #0c0c10;
            overflow: hidden;
        }

        .blg-card-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 320ms var(--pf-ease-enter);
        }

        .blg-card-body {
            padding: 18px 20px 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            flex: 1;
            gap: 16px;
        }

        .blg-card-title {
            margin: 0 0 8px;
            font-size: 1.04rem;
            font-weight: 700;
            line-height: 1.32;
            letter-spacing: -0.015em;
            color: var(--pf-ink);
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            transition: color 160ms ease;
        }

        .blg-card-excerpt {
            margin: 0;
            font-size: 0.85rem;
            line-height: 1.55;
            color: var(--pf-ink-muted);
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .blg-empty {
            display: none;
            padding: 40px 20px;
            text-align: center;
            color: var(--pf-ink-muted);
            background: var(--pf-surface);
            border: 1px solid var(--pf-border);
            border-radius: 8px;
        }

        @keyframes blgReveal {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .blg-reveal {
            animation: blgReveal 250ms var(--pf-ease-enter) both;
            animation-delay: var(--stagger, 0ms);
        }

        /* Closing CTA & Footer */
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

        .pf-closing-cta h2 { margin: 0 0 4px; font-size: 1.25rem; font-weight: 800; letter-spacing: -0.02em; }
        .pf-closing-cta p { margin: 0; font-size: 0.9rem; color: var(--pf-ink-muted); }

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

        .pf-footer-links { display: flex; align-items: center; gap: 22px; flex-wrap: wrap; }
        .pf-footer-links a { color: var(--pf-ink-muted); text-decoration: none; transition: color 160ms ease; }

        @media (hover: hover) and (pointer: fine) {
            .blg-filter-btn:hover, .pf-footer-links a:hover { color: var(--pf-ink); }
            .pf-cta-btn:hover { background: var(--pf-accent-hover); }
            .blg-featured-card:hover, .blg-card:hover {
                border-color: var(--pf-border-strong);
                background: var(--pf-surface-hover);
            }
            .blg-featured-card:hover .blg-featured-media img,
            .blg-card:hover .blg-card-media img { transform: scale(1.028); }
            .blg-featured-card:hover .blg-read-cta,
            .blg-card:hover .blg-read-cta { color: var(--pf-accent-hover); }
            .blg-featured-card:hover .blg-read-cta i,
            .blg-card:hover .blg-read-cta i { transform: translateX(3px); }
        }

        @media (max-width: 991px) {
            .blg-featured-card { grid-template-columns: 1fr; }
            .blg-featured-media { aspect-ratio: 16 / 9; min-height: 0; }
            .blg-featured-body { padding: 22px; }
            .blg-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        }

        @media (max-width: 767px) {
            .blg-toolbar { gap: 12px; margin-bottom: 18px; }
            .blg-search-box { width: 100%; }
            .blg-grid { grid-template-columns: 1fr; gap: 14px; }
            .blg-featured-body, .blg-card-body { padding: 16px; }
            .pf-closing-cta { margin-top: 32px; padding: 18px 16px; }
            .pf-cta-btn { width: 100%; justify-content: center; }
            .pf-footer { justify-content: center; text-align: center; }
            .pf-footer-links { justify-content: center; gap: 14px; }
        }

        @media (prefers-reduced-motion: reduce) {
            .blg-reveal { animation: none; }
            .blg-filter-indicator, .blg-featured-media img, .blg-card-media img, .blg-read-cta i {
                transition-property: opacity, color, background-color, border-color;
            }
        }
    </style>
</head>
<body>

    <?php renderSharedPageHero($headerCfg); ?>

    <main class="pf-main">
        <!-- Category Filter Bar & Search -->
        <div class="blg-toolbar">
            <div class="blg-filter-wrap">
                <div class="blg-filter-bar" id="blgFilterBar" role="tablist" aria-label="Blog categories">
                    <div class="blg-filter-indicator" id="blgFilterIndicator" aria-hidden="true"></div>
                    <button type="button" role="tab" class="blg-filter-btn <?php echo $activeCategorySlug === 'all' ? 'active' : ''; ?>" data-cat="all" aria-selected="<?php echo $activeCategorySlug === 'all' ? 'true' : 'false'; ?>">All</button>
                    <?php foreach ($blogCategories as $bCat):
                        $cSlug = falhenSlugify($bCat);
                        $isAct = ($activeCategorySlug === $cSlug);
                    ?>
                        <button type="button" role="tab" class="blg-filter-btn <?php echo $isAct ? 'active' : ''; ?>" data-cat="<?php echo htmlspecialchars($cSlug); ?>" aria-selected="<?php echo $isAct ? 'true' : 'false'; ?>"><?php echo htmlspecialchars($bCat); ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <label class="blg-search-box" for="blogSearchInput">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="blogSearchInput" placeholder="Search articles..." autocomplete="off">
            </label>
        </div>

        <?php if ($featuredPost):
            $fSlug = falhenSlugify($featuredPost['category'] ?? '');
            $fHref = getBlogArticlePath($featuredPost);
            $fImg  = falhenFormatMediaUrl($featuredPost['image'] ?? '', 960);
            $fSearch = strtolower(($featuredPost['title'] ?? '') . ' ' . ($featuredPost['category'] ?? '') . ' ' . ($featuredPost['excerpt'] ?? '') . ' ' . ($featuredPost['author'] ?? ''));
        ?>
            <a class="blg-featured-card blg-post-item"
               href="<?php echo htmlspecialchars($fHref); ?>"
               data-cat="<?php echo htmlspecialchars($fSlug); ?>"
               data-search="<?php echo htmlspecialchars($fSearch); ?>"
               data-display="grid">
                <div class="blg-featured-media">
                    <img src="<?php echo htmlspecialchars($fImg); ?>" alt="<?php echo htmlspecialchars($featuredPost['title'] ?? ''); ?>" width="800" height="500" decoding="async">
                </div>
                <div class="blg-featured-body">
                    <div>
                        <div class="blg-meta-line">
                            <span class="blg-cat-label"><?php echo htmlspecialchars($featuredPost['category'] ?? 'Insight'); ?></span>
                            <span>&middot;</span>
                            <span><?php echo htmlspecialchars($featuredPost['date'] ?? ''); ?></span>
                            <span>&middot;</span>
                            <span><?php echo htmlspecialchars($featuredPost['read_time'] ?? ''); ?></span>
                        </div>
                        <h2 class="blg-featured-title"><?php echo htmlspecialchars($featuredPost['title'] ?? ''); ?></h2>
                        <p class="blg-featured-excerpt"><?php echo htmlspecialchars($featuredPost['excerpt'] ?? ''); ?></p>
                    </div>
                    <div class="blg-card-foot">
                        <span><?php echo htmlspecialchars($featuredPost['author'] ?? 'Falhen Team'); ?><?php echo !empty($featuredPost['role']) ? ' &middot; ' . htmlspecialchars($featuredPost['role']) : ''; ?></span>
                        <span class="blg-read-cta">Read <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                    </div>
                </div>
            </a>
        <?php endif; ?>

        <div class="blg-grid" id="blogGrid">
            <?php foreach ($gridPosts as $post):
                $pSlug   = falhenSlugify($post['category'] ?? '');
                $pHref   = getBlogArticlePath($post);
                $pImg    = falhenFormatMediaUrl($post['image'] ?? '', 680);
                $pSearch = strtolower(($post['title'] ?? '') . ' ' . ($post['category'] ?? '') . ' ' . ($post['excerpt'] ?? '') . ' ' . ($post['author'] ?? ''));
            ?>
                <a class="blg-card blg-post-item"
                   href="<?php echo htmlspecialchars($pHref); ?>"
                   data-cat="<?php echo htmlspecialchars($pSlug); ?>"
                   data-search="<?php echo htmlspecialchars($pSearch); ?>"
                   data-display="flex">
                    <div class="blg-card-media">
                        <img src="<?php echo htmlspecialchars($pImg); ?>" alt="<?php echo htmlspecialchars($post['title'] ?? ''); ?>" width="640" height="400" loading="lazy" decoding="async">
                    </div>
                    <div class="blg-card-body">
                        <div>
                            <div class="blg-meta-line">
                                <span class="blg-cat-label"><?php echo htmlspecialchars($post['category'] ?? 'Insight'); ?></span>
                                <span>&middot;</span>
                                <span><?php echo htmlspecialchars($post['date'] ?? ''); ?></span>
                            </div>
                            <h3 class="blg-card-title"><?php echo htmlspecialchars($post['title'] ?? ''); ?></h3>
                            <p class="blg-card-excerpt"><?php echo htmlspecialchars($post['excerpt'] ?? ''); ?></p>
                        </div>
                        <div class="blg-card-foot">
                            <span><?php echo htmlspecialchars($post['author'] ?? 'Falhen Team'); ?></span>
                            <span class="blg-read-cta"><?php echo htmlspecialchars($post['read_time'] ?? '5 min'); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="blg-empty" id="blogEmptyState">No articles match your filter or search.</div>

        <aside class="pf-closing-cta" aria-label="Book a production">
            <div>
                <h2>Ready to bring your story to screen?</h2>
                <p>Commercial films, multi-cam broadcasts, and editorial photography.</p>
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
        var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var bar = document.getElementById('blgFilterBar');
        var ind = document.getElementById('blgFilterIndicator');
        var btns = Array.prototype.slice.call(document.querySelectorAll('.blg-filter-btn'));
        var items = Array.prototype.slice.call(document.querySelectorAll('.blg-post-item'));
        var searchInput = document.getElementById('blogSearchInput');
        var emptyEl = document.getElementById('blogEmptyState');
        var activeCat = '<?php echo htmlspecialchars($activeCategorySlug, ENT_QUOTES); ?>';

        function moveInd(btn, immediate) {
            if (!bar || !ind || !btn || !btn.offsetWidth) return;
            if (immediate) ind.style.transition = 'none';
            ind.style.width = '1px';
            ind.style.transform = 'translateX(' + btn.offsetLeft + 'px) scaleX(' + btn.offsetWidth + ')';
            ind.style.opacity = '1';
            if (immediate) { void ind.offsetWidth; ind.style.transition = ''; }
        }

        function applyFilters(animate) {
            var q = searchInput ? searchInput.value.toLowerCase().trim() : '';
            var shown = 0;
            items.forEach(function(el) {
                var catMatch = (activeCat === 'all' || el.getAttribute('data-cat') === activeCat);
                var qMatch = (!q || (el.getAttribute('data-search') || '').indexOf(q) !== -1);
                var ok = catMatch && qMatch;
                el.style.display = ok ? (el.getAttribute('data-display') || 'flex') : 'none';
                el.classList.remove('blg-reveal');
                if (ok) {
                    if (animate && !reducedMotion) {
                        el.style.setProperty('--stagger', Math.min(shown * 28, 180) + 'ms');
                        void el.offsetWidth;
                        el.classList.add('blg-reveal');
                    }
                    shown++;
                }
            });
            if (emptyEl) emptyEl.style.display = shown === 0 ? 'block' : 'none';
        }

        btns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                activeCat = btn.getAttribute('data-cat') || 'all';
                btns.forEach(function(b) {
                    var isAct = b === btn;
                    b.classList.toggle('active', isAct);
                    b.setAttribute('aria-selected', isAct ? 'true' : 'false');
                });
                moveInd(btn, false);
                applyFilters(true);
                try {
                    var targetPath = activeCat === 'all' ? '/blog' : ('/blog/category/' + encodeURIComponent(activeCat));
                    window.history.replaceState({}, '', targetPath);
                } catch (e) {}
            });
        });

        if (searchInput) {
            searchInput.addEventListener('input', function() { applyFilters(false); });
        }

        window.addEventListener('resize', function() {
            var act = document.querySelector('.blg-filter-btn.active');
            moveInd(act, true);
        }, { passive: true });

        applyFilters(false);
        requestAnimationFrame(function() {
            var act = document.querySelector('.blg-filter-btn.active');
            moveInd(act, true);
        });
    })();
    </script>

    <?php require_once __DIR__ . '/includes/cookie-banner.php'; ?>
    <script src="/assets/js/main.js"></script>
</body>
</html>
