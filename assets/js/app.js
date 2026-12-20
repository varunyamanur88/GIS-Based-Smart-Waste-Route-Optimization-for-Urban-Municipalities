/*
 * app.js — shared front-end code
 *  - SW: small map helpers used by every page with a Leaflet map
 *  - delete confirmation box, table search, mobile menu, map picker for lat/lng fields
 */
var SW = (function () {
  'use strict';
  var CENTER = [12.926, 77.588];          // Jayanagar, Bengaluru (sample data area)
  var WASTE = { Wet: '#2e8b3e', Dry: '#1e63c6', Mixed: '#6b7470', Bulk: '#a0522d' };
  var TRIP = ['#f26b1d', '#7b3fb5', '#0f8b8d', '#c2185b', '#5d7d1a'];

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function pageData() {
    var el = document.getElementById('page-data');
    if (!el) return {};
    try { return JSON.parse(el.textContent); } catch (e) { return {}; }
  }

  // Create a Leaflet map with OpenStreetMap tiles
  function map(elOrId) {
    var el = typeof elOrId === 'string' ? document.getElementById(elOrId) : elOrId;
    if (!el) return null;
    if (!window.L) {
      el.classList.add('map-off');
      el.textContent = 'The map library did not load.';
      return null;
    }
    var m = L.map(el, { scrollWheelZoom: false }).setView(CENTER, 15);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(m);
    m.once('focus', function () { m.scrollWheelZoom.enable(); });
    return m;
  }

  function depotIcon(faded) {
    return L.divIcon({ className: 'mk-depot' + (faded ? ' faded' : ''), html: '<span>D</span>', iconSize: [26, 26], iconAnchor: [13, 13] });
  }
  function numIcon(n, color) {
    return L.divIcon({ className: 'mk-num', html: '<span style="background:' + color + '">' + n + '</span>', iconSize: [26, 26], iconAnchor: [13, 13] });
  }
  function pinIcon() {
    return L.divIcon({ className: 'mk-pin', html: '<span></span>', iconSize: [26, 26], iconAnchor: [13, 26] });
  }
  function dot(lat, lng, type, r) {
    return L.circleMarker([lat, lng], { radius: r || 7, weight: 2, color: '#fff', fillColor: WASTE[type] || '#6b7470', fillOpacity: 1 });
  }

  return { esc: esc, pageData: pageData, map: map, depotIcon: depotIcon, numIcon: numIcon, pinIcon: pinIcon,
    dot: dot, WASTE: WASTE, TRIP: TRIP };
})();

(function () {
  'use strict';

  /* ---------- delete confirmation ---------- */
  var dlg = document.getElementById('confirmDialog');
  var pending = null;
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.classList || !f.classList.contains('js-confirm') || f.dataset.confirmed === '1') return;
    e.preventDefault();
    if (!dlg || typeof dlg.showModal !== 'function') {
      if (window.confirm(f.dataset.confirm)) { f.dataset.confirmed = '1'; f.submit(); }
      return;
    }
    pending = f;
    dlg.querySelector('.dialog-msg').textContent = f.dataset.confirm;
    dlg.returnValue = '';
    dlg.showModal();
  });
  if (dlg) {
    dlg.addEventListener('close', function () {
      if (dlg.returnValue === 'ok' && pending) { pending.dataset.confirmed = '1'; pending.submit(); }
      pending = null;
    });
  }

  /* ---------- table search ---------- */
  document.querySelectorAll('[data-filter]').forEach(function (input) {
    var table = document.getElementById(input.dataset.filter);
    if (!table) return;
    var rows = Array.prototype.slice.call(table.tBodies[0].rows);
    var count = document.querySelector('[data-count-for="' + input.dataset.filter + '"]');
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase(), shown = 0;
      rows.forEach(function (r) {
        var hit = !q || r.textContent.toLowerCase().indexOf(q) > -1;
        r.hidden = !hit;
        if (hit) shown++;
      });
      if (count) count.textContent = q ? shown + ' of ' + rows.length : rows.length;
    });
  });

  /* ---------- mobile menu ---------- */
  document.querySelectorAll('[data-open-sidebar]').forEach(function (b) {
    b.addEventListener('click', function () { document.body.classList.add('nav-open'); });
  });
  document.querySelectorAll('[data-close-sidebar]').forEach(function (b) {
    b.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
  });

  /* ---------- map picker: click the map to fill latitude / longitude ---------- */
  document.querySelectorAll('.map-picker').forEach(function (el) {
    var latIn = document.querySelector(el.dataset.lat);
    var lngIn = document.querySelector(el.dataset.lng);
    var m = SW.map(el);
    if (!m || !latIn || !lngIn) return;

    var ctx = SW.pageData();
    var bounds = [];
    (ctx.points || []).forEach(function (p) {
      L.circleMarker([p.lat, p.lng], { radius: 5, weight: 1.5, color: '#fff', fillColor: '#8a958f', fillOpacity: 0.9 })
        .bindTooltip(SW.esc(p.label)).addTo(m);
      bounds.push([p.lat, p.lng]);
    });
    (ctx.depots || []).forEach(function (d) {
      L.marker([d.lat, d.lng], { icon: SW.depotIcon(true), interactive: true }).bindTooltip(SW.esc(d.label)).addTo(m);
      bounds.push([d.lat, d.lng]);
    });

    var marker = null;
    function place(lat, lng) {
      if (marker) { marker.setLatLng([lat, lng]); return; }
      marker = L.marker([lat, lng], { icon: el.dataset.kind === 'depot' ? SW.depotIcon(false) : SW.pinIcon(), draggable: true, zIndexOffset: 1000 }).addTo(m);
      marker.on('dragend', function () {
        var p = marker.getLatLng();
        latIn.value = p.lat.toFixed(6);
        lngIn.value = p.lng.toFixed(6);
      });
    }
    function current() {
      var lat = parseFloat(latIn.value), lng = parseFloat(lngIn.value);
      return isFinite(lat) && isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? [lat, lng] : null;
    }

    var c = current();
    if (c) { place(c[0], c[1]); m.setView(c, 16); }
    else if (bounds.length) m.fitBounds(bounds, { padding: [24, 24] });

    m.on('click', function (e) {
      latIn.value = e.latlng.lat.toFixed(6);
      lngIn.value = e.latlng.lng.toFixed(6);
      place(e.latlng.lat, e.latlng.lng);
    });
    [latIn, lngIn].forEach(function (inp) {
      inp.addEventListener('change', function () {
        var p = current();
        if (p) { place(p[0], p[1]); m.panTo(p); }
      });
    });
  });
})();
