<!-- Lightbox Video Player Modal -->
<div class="video-modal" id="videoModal">
    <div class="video-modal-content">
        <button type="button" class="video-modal-close" id="modalClose" aria-label="Close video player">&times;</button>
        <iframe id="modalIframe" src="" allow="autoplay; encrypted-media" allowfullscreen></iframe>
    </div>
</div>

<!-- Red Top Accent Line -->
<div class="footer-top-accent-line"></div>

<!-- Sleek Modern Horizontal Footer Bar (Matched to Reference Design) -->
<footer class="footer">
    <div class="container footer-container">
        <!-- Left: Logo & Social Buttons Group -->
        <div class="footer-left-group">
            <a href="/" class="footer-logo" aria-label="Falhen Home">
                <img src="/assets/img/icons/logo.png" alt="Falhen Logo" class="footer-logo-img">
            </a>
            <div class="footer-social-boxes">
                <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                <a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                <a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
                <a href="#" aria-label="YouTube"><i class="fa-brands fa-youtube"></i></a>
            </div>
        </div>

        <!-- Center: Horizontal Main Nav -->
        <nav class="footer-center-nav" aria-label="Footer Navigation">
            <a href="/about">About</a>
            <a href="/services">Services</a>
            <a href="/portfolio">Portfolio</a>
            <a href="/blog">Blog</a>
            <a href="/contact">Contact</a>
        </nav>

        <!-- Right: Copyright & Legal / Admin Links -->
        <div class="footer-right-block">
            <div class="footer-copy-text">&copy; <?php echo date('Y'); ?> Falhen Productions. All rights reserved.</div>
            <div class="footer-legal-links">
                <a href="/privacy">Privacy</a>
                <a href="/terms">Terms</a>
                <a href="/cookies" data-open-cookies="true" class="cookie-settings-link">Cookies</a>
                <a href="/dpa">DPA</a>
                <a href="/contact?topic=unsubscribe#contactPageForm">Unsubscribe</a>
                <a href="/dashboard" class="dashboard-link">Dashboard</a>
            </div>
        </div>
    </div>
</footer>

<!-- Scroll To Top Button -->
<button id="scrollTopBtn" class="scroll-top-btn" aria-label="Scroll to top">
    <i class="fa-solid fa-arrow-up"></i>
</button>

<!-- Fixed Mobile Floating Bottom Dock Navigation Widget -->
<?php
$footerSlug = isset($currentSlug) ? $currentSlug : preg_replace('/\.php$/', '', basename($_SERVER['PHP_SELF']));
?>
<nav class="mobile-bottom-dock">
    <a href="/" class="dock-item <?php echo ($footerSlug == 'index' || $footerSlug == '') ? 'active' : ''; ?>">
        <div class="dock-icon-box"><i class="fa-solid fa-house"></i></div>
        <span class="dock-label">HOME</span>
    </a>
    
    <a href="/services" class="dock-item <?php echo ($footerSlug == 'services' || $footerSlug == 'service-single') ? 'active' : ''; ?>">
        <div class="dock-icon-box"><i class="fa-solid fa-briefcase"></i></div>
        <span class="dock-label">SERVICES</span>
    </a>
    
    <a href="/portfolio" class="dock-item <?php echo ($footerSlug == 'portfolio' || str_starts_with($footerSlug, 'portfolio-')) ? 'active' : ''; ?>">
        <div class="dock-icon-box"><i class="fa-solid fa-film"></i></div>
        <span class="dock-label">WORK</span>
    </a>
    
    <a href="/contact" class="dock-item <?php echo ($footerSlug == 'contact') ? 'active' : ''; ?>">
        <div class="dock-icon-box"><i class="fa-solid fa-envelope"></i></div>
        <span class="dock-label">CONTACT</span>
    </a>
    
    <button type="button" class="dock-item dock-top-btn" id="dockScrollTop" aria-label="Scroll to top of page">
        <div class="dock-icon-box"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></div>
        <span class="dock-label">TOP</span>
    </button>
</nav>

<?php require_once __DIR__ . '/cookie-banner.php'; ?>
<?php
if (!empty($GLOBALS['falhen_needs_antispam_script'])) {
    require_once __DIR__ . '/anti_spam.php';
    falhenRenderAntiSpamScript();
}
?>

<script src="/assets/js/main.js?v=<?php echo file_exists(__DIR__ . '/../assets/js/main.js') ? filemtime(__DIR__ . '/../assets/js/main.js') : '2.4'; ?>" defer></script>
<?php if (basename($_SERVER['PHP_SELF'] ?? '') === 'index.php'): ?>
<script type="module">
import { generate } from '/assets/vendor/transitions/ui-generation.js';

(async () => {
    const targets = Array.from(document.querySelectorAll('[data-falhen-gen]'));
    if (!targets.length) return;

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReduced) return;

    try {
        if (document.fonts && document.fonts.ready) {
            await document.fonts.ready;
        }
    } catch (_) {}

    const played = new WeakSet();
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting || played.has(entry.target)) return;
            played.add(entry.target);
            observer.unobserve(entry.target);

            const el = entry.target;
            const variant = el.getAttribute('data-falhen-gen') || 'text';
            const duration = parseInt(el.getAttribute('data-falhen-gen-duration') || '1650', 10);
            try {
                generate(el, {
                    variant,
                    mode: 'skeleton',
                    duration,
                    fade: 85,
                    fadeDelay: 100,
                    fadeStagger: 50,
                    fadeBy: 'gradient',
                    sequenceEase: 'smooth-out',
                    particles: true
                });
            } catch (_) {
                el.style.opacity = '';
                el.style.maskImage = '';
            }
        });
    }, { threshold: 0.25, rootMargin: '0px 0px -8% 0px' });

    targets.forEach((el) => observer.observe(el));
})();
</script>
<?php endif; ?>
</body>
</html>
