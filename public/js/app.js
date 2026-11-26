/* WardWatch frontend — vanilla JS, no build step.
   Reveal-on-scroll, count-up stats, slider, leaderboard bars,
   report-form steps + photo preview + Leaflet pin picker,
   homepage + issue-page maps, per-issue translation. */
(function () {
  'use strict';

  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var csrf = document.querySelector('meta[name="csrf-token"]');
  var csrfToken = csrf ? csrf.getAttribute('content') : '';

  /* ---------- Reveal on scroll ---------- */
  var revealEls = document.querySelectorAll('.reveal');
  if (reduceMotion || !('IntersectionObserver' in window)) {
    revealEls.forEach(function (el) { el.classList.add('is-visible'); });
  } else {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });
    revealEls.forEach(function (el) { io.observe(el); });
  }

  /* ---------- Count-up stats ---------- */
  function animateCount(el) {
    var target = parseFloat(el.getAttribute('data-count-up') || '0');
    var decimals = parseInt(el.getAttribute('data-decimals') || '0', 10);
    if (reduceMotion) { el.textContent = target.toFixed(decimals); return; }
    var start = null;
    var dur = 1100;
    function frame(ts) {
      if (!start) start = ts;
      var p = Math.min((ts - start) / dur, 1);
      var eased = 1 - Math.pow(1 - p, 3);
      el.textContent = (target * eased).toFixed(decimals);
      if (p < 1) requestAnimationFrame(frame);
    }
    requestAnimationFrame(frame);
  }
  document.querySelectorAll('[data-count-up]').forEach(animateCount);

  /* ---------- Leaderboard bars ---------- */
  document.querySelectorAll('.lb-bar > span').forEach(function (bar) {
    var w = bar.getAttribute('data-width') || '0';
    requestAnimationFrame(function () { bar.style.width = w + '%'; });
  });

  /* ---------- Slider ---------- */
  document.querySelectorAll('[data-slider]').forEach(function (slider) {
    var track = slider.querySelector('.slider-track');
    var cards = track ? track.children.length : 0;
    if (!track || cards < 2) return;
    var dotsWrap = slider.querySelector('.slider-dots');
    var prev = slider.querySelector('.slider-btn.prev');
    var next = slider.querySelector('.slider-btn.next');
    var step = function () {
      var card = track.querySelector(':scope > *');
      return card ? card.getBoundingClientRect().width + 16 : 320;
    };
    var updateDots = function () {
      if (!dotsWrap) return;
      var idx = Math.round(track.scrollLeft / step());
      dotsWrap.querySelectorAll('button').forEach(function (b, i) {
        b.classList.toggle('active', i === idx);
      });
    };
    if (dotsWrap) {
      for (var i = 0; i < cards; i++) {
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.setAttribute('aria-label', 'Go to slide ' + (i + 1));
        if (i === 0) dot.classList.add('active');
        (function (n) {
          dot.addEventListener('click', function () {
            track.scrollTo({ left: n * step(), behavior: reduceMotion ? 'auto' : 'smooth' });
          });
        })(i);
        dotsWrap.appendChild(dot);
      }
      track.addEventListener('scroll', updateDots, { passive: true });
    }
    if (prev) prev.addEventListener('click', function () { track.scrollBy({ left: -step(), behavior: reduceMotion ? 'auto' : 'smooth' }); });
    if (next) next.addEventListener('click', function () { track.scrollBy({ left: step(), behavior: reduceMotion ? 'auto' : 'smooth' }); });
  });

  /* ---------- Leaflet maps ---------- */
  function leafletReady() { return typeof window.L !== 'undefined'; }
  function baseMap(el, lat, lng, zoom) {
    var map = window.L.map(el).setView([lat, lng], zoom);
    window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(map);
    return map;
  }

  var homeMapEl = document.getElementById('home-map');
  if (homeMapEl && leafletReady()) {
    var issues = [];
    try { issues = JSON.parse(homeMapEl.getAttribute('data-issues') || '[]'); } catch (e) { issues = []; }
    var map = baseMap(homeMapEl, 19.116, 72.867, 13);
    var markers = [];
    issues.forEach(function (iss) {
      var m = window.L.marker([iss.latitude, iss.longitude]).addTo(map);
      m.bindPopup('<strong><a href="' + iss.url + '">' + escapeHtml(iss.title) + '</a></strong><br>' + escapeHtml(iss.category) + ' · ' + escapeHtml(iss.status));
      markers.push(m);
    });
    if (markers.length > 1) {
      var group = new window.L.featureGroup(markers);
      map.fitBounds(group.getBounds().pad(0.15));
    } else if (markers.length === 1) {
      map.setView([issues[0].latitude, issues[0].longitude], 14);
    }
  }

  var issueMapEl = document.getElementById('issue-map');
  if (issueMapEl && leafletReady()) {
    var lat = parseFloat(issueMapEl.getAttribute('data-lat') || '');
    var lng = parseFloat(issueMapEl.getAttribute('data-lng') || '');
    if (!isNaN(lat) && !isNaN(lng)) {
      var imap = baseMap(issueMapEl, lat, lng, 15);
      window.L.marker([lat, lng]).addTo(imap);
    } else {
      issueMapEl.style.display = 'none';
    }
  }

  /* ---------- Report form: steps, preview, pin picker ---------- */
  var form = document.getElementById('report-form');
  if (form) {
    var steps = Array.prototype.slice.call(form.querySelectorAll('.form-step'));
    var dots = Array.prototype.slice.call(document.querySelectorAll('#report-progress .step-dot'));
    var current = 0;
    var latInput = document.getElementById('latitude');
    var lngInput = document.getElementById('longitude');

    function showStep(n) {
      current = Math.max(0, Math.min(n, steps.length - 1));
      steps.forEach(function (s, i) { s.classList.toggle('active', i === current); });
      dots.forEach(function (d, i) {
        d.classList.toggle('on', i === current);
        d.classList.toggle('done', i < current);
      });
      var label = document.getElementById('step-label');
      if (label) label.textContent = steps[current].getAttribute('data-label') || '';
      window.scrollTo({ top: form.offsetTop - 80, behavior: reduceMotion ? 'auto' : 'smooth' });
    }

    form.querySelectorAll('[data-next]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!validateStep(current)) return;
        showStep(current + 1);
        if (current === 1) initReportMap();
      });
    });
    form.querySelectorAll('[data-prev]').forEach(function (btn) {
      btn.addEventListener('click', function () { showStep(current - 1); });
    });

    function validateStep(n) {
      if (n === 0) {
        var photo = document.getElementById('photo');
        if (photo && !photo.files.length) {
          alert(photo.getAttribute('data-required-msg') || 'Please choose a photo first.');
          return false;
        }
      }
      if (n === 1) {
        var required = ['category', 'location_text', 'description', 'ward_id'];
        for (var i = 0; i < required.length; i++) {
          var f = document.getElementById(required[i]);
          if (f && !String(f.value || '').trim()) {
            f.focus();
            return false;
          }
        }
      }
      return true;
    }

    // Photo preview
    var photoInput = document.getElementById('photo');
    var preview = document.getElementById('photo-preview');
    var previewImg = preview ? preview.querySelector('img') : null;
    if (photoInput && preview && previewImg) {
      photoInput.addEventListener('change', function () {
        var file = photoInput.files && photoInput.files[0];
        if (!file) { preview.hidden = true; return; }
        var reader = new FileReader();
        reader.onload = function (e) { previewImg.src = e.target.result; preview.hidden = false; };
        reader.readAsDataURL(file);
      });
    }

    // Description character counter
    var desc = document.getElementById('description');
    var counter = document.getElementById('desc-count');
    if (desc && counter) {
      var updateCount = function () {
        counter.textContent = (280 - desc.value.length) + ' ' + (counter.getAttribute('data-suffix') || 'characters left');
      };
      desc.addEventListener('input', updateCount);
      updateCount();
    }

    // Review step summary
    var reviewBtn = form.querySelector('[data-review]');
    if (reviewBtn) {
      reviewBtn.addEventListener('click', function () {
        var set = function (id, val) { var el = document.getElementById(id); if (el) el.textContent = val || '—'; };
        set('review-category', document.getElementById('category').value);
        set('review-location', document.getElementById('location_text').value);
        set('review-description', document.getElementById('description').value);
        var wardSel = document.getElementById('ward_id');
        set('review-ward', wardSel ? wardSel.options[wardSel.selectedIndex].text : '');
        var lat = latInput ? latInput.value : '';
        var lng = lngInput ? lngInput.value : '';
        set('review-pin', lat && lng ? lat + ', ' + lng : '—');
        var rImg = document.getElementById('review-photo');
        if (rImg && previewImg && previewImg.src) { rImg.src = previewImg.src; rImg.hidden = false; }
      });
    }

    // Leaflet pin picker (lazy: only when step 2 opens)
    var reportMapEl = document.getElementById('report-map');
    var reportMapInit = false;
    var marker = null;
    function initReportMap() {
      if (reportMapInit || !reportMapEl || !leafletReady()) return;
      reportMapInit = true;
      var startLat = parseFloat(latInput && latInput.value) || 19.116;
      var startLng = parseFloat(lngInput && lngInput.value) || 72.867;
      var rmap = baseMap(reportMapEl, startLat, startLng, 14);
      if (latInput && latInput.value && lngInput && lngInput.value) {
        marker = window.L.marker([startLat, startLng]).addTo(rmap);
      }
      rmap.on('click', function (e) {
        if (marker) marker.setLatLng(e.latlng);
        else marker = window.L.marker(e.latlng).addTo(rmap);
        if (latInput) latInput.value = e.latlng.lat.toFixed(7);
        if (lngInput) lngInput.value = e.latlng.lng.toFixed(7);
      });
      setTimeout(function () { rmap.invalidateSize(); }, 100);
    }

    showStep(0);
  }

  /* ---------- Per-issue translation ---------- */
  var translateBtn = document.getElementById('translate-btn');
  var descEl = document.getElementById('issue-description');
  if (translateBtn && descEl) {
    var originalText = descEl.textContent.trim();
    var translated = false;
    var note = document.getElementById('translate-note');
    translateBtn.addEventListener('click', function () {
      if (translated) {
        descEl.textContent = originalText;
        translated = false;
        translateBtn.textContent = translateBtn.getAttribute('data-label-translate') || 'Translate';
        if (note) note.textContent = '';
        return;
      }
      var langSel = document.getElementById('translate-lang');
      var target = langSel ? langSel.value : 'hi';
      translateBtn.disabled = true;
      fetch('/api/translate', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        body: JSON.stringify({ text: originalText, target_lang: target })
      })
        .then(function (res) { if (!res.ok) throw new Error('translate failed'); return res.json(); })
        .then(function (data) {
          var text = data.translated_text || data.translation || data.text;
          if (!text) throw new Error('empty translation');
          descEl.textContent = text;
          translated = true;
          translateBtn.textContent = translateBtn.getAttribute('data-label-original') || 'Show original';
          if (note) note.textContent = '';
        })
        .catch(function () {
          if (note) note.textContent = note.getAttribute('data-fallback') || 'Translation needs the AI key';
        })
        .finally(function () { translateBtn.disabled = false; });
    });
  }

  /* ---------- Copy grievance text ---------- */
  var copyBtn = document.getElementById('copy-grievance');
  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      var text = document.getElementById('grievance-text');
      if (!text) return;
      var done = function () {
        copyBtn.textContent = copyBtn.getAttribute('data-copied') || 'Copied';
        setTimeout(function () { copyBtn.textContent = copyBtn.getAttribute('data-label') || 'Copy grievance text'; }, 2000);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text.textContent).then(done, done);
      } else {
        var range = document.createRange();
        range.selectNodeContents(text);
        var sel = window.getSelection();
        sel.removeAllRanges(); sel.addRange(range);
        try { document.execCommand('copy'); } catch (e) {}
        sel.removeAllRanges();
        done();
      }
    });
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }
})();
