<?php
// Subdomain Routing: Serve Client Gallery Portal when accessed via client.falhen.com
$incomingHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if ($incomingHost === 'client.falhen.com' || str_starts_with($incomingHost, 'client.')) {
    require __DIR__ . '/client-portal.php';
    exit;
}

$pageTitle = "Falhen Productions | Video Production & Visual Storytelling";
$pageDescription = "Full-service video production company specializing in commercial film, concert cinematography, live streaming, and 3D motion graphics. Elevate your brand today.";
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$settings = getSiteSettings();
$heroMedia = resolveHeroMediaConfig($settings);

require_once __DIR__ . '/includes/header.php';

// Fetch services from DB if available
$pdo = getDBConnection();
$services = [];
$portfolioItems = [];
$testimonials = [];

if ($pdo) {
    try {
        $services = $pdo->query("SELECT * FROM `services` ORDER BY `featured` DESC, `id` ASC LIMIT 6")->fetchAll();
        $portfolioItems = $pdo->query("SELECT * FROM `portfolio` ORDER BY `id` DESC LIMIT 6")->fetchAll();
        $testimonials = $pdo->query("SELECT * FROM `testimonials` ORDER BY `id` ASC LIMIT 3")->fetchAll();
    } catch (Exception $e) {
    }
}
?>

<!-- Hero Section: Instant Poster Backup + Chromeless Autoplay Video Stage -->
<section class="hero-stage" id="heroStage">
    <!-- Layer 0: Instant Responsive Backup Picture (Offline & Zero-Latency LCP Layer) -->
    <div class="hero-poster-layer" id="heroPosterLayer" aria-hidden="true">
        <picture>
            <source media="(max-width: 768px)" srcset="<?php echo htmlspecialchars($heroMedia['poster_mobile']); ?>"
                width="750" height="422">
            <img src="<?php echo htmlspecialchars($heroMedia['poster_desktop']); ?>"
                alt="Falhen Productions Hero Showreel" class="hero-poster-img" width="1920" height="1080"
                fetchpriority="high" decoding="sync" onerror="if(!this.dataset.failed){this.dataset.failed='1';this.src='/assets/img/hero.jpg';}">
        </picture>
    </div>

    <!-- Layer 1: Primary Chromeless Muted Video Layer (Crossfades in ONLY when frames are playing) -->
    <?php if ($heroMedia['bg_mode'] !== 'poster'): ?>
        <div class="hero-video-layer" id="heroVideoLayer" aria-hidden="true"
            data-bg-mode="<?php echo htmlspecialchars($heroMedia['bg_mode']); ?>"
            data-iframe-provider="<?php echo htmlspecialchars($heroMedia['iframe_provider']); ?>"
            data-iframe-id="<?php echo htmlspecialchars($heroMedia['iframe_video_id']); ?>"
            data-iframe-src="<?php echo htmlspecialchars($heroMedia['iframe_embed_url']); ?>"
            data-direct-desktop="<?php echo htmlspecialchars($heroMedia['direct_video_desktop']); ?>"
            data-direct-mobile="<?php echo htmlspecialchars($heroMedia['direct_video_mobile']); ?>"></div>
    <?php endif; ?>

    <!-- Layer 2: Cinematic Readability Vignette -->
    <div class="hero-overlay" aria-hidden="true"></div>

    <!-- Layer 3: Foreground Copy & Actions -->
    <div class="container hero-container">
        <div class="hero-content">
            <?php if (!empty($settings['hero_badge_label'])): ?>
                <div class="section-badge-pill hero-badge-pill">
                    <?php echo htmlspecialchars($settings['hero_badge_label']); ?>
                </div>
            <?php endif; ?>
            <h1 class="hero-title">
                <?php
                $line1 = htmlspecialchars($settings['hero_headline_line1'] ?? 'Creating what the');
                $line2 = htmlspecialchars($settings['hero_headline_line2'] ?? 'World Watches');
                echo $line1 . '<br><span class="hero-gradient-text">' . $line2 . '</span>';
                ?>
            </h1>
            <p class="hero-subtitle">
                <?php echo htmlspecialchars($settings['hero_tagline'] ?? "From cinematic campaigns to viral content — we craft the visual stories your audience can't look away from."); ?>
            </p>
            <div class="hero-actions">
                <a href="<?php echo htmlspecialchars($settings['hero_primary_cta_url'] ?? '/portfolio.php'); ?>"
                    class="btn btn-hero-red">
                    <?php echo htmlspecialchars($settings['hero_primary_cta_text'] ?? 'Explore Our Projects'); ?>
                </a>
                <a href="#" class="btn btn-hero-glass trigger-video"
                    data-video="<?php echo htmlspecialchars($heroMedia['showreel_modal_url']); ?>">
                    <span class="hero-play-icon"><i class="fa-solid fa-play"></i></span>
                    <?php echo htmlspecialchars($settings['hero_secondary_cta_text'] ?? 'Watch Showreel'); ?>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Trusted Brands Section (Replicated from falhen.com) -->
<?php
$allBrandLogos = getBrandLogosRepo();
$visibleBrands = array_values(array_filter($allBrandLogos, function ($b) {
    return !empty($b['visible']);
}));
if (empty($visibleBrands)) {
    $visibleBrands = array_values($allBrandLogos);
}
?>
<section class="brands-section" aria-label="Trusted Brand Partners">
    <div class="brands-title"><?php echo htmlspecialchars($settings['brands_section_title'] ?? 'TRUSTED BY WORLD-CLASS BRANDS'); ?></div>
    <div class="brands-ticker-wrapper">
        <div class="brands-ticker-track">
            <!-- First Set -->
            <?php foreach ($visibleBrands as $brand): ?>
                <div class="brand-card" title="<?php echo htmlspecialchars($brand['name']); ?>">
                    <?php if (!empty($brand['image'])): ?>
                        <img src="<?php echo htmlspecialchars(getCloudinaryUrl($brand['image'], 'f_auto,q_auto:good,w_360,h_90,c_fit')); ?>"
                            alt="<?php echo htmlspecialchars($brand['name']); ?>"
                            class="brand-logo-img <?php echo !empty($brand['full_color']) ? 'brand-logo-color' : 'brand-logo-monochrome'; ?>"
                            loading="lazy" decoding="async">
                    <?php else: ?>
                        <i class="<?php echo htmlspecialchars(!empty($brand['icon']) ? $brand['icon'] : 'fa-solid fa-star'); ?>" style="color: #dc2626;"></i>
                        <span class="brand-card-name"><?php echo htmlspecialchars($brand['name']); ?></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <!-- Duplicate Set for Seamless Infinite Ticker Loop -->
            <?php foreach ($visibleBrands as $brand): ?>
                <div class="brand-card" title="<?php echo htmlspecialchars($brand['name']); ?>">
                    <?php if (!empty($brand['image'])): ?>
                        <img src="<?php echo htmlspecialchars(getCloudinaryUrl($brand['image'], 'f_auto,q_auto:good,w_360,h_90,c_fit')); ?>"
                            alt="<?php echo htmlspecialchars($brand['name']); ?>"
                            class="brand-logo-img <?php echo !empty($brand['full_color']) ? 'brand-logo-color' : 'brand-logo-monochrome'; ?>"
                            loading="lazy" decoding="async">
                    <?php else: ?>
                        <i class="<?php echo htmlspecialchars(!empty($brand['icon']) ? $brand['icon'] : 'fa-solid fa-star'); ?>" style="color: #dc2626;"></i>
                        <span class="brand-card-name"><?php echo htmlspecialchars($brand['name']); ?></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Services Section (Balanced 3x2 Editorial Studio Matrix) -->
<section class="section services-section" id="services">
    <div class="container">
        <div class="editorial-section-header">
            <div class="editorial-header-left">
                <span class="editorial-eyebrow"><?php echo htmlspecialchars(!empty($settings['services_badge_label']) ? $settings['services_badge_label'] : 'OUR EXPERTISE'); ?></span>
                <h2 class="section-title editorial-display-title" data-falhen-gen="text">
                    <?php
                    $svcWhite = trim((string)($settings['services_headline_white'] ?? 'Our'));
                    $svcRed   = trim((string)($settings['services_headline_red'] ?? 'Services'));
                    if ($svcWhite === '' && $svcRed === 'Our Services') {
                        $svcWhite = 'Our';
                        $svcRed = 'Services';
                    }
                    ?>
                    <span class="headline-ink"><?php echo htmlspecialchars($svcWhite); ?></span>
                    <span class="headline-accent"><?php echo htmlspecialchars($svcRed); ?></span>
                </h2>
            </div>
            <p class="editorial-header-subtitle">
                <?php echo htmlspecialchars($settings['services_subtitle'] ?? 'From concept to completion, we bring your vision to life with creativity and precision.'); ?>
            </p>
        </div>

        <div class="services-grid">
            <?php
            $homepageServices = array_values(getServicesRepo());
            foreach ($homepageServices as $sIdx => $sItem):
                $sBanner = function_exists('getCloudinaryUrl') ? getCloudinaryUrl($sItem['image'], 'f_auto,q_auto:best,w_960,h_600,c_fill,g_auto') : $sItem['image'];
                $sNum = str_pad((string)((int)$sIdx + 1), 2, '0', STR_PAD_LEFT);
                ?>
                <article class="service-card falhen-reveal" style="--reveal-delay: <?php echo min((int)$sIdx, 5) * 45; ?>ms;">
                    <div class="service-card-banner">
                        <img src="<?php echo htmlspecialchars($sBanner); ?>"
                            alt="<?php echo htmlspecialchars($sItem['title']); ?>" width="960" height="600" loading="lazy"
                            decoding="async" onerror="this.src='/assets/img/hero.jpg';">
                        <span class="service-index-pill" aria-hidden="true"><?php echo $sNum; ?></span>
                    </div>
                    <div class="service-card-body">
                        <div class="service-title-row">
                            <i class="service-inline-icon <?php echo htmlspecialchars($sItem['icon']); ?>" aria-hidden="true"></i>
                            <h3 class="service-title"><?php echo htmlspecialchars($sItem['title']); ?></h3>
                        </div>
                        <p class="service-desc"><?php echo htmlspecialchars($sItem['short_description']); ?></p>
                        <ul class="service-checklist">
                            <?php foreach (array_slice($sItem['card_features'], 0, 3) as $feat): ?>
                                <li><span class="check-icon" aria-hidden="true">✓</span> <?php echo htmlspecialchars($feat); ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <a href="/services/<?php echo htmlspecialchars($sItem['slug']); ?>" class="service-learn-link">
                            <span>Explore Service</span>
                            <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <!-- Mobile Carousel Navigation Controls -->
        <div class="services-mobile-controls">
            <button type="button" class="services-carousel-btn" id="servicesPrevBtn" aria-label="Previous Service">
                <i class="fa-solid fa-chevron-left"></i>
            </button>

            <div class="services-carousel-dots" id="servicesDots">
                <?php foreach ($homepageServices as $idx => $sItem): ?>
                    <span class="services-dot <?php echo ($idx === 0) ? 'active' : ''; ?>"
                        data-index="<?php echo $idx; ?>"></span>
                <?php endforeach; ?>
            </div>

            <button type="button" class="services-carousel-btn" id="servicesNextBtn" aria-label="Next Service">
                <i class="fa-solid fa-chevron-right"></i>
            </button>
        </div>
    </div>
</section>

<!-- Featured Work Section (Dynamically powered by Portfolio Showcase Video Reels) -->
<?php
$allPortfolioRepo = getPortfolioRepo();
$portfolioVideos = array_values(array_filter($allPortfolioRepo, function ($i) {
    return ($i['media_type'] ?? 'photo') === 'video';
}));

if (empty($portfolioVideos)) {
    $portfolioVideos = $allPortfolioRepo;
}

$resolveStoryMedia = function ($rawImg, $ytId) {
    $raw = trim((string)$rawImg);
    $fallbackYt = !empty($ytId) ? "https://i.ytimg.com/vi/{$ytId}/hqdefault.jpg" : '/assets/img/hero.jpg';
    $sdYt = !empty($ytId) ? "https://i.ytimg.com/vi/{$ytId}/sddefault.jpg" : $fallbackYt;

    if ($raw !== '' && stripos($raw, 'res.cloudinary.com') !== false) {
        return [
            'stage'    => getCloudinaryUrl($raw, 'f_auto,q_auto:best,w_1600,h_900,c_fill,g_auto'),
            'thumb'    => getCloudinaryUrl($raw, 'f_auto,q_auto:best,w_640,h_360,c_fill,g_auto'),
            'fallback' => $fallbackYt,
        ];
    }

    if ($raw !== '' && stripos($raw, 'ytimg.com/vi/') !== false) {
        $stageYt = preg_replace('/\/(hqdefault|mqdefault|default|sddefault)\.jpg(\?.*)?$/i', '/maxresdefault.jpg', $raw);
        $thumbYt = preg_replace('/\/(mqdefault|default)\.jpg(\?.*)?$/i', '/hqdefault.jpg', $raw);
        return [
            'stage'    => $stageYt ?: (!empty($ytId) ? getYouTubeThumbnailUrl($ytId, 'maxresdefault') : $raw),
            'thumb'    => $sdYt ?: $thumbYt,
            'fallback' => $fallbackYt,
        ];
    }

    if ($raw !== '') {
        return [
            'stage'    => $raw,
            'thumb'    => $raw,
            'fallback' => $fallbackYt,
        ];
    }

    return [
        'stage'    => !empty($ytId) ? getYouTubeThumbnailUrl($ytId, 'maxresdefault') : '/assets/img/hero.jpg',
        'thumb'    => $sdYt,
        'fallback' => $fallbackYt,
    ];
};

$featuredItems = [];
foreach ($portfolioVideos as $idx => $item) {
    $ytId = extractYouTubeId(!empty($item['video_url']) ? $item['video_url'] : ($item['image'] ?? ''));
    $media = $resolveStoryMedia($item['image'] ?? '', $ytId);
    $featuredItems[] = [
        'id' => $item['id'] ?? ($idx + 1),
        'project_name' => $item['title'] ?? 'Featured Reel',
        'client' => $item['client'] ?? 'Falhen',
        'category' => strtoupper($item['category'] ?? 'General'),
        'duration' => !empty($item['duration']) ? $item['duration'] : '02:30',
        'youtube_id' => $ytId,
        'video_url' => $item['video_url'] ?? '',
        'stage_img' => $media['stage'],
        'thumb_img' => $media['thumb'],
        'fallback_img' => $media['fallback'],
        'is_hero_featured' => !empty($item['featured']),
        'status' => 'live'
    ];
}

$heroItem = $featuredItems[0];
foreach ($featuredItems as $f) {
    if (!empty($f['is_hero_featured'])) {
        $heroItem = $f;
        break;
    }
}

$heroYtId = extractYouTubeId($heroItem['youtube_id']);
$heroImg = $heroItem['stage_img'] ?: getYouTubeThumbnailUrl($heroYtId, 'maxresdefault');
$heroFallback = $heroItem['fallback_img'] ?: '/assets/img/hero.jpg';
$heroVideoUrl = 'https://www.youtube.com/embed/' . $heroYtId;
?>
<section class="section stories-section" id="portfolio">
    <div class="container">
        <!-- Editorial Section Header -->
        <div class="editorial-section-header" style="margin-bottom: 24px;">
            <div class="editorial-header-left">
                <?php if (!empty($settings['featured_work_badge_label'])): ?>
                    <span class="editorial-eyebrow"><?php echo htmlspecialchars($settings['featured_work_badge_label']); ?></span>
                <?php endif; ?>
                <h2 class="section-title stories-heading editorial-display-title" data-falhen-gen="text">
                    <span class="headline-ink"><?php echo htmlspecialchars($settings['featured_work_headline_white'] ?? "Stories We've"); ?></span>
                    <span class="headline-accent"><?php echo htmlspecialchars($settings['featured_work_headline_red'] ?? 'Told.'); ?></span>
                </h2>
            </div>
            <?php if (!empty($settings['featured_work_subtitle'])): ?>
                <p class="editorial-header-subtitle"><?php echo htmlspecialchars($settings['featured_work_subtitle']); ?></p>
            <?php endif; ?>
        </div>

        <!-- Dynamic Filter Tabs (transitions-dev Sliding Pill) -->
        <?php
        $uniqueCategories = array_unique(array_filter(array_map(function ($f) {
            return strtoupper($f['category']);
        }, $featuredItems)));
        ?>
        <div class="portfolio-filter-scroll">
            <div class="portfolio-filter-bar t-tabs" id="storiesFilterTabs" role="tablist" aria-label="Filter featured films">
                <span class="t-tabs-pill" id="storiesTabsPill" aria-hidden="true"></span>
                <button type="button" class="filter-pill-btn t-tab active" role="tab" aria-selected="true" data-filter="all">ALL</button>
                <?php foreach ($uniqueCategories as $catName): ?>
                    <button type="button" class="filter-pill-btn t-tab" role="tab" aria-selected="false"
                        data-filter="<?php echo htmlspecialchars($catName); ?>"><?php echo htmlspecialchars($catName); ?></button>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Main Featured Video Showcase Player (Dual-Layer HD Crossfade Cinema Stage) -->
        <div class="featured-showcase-player falhen-reveal" id="featuredShowcasePlayer">
            <div class="showcase-player-bg" id="showcase-player-bg">
                <img class="showcase-stage-img is-visible" id="showcaseStageImgA"
                    src="<?php echo htmlspecialchars($heroImg); ?>"
                    data-fallback="<?php echo htmlspecialchars($heroFallback); ?>"
                    alt="<?php echo htmlspecialchars($heroItem['project_name']); ?>" width="1600" height="900" decoding="async"
                    onerror="if(this.dataset.fallback && this.src!==this.dataset.fallback){this.src=this.dataset.fallback;}">
                <img class="showcase-stage-img" id="showcaseStageImgB" src="" alt="" width="1600" height="900" decoding="async" aria-hidden="true">
                <div class="showcase-player-overlay"></div>
                <div class="showcase-counter-badge">
                    <span id="showcase-current" class="t-text-swap">1</span>
                    <span class="showcase-counter-sep">/</span>
                    <span id="showcase-total"><?php echo count($featuredItems); ?></span>
                </div>

                <div class="showcase-content" id="showcaseContent">
                    <div class="showcase-meta">
                        <span class="showcase-badge"
                            id="showcase-category"><?php echo htmlspecialchars($heroItem['category']); ?></span>
                        <span class="showcase-client"
                            id="showcase-client"><?php echo htmlspecialchars($heroItem['client']); ?></span>
                        <span class="showcase-duration"
                            id="showcase-time"><?php echo htmlspecialchars($heroItem['duration']); ?></span>
                    </div>
                    <h3 class="showcase-title" id="showcase-title">
                        <?php echo htmlspecialchars($heroItem['project_name']); ?></h3>
                    <div class="showcase-actions">
                        <button type="button" class="btn btn-hero-red trigger-video" id="showcase-play-btn"
                            data-video="<?php echo htmlspecialchars($heroVideoUrl); ?>">
                            <i class="fa-solid fa-play" aria-hidden="true"></i> Watch Film
                        </button>
                        <button type="button" class="showcase-fullscreen-btn trigger-video" id="showcase-full-btn"
                            data-video="<?php echo htmlspecialchars($heroVideoUrl); ?>">
                            <i class="fa-solid fa-expand" aria-hidden="true"></i> Full screen
                        </button>
                    </div>
                </div>
                <div class="showcase-progress-bar" aria-hidden="true">
                    <div class="showcase-progress-fill" id="showcaseProgressFill"></div>
                </div>
            </div>
        </div>

        <!-- Thumbnail Carousel Track (Retina 640x360 Thumbs + Full 1600x900 Stage Sources) -->
        <div class="showcase-thumbs-wrapper">
            <div class="showcase-thumbs-track" id="showcase-thumbs-track">
                <?php foreach ($featuredItems as $idx => $item): ?>
                    <?php
                    $ytId = extractYouTubeId($item['youtube_id']);
                    $stageImg = $item['stage_img'];
                    $thumbImg = $item['thumb_img'];
                    $fallbackImg = $item['fallback_img'];
                    $videoEmbed = 'https://www.youtube.com/embed/' . $ytId;
                    $isActive = (!empty($heroItem['id']) && !empty($item['id'])) ? ($heroItem['id'] === $item['id']) : ($idx === 0);
                    ?>
                    <div class="thumb-card <?php echo $isActive ? 'active' : ''; ?>" data-index="<?php echo $idx; ?>"
                        data-category="<?php echo htmlspecialchars($item['category']); ?>"
                        data-client="<?php echo htmlspecialchars($item['client']); ?>"
                        data-time="<?php echo htmlspecialchars($item['duration']); ?>"
                        data-title="<?php echo htmlspecialchars($item['project_name']); ?>"
                        data-stage-img="<?php echo htmlspecialchars($stageImg); ?>"
                        data-img="<?php echo htmlspecialchars($stageImg); ?>"
                        data-fallback-img="<?php echo htmlspecialchars($fallbackImg); ?>"
                        data-video="<?php echo htmlspecialchars($videoEmbed); ?>">
                        <?php if ($isActive): ?>
                            <div class="thumb-badge-now">NOW</div>
                        <?php endif; ?>
                        <div class="thumb-img-wrapper">
                            <img src="<?php echo htmlspecialchars($thumbImg); ?>"
                                alt="<?php echo htmlspecialchars($item['project_name']); ?>" width="640" height="360"
                                loading="lazy" decoding="async"
                                onerror="if(!this.dataset.fb){this.dataset.fb='1';this.src='<?php echo htmlspecialchars($fallbackImg); ?>';}">
                            <span class="thumb-time"><?php echo htmlspecialchars($item['duration']); ?></span>
                        </div>
                        <div class="thumb-info">
                            <span class="thumb-cat"><?php echo htmlspecialchars($item['category']); ?></span>
                            <h4 class="thumb-title"><?php echo htmlspecialchars($item['project_name']); ?></h4>
                            <small class="thumb-client"><?php echo htmlspecialchars($item['client']); ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Bottom Row Controls & Explore Action -->
        <div class="showcase-controls-bar">
            <div class="showcase-nav-btns">
                <button class="nav-arrow-btn" id="showcase-prev-btn" aria-label="Previous Showcase"><i
                        class="fa-solid fa-chevron-left"></i></button>
                <button class="nav-arrow-btn" id="showcase-next-btn" aria-label="Next Showcase"><i
                        class="fa-solid fa-chevron-right"></i></button>
                <span class="auto-advance-label">Auto-advancing every 6s</span>
            </div>
            <a href="<?php echo htmlspecialchars($settings['featured_work_cta_url'] ?? '/services.php'); ?>" class="explore-services-btn"><?php echo htmlspecialchars($settings['featured_work_cta_text'] ?? 'Explore Services'); ?> <i
                    class="fa-solid fa-arrow-right"></i></a>
        </div>
    </div>
</section>

<!-- Testimonials Section -->
<section class="section testimonials-section" id="testimonials">
    <div class="container">
        <div class="section-title-wrapper" style="text-align: center; margin-bottom: 50px;">
            <?php if (!empty($settings['testimonials_badge_label'])): ?>
                <span class="section-badge" style="display: inline-block; font-size: 0.76rem; font-weight: 700; color: #dc2626; text-transform: uppercase; letter-spacing: 1.2px; margin-bottom: 8px;"><?php echo htmlspecialchars($settings['testimonials_badge_label']); ?></span>
            <?php endif; ?>
            <h2 class="section-title testimonials-heading" data-falhen-gen="text"
                style="font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: clamp(2rem, 3.8vw, 3.1rem); font-weight: 800; letter-spacing: -0.03em; line-height: 1.1;">
                <?php echo htmlspecialchars($settings['testimonials_headline_white'] ?? 'What Our Clients'); ?> <span style="color: #dc2626;"><?php echo htmlspecialchars($settings['testimonials_headline_red'] ?? 'Say'); ?></span></h2>
            <p class="section-subtitle"
                style="max-width: 620px; margin: 0 auto; color: var(--text-muted); font-size: 1.05rem;"><?php echo htmlspecialchars($settings['testimonials_subtitle'] ?? "Don't take our word for it — here's what the brands we've worked with have to say."); ?></p>
        </div>

        <div class="testimonials-wrapper">
            <div class="testimonials-grid" id="testimonials-grid">
                <?php
                $dynamicTestimonials = getTestimonialsRepo();
                $initActive = 1; // Center card (Sprint Series Brand Film) active by default as shown in reference
                foreach ($dynamicTestimonials as $idx => $tCard):
                    ?>
                    <div class="testimonial-card <?php echo ($idx === $initActive) ? 'active featured-card' : ''; ?>"
                        data-real-index="<?php echo $idx; ?>">
                        <p class="testimonial-quote">"<?php echo htmlspecialchars($tCard['quote']); ?>"</p>
                        <?php if (!empty($tCard['project'])): ?>
                            <div class="testimonial-tag-pill"><?php echo htmlspecialchars($tCard['project']); ?></div>
                        <?php endif; ?>
                        <div class="testimonial-footer">
                            <div class="testimonial-author">
                                <img src="<?php echo htmlspecialchars(getCloudinaryUrl($tCard['avatar'] ?? 'https://res.cloudinary.com/pnabfi91/image/upload/v1786712075/falhen/team/ctxjp9mymgqdh2ecg2hu.jpg', 'f_auto,q_auto:good,w_96,h_96,c_fill')); ?>"
                                    alt="<?php echo htmlspecialchars($tCard['name']); ?>" width="48" height="48"
                                    loading="lazy" decoding="async" class="author-img"
                                    onerror="this.onerror=null;this.src='/assets/img/icons/favicon.png';">
                                <div>
                                    <div class="author-name"><?php echo htmlspecialchars($tCard['name']); ?></div>
                                    <div class="author-role">
                                        <?php echo htmlspecialchars(($tCard['role'] ?? '') . (!empty($tCard['company']) ? ', ' . $tCard['company'] : '')); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Carousel Navigation Bar -->
        <div class="testimonial-controls-bar">
            <div class="testimonial-nav-btns">
                <button class="nav-arrow-btn" id="testi-prev-btn" aria-label="Previous Testimonial"><i
                        class="fa-solid fa-chevron-left"></i></button>
                <div class="testimonial-dots" id="testimonial-dots">
                    <?php foreach ($dynamicTestimonials as $idx => $tCard): ?>
                        <span class="dot <?php echo ($idx === $initActive) ? 'active' : ''; ?>"
                            data-index="<?php echo $idx; ?>"></span>
                    <?php endforeach; ?>
                </div>
                <button class="nav-arrow-btn" id="testi-next-btn" aria-label="Next Testimonial"><i
                        class="fa-solid fa-chevron-right"></i></button>
            </div>
        </div>
    </div>
</section>

<!-- BTS Section (Dynamic Admin Settings Integration) -->
<?php
$btsWhite = !empty($settings['bts_headline_white']) ? $settings['bts_headline_white'] : 'Every Frame';
$btsRed = !empty($settings['bts_headline_red']) ? $settings['bts_headline_red'] : 'Speaks';
$btsDesc = !empty($settings['bts_description']) ? $settings['bts_description'] : 'A raw look at what it takes to create world-class content — from location scouts to post-production suites.';
$rawBtsItems = getProductionBtsRepo();
$btsItems = array_values(array_filter($rawBtsItems, function ($b) {
    return !empty($b['visible']);
}));
if (empty($btsItems)) {
    $btsItems = $rawBtsItems;
}
?>
<section class="section bts-section" id="bts">
    <div class="container">
        <!-- Section Header Flex -->
        <div class="team-header-flex" style="margin-bottom: 40px;">
            <div class="team-header-left">
                <h2 class="section-title" data-falhen-gen="text" style="font-size: clamp(2rem, 3.8vw, 3rem); font-weight: 800; letter-spacing: -0.03em;">
                    <?php echo htmlspecialchars($btsWhite); ?> <span
                        style="color: #dc2626;"><?php echo htmlspecialchars($btsRed); ?></span>
                </h2>
            </div>
            <div class="team-header-right" style="max-width: 368px;">
                <p class="team-header-desc"><?php echo htmlspecialchars($btsDesc); ?></p>
            </div>
        </div>

        <!-- BTS Grid (Dynamic Loop) -->
        <div class="bts-grid">
            <?php foreach (array_slice($btsItems, 0, 6) as $btsIdx => $bts): ?>
                <?php
                $imgCdn = getCloudinaryUrl($bts['image'], 'f_auto,q_auto:best,w_720,h_720,c_fill,g_auto');
                $captionText = !empty($bts['title']) ? $bts['title'] : ($bts['subtitle'] ?? 'Production BTS');
                ?>
                <div class="bts-card falhen-reveal trigger-lightbox" style="--reveal-delay: <?php echo min((int)$btsIdx, 5) * 40; ?>ms;" data-img="<?php echo htmlspecialchars($imgCdn); ?>"
                    data-caption="<?php echo htmlspecialchars($captionText); ?>">
                    <img src="<?php echo htmlspecialchars($imgCdn); ?>" alt="<?php echo htmlspecialchars($captionText); ?>"
                        width="720" height="720" loading="lazy" decoding="async" onerror="this.src='/assets/img/hero.jpg';">
                    <div class="bts-card-overlay">
                        <div class="bts-zoom-icon"><i class="fa-solid fa-magnifying-glass"></i></div>
                        <span class="bts-caption"><?php echo htmlspecialchars($captionText); ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Lightbox Modal for BTS Gallery -->
<div class="bts-lightbox-modal" id="btsLightbox">
    <div class="bts-lightbox-overlay"></div>
    <div class="bts-lightbox-content">
        <button class="bts-lightbox-close" id="btsLightboxClose" type="button"
            aria-label="Close behind the scenes gallery"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        <img src="" alt="BTS Lightbox Image" id="btsLightboxImg">
        <div class="bts-lightbox-caption" id="btsLightboxCaption"></div>
    </div>
</div>

<!-- Book a Discovery Call Section -->
<section class="section discovery-section" id="lets-talk">
    <div class="container">
        <!-- Asymmetric Editorial Header -->
        <div class="discovery-header-bar">
            <div class="discovery-header-left">
                <?php if (!empty($settings['discovery_badge_label'])): ?>
                    <span class="discovery-eyebrow"><?php echo htmlspecialchars($settings['discovery_badge_label']); ?></span>
                <?php endif; ?>
                <h2 class="discovery-main-title" data-falhen-gen="text">
                    <?php echo htmlspecialchars($settings['discovery_headline_white'] ?? 'Book a'); ?> <span class="discovery-accent"><?php echo htmlspecialchars($settings['discovery_headline_red'] ?? 'Discovery Call'); ?></span>
                </h2>
            </div>
            <p class="discovery-main-subtitle">
                <?php echo htmlspecialchars($settings['discovery_subtitle'] ?? 'Schedule a direct consultation with our creative directors to discuss your upcoming production, timeline, and creative vision.'); ?>
            </p>
        </div>

        <!-- 2-Column Editorial Discovery Layout -->
        <div class="discovery-grid">
            <!-- Left Column: Framed Studio Still + Spec Ledger -->
            <div class="discovery-left">
                <div class="discovery-hero-box">
                    <?php
                    $discoveryImgRaw = $settings['discovery_hero_image'] ?? '/assets/img/discovery_call.jpg';
                    $discoveryImgCdn = function_exists('getCloudinaryUrl') ? getCloudinaryUrl($discoveryImgRaw, 'f_auto,q_auto:best,w_1200,h_675,c_fill,g_auto') : $discoveryImgRaw;
                    ?>
                    <img src="<?php echo htmlspecialchars($discoveryImgCdn); ?>" alt="Book a Discovery Call — Falhen Productions"
                        width="1200" height="675" loading="lazy" decoding="async" onerror="this.src='/assets/img/discovery_call.jpg';">
                    <div class="discovery-hero-overlay">
                        <span class="discovery-available-pill">
                            <span class="pulse-green-dot"></span> <?php echo htmlspecialchars($settings['discovery_available_text'] ?? 'Available — Book your slot now'); ?>
                        </span>
                        <a href="mailto:mail@falhen.com" class="discovery-direct-mail">
                            <i class="fa-regular fa-envelope" aria-hidden="true"></i> mail@falhen.com
                        </a>
                    </div>
                </div>

                <!-- 2x2 Architectural Spec Ledger -->
                <?php
                $discoveryFeatures = !empty($settings['discovery_features']) && is_array($settings['discovery_features'])
                    ? $settings['discovery_features']
                    : [
                        ['icon' => 'fa-solid fa-video', 'title' => '4K / 8K Cinema Production', 'desc' => 'Cinema-grade optics, stabilized gimbal rigs, and broadcast sound gear.'],
                        ['icon' => 'fa-solid fa-wand-magic-sparkles', 'title' => 'Bespoke Creative Direction', 'desc' => 'End-to-end concept scripting, moodboarding, and cinematic staging.'],
                        ['icon' => 'fa-solid fa-shield-halved', 'title' => 'Guaranteed Turnaround', 'desc' => 'Milestone-driven editing, grading, and sound mastering delivered on schedule.'],
                        ['icon' => 'fa-solid fa-earth-americas', 'title' => 'Global Crew Capabilities', 'desc' => 'Mobile cinematography units ready for destination shoots worldwide.']
                    ];
                ?>
                <div class="discovery-features-grid">
                    <?php foreach ($discoveryFeatures as $df): ?>
                        <div class="discovery-feature-card">
                            <div class="discovery-feature-header">
                                <i class="discovery-feature-icon <?php echo htmlspecialchars($df['icon'] ?? 'fa-solid fa-check'); ?>" aria-hidden="true"></i>
                                <h4 class="discovery-feature-title"><?php echo htmlspecialchars($df['title'] ?? ''); ?></h4>
                            </div>
                            <p class="discovery-feature-desc"><?php echo htmlspecialchars($df['desc'] ?? ''); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Right Column: Focused Consultation Form -->
            <div class="discovery-form-card">
                <div class="discovery-form-header">
                    <h3 class="discovery-form-title"><?php echo htmlspecialchars($settings['discovery_form_title'] ?? 'Request a Discovery Call'); ?></h3>
                    <p class="discovery-form-subtitle">Direct producer response within 2 hours.</p>
                </div>

                <div id="formFeedback" class="discovery-feedback" role="status" aria-live="polite" style="display: none;"></div>

                <form id="inquiryForm" class="discovery-form" novalidate>
                    <!-- Anti-spam honeypot -->
                    <div style="position: absolute; left: -9999px; opacity: 0; height: 0; overflow: hidden;" aria-hidden="true">
                        <label for="discoveryWebsiteHp">Website</label>
                        <input type="text" name="website_url" id="discoveryWebsiteHp" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="discovery-row-2">
                        <div class="form-group">
                            <label class="discovery-label" for="discoveryFullName">Full Name <span class="req-star">*</span></label>
                            <input type="text" name="full_name" id="discoveryFullName" class="discovery-input"
                                placeholder="Jane Smith" autocomplete="name" required>
                        </div>
                        <div class="form-group">
                            <label class="discovery-label" for="discoveryEmail">Email Address <span class="req-star">*</span></label>
                            <input type="email" name="email" id="discoveryEmail" class="discovery-input"
                                placeholder="jane@yourbrand.com" autocomplete="email" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="discovery-label" for="discoveryServiceType">Service <span class="req-star">*</span></label>
                        <div class="discovery-select-wrapper">
                            <select name="service_type" id="discoveryServiceType"
                                class="discovery-input discovery-select" required>
                                <option value="" disabled selected>Select a service...</option>
                                <option value="Commercial Video & Ad Campaign">Commercial Video &amp; Ad Campaign</option>
                                <option value="Brand Story & Documentary">Brand Story &amp; Documentary</option>
                                <option value="Music Video & Creative Cinema">Music Video &amp; Creative Cinema</option>
                                <option value="Post-Production & Color Grading">Post-Production &amp; Color Grading</option>
                                <option value="Event Cinema & Live Coverage">Event Cinema &amp; Live Coverage</option>
                                <option value="Social Media Content Retainer">Social Media Content Retainer</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 18px;">
                        <div class="discovery-label-row">
                            <label class="discovery-label" for="projectDetails" style="margin-bottom: 0;">Project Brief</label>
                            <span class="char-count" id="charCount">0/500</span>
                        </div>
                        <textarea name="project_details" id="projectDetails" class="discovery-input discovery-textarea"
                            maxlength="500" placeholder="Timeline, shoot location, deliverables, or creative goals..."
                            data-gramm="false" data-gramm_editor="false" data-enable-grammarly="false"></textarea>
                    </div>

                    <button type="submit" class="btn-discovery-submit" id="submitInquiryBtn">
                        <i class="fa-regular fa-calendar-check" aria-hidden="true"></i>
                        <span><?php echo htmlspecialchars($settings['discovery_button_text'] ?? 'Schedule Consultation'); ?></span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>