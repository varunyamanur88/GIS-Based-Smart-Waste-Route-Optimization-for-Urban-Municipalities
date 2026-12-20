/*
 * route.js — route optimisation for the Smart Waste project
 * ---------------------------------------------------------
 * Used by routes.php in the browser (and by the seed-data generator in Node).
 *
 * 1. Distance matrix: real road distances from the OSRM server (OpenStreetMap roads).
 *    If there is no internet, it falls back to straight-line distance x 1.3.
 * 2. Existing route: the order the driver follows today (existing_seq), split into
 *    trips whenever the vehicle is full (it goes back to the depot to unload).
 * 3. Optimised route: Clarke-Wright savings algorithm (respects vehicle capacity),
 *    then 2-opt and relocate moves to remove crossings and detours in each trip.
 *    The better of (a) Clarke-Wright + 2-opt and (b) existing + 2-opt is kept.
 */
(function (root) {
  'use strict';

  var ROAD_FACTOR = 1.3;           // straight-line km x 1.3 ~ road km (offline fallback only)
  var AVG_SPEED_KMPH = 15;         // assumed average speed while collecting in city traffic
  var STOP_MINUTES = 3;            // assumed time spent at each collection point
  var UNLOAD_MINUTES = 10;         // assumed time to unload at the depot after each trip
  var DIESEL_CO2_KG_PER_L = 2.68;  // kg of CO2 released per litre of diesel
  var KM_PER_LITRE = { 'Auto tipper': 18, 'Tractor trailer': 6, 'Compactor': 4 }; // assumed mileage
  var OSRM_URL = 'https://router.project-osrm.org';

  /* ---------- distances ---------- */

  // Great-circle distance between two {lat, lng} points, in km.
  function haversineKm(a, b) {
    var R = 6371, rad = Math.PI / 180;
    var dLat = (b.lat - a.lat) * rad, dLng = (b.lng - a.lng) * rad;
    var h = Math.pow(Math.sin(dLat / 2), 2) +
      Math.cos(a.lat * rad) * Math.cos(b.lat * rad) * Math.pow(Math.sin(dLng / 2), 2);
    return 2 * R * Math.asin(Math.sqrt(h));
  }

  function straightMatrix(nodes) {
    return nodes.map(function (a) {
      return nodes.map(function (b) { return haversineKm(a, b) * ROAD_FACTOR; });
    });
  }

  function fetchJson(url, ms) {
    var ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, ms || 10000) : null;
    return fetch(url, ctrl ? { signal: ctrl.signal } : {}).then(function (res) {
      if (timer) clearTimeout(timer);
      if (!res.ok) throw new Error('OSRM HTTP ' + res.status);
      return res.json();
    });
  }

  function coordString(nodes) {
    return nodes.map(function (n) { return n.lng.toFixed(6) + ',' + n.lat.toFixed(6); }).join(';');
  }

  // Road distance matrix in km from OSRM's table service.
  function roadMatrix(nodes) {
    var url = OSRM_URL + '/table/v1/driving/' + coordString(nodes) + '?annotations=distance';
    return fetchJson(url, 12000).then(function (data) {
      if (data.code !== 'Ok') throw new Error('OSRM: ' + data.code);
      return data.distances.map(function (row) {
        return row.map(function (m) {
          if (m === null) throw new Error('OSRM: no road between two points');
          return m / 1000;
        });
      });
    });
  }

  // Road path (list of [lat, lng]) that visits the nodes in the given order.
  function roadPath(nodes, order) {
    var pts = order.map(function (i) { return nodes[i]; });
    var url = OSRM_URL + '/route/v1/driving/' + coordString(pts) + '?overview=full&geometries=geojson';
    return fetchJson(url, 12000).then(function (data) {
      if (data.code !== 'Ok') throw new Error('OSRM: ' + data.code);
      return data.routes[0].geometry.coordinates.map(function (c) {
        return [Math.round(c[1] * 1e5) / 1e5, Math.round(c[0] * 1e5) / 1e5];
      });
    });
  }

  // Try road distances first; fall back to straight-line if offline.
  function buildMatrix(nodes, preferRoad) {
    if (!preferRoad) return Promise.resolve({ matrix: straightMatrix(nodes), source: 'straight-line' });
    return roadMatrix(nodes).then(function (m) {
      return { matrix: m, source: 'road' };
    }).catch(function (err) {
      return { matrix: straightMatrix(nodes), source: 'straight-line', warning: err.message };
    });
  }

  /* ---------- route building blocks ---------- */

  // Length of a path of node indexes, e.g. [0, 4, 2, 0].
  function pathKm(path, M) {
    var km = 0;
    for (var k = 0; k < path.length - 1; k++) km += M[path[k]][path[k + 1]];
    return km;
  }

  // Each trip starts and ends at the depot (node 0).
  function tripsKm(trips, M) {
    return trips.reduce(function (sum, t) { return sum + pathKm([0].concat(t, [0]), M); }, 0);
  }

  // Follow the given order; start a new trip when the next point would overload the vehicle.
  function splitByCapacity(order, demand, cap) {
    var trips = [], current = [], load = 0;
    order.forEach(function (i) {
      if (current.length && load + demand[i] > cap) { trips.push(current); current = []; load = 0; }
      current.push(i); load += demand[i];
    });
    if (current.length) trips.push(current);
    return trips;
  }

  // Clarke-Wright savings: start with one trip per point, then join the trips whose
  // join saves the most distance, as long as the vehicle capacity is not exceeded.
  // Saving of going i -> j directly instead of i -> depot -> j:  d(i,0) + d(0,j) - d(i,j)
  function clarkeWright(customers, demand, cap, M) {
    var trips = {}, tripOf = {};
    customers.forEach(function (c) { trips[c] = { nodes: [c], load: demand[c] }; tripOf[c] = c; });

    var savings = [];
    customers.forEach(function (i) {
      customers.forEach(function (j) {
        if (i !== j) savings.push({ i: i, j: j, s: M[i][0] + M[0][j] - M[i][j] });
      });
    });
    savings.sort(function (a, b) { return b.s - a.s; });

    savings.forEach(function (sv) {
      if (sv.s <= 0) return;
      var ti = tripOf[sv.i], tj = tripOf[sv.j];
      if (ti === tj) return;
      var A = trips[ti], B = trips[tj];
      if (A.nodes[A.nodes.length - 1] !== sv.i || B.nodes[0] !== sv.j) return; // i must end A, j must start B
      if (A.load + B.load > cap) return;
      A.nodes = A.nodes.concat(B.nodes);
      A.load += B.load;
      B.nodes.forEach(function (n) { tripOf[n] = ti; });
      delete trips[tj];
    });
    return Object.keys(trips).map(function (k) { return trips[k].nodes; });
  }

  // 2-opt (reverse a segment) and relocate (move one point) until nothing improves.
  function improveTrip(trip, M) {
    var best = [0].concat(trip, [0]);
    var bestKm = pathKm(best, M);
    var improved = true;
    while (improved) {
      improved = false;
      for (var i = 1; i < best.length - 2; i++) {
        for (var k = i + 1; k < best.length - 1; k++) {
          var cand = best.slice(0, i).concat(best.slice(i, k + 1).reverse(), best.slice(k + 1));
          var km = pathKm(cand, M);
          if (km < bestKm - 1e-9) { best = cand; bestKm = km; improved = true; }
        }
      }
      for (var a = 1; a < best.length - 1; a++) {
        for (var b = 1; b < best.length - 1; b++) {
          if (a === b) continue;
          var moved = best.slice();
          var node = moved.splice(a, 1)[0];
          moved.splice(b, 0, node);
          var km2 = pathKm(moved, M);
          if (km2 < bestKm - 1e-9) { best = moved; bestKm = km2; improved = true; }
        }
      }
    }
    return best.slice(1, -1);
  }

  /* ---------- main entry point ---------- */

  // nodes[0] is the depot; demand[i] is kg at node i; existingOrder lists node indexes.
  function optimise(opts) {
    var M = opts.matrix, cap = opts.capacity, demand = opts.demand;
    var customers = opts.existingOrder.slice();

    var existingTrips = splitByCapacity(customers, demand, cap);
    var existingKm = tripsKm(existingTrips, M);

    var candidates = [
      clarkeWright(customers, demand, cap, M).map(function (t) { return improveTrip(t, M); }),
      existingTrips.map(function (t) { return improveTrip(t, M); })
    ];
    var best = candidates.reduce(function (a, b) { return tripsKm(b, M) < tripsKm(a, M) ? b : a; });

    var overloaded = customers.filter(function (i) { return demand[i] > cap; });
    return {
      existing: { trips: existingTrips, km: existingKm },
      optimised: { trips: best, km: tripsKm(best, M) },
      savingPct: existingKm > 0 ? (1 - tripsKm(best, M) / existingKm) * 100 : 0,
      overloaded: overloaded
    };
  }

  // Full visiting order including depot returns, e.g. [0, 3, 1, 0, 2, 0].
  function fullSequence(trips) {
    var seq = [0];
    trips.forEach(function (t) { seq = seq.concat(t, [0]); });
    return seq;
  }

  // For every stop: trip number, km driven so far and minutes since the start.
  function stopTimeline(trips, M) {
    var out = [], km = 0, minutes = 0;
    trips.forEach(function (t, tripIndex) {
      var prev = 0;
      t.forEach(function (node) {
        km += M[prev][node];
        minutes = km / AVG_SPEED_KMPH * 60 + out.length * STOP_MINUTES + tripIndex * UNLOAD_MINUTES;
        out.push({ node: node, trip: tripIndex + 1, km: Math.round(km * 100) / 100, min: Math.round(minutes) });
        prev = node;
      });
      km += M[prev][0];
    });
    return out;
  }

  // Time, fuel and CO2 for a route (all estimates; constants are at the top of this file).
  function evaluate(km, stops, trips, vehicleType) {
    var kmpl = KM_PER_LITRE[vehicleType] || 10;
    var litres = km / kmpl;
    return {
      km: km,
      minutes: km / AVG_SPEED_KMPH * 60 + stops * STOP_MINUTES + trips * UNLOAD_MINUTES,
      litres: litres,
      co2: litres * DIESEL_CO2_KG_PER_L
    };
  }

  var api = {
    haversineKm: haversineKm, straightMatrix: straightMatrix, roadMatrix: roadMatrix,
    roadPath: roadPath, buildMatrix: buildMatrix, splitByCapacity: splitByCapacity,
    clarkeWright: clarkeWright, improveTrip: improveTrip, tripsKm: tripsKm,
    optimise: optimise, fullSequence: fullSequence, stopTimeline: stopTimeline, evaluate: evaluate,
    constants: { ROAD_FACTOR: ROAD_FACTOR, AVG_SPEED_KMPH: AVG_SPEED_KMPH, STOP_MINUTES: STOP_MINUTES,
      UNLOAD_MINUTES: UNLOAD_MINUTES, DIESEL_CO2_KG_PER_L: DIESEL_CO2_KG_PER_L, KM_PER_LITRE: KM_PER_LITRE }
  };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.RouteOpt = api;
})(this);
