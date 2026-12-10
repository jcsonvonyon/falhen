(() => {
  const progressBar = document.querySelector('.legal-progress-bar');
  if (progressBar) {
    let ticking = false;
    const updateProgress = () => {
      const doc = document.documentElement;
      const scrollTop = window.scrollY || doc.scrollTop || 0;
      const maxScroll = Math.max(1, doc.scrollHeight - window.innerHeight);
      const ratio = Math.min(1, Math.max(0, scrollTop / maxScroll));
      progressBar.style.transform = `scaleX(${ratio.toFixed(4)})`;
      ticking = false;
    };
    window.addEventListener('scroll', () => {
      if (!ticking) {
        ticking = true;
        window.requestAnimationFrame(updateProgress);
      }
    }, { passive: true });
    updateProgress();
  }

  // Sticky TOC Scroll-Spy
  const tocLinks = Array.from(document.querySelectorAll('.legal-toc-link[href^="#"]'));
  if (tocLinks.length > 0 && 'IntersectionObserver' in window) {
    const linkById = new Map();
    tocLinks.forEach((link) => {
      const id = link.getAttribute('href').slice(1);
      if (id) linkById.set(id, link);
    });

    const setActive = (id) => {
      tocLinks.forEach((l) => l.classList.remove('is-active'));
      const active = linkById.get(id);
      if (active) active.classList.add('is-active');
    };

    const sections = Array.from(linkById.keys())
      .map((id) => document.getElementById(id))
      .filter(Boolean);

    if (sections.length > 0) {
      const observer = new IntersectionObserver(
        (entries) => {
          const visible = entries
            .filter((e) => e.isIntersecting)
            .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
          if (visible.length > 0) {
            setActive(visible[0].target.id);
          }
        },
        { rootMargin: '-96px 0px -65% 0px', threshold: 0 }
      );
      sections.forEach((sec) => observer.observe(sec));
      if (!window.location.hash && sections[0]) {
        setActive(sections[0].id);
      } else if (window.location.hash) {
        setActive(window.location.hash.slice(1));
      }
    }
  }

  // Cookie Category Accordions
  document.querySelectorAll('.cookie-cat-trigger').forEach((btn) => {
    btn.addEventListener('click', () => {
      const card = btn.closest('.cookie-cat-card');
      if (!card) return;
      const isOpen = card.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
  });

  // Live Consent Status Readout on /cookies
  const statusEl = document.getElementById('cookieStatusReadout');
  const syncStatusReadout = () => {
    if (!statusEl) return;
    let state = 'Not yet selected';
    try {
      const decision = localStorage.getItem('falhen_cookie_consent');
      const gpc = navigator.globalPrivacyControl === true;
      if (decision === 'accepted') state = 'All categories accepted';
      else if (decision === 'rejected') state = 'Non-essential cookies rejected';
      else if (decision === 'custom') state = 'Custom preferences saved';
      if (gpc) state += ' · GPC signal detected';
    } catch (_) {}
    statusEl.textContent = state;
  };
  syncStatusReadout();

  const manageBtn = document.getElementById('openCookiePrefsFromPolicy');
  if (manageBtn) {
    manageBtn.addEventListener('click', () => {
      if (typeof window.falhenOpenCookiePreferences === 'function') {
        window.falhenOpenCookiePreferences();
      } else if (typeof window.showCookieBanner === 'function') {
        window.showCookieBanner();
      }
    });
  }

  ['acceptCookiesBtn', 'rejectCookiesBtn', 'saveCookiesBtn'].forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('click', () => setTimeout(syncStatusReadout, 50));
  });
})();
