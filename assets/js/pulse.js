/**
 * QuietPulse Analytics – Minimal cookieless frontend tracker.
 * Zero cookies, zero localStorage, < 3.5 KB minified.
 */
(function () {
  var cfg = window.quietpulseCfg;
  if (!cfg || !cfg.u) return;
  if (cfg.dnt && (navigator.doNotTrack === '1' || window.doNotTrack === '1')) return;

  var qs = location.search || '';
  if (qs && cfg.xp && cfg.xp.length) {
    var sp = new URLSearchParams(qs);
    for (var k = 0; k < cfg.xp.length; k++) {
      if (sp.has(cfg.xp[k])) return;
    }
  }

  var viewId = 0;
  var visitorId = 0;
  var viewSig = '';
  var threshold = cfg.d || 10;
  var activeMs = 0;
  var isVisible = document.visibilityState !== 'hidden';
  var startAt = Date.now();
  var milestoneDone = false;
  var hitSent = false;
  var delayTimer = 0;
  var pendingEvents = [];
  var maxScroll = 0;

  function dwellMs() {
    return activeMs + (isVisible ? Math.max(0, Date.now() - startAt) : 0);
  }

  function dwell() {
    return Math.round(dwellMs() / 1000);
  }

  function updateScroll() {
    var de = document.documentElement;
    var sh = Math.max(de.scrollHeight, document.body ? document.body.scrollHeight : 0);
    var wh = window.innerHeight || de.clientHeight || 0;
    var pct = sh <= wh ? 100 : Math.round(((window.scrollY || de.scrollTop || 0) + wh) / sh * 100);
    pct = Math.max(0, Math.min(100, pct));
    if (pct > maxScroll) maxScroll = pct;
  }

  function sendJson(endpoint, payload) {
    var url = cfg.u + endpoint;
    var body = JSON.stringify(payload);
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(url, new Blob([body], { type: 'application/json' }))) return;
    } catch (e) {}
    try {
      fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true, credentials: 'same-origin' });
    } catch (e) {}
  }

  function sendPing() {
    if (!viewId) return;
    updateScroll();
    var sec = dwell();
    if (sec <= 0 && maxScroll <= 0) return;
    sendJson('ping', { v: viewId, u: visitorId, s: viewSig, d: sec, sc: maxScroll });
  }

  function sendEvent(type, label, target) {
    if (!viewId) {
      if (cfg.sz) {
        pendingEvents.push([type, label, target]);
        ensureHit();
      }
      return;
    }
    sendJson('event', { v: viewId, u: visitorId, s: viewSig, et: type, l: label || '', tg: target || '', p: location.pathname });
  }

  function scheduleMilestone() {
    if (threshold <= 0) return;
    setTimeout(function () {
      if (!milestoneDone && dwell() >= threshold) {
        milestoneDone = true;
        sendPing();
      } else if (!milestoneDone) {
        scheduleMilestone();
      }
    }, Math.max(200, (threshold + 1) * 1000 - dwellMs()));
  }

  function initHit() {
    if (hitSent) return;
    hitSent = true;
    if (delayTimer) {
      clearTimeout(delayTimer);
      delayTimer = 0;
    }
    updateScroll();
    var payload = {
      i: cfg.i || 0,
      t: cfg.t || 'other',
      s: cfg.s || '',
      p: location.pathname || '/',
      q: qs,
      r: document.referrer || ''
    };
    if (cfg.sz) {
      payload.d = Math.max(1, dwell());
      payload.sc = maxScroll;
    }
    fetch(cfg.u + 'hit', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
      keepalive: true,
      credentials: 'same-origin'
    })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (data) {
        if (!data || !data.ok || !data.v) return;
        viewId = data.v;
        visitorId = data.u;
        viewSig = data.s;
        if (typeof data.t === 'number') threshold = data.t;
        if (pendingEvents.length) {
          var queue = pendingEvents.slice();
          pendingEvents.length = 0;
          for (var i = 0; i < queue.length; i++) sendEvent(queue[i][0], queue[i][1], queue[i][2]);
        }
        scheduleMilestone();
      })
      .catch(function () {});
  }

  function ensureHit() {
    if (hitSent) return;
    if (!cfg.sz || dwellMs() >= 1000 || pendingEvents.length > 0 || (window.scrollY || document.documentElement.scrollTop || 0) > 0) {
      initHit();
      return;
    }
    if (!isVisible || delayTimer) return;
    delayTimer = setTimeout(function () {
      delayTimer = 0;
      if (isVisible && dwellMs() >= 1000) initHit();
      else ensureHit();
    }, Math.max(50, 1000 - dwellMs()));
  }

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') {
      if (delayTimer) {
        clearTimeout(delayTimer);
        delayTimer = 0;
      }
      if (isVisible) {
        activeMs += Math.max(0, Date.now() - startAt);
        isVisible = false;
      }
      sendPing();
    } else {
      isVisible = true;
      startAt = Date.now();
      if (!hitSent && cfg.sz) ensureHit();
    }
  });

  window.addEventListener('pagehide', function () {
    if (isVisible) {
      activeMs += Math.max(0, Date.now() - startAt);
      isVisible = false;
    }
    sendPing();
  });

  window.addEventListener('scroll', function () {
    updateScroll();
    if (!hitSent && cfg.sz && (window.scrollY || document.documentElement.scrollTop || 0) > 0) initHit();
  }, { passive: true });

  if (cfg.o || cfg.dl) {
    document.addEventListener('click', function (ev) {
      var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
      if (!a) return;
      var href = a.getAttribute('href') || '';
      if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
      var parsed;
      try { parsed = new URL(a.href, location.href); } catch (e) { return; }
      var path = parsed.pathname || '';
      if (cfg.dl && /\.(pdf|zip|docx?|xlsx?|pptx?|csv|tar\.gz|tgz)$/i.test(path)) {
        sendEvent('download', path.split('/').pop(), parsed.href);
        return;
      }
      var siteHost = (cfg.h || location.hostname).replace(/^www\./, '').toLowerCase();
      var linkHost = (parsed.hostname || '').replace(/^www\./, '').toLowerCase();
      if (cfg.o && linkHost && linkHost !== siteHost && /^https?:$/i.test(parsed.protocol)) {
        sendEvent('outbound', linkHost, parsed.href);
      }
    }, { capture: true, passive: true });
  }

  if (cfg.cf) {
    var recentForms = {};
    function emitForm(type, label) {
      var now = Date.now();
      if (recentForms[label] && now - recentForms[label] < 3000) return;
      recentForms[label] = now;
      sendEvent(type, label, location.href);
    }

    document.addEventListener('wpcf7mailsent', function (ev) {
      var fid = ev && ev.detail && ev.detail.contactFormId ? 'CF7 #' + ev.detail.contactFormId : 'Contact Form 7';
      emitForm('cf7_submit', fid);
    });

    document.addEventListener('fluentform_submission_success', function (ev) {
      var fid = ev && ev.detail && ev.detail.formId ? 'Fluent Forms #' + ev.detail.formId : 'Fluent Forms';
      emitForm('form_submit', fid);
    });

    document.addEventListener('submit', function (ev) {
      var f = ev.target;
      if (!f || f.tagName !== 'FORM') return;
      var cls = String(f.className || '');
      if (f.closest && f.closest('#wpadminbar, .wpcf7, .frm-fluent-form')) return;
      if (f.getAttribute('role') === 'search' || f.id === 'commentform' || f.id === 'loginform' || f.querySelector('input[name="s"]')) return;

      var label = '';
      if (cls.indexOf('wpforms-form') !== -1) label = f.dataset && f.dataset.formid ? 'WPForms #' + f.dataset.formid : 'WPForms';
      else if (f.closest && f.closest('.gform_wrapper')) label = 'Gravity Forms';
      else if (f.closest && f.closest('.nf-form-cont')) label = 'Ninja Forms';
      else if (cls.indexOf('et_pb_contact_form') !== -1) label = 'Divi Contact Form';
      else if ((f.method || '').toLowerCase() === 'post' && f.querySelector('input[type="email"], textarea')) {
        label = f.getAttribute('aria-label') || f.id || 'Contact Form';
      }
      if (label) emitForm('form_submit', label);
    }, true);
  }

  ensureHit();
})();
