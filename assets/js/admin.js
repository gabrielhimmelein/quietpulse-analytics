/**
 * QuietPulse Analytics – Lightweight Admin UI interactions (zero deps).
 */
(function () {
  // 1. Expandable Visitor Journey rows.
  document.addEventListener('click', function (ev) {
    var row = ev.target.closest ? ev.target.closest('.qp-vis-row') : null;
    if (!row) return;
    if (ev.target.closest('a, button')) return;
    toggleJourney(row);
  });

  document.addEventListener('keydown', function (ev) {
    if ((ev.key === 'Enter' || ev.key === ' ') && ev.target.classList && ev.target.classList.contains('qp-vis-row')) {
      ev.preventDefault();
      toggleJourney(ev.target);
    }
  });

  function toggleJourney(row) {
    var next = row.nextElementSibling;
    if (!next || !next.classList.contains('qp-journey-row')) return;
    var isOpen = row.getAttribute('aria-expanded') === 'true';
    if (isOpen) {
      row.setAttribute('aria-expanded', 'false');
      next.hidden = true;
      return;
    }
    row.setAttribute('aria-expanded', 'true');
    next.hidden = false;

    var slot = next.querySelector('.qp-journey-slot');
    if (!slot || slot.dataset.loaded === '1') return;

    var vid = row.getAttribute('data-visitor-id');
    if (!vid || typeof quietpulseAdmin === 'undefined' || !quietpulseAdmin.ajaxUrl) return;

    var url = quietpulseAdmin.ajaxUrl + '?action=quietpulse_visitor_journey&nonce=' + encodeURIComponent(quietpulseAdmin.nonce) + '&visitor_id=' + encodeURIComponent(vid);
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res && res.success && res.data && res.data.html) {
          slot.innerHTML = res.data.html;
          slot.dataset.loaded = '1';
        } else {
          slot.textContent = 'Could not load journey.';
        }
      })
      .catch(function () {
        slot.textContent = 'Failed to load journey.';
      });
  }

  // 2. Interactive SVG chart: hover crosshair, single-day click & drag-to-select range.
  document.querySelectorAll('[data-qp-chart]').forEach(function (wrap) {
    var tip = wrap.querySelector('.qp-chart-tip');
    var svg = wrap.querySelector('.qp-chart-svg');
    var capture = wrap.querySelector('.qp-hover-capture');
    var brushRect = wrap.querySelector('.qp-brush-rect');
    var vLine = wrap.querySelector('.qp-hover-line');
    var dotReal = wrap.querySelector('.qp-hover-dot.is-real');
    var dotAll = wrap.querySelector('.qp-hover-dot.is-all');
    if (!tip || !svg || !capture) return;

    var points = [];
    try { points = JSON.parse(wrap.dataset.series || '[]'); } catch (e) { return; }
    if (!points.length) return;

    var viewW = parseFloat(wrap.dataset.w || '820');
    var visBaseUrl = wrap.dataset.visitorsUrl || '';

    var isDragging = false;
    var didDrag = false;
    var dragStartIdx = -1;
    var dragCurIdx = -1;
    var dragStartX = 0;

    function indexAtClientX(clientX) {
      var sr = svg.getBoundingClientRect();
      if (!sr.width) return 0;
      var svgX = ((clientX - sr.left) / sr.width) * viewW;
      var best = 0;
      var bestDist = Infinity;
      for (var i = 0; i < points.length; i++) {
        var dist = Math.abs(points[i].x - svgX);
        if (dist < bestDist) {
          bestDist = dist;
          best = i;
        }
      }
      return best;
    }

    function hideHover() {
      tip.hidden = true;
      if (vLine) vLine.setAttribute('hidden', '');
      if (dotReal) dotReal.setAttribute('hidden', '');
      if (dotAll) dotAll.setAttribute('hidden', '');
      if (brushRect && !isDragging) brushRect.setAttribute('hidden', '');
    }

    function placeTip(anchorSvgX) {
      var sr = svg.getBoundingClientRect();
      var wr = wrap.getBoundingClientRect();
      var anchorX = (sr.left - wr.left) + (anchorSvgX / viewW) * sr.width;
      var tipW = tip.offsetWidth || 190;
      var left = anchorX + 12;
      if (left + tipW > wr.width - 6) left = anchorX - tipW - 12;
      left = Math.max(6, Math.min(wr.width - tipW - 6, left));
      var top = (sr.top - wr.top) + 12;
      tip.style.left = Math.round(left) + 'px';
      tip.style.top = Math.round(top) + 'px';
    }

    function showSingleTip(idx) {
      var d = points[idx];
      if (brushRect) brushRect.setAttribute('hidden', '');
      if (vLine) {
        vLine.setAttribute('x1', d.x);
        vLine.setAttribute('x2', d.x);
        vLine.removeAttribute('hidden');
      }
      if (dotReal) {
        dotReal.setAttribute('cx', d.x);
        dotReal.setAttribute('cy', d.y_real);
        dotReal.removeAttribute('hidden');
      }
      if (dotAll) {
        dotAll.setAttribute('cx', d.x);
        dotAll.setAttribute('cy', d.y_all);
        dotAll.removeAttribute('hidden');
      }

      var html = '<strong>' + escapeHtml(d.date) + '</strong><br>'
        + 'Real: ' + d.real_vis + ' visitors (' + d.real_vw + ' views)<br>'
        + 'All: ' + d.all_vis + ' visitors (' + d.all_vw + ' views)';
      if (d.legacy === 1) {
        html += '<br><em>Legacy summary day</em>';
      }
      if (visBaseUrl) {
        html += '<br><span style="color:#93c5fd">Click to view visitors →</span>';
      }
      tip.innerHTML = html;
      tip.hidden = false;
      placeTip(d.x);
    }

    function showBrushTip(idxA, idxB) {
      var lo = Math.min(idxA, idxB);
      var hi = Math.max(idxA, idxB);
      var x1 = points[lo].x;
      var x2 = points[hi].x;
      if (vLine) vLine.setAttribute('hidden', '');
      if (dotReal) dotReal.setAttribute('hidden', '');
      if (dotAll) dotAll.setAttribute('hidden', '');
      if (brushRect) {
        brushRect.setAttribute('x', x1);
        brushRect.setAttribute('width', Math.max(4, x2 - x1));
        brushRect.removeAttribute('hidden');
      }
      var sumReal = 0, sumAll = 0, sumRvw = 0, sumAvw = 0;
      for (var i = lo; i <= hi; i++) {
        sumReal += points[i].real_vis;
        sumAll += points[i].all_vis;
        sumRvw += points[i].real_vw;
        sumAvw += points[i].all_vw;
      }
      tip.innerHTML = '<strong>' + escapeHtml(points[lo].date) + ' – ' + escapeHtml(points[hi].date) + '</strong><br>'
        + 'Real: ' + sumReal + ' visitors (' + sumRvw + ' views)<br>'
        + 'All: ' + sumAll + ' visitors (' + sumAvw + ' views)<br>'
        + '<span style="color:#93c5fd">Release to view visitors →</span>';
      tip.hidden = false;
      placeTip((x1 + x2) / 2);
    }

    function navigateRange(idxA, idxB) {
      if (!visBaseUrl) return;
      var lo = Math.min(idxA, idxB);
      var hi = Math.max(idxA, idxB);
      var sumReal = 0;
      for (var i = lo; i <= hi; i++) sumReal += points[i].real_vis;
      var sep = visBaseUrl.indexOf('?') === -1 ? '?' : '&';
      var filter = sumReal > 0 ? 'real' : 'all';
      var url = visBaseUrl + sep
        + 'from=' + encodeURIComponent(points[lo].date)
        + '&to=' + encodeURIComponent(points[hi].date)
        + '&filter=' + filter;
      window.location.href = url;
    }

    capture.addEventListener('mousedown', function (ev) {
      if (ev.button !== 0 || !visBaseUrl) return;
      isDragging = true;
      didDrag = false;
      dragStartX = ev.clientX;
      dragStartIdx = indexAtClientX(ev.clientX);
      dragCurIdx = dragStartIdx;
      ev.preventDefault();
    });

    capture.addEventListener('mousemove', function (ev) {
      var idx = indexAtClientX(ev.clientX);
      if (isDragging) {
        dragCurIdx = idx;
        if (Math.abs(ev.clientX - dragStartX) >= 8 && dragCurIdx !== dragStartIdx) {
          didDrag = true;
          showBrushTip(dragStartIdx, dragCurIdx);
          return;
        }
      }
      showSingleTip(idx);
    });

    window.addEventListener('mousemove', function (ev) {
      if (!isDragging) return;
      var idx = indexAtClientX(ev.clientX);
      dragCurIdx = idx;
      if (Math.abs(ev.clientX - dragStartX) >= 8 && dragCurIdx !== dragStartIdx) {
        didDrag = true;
        showBrushTip(dragStartIdx, dragCurIdx);
      }
    });

    window.addEventListener('mouseup', function () {
      if (!isDragging) return;
      var sIdx = dragStartIdx;
      var eIdx = didDrag ? dragCurIdx : dragStartIdx;
      isDragging = false;
      didDrag = false;
      if (brushRect) brushRect.setAttribute('hidden', '');
      navigateRange(sIdx, eIdx);
    });

    capture.addEventListener('mouseleave', function () {
      if (!isDragging) hideHover();
    });
    capture.addEventListener('touchstart', function (ev) {
      if (ev.touches && ev.touches[0]) showSingleTip(indexAtClientX(ev.touches[0].clientX));
    }, { passive: true });
    capture.addEventListener('touchmove', function (ev) {
      if (ev.touches && ev.touches[0]) showSingleTip(indexAtClientX(ev.touches[0].clientX));
    }, { passive: true });
    wrap.addEventListener('mouseleave', function () {
      if (!isDragging) hideHover();
    });
  });

  // 3. Category editor populate & reset.
  var formTitle = document.getElementById('qp-cat-form-title');
  var fId = document.getElementById('qp-cat-id');
  var fName = document.getElementById('qp-cat-name');
  var fChan = document.getElementById('qp-cat-channel');
  var fColor = document.getElementById('qp-cat-color');
  var fPrio = document.getElementById('qp-cat-priority');
  var fTags = document.getElementById('qp-cat-tags');
  var fRefs = document.getElementById('qp-cat-refs');
  var fReset = document.getElementById('qp-cat-reset');

  document.querySelectorAll('.qp-edit-cat').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!fId) return;
      fId.value = btn.dataset.id || '0';
      fName.value = btn.dataset.name || '';
      fChan.value = btn.dataset.channel || 'custom';
      fColor.value = btn.dataset.color || '#0f766e';
      fPrio.value = btn.dataset.priority || '50';
      fTags.value = btn.dataset.tags || '';
      fRefs.value = btn.dataset.refs || '';
      if (formTitle) formTitle.textContent = 'Edit Category: ' + (btn.dataset.name || '');
      fName.focus();
      document.getElementById('qp-cat-form').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  });

  if (fReset) {
    fReset.addEventListener('click', function () {
      if (!fId) return;
      fId.value = '0';
      fName.value = '';
      fChan.value = 'link_tag';
      fColor.value = '#0f766e';
      fPrio.value = '40';
      fTags.value = '';
      fRefs.value = '';
      if (formTitle) formTitle.textContent = 'Create Category Rule';
    });
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  // 4. Beginner-friendly Real Visitor Rule Builder.
  var builder = document.querySelector('[data-qp-rule-builder]');
  if (builder) {
    var toggleBtn = document.getElementById('qp-rule-toggle');
    var editorEl = document.getElementById('qp-rule-editor');
    var previewEl = document.getElementById('qp-rule-preview');
    var statusEl = document.getElementById('qp-preset-status');

    function setEditorOpen(open) {
      if (!editorEl || !toggleBtn) return;
      editorEl.hidden = !open;
      toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      var lbl = toggleBtn.querySelector('span');
      if (lbl) lbl.textContent = open ? 'Done Editing' : 'Edit Rule';
    }

    if (toggleBtn && editorEl) {
      toggleBtn.addEventListener('click', function () {
        setEditorOpen(editorEl.hidden);
      });
      if (window.location.hash === '#real-visitor-rule') {
        setEditorOpen(true);
      }
    }
    var presetBtns = builder.querySelectorAll('.qp-preset-card');
    var modeRadios = builder.querySelectorAll('input[name="qp[real_visitor_mode]"]');
    var cViews = builder.querySelector('[data-rule-check="views"]');
    var cDwell = builder.querySelector('[data-rule-check="dwell"]');
    var cScroll = builder.querySelector('[data-rule-check="scroll"]');
    var cEvents = builder.querySelector('[data-rule-check="events"]');
    var cBursts = builder.querySelector('[data-rule-check="bursts"]');
    var nViews = document.getElementById('qp-min-views');
    var nDwell = document.getElementById('qp-min-dwell');
    var nScroll = document.getElementById('qp-min-scroll');
    var nBurst = document.getElementById('qp-burst-limit');

    function setRangeForNumber(numInput) {
      var group = numInput.dataset.syncRange;
      if (!group) return;
      var range = builder.querySelector('input[type="range"][data-sync-target="' + numInput.id + '"]');
      if (!range) return;
      var val = parseInt(numInput.value, 10);
      if (isNaN(val)) return;
      var min = parseInt(range.min, 10);
      var max = parseInt(range.max, 10);
      range.value = String(Math.max(min, Math.min(max, val)));
    }

    function getMode() {
      var m = 'or';
      modeRadios.forEach(function (r) { if (r.checked) m = r.value; });
      return m;
    }

    function setMode(mode) {
      modeRadios.forEach(function (r) {
        r.checked = (r.value === mode);
        var card = r.closest('.qp-mode-card');
        if (card) card.classList.toggle('is-active', r.checked);
      });
    }

    function updateRowStates() {
      [['views', cViews], ['dwell', cDwell], ['scroll', cScroll], ['bursts', cBursts]].forEach(function (pair) {
        var row = builder.querySelector('[data-rule-row="' + pair[0] + '"]');
        if (row && pair[1]) row.classList.toggle('is-disabled', !pair[1].checked);
      });
    }

    function detectPreset() {
      var mode = getMode();
      var uv = cViews.checked;
      var ud = cDwell.checked;
      var us = cScroll.checked;
      var ue = cEvents.checked;
      var vv = parseInt(nViews.value, 10) || 1;
      var vd = parseInt(nDwell.value, 10) || 0;
      var vs = parseInt(nScroll.value, 10) || 0;
      var matched = 'custom';
      var matchedLabel = 'Custom Rule';

      presetBtns.forEach(function (btn) {
        var ds = btn.dataset;
        var ok = ds.presetMode === mode
          && (ds.presetUseViews === '1') === uv
          && (ds.presetUseDwell === '1') === ud
          && (ds.presetUseScroll === '1') === us
          && (ds.presetEvents === '1') === ue
          && (!uv || parseInt(ds.presetViews, 10) === vv)
          && (!ud || parseInt(ds.presetDwell, 10) === vd)
          && (!us || parseInt(ds.presetScroll, 10) === vs);
        btn.classList.toggle('is-active', ok);
        if (ok) {
          matched = ds.presetKey;
          matchedLabel = btn.querySelector('strong').textContent + ' Preset';
        }
      });

      if (statusEl) statusEl.textContent = matchedLabel;
      return matched;
    }

    function updatePreview() {
      updateRowStates();
      var parts = [];
      if (cViews.checked) parts.push((parseInt(nViews.value, 10) || 1) + '+ pages');
      if (cDwell.checked) parts.push((parseInt(nDwell.value, 10) || 1) + 's+ reading');
      if (cScroll.checked) parts.push((parseInt(nScroll.value, 10) || 5) + '%+ scroll');
      var glue = getMode() === 'and' ? ' AND ' : ' OR ';
      var txt = parts.length ? parts.join(glue) : 'All non-bot visitors';
      if (cEvents.checked) txt += ' (or action)';
      if (previewEl) previewEl.textContent = txt;
      detectPreset();
    }

    presetBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var ds = btn.dataset;
        setMode(ds.presetMode || 'or');
        cViews.checked = ds.presetUseViews === '1';
        nViews.value = ds.presetViews || '2';
        setRangeForNumber(nViews);
        cDwell.checked = ds.presetUseDwell === '1';
        nDwell.value = ds.presetDwell || '10';
        setRangeForNumber(nDwell);
        cScroll.checked = ds.presetUseScroll === '1';
        nScroll.value = ds.presetScroll || '25';
        setRangeForNumber(nScroll);
        cEvents.checked = ds.presetEvents === '1';
        updatePreview();
      });
    });

    modeRadios.forEach(function (r) {
      r.addEventListener('change', function () {
        setMode(r.value);
        updatePreview();
      });
    });

    builder.querySelectorAll('input[type="range"][data-sync-target]').forEach(function (range) {
      range.addEventListener('input', function () {
        var target = document.getElementById(range.dataset.syncTarget);
        if (target) {
          target.value = range.value;
          var key = target.dataset.syncRange;
          var chk = key ? builder.querySelector('[data-rule-check="' + key + '"]') : null;
          if (chk && !chk.checked) chk.checked = true;
        }
        updatePreview();
      });
    });

    [nViews, nDwell, nScroll, nBurst].forEach(function (num) {
      if (!num) return;
      num.addEventListener('input', function () {
        setRangeForNumber(num);
        updatePreview();
      });
    });

    [cViews, cDwell, cScroll, cEvents, cBursts].forEach(function (chk) {
      if (!chk) return;
      chk.addEventListener('change', updatePreview);
    });

    updatePreview();
  }

  // 5. Interactive SVG World Map (Deep Ocean Blue, Zoom/Pan, Region presets, linked sidebar hover).
  document.querySelectorAll('[data-qp-world-map]').forEach(function (wrap) {
    var stage = wrap.querySelector('.qp-map-stage');
    var svg = wrap.querySelector('.qp-world-svg');
    var tip = wrap.querySelector('.qp-map-tip');
    var maxEl = wrap.querySelector('[data-map-max]');
    var modeBtns = wrap.querySelectorAll('[data-map-mode]');
    var regionBtns = wrap.querySelectorAll('[data-map-region]');
    var zoomBtns = wrap.querySelectorAll('[data-map-zoom]');
    var countries = wrap.querySelectorAll('.qp-map-country');
    var dots = wrap.querySelectorAll('.qp-map-dot');
    var sidebarRows = wrap.querySelectorAll('.qp-map-table tbody tr[data-cc]');
    if (!stage || !svg || !tip || !countries.length) return;

    var REGIONS = {
      world: { x: 0, y: 0, w: 1000, h: 460 },
      europe: { x: 385, y: 20, w: 305, h: 140 },
      na: { x: 45, y: 18, w: 410, h: 189 },
      sa: { x: 60, y: 195, w: 533, h: 245 },
      asia: { x: 540, y: 88, w: 455, h: 209 }
    };
    var ASPECT = 0.46;
    var vb = { x: 0, y: 0, w: 1000, h: 460 };
    var isPanning = false;
    var wasPanning = false;
    var panStartX = 0;
    var panStartY = 0;
    var panStartVB = { x: 0, y: 0 };

    function fillFor(val, maxVal) {
      if (val <= 0 || maxVal <= 0) return '#eef2f6';
      var ratio = Math.sqrt(val / maxVal);
      if (ratio <= 0.22) return '#93c5fd';
      if (ratio <= 0.42) return '#60a5fa';
      if (ratio <= 0.64) return '#2563eb';
      if (ratio <= 0.84) return '#1d4ed8';
      return '#1e3a8a';
    }

    function setActiveRegion(name) {
      regionBtns.forEach(function (btn) {
        btn.classList.toggle('is-active', btn.dataset.mapRegion === name);
      });
    }

    function setViewBox(x, y, w) {
      var cw = Math.max(150, Math.min(1000, w));
      var ch = cw * ASPECT;
      var cx = Math.max(0, Math.min(1000 - cw, x));
      var cy = Math.max(0, Math.min(460 - ch, y));
      vb = { x: cx, y: cy, w: cw, h: ch };
      svg.setAttribute('viewBox', cx.toFixed(1) + ' ' + cy.toFixed(1) + ' ' + cw.toFixed(1) + ' ' + ch.toFixed(1));
      var r = Math.max(1.5, 4.5 * (cw / 1000));
      dots.forEach(function (d) { d.setAttribute('r', r.toFixed(2)); });
      stage.classList.toggle('is-zoomed', cw < 995);
    }

    function zoomBy(factor, pivotSvgX, pivotSvgY) {
      var px = typeof pivotSvgX === 'number' ? pivotSvgX : vb.x + vb.w / 2;
      var py = typeof pivotSvgY === 'number' ? pivotSvgY : vb.y + vb.h / 2;
      var nw = Math.max(150, Math.min(1000, vb.w * factor));
      var nh = nw * ASPECT;
      var ratioX = (px - vb.x) / vb.w;
      var ratioY = (py - vb.y) / vb.h;
      setViewBox(px - ratioX * nw, py - ratioY * nh, nw);
      setActiveRegion(nw >= 995 ? 'world' : '');
    }

    regionBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var key = btn.dataset.mapRegion || 'world';
        var r = REGIONS[key] || REGIONS.world;
        setViewBox(r.x, r.y, r.w);
        setActiveRegion(key);
        tip.hidden = true;
      });
    });

    zoomBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var act = btn.dataset.mapZoom;
        if (act === 'in') zoomBy(0.75);
        else if (act === 'out') zoomBy(1.33);
        else {
          setViewBox(0, 0, 1000);
          setActiveRegion('world');
        }
      });
    });

    stage.addEventListener('wheel', function (ev) {
      if (ev.target.closest && ev.target.closest('.qp-map-zoom-controls')) return;
      ev.preventDefault();
      var sr = svg.getBoundingClientRect();
      if (!sr.width) return;
      var px = vb.x + ((ev.clientX - sr.left) / sr.width) * vb.w;
      var py = vb.y + ((ev.clientY - sr.top) / sr.height) * vb.h;
      var unit = ev.deltaMode === 1 ? 16 : (ev.deltaMode === 2 ? 240 : 1);
      var dy = Math.max(-60, Math.min(60, ev.deltaY * unit));
      var sens = ev.ctrlKey ? 0.0045 : 0.0018;
      var factor = Math.exp(dy * sens);
      zoomBy(factor, px, py);
    }, { passive: false });

    stage.addEventListener('mousedown', function (ev) {
      if (ev.button !== 0 || vb.w >= 995) return;
      if (ev.target.closest && ev.target.closest('.qp-map-zoom-controls')) return;
      isPanning = true;
      wasPanning = false;
      panStartX = ev.clientX;
      panStartY = ev.clientY;
      panStartVB = { x: vb.x, y: vb.y };
      stage.classList.add('is-panning');
      tip.hidden = true;
    });

    window.addEventListener('mousemove', function (ev) {
      if (!isPanning) return;
      var dx = ev.clientX - panStartX;
      var dy = ev.clientY - panStartY;
      if (Math.hypot(dx, dy) > 5) wasPanning = true;
      var sr = svg.getBoundingClientRect();
      if (!sr.width || !sr.height) return;
      var sx = (dx / sr.width) * vb.w;
      var sy = (dy / sr.height) * vb.h;
      setViewBox(panStartVB.x - sx, panStartVB.y - sy, vb.w);
      setActiveRegion('');
    });

    window.addEventListener('mouseup', function () {
      if (!isPanning) return;
      isPanning = false;
      stage.classList.remove('is-panning');
      if (wasPanning) {
        setTimeout(function () { wasPanning = false; }, 0);
      }
    });

    function activeMode() {
      return wrap.dataset.mode === 'all' ? 'all' : 'real';
    }

    function applyMode(mode) {
      wrap.dataset.mode = mode;
      modeBtns.forEach(function (btn) {
        var on = btn.dataset.mapMode === mode;
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      var maxVal = 0;
      countries.forEach(function (el) {
        var v = parseInt(el.dataset[mode] || '0', 10);
        if (v > maxVal) maxVal = v;
      });
      if (maxEl) maxEl.textContent = maxVal + '+';
      countries.forEach(function (el) {
        var v = parseInt(el.dataset[mode] || '0', 10);
        el.setAttribute('fill', fillFor(v, maxVal));
        el.classList.toggle('has-data', v > 0);
        if (el.classList.contains('qp-map-dot')) {
          el.classList.toggle('is-empty', v <= 0);
        }
      });
    }

    modeBtns.forEach(function (btn) {
      btn.addEventListener('click', function () {
        applyMode(btn.dataset.mapMode === 'all' ? 'all' : 'real');
      });
    });

    function renderTipHtml(el) {
      var mode = activeMode();
      var name = el.dataset.name || el.dataset.cc || '';
      var cc = el.dataset.cc || '';
      var rv = parseInt(el.dataset.real || '0', 10);
      var av = parseInt(el.dataset.all || '0', 10);
      var count = mode === 'all' ? av : rv;
      var html = '<strong>' + escapeHtml(name) + ' <span style="opacity:.7">(' + escapeHtml(cc) + ')</span></strong><br>'
        + 'Real: ' + rv + ' visitors<br>'
        + 'All: ' + av + ' visitors';
      if (count > 0) {
        html += '<br><span style="color:#93c5fd">Click to view visitors →</span>';
      }
      return html;
    }

    function positionTip(mx, my) {
      var sr = stage.getBoundingClientRect();
      var tw = tip.offsetWidth || 165;
      var th = tip.offsetHeight || 62;
      var left = mx + 12;
      if (left + tw > sr.width - 6) left = mx - tw - 12;
      var top = my - th - 10;
      if (top < 6) top = my + 14;
      tip.style.left = Math.round(Math.max(6, Math.min(sr.width - tw - 6, left))) + 'px';
      tip.style.top = Math.round(Math.max(6, Math.min(sr.height - th - 6, top))) + 'px';
    }

    function showTip(el, ev) {
      if (isPanning) return;
      tip.innerHTML = renderTipHtml(el);
      tip.hidden = false;
      var sr = stage.getBoundingClientRect();
      positionTip(ev.clientX - sr.left, ev.clientY - sr.top);
    }

    countries.forEach(function (el) {
      el.addEventListener('mousemove', function (ev) { showTip(el, ev); });
      el.addEventListener('mouseenter', function (ev) { showTip(el, ev); });
      el.addEventListener('mouseleave', function () { tip.hidden = true; });
      el.addEventListener('click', function () {
        if (wasPanning) return;
        var mode = activeMode();
        var count = parseInt(el.dataset[mode] || '0', 10);
        if (count <= 0) return;
        var url = mode === 'all' ? el.dataset.urlAll : el.dataset.urlReal;
        if (url) window.location.href = url;
      });
    });

    // Linked hover between sidebar Top Countries rows and map shapes.
    sidebarRows.forEach(function (row) {
      var cc = row.dataset.cc;
      if (!cc) return;
      row.addEventListener('mouseenter', function () {
        row.classList.add('is-hovered');
        var targets = wrap.querySelectorAll('.qp-map-country[data-cc="' + cc + '"]');
        var anchor = null;
        targets.forEach(function (el) {
          el.classList.add('is-highlighted');
          if (!anchor) anchor = el;
        });
        if (anchor) {
          tip.innerHTML = renderTipHtml(anchor);
          tip.hidden = false;
          var er = anchor.getBoundingClientRect();
          var sr = stage.getBoundingClientRect();
          if (er.width > 0 || er.height > 0) {
            positionTip((er.left - sr.left) + er.width / 2, (er.top - sr.top) + er.height / 2);
          } else {
            positionTip(sr.width / 2, 24);
          }
        }
      });
      row.addEventListener('mouseleave', function () {
        row.classList.remove('is-hovered');
        wrap.querySelectorAll('.qp-map-country.is-highlighted').forEach(function (el) {
          el.classList.remove('is-highlighted');
        });
        tip.hidden = true;
      });
    });

    stage.addEventListener('mouseleave', function () { if (!isPanning) tip.hidden = true; });
    applyMode(activeMode());
  });

  // 6. Instant hover tooltip for Visitors by Channel stacked share bar.
  document.querySelectorAll('[data-qp-channel-bar]').forEach(function (wrap) {
    var tip = wrap.querySelector('.qp-channel-tip');
    var segs = wrap.querySelectorAll('.qp-channel-bar a[data-label]');
    if (!tip || !segs.length) return;

    function showSegTip(seg, ev) {
      var d = seg.dataset;
      tip.innerHTML = '<div class="qp-channel-tip-head">'
        + '<span class="qp-channel-tip-dot" style="background:' + escapeHtml(d.color || '#64748b') + '"></span>'
        + '<strong>' + escapeHtml(d.label || '') + '</strong>'
        + '<span class="qp-channel-tip-pct">' + escapeHtml(d.pct || '0') + '%</span>'
        + '</div>'
        + '<div>' + escapeHtml(d.real || '0') + ' real visitors (' + escapeHtml(d.all || '0') + ' all)</div>'
        + '<div style="color:#93c5fd">Click to view visitors →</div>';
      tip.hidden = false;

      var wr = wrap.getBoundingClientRect();
      var sr = seg.getBoundingClientRect();
      var anchorX = ev && typeof ev.clientX === 'number'
        ? (ev.clientX - wr.left)
        : (sr.left - wr.left) + (sr.width / 2);
      var tw = tip.offsetWidth || 180;
      var left = anchorX - (tw / 2);
      left = Math.max(0, Math.min(Math.max(0, wr.width - tw), left));
      tip.style.left = Math.round(left) + 'px';
      tip.style.top = Math.round((wr.height || 14) + 8) + 'px';
    }

    segs.forEach(function (seg) {
      seg.addEventListener('mouseenter', function (ev) { showSegTip(seg, ev); });
      seg.addEventListener('mousemove', function (ev) { showSegTip(seg, ev); });
      seg.addEventListener('mouseleave', function () { tip.hidden = true; });
      seg.addEventListener('focus', function () { showSegTip(seg, null); });
      seg.addEventListener('blur', function () { tip.hidden = true; });
    });

    wrap.addEventListener('mouseleave', function () { tip.hidden = true; });
  });

  // 7. Link Tag & UTM Builder (Sources -> Link Tags & Referrers).
  document.querySelectorAll('[data-qp-link-builder]').forEach(function (box) {
    var urlIn = document.getElementById('qp-lb-url');
    var paramSel = document.getElementById('qp-lb-param');
    var valIn = document.getElementById('qp-lb-value');
    var medIn = document.getElementById('qp-lb-medium');
    var campIn = document.getElementById('qp-lb-campaign');
    var outEl = document.getElementById('qp-lb-out');
    var matchEl = document.getElementById('qp-lb-match');
    var copyBtn = document.getElementById('qp-lb-copy');
    if (!urlIn || !paramSel || !valIn || !outEl) return;

    var homeUrl = box.dataset.home || window.location.origin + '/';
    var cats = [];
    try { cats = JSON.parse(box.dataset.cats || '[]'); } catch (e) {}

    function findMatch(val) {
      var lv = String(val || '').trim().toLowerCase();
      if (!lv) return null;
      for (var i = 0; i < cats.length; i++) {
        var tags = cats[i].tags || [];
        for (var j = 0; j < tags.length; j++) {
          var rule = String(tags[j] || '').toLowerCase();
          if (!rule) continue;
          if (rule.slice(-1) === '*' && lv.indexOf(rule.slice(0, -1)) === 0) return cats[i];
          if (lv === rule) return cats[i];
        }
      }
      return null;
    }

    function updateBuilder() {
      var rawUrl = (urlIn.value || '').trim() || homeUrl;
      var parsed;
      try {
        parsed = new URL(rawUrl, homeUrl);
      } catch (e) {
        outEl.textContent = rawUrl;
        if (matchEl) matchEl.textContent = 'Enter a valid target URL.';
        return;
      }
      var tagVal = (valIn.value || '').trim();
      var medVal = medIn ? (medIn.value || '').trim() : '';
      var campVal = campIn ? (campIn.value || '').trim() : '';

      if (tagVal) parsed.searchParams.set(paramSel.value || 'ref', tagVal);
      if (medVal) parsed.searchParams.set('utm_medium', medVal);
      if (campVal) parsed.searchParams.set('utm_campaign', campVal);

      outEl.textContent = parsed.toString();

      if (matchEl) {
        if (!tagVal) {
          matchEl.innerHTML = 'Enter a tag value to preview category match.';
        } else {
          var m = findMatch(tagVal);
          if (m) {
            matchEl.innerHTML = 'Matches category: <span class="qp-cat-badge" style="--qp-cat:' + escapeHtml(m.color || '#0f766e') + '">' + escapeHtml(m.name) + '</span>';
          } else {
            matchEl.innerHTML = 'Will auto-create category for <code>' + escapeHtml(tagVal) + '</code>.';
          }
        }
      }
    }

    [urlIn, paramSel, valIn, medIn, campIn].forEach(function (el) {
      if (!el) return;
      el.addEventListener('input', updateBuilder);
      el.addEventListener('change', updateBuilder);
    });

    box.querySelectorAll('.qp-lb-chip[data-lb-tag]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        valIn.value = chip.dataset.lbTag || '';
        updateBuilder();
        valIn.focus();
      });
    });

    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var text = outEl.textContent || '';
        var done = function () {
          var prev = copyBtn.textContent;
          copyBtn.textContent = 'Copied!';
          setTimeout(function () { copyBtn.textContent = prev || 'Copy Link'; }, 1600);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done).catch(function () {
            fallbackCopy(text);
            done();
          });
        } else {
          fallbackCopy(text);
          done();
        }
      });
    }

    function fallbackCopy(text) {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (e) {}
      document.body.removeChild(ta);
    }

    updateBuilder();
  });

  // 8. GeoIP provider toggle (show/hide MaxMind License Key input).
  var geoSel = document.getElementById('qp-geoip-provider');
  var mmRow = document.getElementById('qp-maxmind-key-row');
  if (geoSel && mmRow) {
    geoSel.addEventListener('change', function () {
      mmRow.hidden = geoSel.value !== 'maxmind';
    });
  }
})();
