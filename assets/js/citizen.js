/* citizen.js — published route map and "find my nearest stop" */
(function () {
  'use strict';
  var data = SW.pageData();
  var m = SW.map('citizenMap');
  if (!m || !data.depot) return;

  var bounds = [[data.depot.lat, data.depot.lng]];
  var stops = data.stops || [];
  var markers = {};

  if (data.geometry && data.geometry.length) {
    L.polyline(data.geometry, { color: '#f26b1d', weight: 5, opacity: 0.8 }).addTo(m);
  } else if (stops.length) {
    var line = [[data.depot.lat, data.depot.lng]];
    stops.forEach(function (s) { line.push([s.lat, s.lng]); });
    line.push([data.depot.lat, data.depot.lng]);
    L.polyline(line, { color: '#f26b1d', weight: 4, opacity: 0.7, dashArray: '2 8' }).addTo(m);
  }

  L.marker([data.depot.lat, data.depot.lng], { icon: SW.depotIcon(false) })
    .bindPopup('<b>Depot</b><br>' + SW.esc(data.depot.name)).addTo(m);

  stops.forEach(function (s) {
    var mk = L.marker([s.lat, s.lng], { icon: SW.numIcon(s.n, SW.TRIP[(s.trip - 1) % SW.TRIP.length]) })
      .bindPopup('<b>Stop ' + s.n + ': ' + SW.esc(s.name) + '</b>' + (s.eta ? '<br>Estimated pickup ~' + SW.esc(s.eta) : ''))
      .addTo(m);
    markers[s.n] = mk;
    bounds.push([s.lat, s.lng]);
  });
  (data.points || []).forEach(function (p) {
    SW.dot(p.lat, p.lng, p.type).bindPopup(SW.esc(p.name)).addTo(m);
    bounds.push([p.lat, p.lng]);
  });
  m.fitBounds(bounds, { padding: [28, 28] });

  // Clicking a stop in the list opens it on the map
  document.querySelectorAll('#stopList li').forEach(function (li) {
    li.addEventListener('click', function () {
      var mk = markers[li.dataset.stop];
      if (mk) { m.setView(mk.getLatLng(), 17); mk.openPopup(); }
    });
  });

  // Nearest stop to a clicked point or the user's location
  var box = document.getElementById('nearest');
  var me = null;
  function nearest(lat, lng) {
    var list = stops.length ? stops : (data.points || []).map(function (p, i) { return { n: i + 1, name: p.name, lat: p.lat, lng: p.lng }; });
    if (!list.length) return;
    var best = null, bestKm = Infinity;
    list.forEach(function (s) {
      var km = haversine(lat, lng, s.lat, s.lng);
      if (km < bestKm) { best = s; bestKm = km; }
    });
    if (me) me.setLatLng([lat, lng]); else me = L.marker([lat, lng], { icon: SW.pinIcon() }).addTo(m);
    var walk = Math.max(1, Math.round(bestKm * 1000 / 80));   // ~80 m per minute walking
    box.innerHTML = 'Nearest stop: <b>' + (stops.length ? 'Stop ' + best.n + ', ' : '') + SW.esc(best.name) + '</b> · ' +
      Math.round(bestKm * 1000) + ' m away (about ' + walk + ' min walk)' + (best.eta ? ' · pickup ~' + SW.esc(best.eta) : '');
    box.classList.add('found');
    if (markers[best.n]) markers[best.n].openPopup();
    document.querySelectorAll('#stopList li').forEach(function (li) { li.classList.toggle('hit', +li.dataset.stop === best.n); });
  }
  function haversine(aLat, aLng, bLat, bLng) {
    var R = 6371, r = Math.PI / 180, dLat = (bLat - aLat) * r, dLng = (bLng - aLng) * r;
    var h = Math.pow(Math.sin(dLat / 2), 2) + Math.cos(aLat * r) * Math.cos(bLat * r) * Math.pow(Math.sin(dLng / 2), 2);
    return 2 * R * Math.asin(Math.sqrt(h));
  }
  m.on('click', function (e) { nearest(e.latlng.lat, e.latlng.lng); });

  var btn = document.getElementById('locateBtn');
  if (btn) {
    btn.addEventListener('click', function () {
      if (!navigator.geolocation) { box.textContent = 'Location is not available in this browser. Tap the map instead.'; return; }
      box.textContent = 'Finding your location…';
      navigator.geolocation.getCurrentPosition(function (pos) {
        nearest(pos.coords.latitude, pos.coords.longitude);
        m.setView([pos.coords.latitude, pos.coords.longitude], 16);
      }, function () {
        box.textContent = 'Could not get your location. Tap the map where you live instead.';
      }, { timeout: 10000 });
    });
  }
})();
