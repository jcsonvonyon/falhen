<?php
/**
 * Unified Analytics & Tagging Engine
 * GA4 Measurement ID: G-LJ91C0YXCH
 * Microsoft Clarity ID: zjstgnv12u
 * Brand: Falhen Productions
 * Features: Cross-Subdomain Cookie Tracking (falhen.com + client.falhen.com),
 *           Google Consent Mode v2, Asynchronous Zero-Block Loading,
 *           Core Web Vitals (CWV) Telemetry (INP, LCP, CLS, FCP),
 *           Microsoft Clarity Heatmaps & Session Replay
 */

$gaId = 'G-LJ91C0YXCH';
$clarityId = 'zjstgnv12u';
?>
<!-- Google Consent Mode v2 & Analytics Engine -->
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}

  // Check stored user cookie consent preference
  (function() {
    var storedConsent = null;
    try {
      storedConsent = localStorage.getItem('falhen_cookie_consent');
    } catch(e) {}

    var isGranted = (storedConsent === 'accepted');

    // Initialize Google Consent Mode v2 with default signals
    gtag('consent', 'default', {
      'analytics_storage': isGranted ? 'granted' : 'denied',
      'ad_storage': isGranted ? 'granted' : 'denied',
      'ad_user_data': isGranted ? 'granted' : 'denied',
      'ad_personalization': isGranted ? 'granted' : 'denied',
      'functionality_storage': 'granted',
      'personalization_storage': isGranted ? 'granted' : 'denied',
      'security_storage': 'granted',
      'wait_for_update': 500
    });
  })();

  gtag('js', new Date());

  // Cross-Subdomain GA4 Configuration (Unifies www.falhen.com, falhen.com, and client.falhen.com)
  (function() {
    var host = window.location.hostname || 'www.falhen.com';
    var section = host.indexOf('client.') !== -1 ? 'client_portal' : 'main_site';

    gtag('config', '<?php echo htmlspecialchars($gaId, ENT_QUOTES, 'UTF-8'); ?>', {
      'send_page_view': true,
      'anonymize_ip': true,
      'cookie_domain': 'falhen.com',
      'cookie_flags': 'SameSite=Lax;Secure',
      'page_hostname': host,
      'site_section': section
    });
  })();

  // Client-side Custom Telemetry Helper
  window.falhenTrack = function(eventName, eventParams) {
    if (typeof gtag === 'function') {
      var params = eventParams || {};
      if (!params.page_hostname) {
        params.page_hostname = window.location.hostname || 'www.falhen.com';
      }
      gtag('event', eventName, params);
    }
  };

  // Automated Core Web Vitals (CWV) Telemetry Engine (INP, LCP, CLS, FCP)
  (function() {
    if (!('PerformanceObserver' in window)) return;

    var reported = {};

    function sendMetric(name, value, rating, id) {
      if (reported[name]) return;
      reported[name] = true;
      window.falhenTrack('web_vitals', {
        metric_name: name,
        metric_value: Math.round(value * 100) / 100,
        metric_rating: rating,
        metric_id: id || '',
        device_type: window.innerWidth <= 768 ? 'mobile' : 'desktop',
        non_interaction: true
      });
    }

    // 1. Largest Contentful Paint (LCP)
    try {
      new PerformanceObserver(function(entryList) {
        var entries = entryList.getEntries();
        if (entries.length > 0) {
          var last = entries[entries.length - 1];
          var val = last.startTime;
          var rating = val <= 2500 ? 'good' : (val <= 4000 ? 'needs-improvement' : 'poor');
          sendMetric('LCP', val, rating, last.id || '');
        }
      }).observe({ type: 'largest-contentful-paint', buffered: true });
    } catch(e) {}

    // 2. Interaction to Next Paint (INP - 2024+ Official CWV)
    try {
      new PerformanceObserver(function(entryList) {
        var entries = entryList.getEntries();
        for (var i = 0; i < entries.length; i++) {
          var entry = entries[i];
          if (!entry.interactionId) continue;
          var duration = entry.duration;
          var rating = duration <= 200 ? 'good' : (duration <= 500 ? 'needs-improvement' : 'poor');
          sendMetric('INP', duration, rating, entry.target ? (entry.target.id || entry.target.tagName) : '');
        }
      }).observe({ type: 'first-input', buffered: true });
    } catch(e) {}

    // 3. Cumulative Layout Shift (CLS)
    try {
      var clsValue = 0;
      new PerformanceObserver(function(entryList) {
        var entries = entryList.getEntries();
        for (var i = 0; i < entries.length; i++) {
          if (!entries[i].hadRecentInput) {
            clsValue += entries[i].value;
          }
        }
      }).observe({ type: 'layout-shift', buffered: true });

      window.addEventListener('visibilitychange', function() {
        if (document.visibilityState === 'hidden' && !reported['CLS']) {
          var rating = clsValue <= 0.1 ? 'good' : (clsValue <= 0.25 ? 'needs-improvement' : 'poor');
          sendMetric('CLS', clsValue, rating, '');
        }
      }, { once: true, passive: true });
    } catch(e) {}

    // 4. First Contentful Paint (FCP)
    try {
      new PerformanceObserver(function(entryList) {
        var entries = entryList.getEntriesByName('first-contentful-paint');
        if (entries.length > 0) {
          var val = entries[0].startTime;
          var rating = val <= 1800 ? 'good' : (val <= 3000 ? 'needs-improvement' : 'poor');
          sendMetric('FCP', val, rating, '');
        }
      }).observe({ type: 'paint', buffered: true });
    } catch(e) {}
  })();
</script>
<script async src="https://www.googletagmanager.com/gtm.js?id=<?php echo htmlspecialchars($gaId, ENT_QUOTES, 'UTF-8'); ?>"></script>

<!-- Microsoft Clarity Heatmap & Session Analytics (Consent Mode v2 + Idle Load) -->
<script>
  window.clarity = window.clarity || function(){(window.clarity.q=window.clarity.q||[]).push(arguments);};
  (function() {
    var consentDecision = null;
    var prefs = null;
    try {
      consentDecision = localStorage.getItem('falhen_cookie_consent');
      var rawPrefs = localStorage.getItem('falhen_cookie_prefs');
      if (rawPrefs) prefs = JSON.parse(rawPrefs);
    } catch(e) {}

    var analyticsOk = (consentDecision === 'accepted') || (consentDecision === 'custom' && prefs && prefs.analytics === true);
    var adOk = (consentDecision === 'accepted') || (consentDecision === 'custom' && prefs && prefs.marketing === true);

    window.clarity('consentv2', {
      ad_Storage: adOk ? 'granted' : 'denied',
      analytics_Storage: analyticsOk ? 'granted' : 'denied'
    });

    var clarityLoaded = false;
    function loadClarityTag() {
      if (clarityLoaded) return;
      clarityLoaded = true;
      var s = document.createElement('script');
      s.async = true;
      s.src = 'https://www.clarity.ms/tag/<?php echo htmlspecialchars($clarityId, ENT_QUOTES, 'UTF-8'); ?>';
      var first = document.getElementsByTagName('script')[0];
      if (first && first.parentNode) {
        first.parentNode.insertBefore(s, first);
      } else {
        document.head.appendChild(s);
      }
    }

    window.falhenSyncClarityConsent = function(analyticsGranted, adGranted) {
      window.clarity('consentv2', {
        ad_Storage: adGranted ? 'granted' : 'denied',
        analytics_Storage: analyticsGranted ? 'granted' : 'denied'
      });
      if (analyticsGranted && !clarityLoaded) {
        loadClarityTag();
      }
    };

    if (analyticsOk) {
      if ('requestIdleCallback' in window) {
        window.requestIdleCallback(loadClarityTag, { timeout: 2500 });
      } else {
        window.addEventListener('DOMContentLoaded', function() { setTimeout(loadClarityTag, 600); }, { once: true });
      }
    }
  })();
</script>
