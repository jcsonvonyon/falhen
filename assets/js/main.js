/**
 * Falhen Productions — Main JavaScript Logic (Font Awesome Icons)
 */

document.addEventListener('DOMContentLoaded', () => {
  // 0. Lightweight Hero Chromeless Autoplay Video + Offline/Slow-Network Engine
  const heroStage = document.getElementById('heroStage');
  const heroVideoLayer = document.getElementById('heroVideoLayer');
  const heroPosterImg = heroStage ? heroStage.querySelector('.hero-poster-img') : null;
  let heroMediaController = null;

  if (heroStage && heroVideoLayer) {
    const bgMode = heroVideoLayer.dataset.bgMode || 'poster';
    const iframeProvider = heroVideoLayer.dataset.iframeProvider || '';
    const rawIframeSrc = heroVideoLayer.dataset.iframeSrc || '';
    const directDesktop = heroVideoLayer.dataset.directDesktop || '';
    const directMobile = heroVideoLayer.dataset.directMobile || '';

    const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    const prefersSaveData = Boolean(conn && conn.saveData);

    let isMounted = false;
    let isPlayingConfirmed = false;
    let isInViewport = true;
    let isModalOpen = false;
    let activeIframe = null;
    let activeVideoEl = null;
    let ytHandshakeTimer = null;
    let latestYtState = null;
    let sentInitialPlay = false;
    let lastSeekLoopAt = 0;

    const revealVideoLayer = () => {
      if (isPlayingConfirmed) return;
      isPlayingConfirmed = true;
      if (ytHandshakeTimer) {
        clearInterval(ytHandshakeTimer);
        ytHandshakeTimer = null;
      }
      heroVideoLayer.classList.add('is-playing');
      heroStage.classList.add('video-active');
    };

    const concealVideoLayer = () => {
      isPlayingConfirmed = false;
      heroVideoLayer.classList.remove('is-playing');
      heroStage.classList.remove('video-active');
    };

    const sendPlayerCommand = (action) => {
      if (activeVideoEl) {
        if (action === 'pause') {
          activeVideoEl.pause();
        } else if (action === 'play' && isInViewport && !isModalOpen) {
          activeVideoEl.play().catch(() => {});
        }
        return;
      }
      if (!activeIframe || !activeIframe.contentWindow) return;
      try {
        if (iframeProvider === 'youtube') {
          const func = action === 'pause' ? 'pauseVideo' : 'playVideo';
          activeIframe.contentWindow.postMessage(
            JSON.stringify({ event: 'command', func, args: [] }),
            '*'
          );
        } else if (iframeProvider === 'vimeo') {
          activeIframe.contentWindow.postMessage(
            JSON.stringify({ method: action }),
            '*'
          );
        }
      } catch (_) {}
    };

    heroMediaController = {
      onModalOpen() {
        isModalOpen = true;
        sendPlayerCommand('pause');
      },
      onModalClose() {
        isModalOpen = false;
        if (isInViewport) sendPlayerCommand('play');
      }
    };

    const mountDirectVideo = (srcUrl) => {
      if (!srcUrl || isMounted) return;
      isMounted = true;
      const vid = document.createElement('video');
      vid.className = 'hero-bg-video';
      vid.muted = true;
      vid.defaultMuted = true;
      vid.loop = true;
      vid.playsInline = true;
      vid.autoplay = true;
      vid.preload = 'auto';
      vid.setAttribute('muted', '');
      vid.setAttribute('playsinline', '');
      vid.setAttribute('webkit-playsinline', '');
      vid.setAttribute('aria-hidden', 'true');
      vid.src = srcUrl;

      const onFramePlaying = () => {
        if (vid.currentTime > 0.03 || !vid.paused) {
          revealVideoLayer();
        }
      };
      vid.addEventListener('playing', onFramePlaying);
      vid.addEventListener('timeupdate', onFramePlaying, { once: true });
      vid.addEventListener('error', () => concealVideoLayer());

      heroVideoLayer.appendChild(vid);
      activeVideoEl = vid;
      vid.play().catch(() => {});
    };

    const mountIframeVideo = () => {
      if (!rawIframeSrc || isMounted) return;
      isMounted = true;

      let finalSrc = rawIframeSrc;
      if (iframeProvider === 'youtube' && !finalSrc.includes('origin=')) {
        finalSrc += (finalSrc.includes('?') ? '&' : '?') + 'origin=' + encodeURIComponent(window.location.origin);
      }

      const iframe = document.createElement('iframe');
      iframe.className = 'hero-bg-iframe';
      iframe.src = finalSrc;
      iframe.title = '';
      iframe.tabIndex = -1;
      iframe.setAttribute('aria-hidden', 'true');
      iframe.setAttribute('allow', 'autoplay; encrypted-media');
      iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');

      iframe.addEventListener('load', () => {
        let ticks = 0;
        const pingPlayer = () => {
          if (!iframe.contentWindow || isPlayingConfirmed || ticks > 16) {
            if (ytHandshakeTimer) {
              clearInterval(ytHandshakeTimer);
              ytHandshakeTimer = null;
            }
            return;
          }
          ticks++;
          try {
            if (iframeProvider === 'youtube') {
              iframe.contentWindow.postMessage(
                JSON.stringify({ event: 'listening', id: 'falhenHeroBg', channel: 'widget' }),
                '*'
              );
              if (!sentInitialPlay && isInViewport && !isModalOpen) {
                sentInitialPlay = true;
                iframe.contentWindow.postMessage(
                  JSON.stringify({ event: 'command', func: 'mute', args: [] }),
                  '*'
                );
                iframe.contentWindow.postMessage(
                  JSON.stringify({ event: 'command', func: 'playVideo', args: [] }),
                  '*'
                );
              }
            } else if (iframeProvider === 'vimeo') {
              iframe.contentWindow.postMessage(JSON.stringify({ method: 'addEventListener', value: 'play' }), '*');
              iframe.contentWindow.postMessage(JSON.stringify({ method: 'addEventListener', value: 'playProgress' }), '*');
              iframe.contentWindow.postMessage(JSON.stringify({ method: 'setVolume', value: 0 }), '*');
              if (!sentInitialPlay && isInViewport && !isModalOpen) {
                sentInitialPlay = true;
                iframe.contentWindow.postMessage(JSON.stringify({ method: 'play' }), '*');
              }
            }
          } catch (_) {}
        };
        pingPlayer();
        ytHandshakeTimer = setInterval(pingPlayer, 300);
      });

      heroVideoLayer.appendChild(iframe);
      activeIframe = iframe;
    };

    // Listen for real decoded frame playback events from YouTube / Vimeo
    window.addEventListener('message', (e) => {
      if (!activeIframe || typeof e.data !== 'string') return;
      const origin = e.origin || '';
      if (!origin.includes('youtube') && !origin.includes('vimeo')) return;

      let payload = null;
      try {
        payload = JSON.parse(e.data);
      } catch (_) {
        return;
      }
      if (!payload) return;

      if (iframeProvider === 'youtube') {
        const info = payload.info || {};
        if (typeof info.playerState === 'number') {
          latestYtState = info.playerState;
        }
        const state = latestYtState;
        const curTime = typeof info.currentTime === 'number' ? info.currentTime : 0;
        const dur = typeof info.duration === 'number' ? info.duration : 0;

        // Strip any auto-generated YouTube closed-caption tracks immediately
        if (state === 1 && !activeIframe.dataset.ccCleared) {
          activeIframe.dataset.ccCleared = '1';
          try {
            activeIframe.contentWindow.postMessage(
              JSON.stringify({ event: 'command', func: 'unloadModule', args: ['captions'] }),
              '*'
            );
            activeIframe.contentWindow.postMessage(
              JSON.stringify({ event: 'command', func: 'unloadModule', args: ['cc'] }),
              '*'
            );
          } catch (_) {}
        }

        // Wait until 3.2s of active playback so YouTube's desktop/mobile HUD completely clears behind the poster
        if ((state === 1 && curTime > 3.2) || curTime > 3.4) {
          revealVideoLayer();
        }

        // Seamless in-memory loop before YouTube's end-screen / reload blink
        const now = Date.now();
        if (dur > 2 && curTime >= dur - 0.42 && now - lastSeekLoopAt > 1500) {
          lastSeekLoopAt = now;
          try {
            activeIframe.contentWindow.postMessage(
              JSON.stringify({ event: 'command', func: 'seekTo', args: [0, true] }),
              '*'
            );
            activeIframe.contentWindow.postMessage(
              JSON.stringify({ event: 'command', func: 'playVideo', args: [] }),
              '*'
            );
          } catch (_) {}
        } else if (state === 0) {
          try {
            activeIframe.contentWindow.postMessage(
              JSON.stringify({ event: 'command', func: 'seekTo', args: [0, true] }),
              '*'
            );
            activeIframe.contentWindow.postMessage(
              JSON.stringify({ event: 'command', func: 'playVideo', args: [] }),
              '*'
            );
          } catch (_) {}
        }

        // If connection drops mid-stream and player stalls in buffering, fall back cleanly to poster
        if (!navigator.onLine && (state === 3 || state === -1)) {
          concealVideoLayer();
        }
      } else if (iframeProvider === 'vimeo') {
        if (
          payload.event === 'play' ||
          payload.event === 'playProgress' ||
          payload.method === 'playProgress'
        ) {
          revealVideoLayer();
        }
      }
    });

    const isMobileViewport = () => window.innerWidth <= 768;

    const preferredDirectStream = () => {
      const isMobile = isMobileViewport();
      return (isMobile && directMobile) ? directMobile : (directDesktop || directMobile);
    };

    const bootHeroMedia = () => {
      if (isMounted) return;

      // CWV Mobile LCP Optimization (Option A):
      // On mobile screens (<= 768px), keep the fast, preloaded responsive picture poster active
      // to guarantee sub-2.0s LCP and eliminate 2.5MB+ of background YouTube iframe bandwidth.
      if (isMobileViewport()) {
        return;
      }

      const directUrl = preferredDirectStream();

      // Offline guard: never mount a dead third-party iframe while offline
      if (!navigator.onLine) {
        if (directUrl) {
          mountDirectVideo(directUrl);
        }
        return;
      }

      // Respect explicit mobile OS Data-Saver preference
      if (prefersSaveData) {
        return;
      }

      if (bgMode === 'direct' && directUrl) {
        mountDirectVideo(directUrl);
      } else if ((bgMode === 'youtube' || bgMode === 'vimeo') && rawIframeSrc) {
        mountIframeVideo();
      } else if (directUrl) {
        mountDirectVideo(directUrl);
      }
    };

    // Desktop & Mobile CWV Optimization:
    // On mobile, bootHeroMedia() immediately exits to guarantee sub-1.8s mobile LCP on poster.
    // On desktop, defer mounting until after window.load and idleCallback so Desktop LCP hits < 1.0s without CPU/TBT blocking.
    const scheduleHeroBoot = () => {
      if (isMobileViewport()) return;
      if ('requestIdleCallback' in window) {
        window.requestIdleCallback(() => bootHeroMedia(), { timeout: 1500 });
      } else {
        setTimeout(bootHeroMedia, 800);
      }
    };

    if (document.readyState === 'complete') {
      scheduleHeroBoot();
    } else {
      window.addEventListener('load', scheduleHeroBoot, { once: true });
    }

    // Boot media if resized from mobile to desktop
    window.addEventListener('resize', () => {
      if (!isMounted && !isMobileViewport()) {
        bootHeroMedia();
      }
    }, { passive: true });

    // Automatically mount & crossfade video if user starts offline and regains connectivity
    window.addEventListener('online', () => {
      if (!isMounted) {
        bootHeroMedia();
      } else {
        sendPlayerCommand('play');
      }
    });

    // Pause off-screen to preserve mobile battery & 60/120fps scroll smoothness
    if ('IntersectionObserver' in window) {
      const heroObserver = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            isInViewport = entry.isIntersecting;
            if (!isMounted) return;
            sendPlayerCommand(entry.isIntersecting ? 'play' : 'pause');
          });
        },
        { threshold: 0.05 }
      );
      heroObserver.observe(heroStage);
    }

    // Pause when browser tab is backgrounded on mobile/desktop
    document.addEventListener('visibilitychange', () => {
      if (!isMounted) return;
      sendPlayerCommand(document.hidden ? 'pause' : 'play');
    });
  }

  // Register lightweight Service Worker & warm active Hero Poster for instant offline/slow-net loads
  if ('serviceWorker' in navigator && !window.location.hostname.startsWith('client.')) {
    window.addEventListener('load', () => {
      navigator.serviceWorker
        .register('/sw.js', { scope: '/' })
        .then((reg) => {
          const posterUrl = heroPosterImg ? heroPosterImg.currentSrc || heroPosterImg.src : '';
          const sw = reg.active || reg.waiting || reg.installing;
          if (sw && posterUrl) {
            sw.postMessage({ type: 'WARM_HERO_ASSETS', urls: [posterUrl] });
          }
        })
        .catch(() => {});
    });
  }

  // 1. Sticky Navigation Bar
  const header = document.querySelector('.header');
  window.addEventListener('scroll', () => {
    if (window.scrollY > 50) {
      header?.classList.add('scrolled');
    } else {
      header?.classList.remove('scrolled');
    }
  }, { passive: true });

  // 2. Mobile Nav Toggle
  const navToggle = document.querySelector('.nav-toggle');
  const navCenter = document.querySelector('.nav-center');
  const navMenu = document.querySelector('.nav-menu');

  if (navToggle) {
    navToggle.addEventListener('click', () => {
      const isActive = navCenter ? navCenter.classList.toggle('active') : navMenu?.classList.toggle('active');
      if (navMenu) navMenu.classList.toggle('active', isActive);
      document.body.classList.toggle('mobile-menu-open', isActive);
      const icon = navToggle.querySelector('i');
      if (icon) {
        icon.className = isActive ? 'fa-solid fa-xmark' : 'fa-solid fa-bars';
      }
    });
  }

  // 2b. Mobile Services Dropdown Accordion Toggle
  const dropdownNavItems = document.querySelectorAll('.nav-item.dropdown');
  dropdownNavItems.forEach(item => {
    const link = item.querySelector('.nav-link');
    if (link) {
      const handleMobileDropdownToggle = (e) => {
        if (window.innerWidth <= 768) {
          e.preventDefault();
          e.stopPropagation();
          item.classList.toggle('open');
        }
      };

      link.addEventListener('click', handleMobileDropdownToggle);
      
      // Also close mobile drawer menu when any sub-link inside mobile-sub-menu is clicked
      const subLinks = item.querySelectorAll('.mobile-sub-link');
      subLinks.forEach(subLink => {
        subLink.addEventListener('click', () => {
          if (window.innerWidth <= 768) {
            navCenter?.classList.remove('active');
            navMenu?.classList.remove('active');
            document.body.classList.remove('mobile-menu-open');
            const toggleIcon = navToggle?.querySelector('i');
            if (toggleIcon) toggleIcon.className = 'fa-solid fa-bars';
          }
        });
      });
    }
  });

  // 3. Video Modal Lightbox
  const modal = document.getElementById('videoModal');
  const modalIframe = document.getElementById('modalIframe');
  const modalClose = document.getElementById('modalClose');
  const playButtons = document.querySelectorAll('.play-btn, .trigger-video');

  playButtons.forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const videoUrl = btn.getAttribute('data-video') || 'https://www.youtube-nocookie.com/embed/ySus5ZS0b94?autoplay=1';
      if (modalIframe && modal) {
        const finalModalUrl = videoUrl.includes('autoplay=1')
          ? videoUrl
          : (videoUrl.includes('?') ? `${videoUrl}&autoplay=1` : `${videoUrl}?autoplay=1`);
        modalIframe.src = finalModalUrl;
        modal.classList.add('active');
        if (heroMediaController) heroMediaController.onModalOpen();

        // GA4 Telemetry: Track Video Reel Playback
        if (typeof window.falhenTrack === 'function') {
          window.falhenTrack('video_start', {
            video_url: videoUrl,
            event_category: 'Engagement',
            event_label: 'Showreel Lightbox Played'
          });
        }
      }
    });
  });

  if (modalClose && modal) {
    modalClose.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && modal.classList.contains('active')) closeModal();
    });
  }

  function closeModal() {
    if (modal && modalIframe) {
      modal.classList.remove('active');
      modalIframe.src = '';
      if (heroMediaController) heroMediaController.onModalClose();
    }
  }

  // 5. Contact & Quote AJAX Form Handler
  const inquiryForm = document.getElementById('inquiryForm');
  const formFeedback = document.getElementById('formFeedback');

  if (inquiryForm) {
    inquiryForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submitBtn = inquiryForm.querySelector('button[type="submit"]');
      const originalText = submitBtn ? submitBtn.innerHTML : 'Submit';

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Submitting...';
      }

      try {
        const formData = new FormData(inquiryForm);
        const response = await fetch('/api/submit_inquiry.php', {
          method: 'POST',
          body: formData
        });
        const result = await response.json();

        if (formFeedback) {
          formFeedback.removeAttribute('style');
          formFeedback.style.display = 'flex';
          if (result.success) {
            formFeedback.className = 'discovery-feedback is-success';
            formFeedback.innerHTML = `<i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>${result.message}</span>`;
            inquiryForm.reset();
            const charCount = document.getElementById('charCount');
            if (charCount) charCount.textContent = '0/500';
            if (window.turnstile && typeof window.turnstile.reset === 'function') {
              try { window.turnstile.reset(); } catch (_) {}
            }

            // GA4 Telemetry: Track Lead Generation
            if (typeof window.falhenTrack === 'function') {
              window.falhenTrack('generate_lead', {
                event_category: 'Conversion',
                event_label: 'Contact Inquiry Submitted'
              });
            }
          } else {
            formFeedback.className = 'discovery-feedback is-error';
            formFeedback.innerHTML = `<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>${result.message}</span>`;
          }
        }
      } catch (err) {
        if (formFeedback) {
          formFeedback.removeAttribute('style');
          formFeedback.style.display = 'flex';
          formFeedback.className = 'discovery-feedback is-error';
          formFeedback.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Unable to send right now. Please try again in a moment.</span>';
        }
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = originalText;
        }
      }
    });

    // Character Counter
    const projectDescInput = inquiryForm.querySelector('#projectDetails');
    const charCountEl = document.getElementById('charCount');
    if (projectDescInput && charCountEl) {
      projectDescInput.addEventListener('input', () => {
        charCountEl.textContent = `${projectDescInput.value.length}/500`;
      });
    }
  }

  // 7. Featured Work Showcase Player & Category Filter
  const showcaseBg = document.getElementById('showcase-player-bg');
  const showcaseCategory = document.getElementById('showcase-category');
  const showcaseClient = document.getElementById('showcase-client');
  const showcaseTime = document.getElementById('showcase-time');
  const showcaseTitle = document.getElementById('showcase-title');
  const showcasePlayBtn = document.getElementById('showcase-play-btn');
  const showcaseStageImgA = document.getElementById('showcaseStageImgA');
  const showcaseStageImgB = document.getElementById('showcaseStageImgB');
  const showcaseContent = document.getElementById('showcaseContent');
  const showcaseProgressFill = document.getElementById('showcaseProgressFill');
  const showcasePlayerWrap = document.getElementById('featuredShowcasePlayer');
  const showcaseSection = document.getElementById('portfolio');
  const showcaseFullBtn = document.getElementById('showcase-full-btn');
  const showcaseCurrent = document.getElementById('showcase-current');
  const showcaseTotal = document.getElementById('showcase-total');
  const thumbCards = Array.from(document.querySelectorAll('.thumb-card'));
  const filterPillBtns = document.querySelectorAll('.filter-pill-btn');
  const prevBtn = document.getElementById('showcase-prev-btn');
  const nextBtn = document.getElementById('showcase-next-btn');

  if (thumbCards.length > 0) {
    let currentIndex = Math.max(0, thumbCards.findIndex(c => c.classList.contains('active')));
    let autoTimer = null;
    let isShowcaseInView = true;
    let isShowcaseHovering = false;
    let activeImgSlot = 'A';
    const AUTO_INTERVAL_MS = 6000;
    const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const getVisibleCards = () => thumbCards.filter(card => card.style.display !== 'none');

    const restartProgressBar = () => {
      if (!showcaseProgressFill) return;
      showcaseProgressFill.classList.remove('is-running', 'is-paused');
      if (prefersReducedMotion || !isShowcaseInView || getVisibleCards().length <= 1) return;
      void showcaseProgressFill.offsetWidth;
      showcaseProgressFill.classList.add('is-running');
      if (isShowcaseHovering) {
        showcaseProgressFill.classList.add('is-paused');
      }
    };

    const crossfadeStageImage = (nextSrc, altText, fallbackSrc = '') => {
      if (showcaseStageImgA && showcaseStageImgB) {
        const incoming = activeImgSlot === 'A' ? showcaseStageImgB : showcaseStageImgA;
        const outgoing = activeImgSlot === 'A' ? showcaseStageImgA : showcaseStageImgB;
        if (outgoing.getAttribute('src') === nextSrc && outgoing.classList.contains('is-visible')) {
          return;
        }
        incoming.alt = altText || 'Featured Reel';
        incoming.onerror = () => {
          if (fallbackSrc && incoming.src !== fallbackSrc) {
            incoming.onerror = null;
            incoming.src = fallbackSrc;
          }
        };
        incoming.onload = () => {
          // Catch YouTube's 120x90 grey stub when maxresdefault is unavailable
          if (incoming.naturalWidth > 0 && incoming.naturalWidth <= 120 && fallbackSrc && incoming.src !== fallbackSrc) {
            incoming.onload = null;
            incoming.src = fallbackSrc;
          }
        };
        incoming.src = nextSrc;
        incoming.classList.add('is-visible');
        outgoing.classList.remove('is-visible');
        activeImgSlot = activeImgSlot === 'A' ? 'B' : 'A';
      } else if (showcaseBg) {
        showcaseBg.style.backgroundImage = `url('${nextSrc}')`;
      }
    };

    // transitions-dev Three-Phase Text States Swap for slide counter
    const swapCounterNum = (nextNumStr) => {
      if (!showcaseCurrent) return;
      if (showcaseCurrent.textContent === nextNumStr) return;
      if (prefersReducedMotion) {
        showcaseCurrent.textContent = nextNumStr;
        return;
      }
      const dur = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--text-swap-dur')) || 150;
      showcaseCurrent.classList.add('is-exit');
      setTimeout(() => {
        showcaseCurrent.textContent = nextNumStr;
        showcaseCurrent.classList.remove('is-exit');
        showcaseCurrent.classList.add('is-enter-start');
        void showcaseCurrent.offsetHeight;
        showcaseCurrent.classList.remove('is-enter-start');
      }, dur);
    };

    const activateShowcaseItem = (index, direction = 1, shouldScroll = true) => {
      const visibleCards = getVisibleCards();
      if (!visibleCards.length) return;

      let targetCard = thumbCards[index];
      if (!targetCard || targetCard.style.display === 'none') {
        targetCard = visibleCards[0];
        index = thumbCards.indexOf(targetCard);
      }

      const prevIndex = currentIndex;
      currentIndex = index;
      const visiblePos = Math.max(0, visibleCards.indexOf(targetCard));

      thumbCards.forEach((card, idx) => {
        if (idx === currentIndex) {
          card.classList.add('active');
          if (!card.querySelector('.thumb-badge-now')) {
            const badge = document.createElement('div');
            badge.className = 'thumb-badge-now';
            badge.textContent = 'NOW';
            card.appendChild(badge);
          }
        } else {
          card.classList.remove('active');
          const badge = card.querySelector('.thumb-badge-now');
          if (badge) badge.remove();
        }
      });

      const cat = targetCard.dataset.category || 'SOCIAL EVENT';
      const client = targetCard.dataset.client || 'Falhen';
      const time = targetCard.dataset.time || '1:30';
      const title = targetCard.dataset.title || 'Featured Film';
      const img = targetCard.dataset.stageImg || targetCard.dataset.img || '/assets/img/hero.jpg';
      const fallbackImg = targetCard.dataset.fallbackImg || '/assets/img/hero.jpg';
      const video = targetCard.dataset.video || '';

      crossfadeStageImage(img, title, fallbackImg);

      const applyMeta = () => {
        if (showcaseCategory) showcaseCategory.textContent = cat;
        if (showcaseClient) showcaseClient.textContent = client;
        if (showcaseTime) showcaseTime.textContent = time;
        if (showcaseTitle) showcaseTitle.textContent = title;
        if (showcasePlayBtn) showcasePlayBtn.setAttribute('data-video', video);
        if (showcaseFullBtn) showcaseFullBtn.setAttribute('data-video', video);
        swapCounterNum(String(visiblePos + 1));
        if (showcaseTotal) showcaseTotal.textContent = visibleCards.length;
      };

      if (showcaseContent && !prefersReducedMotion && prevIndex !== currentIndex) {
        const swapCls = direction >= 0 ? 'is-swapping-next' : 'is-swapping-prev';
        showcaseContent.classList.remove('is-swapping-next', 'is-swapping-prev');
        showcaseContent.classList.add(swapCls);
        setTimeout(() => {
          applyMeta();
          requestAnimationFrame(() => {
            showcaseContent.classList.remove('is-swapping-next', 'is-swapping-prev');
          });
        }, 115);
      } else {
        applyMeta();
      }

      if (shouldScroll) {
        const wrapper = document.querySelector('.showcase-thumbs-wrapper');
        if (wrapper && targetCard) {
          const leftTarget = window.innerWidth <= 768
            ? targetCard.offsetLeft - 8
            : targetCard.offsetLeft - (wrapper.offsetWidth / 2) + (targetCard.offsetWidth / 2);
          wrapper.scrollTo({
            left: Math.max(0, leftTarget),
            behavior: prefersReducedMotion ? 'auto' : 'smooth'
          });
        }
      }

      restartProgressBar();
    };

    const stepShowcase = (delta) => {
      const visibleCards = getVisibleCards();
      if (visibleCards.length <= 1) return;
      const currentCard = thumbCards[currentIndex];
      const curPos = Math.max(0, visibleCards.indexOf(currentCard));
      const nextPos = (curPos + delta + visibleCards.length) % visibleCards.length;
      const nextGlobalIdx = thumbCards.indexOf(visibleCards[nextPos]);
      activateShowcaseItem(nextGlobalIdx, delta >= 0 ? 1 : -1, true);
    };

    const stopAutoAdvance = () => {
      if (autoTimer) {
        clearInterval(autoTimer);
        autoTimer = null;
      }
      if (showcaseProgressFill) {
        showcaseProgressFill.classList.add('is-paused');
      }
    };

    const startAutoAdvance = () => {
      stopAutoAdvance();
      if (prefersReducedMotion || !isShowcaseInView || isShowcaseHovering || getVisibleCards().length <= 1) return;
      restartProgressBar();
      autoTimer = setInterval(() => {
        if (isShowcaseInView && !isShowcaseHovering) {
          stepShowcase(1);
        }
      }, AUTO_INTERVAL_MS);
    };

    thumbCards.forEach((card, idx) => {
      card.addEventListener('click', () => {
        const dir = idx >= currentIndex ? 1 : -1;
        activateShowcaseItem(idx, dir, true);
        startAutoAdvance();
      });
    });

    if (prevBtn) {
      prevBtn.addEventListener('click', () => {
        stepShowcase(-1);
        startAutoAdvance();
      });
    }

    if (nextBtn) {
      nextBtn.addEventListener('click', () => {
        stepShowcase(1);
        startAutoAdvance();
      });
    }

    if (showcasePlayerWrap) {
      showcasePlayerWrap.addEventListener('mouseenter', () => {
        isShowcaseHovering = true;
        stopAutoAdvance();
      });
      showcasePlayerWrap.addEventListener('mouseleave', () => {
        isShowcaseHovering = false;
        startAutoAdvance();
      });

      // Touch swipe navigation on mobile cinema stage
      let touchStartX = 0;
      let touchStartY = 0;
      showcasePlayerWrap.addEventListener('touchstart', (e) => {
        if (!e.touches || !e.touches[0]) return;
        touchStartX = e.touches[0].clientX;
        touchStartY = e.touches[0].clientY;
      }, { passive: true });
      showcasePlayerWrap.addEventListener('touchend', (e) => {
        if (!e.changedTouches || !e.changedTouches[0]) return;
        const dx = e.changedTouches[0].clientX - touchStartX;
        const dy = e.changedTouches[0].clientY - touchStartY;
        if (Math.abs(dx) > 42 && Math.abs(dx) > Math.abs(dy) * 1.2) {
          stepShowcase(dx < 0 ? 1 : -1);
          startAutoAdvance();
        }
      }, { passive: true });
    }

    if (showcaseSection) {
      showcaseSection.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight') {
          stepShowcase(1);
          startAutoAdvance();
        } else if (e.key === 'ArrowLeft') {
          stepShowcase(-1);
          startAutoAdvance();
        }
      });

      if ('IntersectionObserver' in window) {
        const showcaseVisObserver = new IntersectionObserver((entries) => {
          entries.forEach((entry) => {
            isShowcaseInView = entry.isIntersecting;
            if (isShowcaseInView) {
              startAutoAdvance();
            } else {
              stopAutoAdvance();
            }
          });
        }, { threshold: 0.2 });
        showcaseVisObserver.observe(showcaseSection);
      }
    }

    // Category Filter Tabs (transitions-dev Sliding Pill Orchestration)
    const tabsPill = document.getElementById('storiesTabsPill');
    const moveTabsPill = (tab, animate) => {
      if (!tabsPill || !tab) return;
      if (!animate) {
        const prevTrans = tabsPill.style.transition;
        tabsPill.style.transition = 'none';
        tabsPill.style.transform = `translateX(${tab.offsetLeft}px)`;
        tabsPill.style.width = `${tab.offsetWidth}px`;
        void tabsPill.offsetWidth;
        tabsPill.style.transition = prevTrans;
      } else {
        tabsPill.style.transform = `translateX(${tab.offsetLeft}px)`;
        tabsPill.style.width = `${tab.offsetWidth}px`;
      }
    };
    const getActiveTab = () => Array.from(filterPillBtns).find(b => b.getAttribute('aria-selected') === 'true') || filterPillBtns[0];

    filterPillBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        filterPillBtns.forEach(b => {
          b.classList.remove('active');
          b.setAttribute('aria-selected', 'false');
        });
        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
        moveTabsPill(btn, true);

        const filterValue = btn.getAttribute('data-filter');
        thumbCards.forEach(card => {
          const cardCat = card.getAttribute('data-category');
          card.style.display = (filterValue === 'all' || cardCat === filterValue) ? 'block' : 'none';
        });

        const visibleCards = getVisibleCards();
        if (visibleCards.length > 0) {
          const newIdx = thumbCards.indexOf(visibleCards[0]);
          activateShowcaseItem(newIdx, 1, true);
          startAutoAdvance();
        }
      });
    });

    requestAnimationFrame(() => moveTabsPill(getActiveTab(), false));
    window.addEventListener('resize', () => moveTabsPill(getActiveTab(), false));

    activateShowcaseItem(currentIndex, 1, false);
    startAutoAdvance();
  }

  // 8. Production BTS Lightbox Modal
  const btsCards = document.querySelectorAll('.trigger-lightbox');
  const btsModal = document.getElementById('btsLightbox');
  const btsImg = document.getElementById('btsLightboxImg');
  const btsCaption = document.getElementById('btsLightboxCaption');
  const btsClose = document.getElementById('btsLightboxClose');
  const btsOverlay = document.querySelector('.bts-lightbox-overlay');

  if (btsCards.length > 0 && btsModal) {
    btsCards.forEach(card => {
      card.addEventListener('click', () => {
        const imgSrc = card.getAttribute('data-img');
        const caption = card.getAttribute('data-caption');
        if (btsImg) btsImg.src = imgSrc;
        if (btsCaption) btsCaption.textContent = caption;
        btsModal.classList.add('active');
        document.body.style.overflow = 'hidden';
      });
    });

    const closeModal = () => {
      btsModal.classList.remove('active');
      document.body.style.overflow = '';
    };

    if (btsClose) btsClose.addEventListener('click', closeModal);
    if (btsOverlay) btsOverlay.addEventListener('click', closeModal);

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && btsModal.classList.contains('active')) {
        closeModal();
      }
    });
  }

  // 10. Scroll To Top Button
  const scrollTopBtn = document.getElementById('scrollTopBtn');
  if (scrollTopBtn) {
    window.addEventListener('scroll', () => {
      if (window.scrollY > 400) {
        scrollTopBtn.classList.add('visible');
      } else {
        scrollTopBtn.classList.remove('visible');
      }
    }, { passive: true });

    scrollTopBtn.addEventListener('click', () => {
      window.scrollTo({
        top: 0,
        behavior: 'smooth'
      });
    });
  }

  // 11. Cookie Consent Banner & Preferences Modal Logic
  const cookieBanner = document.getElementById('cookieBanner');
  const cookieMainView = document.getElementById('cookieMainView');
  const cookiePrefsView = document.getElementById('cookiePrefsView');
  const acceptCookiesBtn = document.getElementById('acceptCookiesBtn');
  const rejectCookiesBtn = document.getElementById('rejectCookiesBtn');
  const manageCookiesBtn = document.getElementById('manageCookiesBtn');
  const cookieBackBtn = document.getElementById('cookieBackBtn');
  const saveCookiesBtn = document.getElementById('saveCookiesBtn');

  window.showCookieBanner = function() {
    if (cookieBanner) {
      if (cookieMainView) cookieMainView.classList.add('active');
      if (cookiePrefsView) cookiePrefsView.classList.remove('active');
      cookieBanner.classList.add('active');
    }
  };

  window.falhenOpenCookiePreferences = function() {
    if (!cookieBanner) return;
    try {
      const raw = localStorage.getItem('falhen_cookie_prefs');
      if (raw) {
        const p = JSON.parse(raw);
        if (cookieAnalyticsToggle && typeof p.analytics === 'boolean') cookieAnalyticsToggle.checked = p.analytics;
        if (cookieFunctionalToggle && typeof p.functional === 'boolean') cookieFunctionalToggle.checked = p.functional;
        if (cookieMarketingToggle && typeof p.marketing === 'boolean') cookieMarketingToggle.checked = p.marketing;
      }
    } catch (_) {}
    if (cookieMainView) cookieMainView.classList.remove('active');
    if (cookiePrefsView) cookiePrefsView.classList.add('active');
    cookieBanner.classList.add('active');
  };

  if (cookieBanner) {
    const consentState = localStorage.getItem('falhen_cookie_consent');
    const forceShow = window.location.search.indexOf('cookies') !== -1;
    
    if (!consentState || forceShow) {
      setTimeout(() => {
        cookieBanner.classList.add('active');
      }, 500);
    }

    const hideBanner = (decision, prefsObj) => {
      localStorage.setItem('falhen_cookie_consent', decision);
      if (prefsObj) {
        try { localStorage.setItem('falhen_cookie_prefs', JSON.stringify(prefsObj)); } catch (_) {}
      }
      cookieBanner.classList.remove('active');

      // Log anonymized consent / rejection decision for Admin -> Account -> Cookie & Consent Report
      try {
        const payload = JSON.stringify({
          decision: decision,
          analytics: prefsObj ? !!prefsObj.analytics : (decision === 'accepted'),
          functional: prefsObj ? !!prefsObj.functional : (decision !== 'rejected'),
          marketing: prefsObj ? !!prefsObj.marketing : (decision === 'accepted'),
          page_path: window.location.pathname || '/',
          device_type: window.innerWidth <= 767 ? 'mobile' : (window.innerWidth <= 1024 ? 'tablet' : 'desktop')
        });
        if (navigator.sendBeacon) {
          const blob = new Blob([payload], { type: 'application/json' });
          navigator.sendBeacon('/api/log_cookie_consent.php', blob);
        } else {
          fetch('/api/log_cookie_consent.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: payload,
            keepalive: true
          }).catch(() => {});
        }
      } catch (_) {}
    };

    if (acceptCookiesBtn) {
      acceptCookiesBtn.addEventListener('click', () => {
        hideBanner('accepted', { analytics: true, functional: true, marketing: true });
        if (typeof gtag === 'function') {
          gtag('consent', 'update', {
            'analytics_storage': 'granted',
            'ad_storage': 'granted',
            'ad_user_data': 'granted',
            'ad_personalization': 'granted'
          });
        }
        if (typeof window.falhenSyncClarityConsent === 'function') {
          window.falhenSyncClarityConsent(true, true);
        }
        if (typeof window.falhenTrack === 'function') {
          window.falhenTrack('cookie_consent_update', { consent_status: 'accepted' });
        }
      });
    }

    if (rejectCookiesBtn) {
      rejectCookiesBtn.addEventListener('click', () => {
        hideBanner('rejected', { analytics: false, functional: false, marketing: false });
        if (typeof gtag === 'function') {
          gtag('consent', 'update', {
            'analytics_storage': 'denied',
            'ad_storage': 'denied',
            'ad_user_data': 'denied',
            'ad_personalization': 'denied'
          });
        }
        if (typeof window.falhenSyncClarityConsent === 'function') {
          window.falhenSyncClarityConsent(false, false);
        }
        if (typeof window.falhenTrack === 'function') {
          window.falhenTrack('cookie_consent_update', { consent_status: 'rejected' });
        }
      });
    }

    if (manageCookiesBtn) {
      manageCookiesBtn.addEventListener('click', (e) => {
        e.preventDefault();
        if (cookieMainView && cookiePrefsView) {
          cookieMainView.classList.remove('active');
          cookiePrefsView.classList.add('active');
        }
      });
    }

    if (cookieBackBtn) {
      cookieBackBtn.addEventListener('click', () => {
        if (cookieMainView && cookiePrefsView) {
          cookiePrefsView.classList.remove('active');
          cookieMainView.classList.add('active');
        }
      });
    }

    if (saveCookiesBtn) {
      saveCookiesBtn.addEventListener('click', () => {
        const analyticsAllowed = document.getElementById('cookieAnalyticsToggle') ? document.getElementById('cookieAnalyticsToggle').checked : true;
        const functionalAllowed = document.getElementById('cookieFunctionalToggle') ? document.getElementById('cookieFunctionalToggle').checked : true;
        const marketingAllowed = document.getElementById('cookieMarketingToggle') ? document.getElementById('cookieMarketingToggle').checked : false;
        hideBanner('custom', { analytics: analyticsAllowed, functional: functionalAllowed, marketing: marketingAllowed });
        if (typeof gtag === 'function') {
          gtag('consent', 'update', {
            'analytics_storage': analyticsAllowed ? 'granted' : 'denied',
            'ad_storage': marketingAllowed ? 'granted' : 'denied',
            'ad_user_data': marketingAllowed ? 'granted' : 'denied',
            'ad_personalization': marketingAllowed ? 'granted' : 'denied'
          });
        }
        if (typeof window.falhenSyncClarityConsent === 'function') {
          window.falhenSyncClarityConsent(analyticsAllowed, marketingAllowed);
        }
        if (typeof window.falhenTrack === 'function') {
          window.falhenTrack('cookie_consent_update', {
            consent_status: 'custom',
            analytics: analyticsAllowed,
            marketing: marketingAllowed
          });
        }
      });
    }

    // Attach click listeners to all links with data-open-cookies or href containing cookies.php
    document.querySelectorAll('[data-open-cookies="true"], a[href*="cookies.php"]').forEach(el => {
      el.addEventListener('click', (e) => {
        // If clicking on footer cookies link, open banner popup
        if (el.getAttribute('data-open-cookies') === 'true' || el.classList.contains('cookie-settings-link')) {
          e.preventDefault();
          window.showCookieBanner();
        }
      });
    });
  }

  // Testimonials Infinite Center-Active Carousel with Auto-Play
  const testiWrapper = document.querySelector('.testimonials-wrapper');
  const testiGrid = document.getElementById('testimonials-grid');
  const testiPrevBtn = document.getElementById('testi-prev-btn');
  const testiNextBtn = document.getElementById('testi-next-btn');
  const testiDotsContainer = document.getElementById('testimonial-dots') || document.querySelector('.testimonial-dots');

  if (testiWrapper && testiGrid) {
    const rawCards = Array.from(testiGrid.querySelectorAll('.testimonial-card'));
    const totalOriginals = rawCards.length;

    if (totalOriginals > 0) {
      // 1. Tag raw original cards with their real indices (0..N-1)
      rawCards.forEach((c, idx) => {
        c.setAttribute('data-real-index', idx);
      });

      // 2. Clone sets: 1 set before, 1 set after for seamless infinite scrolling
      const beforeClones = rawCards.map(c => {
        const clone = c.cloneNode(true);
        clone.classList.remove('active', 'featured-card');
        clone.setAttribute('data-is-clone', 'true');
        return clone;
      });
      const afterClones = rawCards.map(c => {
        const clone = c.cloneNode(true);
        clone.classList.remove('active', 'featured-card');
        clone.setAttribute('data-is-clone', 'true');
        return clone;
      });

      beforeClones.forEach(c => testiGrid.insertBefore(c, testiGrid.firstChild));
      afterClones.forEach(c => testiGrid.appendChild(c));

      // Query all cards including clones (Total = 3 * totalOriginals)
      let allCards = Array.from(testiGrid.querySelectorAll('.testimonial-card'));

      // Start with item index 1 active in middle set (matching reference screenshot)
      let currentRealIndex = 1;
      let currentDomIndex = totalOriginals + currentRealIndex;
      let isAnimating = false;
      let autoplayTimer = null;

      // Update active classes and navigation dots
      const updateVisualState = (domIdx, realIdx) => {
        allCards.forEach((card, i) => {
          if (i === domIdx) {
            card.classList.add('active', 'featured-card');
          } else {
            card.classList.remove('active', 'featured-card');
          }
        });

        const dots = testiDotsContainer ? testiDotsContainer.querySelectorAll('.dot') : [];
        dots.forEach((dot) => {
          const dotIdx = parseInt(dot.getAttribute('data-index'), 10);
          dot.classList.toggle('active', dotIdx === realIdx);
        });
      };

      // Center card precisely within testiWrapper
      const centerCardAt = (domIdx, animate = true) => {
        const targetCard = allCards[domIdx];
        if (!targetCard) return;

        const wrapperWidth = testiWrapper.clientWidth;
        const cardWidth = targetCard.offsetWidth;
        const cardLeft = targetCard.offsetLeft;
        const targetX = (wrapperWidth / 2) - (cardLeft + cardWidth / 2);

        if (animate) {
          testiGrid.style.transition = 'transform 0.55s cubic-bezier(0.25, 1, 0.5, 1)';
        } else {
          testiGrid.style.transition = 'none';
        }
        testiGrid.style.transform = `translateX(${targetX}px)`;
      };

      // Navigate to a specific DOM card
      const goToDomIndex = (targetDomIdx, animate = true) => {
        if (targetDomIdx < 0 || targetDomIdx >= allCards.length) return;
        isAnimating = animate;
        currentDomIndex = targetDomIdx;
        const realIdxAttr = allCards[currentDomIndex].getAttribute('data-real-index');
        currentRealIndex = parseInt(realIdxAttr, 10);
        if (isNaN(currentRealIndex)) {
          currentRealIndex = ((currentDomIndex % totalOriginals) + totalOriginals) % totalOriginals;
        }

        updateVisualState(currentDomIndex, currentRealIndex);
        centerCardAt(currentDomIndex, animate);
      };

      // Seamless infinite jump when transition completes
      testiGrid.addEventListener('transitionend', (e) => {
        if (e.target !== testiGrid) return;
        isAnimating = false;

        // If inside prepended clones (< totalOriginals), jump forward to middle set
        if (currentDomIndex < totalOriginals) {
          currentDomIndex += totalOriginals;
          centerCardAt(currentDomIndex, false);
          updateVisualState(currentDomIndex, currentRealIndex);
        }
        // If inside appended clones (>= 2 * totalOriginals), jump backward to middle set
        else if (currentDomIndex >= 2 * totalOriginals) {
          currentDomIndex -= totalOriginals;
          centerCardAt(currentDomIndex, false);
          updateVisualState(currentDomIndex, currentRealIndex);
        }
      });

      const nextTestimonial = () => {
        if (isAnimating) return;
        goToDomIndex(currentDomIndex + 1, true);
      };

      const prevTestimonial = () => {
        if (isAnimating) return;
        goToDomIndex(currentDomIndex - 1, true);
      };

      // Auto-play setup (every 4.5 seconds)
      const startAutoplay = () => {
        stopAutoplay();
        autoplayTimer = setInterval(() => {
          nextTestimonial();
        }, 4500);
      };

      const stopAutoplay = () => {
        if (autoplayTimer) {
          clearInterval(autoplayTimer);
          autoplayTimer = null;
        }
      };

      // Next / Prev button events
      if (testiNextBtn) {
        testiNextBtn.addEventListener('click', (e) => {
          e.preventDefault();
          nextTestimonial();
          startAutoplay();
        });
      }

      if (testiPrevBtn) {
        testiPrevBtn.addEventListener('click', (e) => {
          e.preventDefault();
          prevTestimonial();
          startAutoplay();
        });
      }

      // Dot click events
      if (testiDotsContainer) {
        testiDotsContainer.addEventListener('click', (e) => {
          const dot = e.target.closest('.dot');
          if (!dot) return;
          const targetRealIdx = parseInt(dot.getAttribute('data-index'), 10);
          if (!isNaN(targetRealIdx)) {
            goToDomIndex(totalOriginals + targetRealIdx, true);
            startAutoplay();
          }
        });
      }

      // Card click event delegation (clicking any card centers and activates it)
      testiGrid.addEventListener('click', (e) => {
        const card = e.target.closest('.testimonial-card');
        if (!card) return;
        const targetIdx = allCards.indexOf(card);
        if (targetIdx !== -1 && targetIdx !== currentDomIndex) {
          goToDomIndex(targetIdx, true);
          startAutoplay();
        }
      });

      // Pause on hover
      testiWrapper.addEventListener('mouseenter', stopAutoplay);
      testiWrapper.addEventListener('mouseleave', startAutoplay);

      // Touch / Swipe handling for mobile & tablets
      let touchStartX = 0;
      let touchEndX = 0;

      testiWrapper.addEventListener('touchstart', (e) => {
        if (e.touches && e.touches.length > 0) {
          touchStartX = e.touches[0].clientX;
          touchEndX = touchStartX;
          stopAutoplay();
        }
      }, { passive: true });

      testiWrapper.addEventListener('touchmove', (e) => {
        if (e.touches && e.touches.length > 0) {
          touchEndX = e.touches[0].clientX;
        }
      }, { passive: true });

      testiWrapper.addEventListener('touchend', () => {
        const deltaX = touchStartX - touchEndX;
        if (Math.abs(deltaX) > 40) {
          if (deltaX > 0) {
            nextTestimonial();
          } else {
            prevTestimonial();
          }
        }
        startAutoplay();
      }, { passive: true });

      // Handle window resize
      let resizeTimer = null;
      window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
          centerCardAt(currentDomIndex, false);
        }, 80);
      });

      // Initial position on load
      goToDomIndex(totalOriginals + 1, false);
      startAutoplay();

      window.addEventListener('load', () => {
        centerCardAt(currentDomIndex, false);
      });
    }
  }

  // 12. Mobile Services Swiping Carousel Handler
  const servicesGrid = document.querySelector('.services-grid');
  const servicesPrevBtn = document.getElementById('servicesPrevBtn');
  const servicesNextBtn = document.getElementById('servicesNextBtn');
  const servicesDots = document.querySelectorAll('.services-dot');
  const serviceCards = document.querySelectorAll('.services-grid .service-card');

  if (servicesGrid && serviceCards.length > 0) {
    let activeServiceIndex = 0;

    const updateActiveServicesDot = (index) => {
      if (index < 0) index = 0;
      if (index >= serviceCards.length) index = serviceCards.length - 1;
      activeServiceIndex = index;

      servicesDots.forEach((dot, idx) => {
        if (idx === activeServiceIndex) {
          dot.classList.add('active');
        } else {
          dot.classList.remove('active');
        }
      });
    };

    const scrollToServiceCard = (index) => {
      if (index < 0) index = serviceCards.length - 1;
      if (index >= serviceCards.length) index = 0;
      const targetCard = serviceCards[index];
      if (targetCard && servicesGrid) {
        servicesGrid.scrollTo({
          left: targetCard.offsetLeft,
          behavior: 'smooth'
        });
        updateActiveServicesDot(index);
      }
    };

    if (servicesPrevBtn) {
      servicesPrevBtn.addEventListener('click', () => {
        scrollToServiceCard(activeServiceIndex - 1);
      });
    }

    if (servicesNextBtn) {
      servicesNextBtn.addEventListener('click', () => {
        scrollToServiceCard(activeServiceIndex + 1);
      });
    }

    servicesDots.forEach((dot, idx) => {
      dot.addEventListener('click', () => {
        scrollToServiceCard(idx);
      });
    });

    let servicesScrollTicking = false;
    servicesGrid.addEventListener('scroll', () => {
      if (!servicesScrollTicking) {
        requestAnimationFrame(() => {
          if (window.innerWidth <= 768) {
            const scrollPos = servicesGrid.scrollLeft;
            const cardWidth = servicesGrid.clientWidth;
            if (cardWidth > 0) {
              const newIndex = Math.round(scrollPos / cardWidth);
              updateActiveServicesDot(newIndex);
            }
          }
          servicesScrollTicking = false;
        });
        servicesScrollTicking = true;
      }
    }, { passive: true });
  }

  // 14. Mobile Bottom Dock Scroll Top Button
  const dockScrollTop = document.getElementById('dockScrollTop');
  if (dockScrollTop) {
    dockScrollTop.addEventListener('click', () => {
      window.scrollTo({
        top: 0,
        behavior: 'smooth'
      });
    });
  }

  // 15. GA4 Outbound Call & Email Conversion Telemetry
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href^="tel:"], a[href^="mailto:"]');
    if (link && typeof window.falhenTrack === 'function') {
      const isTel = link.href.startsWith('tel:');
      window.falhenTrack('contact_click', {
        event_category: 'Contact',
        contact_type: isTel ? 'phone' : 'email',
        event_label: link.href.replace(/^(tel|mailto):/, '')
      });
    }
  });

  // 16. Cohesive Page Flow: Scroll Progress Rail, One-Shot Reveals & Off-Screen GPU Pause
  const scrollProgressEl = document.getElementById('falhenScrollProgress');
  if (scrollProgressEl) {
    let progressTicking = false;
    const updateScrollProgress = () => {
      const docHeight = document.documentElement.scrollHeight - window.innerHeight;
      const ratio = docHeight > 0 ? Math.min(1, Math.max(0, window.scrollY / docHeight)) : 0;
      scrollProgressEl.style.transform = `scaleX(${ratio.toFixed(4)})`;
      progressTicking = false;
    };
    window.addEventListener('scroll', () => {
      if (!progressTicking) {
        progressTicking = true;
        requestAnimationFrame(updateScrollProgress);
      }
    }, { passive: true });
    updateScrollProgress();
  }

  const revealTargets = Array.from(document.querySelectorAll('.falhen-reveal'));
  if (revealTargets.length > 0) {
    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReduced || !('IntersectionObserver' in window)) {
      revealTargets.forEach((el) => el.classList.add('is-inview'));
    } else {
      const revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-inview');
            revealObserver.unobserve(entry.target);
          }
        });
      }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
      revealTargets.forEach((el) => revealObserver.observe(el));
    }
  }

  const brandsSection = document.querySelector('.brands-section');
  if (brandsSection && 'IntersectionObserver' in window) {
    const marqueeObserver = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        brandsSection.classList.toggle('is-offscreen', !entry.isIntersecting);
      });
    }, { threshold: 0.01 });
    marqueeObserver.observe(brandsSection);
  }

  // 12. Automated Scroll Depth Milestones for GA4 (25%, 50%, 75%, 90%)
  (function initScrollDepthTracking() {
    const milestones = [25, 50, 75, 90];
    const reached = {};
    let ticking = false;

    const checkScroll = () => {
      const docHeight = document.documentElement.scrollHeight - window.innerHeight;
      if (docHeight <= 0) return;
      const scrollPercent = Math.round((window.scrollY / docHeight) * 100);

      milestones.forEach((pct) => {
        if (!reached[pct] && scrollPercent >= pct) {
          reached[pct] = true;
          if (typeof window.falhenTrack === 'function') {
            window.falhenTrack('scroll_depth', {
              depth_percentage: pct,
              event_category: 'Engagement',
              non_interaction: true
            });
          }
        }
      });
      ticking = false;
    };

    window.addEventListener('scroll', () => {
      if (!ticking) {
        window.requestAnimationFrame(checkScroll);
        ticking = true;
      }
    }, { passive: true });
  })();

  // 13. Telemetry tracking for tel:, mailto: and outbound links
  document.addEventListener('click', (e) => {
    const target = e.target.closest('a');
    if (!target || typeof window.falhenTrack !== 'function') return;

    const href = target.getAttribute('href') || '';
    if (href.startsWith('tel:')) {
      window.falhenTrack('contact_click', { contact_method: 'phone', phone_number: href.replace('tel:', '') });
    } else if (href.startsWith('mailto:')) {
      window.falhenTrack('contact_click', { contact_method: 'email', email_address: href.replace('mailto:', '') });
    } else if (href.startsWith('http') && !href.includes(window.location.hostname)) {
      window.falhenTrack('outbound_click', { destination_url: href });
    }
  }, { passive: true });
});
