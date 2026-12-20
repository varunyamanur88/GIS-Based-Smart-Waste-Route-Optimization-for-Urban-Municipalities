/*
 * optimizer.js — Route optimizer page (routes.php)
 * Reads wards, points and vehicles from the page, runs RouteOpt (route.js),
 * draws both routes on the map, and fills the hidden form that PHP saves.
 */
(function () {
  'use strict';
  var data = SW.pageData();
  var $ = function (id) { return document.getElementById(id); };
  var form = $('optForm'), wardSel = $('optWard'), vehSel = $('optVehicle'), btn = $('optBtn');
  var statusEl = $('optStatus'), resultEl = $('optResult'), compareBody = $('compareBody'), noteEl = $('optNote');
  var saveForm = $('saveForm'), stopsCard = $('stopsCard'), stopsBody = $('stopsBody'), stopsMeta = $('stopsMeta');
  var map = SW.map('optMap');
  var layer = map ? L.layerGroup().addTo(map) : null;

  function find(list, key, id) { return list.filter(function (x) { return +x[key] === +id; })[0]; }
  function wardPoints(wardId) {
    return data.points.filter(function (p) { return +p.ward_id === +wardId; })
      .sort(function (a, b) { return a.existing_seq - b.existing_seq || a.point_id - b.point_id; });
  }
  function setStatus(msg, kind) { statusEl.textContent = msg; statusEl.className = 'status' + (kind ? ' ' + kind : ''); }
  function fmtMin(min) {
    min = Math.round(min);
    return min >= 60 ? Math.floor(min / 60) + ' h ' + (min % 60) + ' min' : min + ' min';
  }
  function pct(a, b) { return a > 0 ? Math.round((b - a) / a * 100) : 0; }

  /* ---------- drawing ---------- */
  function draw(ward, stops, newPath, oldPath) {
    if (!layer) return;
    layer.clearLayers();
    var bounds = [[+ward.depot_lat, +ward.depot_lng]];
    if (oldPath) L.polyline(oldPath, { color: '#26332e', weight: 3, opacity: 0.75, dashArray: '6 9' }).addTo(layer);
    if (newPath) L.polyline(newPath, { color: '#f26b1d', weight: 5, opacity: 0.85 }).addTo(layer);
    L.marker([+ward.depot_lat, +ward.depot_lng], { icon: SW.depotIcon(false) })
      .bindPopup('<b>Depot</b><br>' + SW.esc(ward.depot_name)).addTo(layer);
    stops.forEach(function (s, i) {
      var ll = [+s.point.latitude, +s.point.longitude];
      L.marker(ll, { icon: SW.numIcon(i + 1, SW.TRIP[(s.trip - 1) % SW.TRIP.length]) })
        .bindPopup('<b>Stop ' + (i + 1) + ': ' + SW.esc(s.point.point_name) + '</b><br>Trip ' + s.trip + ' · ' +
          (+s.point.est_kg_per_day) + ' kg · ' + SW.esc(s.point.waste_type))
        .addTo(layer);
      bounds.push(ll);
    });
    map.fitBounds(bounds, { padding: [30, 30] });
  }

  function straightPath(ward, seqPoints) {
    var d = [+ward.depot_lat, +ward.depot_lng];
    return seqPoints.map(function (p) { return p ? [+p.latitude, +p.longitude] : d; });
  }

  // Preview of a ward: depot + points numbered in the existing order
  function preview(ward) {
    var pts = wardPoints(ward.ward_id);
    var published = data.routes.filter(function (r) { return r.ward_id === +ward.ward_id && r.status === 'Published'; })[0];
    if (published) { showSaved(published, true); return; }
    $('mapTitle').textContent = ward.ward_no + ' · ' + ward.ward_name + ': ' + pts.length + ' points';
    draw(ward, pts.map(function (p) { return { point: p, trip: 1 }; }), null, null);
    stopsCard.hidden = true;
  }

  /* ---------- stop table ---------- */
  function fillStops(rows, meta) {
    var load = 0, trip = 0;
    stopsBody.innerHTML = rows.map(function (r, i) {
      if (r.trip !== trip) { trip = r.trip; load = 0; }
      load += +r.point.est_kg_per_day;
      return '<tr><td class="num">' + (i + 1) + '</td><td><span class="chip" style="background:' + SW.TRIP[(r.trip - 1) % SW.TRIP.length] +
        ';color:#fff">Trip ' + r.trip + '</span></td><td>' + SW.esc(r.point.point_name) + '</td><td>' + SW.esc(r.point.waste_type) +
        '</td><td class="num">' + (+r.point.est_kg_per_day) + '</td><td class="num">' + load + ' kg</td><td class="num">' +
        r.km.toFixed(2) + '</td><td class="num nowrap">' + fmtMin(r.min) + '</td></tr>';
    }).join('');
    stopsMeta.textContent = meta;
    stopsCard.hidden = false;
  }

  /* ---------- run the optimiser ---------- */
  function run() {
    var ward = find(data.wards, 'ward_id', wardSel.value);
    var vehicle = find(data.vehicles, 'vehicle_id', vehSel.value);
    var pts = wardPoints(ward.ward_id);
    resultEl.hidden = true;
    if (pts.length < 2) { setStatus('This ward needs at least 2 active collection points to plan a route.', 'error'); return; }

    var useRoad = form.querySelector('input[name="source"]:checked').value === 'road';
    var nodes = [{ lat: +ward.depot_lat, lng: +ward.depot_lng }].concat(pts.map(function (p) { return { lat: +p.latitude, lng: +p.longitude }; }));
    var demand = [0].concat(pts.map(function (p) { return +p.est_kg_per_day; }));
    var existingOrder = pts.map(function (p, i) { return i + 1; });

    btn.disabled = true;
    setStatus(useRoad ? 'Getting road distances from OpenStreetMap (OSRM)…' : 'Calculating…', 'busy');

    RouteOpt.buildMatrix(nodes, useRoad).then(function (mx) {
      var res = RouteOpt.optimise({ matrix: mx.matrix, demand: demand, capacity: +vehicle.capacity_kg, existingOrder: existingOrder });
      var timeline = RouteOpt.stopTimeline(res.optimised.trips, mx.matrix);
      var oldSeq = RouteOpt.fullSequence(res.existing.trips), newSeq = RouteOpt.fullSequence(res.optimised.trips);
      var paths = mx.source === 'road'
        ? Promise.all([RouteOpt.roadPath(nodes, oldSeq), RouteOpt.roadPath(nodes, newSeq)]).catch(function () { return null; })
        : Promise.resolve(null);
      return paths.then(function (p) { return { mx: mx, res: res, timeline: timeline, oldSeq: oldSeq, newSeq: newSeq, paths: p }; });
    }).then(function (o) {
      var res = o.res, mx = o.mx;
      var toPoint = function (i) { return i === 0 ? null : pts[i - 1]; };
      var oldPath = o.paths ? o.paths[0] : straightPath(ward, o.oldSeq.map(toPoint));
      var newPath = o.paths ? o.paths[1] : straightPath(ward, o.newSeq.map(toPoint));
      var stops = o.timeline.map(function (s) { return { point: pts[s.node - 1], trip: s.trip, km: s.km, min: s.min }; });

      draw(ward, stops, newPath, oldPath);
      $('mapTitle').textContent = ward.ward_no + ' · ' + ward.ward_name + ': optimised route';

      // Comparison table
      var a = RouteOpt.evaluate(res.existing.km, pts.length, res.existing.trips.length, vehicle.vehicle_type);
      var b = RouteOpt.evaluate(res.optimised.km, pts.length, res.optimised.trips.length, vehicle.vehicle_type);
      var rows = [
        ['Distance', a.km.toFixed(2) + ' km', b.km.toFixed(2) + ' km', pct(a.km, b.km)],
        ['Time', fmtMin(a.minutes), fmtMin(b.minutes), pct(a.minutes, b.minutes)],
        ['Fuel', a.litres.toFixed(2) + ' L', b.litres.toFixed(2) + ' L', pct(a.litres, b.litres)],
        ['CO₂', a.co2.toFixed(2) + ' kg', b.co2.toFixed(2) + ' kg', pct(a.co2, b.co2)],
        ['Trips', res.existing.trips.length, res.optimised.trips.length, null]
      ];
      compareBody.innerHTML = rows.map(function (r) {
        var ch = r[3] === null ? '' : (r[3] <= 0 ? '<span class="good">' + r[3] + '%</span>' : '<span class="bad">+' + r[3] + '%</span>');
        return '<tr><th>' + r[0] + '</th><td class="num">' + r[1] + '</td><td class="num"><b>' + r[2] + '</b></td><td class="num">' + ch + '</td></tr>';
      }).join('');

      var total = demand.reduce(function (s, x) { return s + x; }, 0);
      var notes = [];
      notes.push(mx.source === 'road' ? 'Road distances from OSRM on OpenStreetMap.' : 'Straight-line distances × 1.3 (no road data).');
      if (mx.warning) notes.push('Road data was not reachable (' + mx.warning + '), so straight-line distances were used.');
      notes.push(total + ' kg to collect with a ' + (+vehicle.capacity_kg) + ' kg vehicle → ' + res.optimised.trips.length + ' trip' + (res.optimised.trips.length > 1 ? 's' : '') + '.');
      if (res.overloaded.length) notes.push('Warning: ' + res.overloaded.length + ' point(s) have more waste than the vehicle can carry in one trip.');
      if (vehicle.status === 'Maintenance') notes.push('This vehicle is marked as in maintenance.');
      noteEl.textContent = notes.join(' ');
      resultEl.hidden = false;

      fillStops(stops, res.optimised.trips.length + ' trips · times assume ' + RouteOpt.constants.AVG_SPEED_KMPH +
        ' km/h, ' + RouteOpt.constants.STOP_MINUTES + ' min per stop');

      // Values PHP will save
      saveForm.ward_id.value = ward.ward_id;
      saveForm.vehicle_id.value = vehicle.vehicle_id;
      saveForm.stops_json.value = JSON.stringify(stops.map(function (s) { return { p: +s.point.point_id, t: s.trip, km: s.km, min: s.min }; }));
      saveForm.geometry_json.value = o.paths ? JSON.stringify(newPath) : '';
      saveForm.trips.value = res.optimised.trips.length;
      saveForm.existing_km.value = res.existing.km.toFixed(2);
      saveForm.optimized_km.value = res.optimised.km.toFixed(2);
      saveForm.distance_source.value = mx.source;

      var saving = res.existing.km > 0 ? (1 - res.optimised.km / res.existing.km) * 100 : 0;
      setStatus('Optimised route: ' + res.optimised.km.toFixed(2) + ' km instead of ' + res.existing.km.toFixed(2) +
        ' km (' + saving.toFixed(1) + '% shorter). Save it, or publish it for citizens.', 'done');
    }).catch(function (err) {
      setStatus('Something went wrong: ' + err.message, 'error');
    }).then(function () { btn.disabled = false; });
  }

  /* ---------- show a saved route ---------- */
  function showSaved(route, quiet) {
    var ward = find(data.wards, 'ward_id', route.ward_id);
    var byId = {};
    data.points.forEach(function (p) { byId[+p.point_id] = p; });
    var stops = route.stops.filter(function (s) { return byId[s.p]; })
      .map(function (s) { return { point: byId[s.p], trip: s.t, km: s.km, min: s.min }; });
    var seq = [null];
    stops.forEach(function (s, i) {
      if (i > 0 && s.trip !== stops[i - 1].trip) seq.push(null);   // back to the depot between trips
      seq.push(s.point);
    });
    seq.push(null);
    var path = route.geometry || straightPath(ward, seq);
    draw(ward, stops, path, null);
    $('mapTitle').textContent = ward.ward_no + ' · ' + ward.ward_name + ': saved route #' + route.id + ' (' + route.status.toLowerCase() + ')';
    fillStops(stops, route.trips + ' trips · ' + route.optimized_km.toFixed(2) + ' km (was ' + route.existing_km.toFixed(2) + ' km)');
    resultEl.hidden = true;
    if (!quiet) {
      wardSel.value = route.ward_id;
      vehSel.value = route.vehicle_id;
      setStatus('Showing saved route #' + route.id + '. Click “Optimise route” to plan a new one.', '');
      document.querySelector('.opt').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else {
      setStatus('Showing the published route for this ward. Click “Optimise route” to plan a new one.', '');
    }
  }

  /* ---------- events ---------- */
  form.addEventListener('submit', function (e) { e.preventDefault(); run(); });
  wardSel.addEventListener('change', function () {
    resultEl.hidden = true;
    preview(find(data.wards, 'ward_id', wardSel.value));
  });
  document.querySelectorAll('[data-show-route]').forEach(function (b) {
    b.addEventListener('click', function () {
      var r = find(data.routes, 'id', b.dataset.showRoute);
      if (r) showSaved(r, false);
    });
  });

  if (data.wards.length && wardSel.value) preview(find(data.wards, 'ward_id', wardSel.value));
})();
