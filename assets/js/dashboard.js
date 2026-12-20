/* dashboard.js — map of all collection points, depots and published routes */
(function () {
  'use strict';
  var data = SW.pageData();
  var m = SW.map('dashMap');
  if (!m) return;

  var bounds = [];
  (data.routes || []).forEach(function (r) {
    if (!r.geometry_json) return;
    var path = JSON.parse(r.geometry_json);
    L.polyline(path, { color: '#f26b1d', weight: 4, opacity: 0.75 }).addTo(m);
  });
  (data.wards || []).forEach(function (w) {
    var ll = [+w.depot_lat, +w.depot_lng];
    L.marker(ll, { icon: SW.depotIcon(false) })
      .bindPopup('<b>' + SW.esc(w.ward_no + ' · ' + w.ward_name) + '</b><br>' + SW.esc(w.depot_name)).addTo(m);
    bounds.push(ll);
  });
  (data.points || []).forEach(function (p) {
    var ll = [+p.latitude, +p.longitude];
    SW.dot(ll[0], ll[1], p.waste_type)
      .bindPopup('<b>' + SW.esc(p.point_name) + '</b><br>' + SW.esc(p.ward_no) + ' · ' + SW.esc(p.waste_type) + ' · ' + (+p.est_kg_per_day) + ' kg/day')
      .addTo(m);
    bounds.push(ll);
  });
  if (bounds.length) m.fitBounds(bounds, { padding: [24, 24] });
})();
