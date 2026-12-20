<?php
/*
 * citizen.php — public, read-only view (no login).
 * Shows only PUBLISHED routes, the ward's collection timings and an estimated pickup time per stop.
 */
require_once __DIR__ . '/includes/functions.php';
$pdo = db();

$wards = $pdo->query('SELECT ward_id, ward_no, ward_name, depot_name, depot_lat, depot_lng FROM wards ORDER BY ward_no')->fetchAll();
$ward_id = isset($_GET['ward']) ? (int) $_GET['ward'] : ($wards ? (int) $wards[0]['ward_id'] : 0);
$ward = null;
foreach ($wards as $w) { if ((int) $w['ward_id'] === $ward_id) $ward = $w; }

$schedules = []; $route = null; $points = []; $stops = []; $base_time = null;
if ($ward) {
    $st = $pdo->prepare("SELECT s.collection_day, s.waste_type, s.start_time, s.end_time, v.reg_no
        FROM schedules s JOIN vehicles v ON v.vehicle_id = s.vehicle_id
        WHERE s.ward_id = ?
        ORDER BY FIELD(s.collection_day, 'Daily','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), s.start_time");
    $st->execute([$ward_id]);
    $schedules = $st->fetchAll();

    $st = $pdo->prepare("SELECT * FROM routes WHERE ward_id = ? AND status = 'Published' ORDER BY published_at DESC LIMIT 1");
    $st->execute([$ward_id]);
    $route = $st->fetch() ?: null;

    $st = $pdo->prepare("SELECT point_id, point_name, landmark, latitude, longitude, waste_type
        FROM collection_points WHERE ward_id = ? AND status = 'Active' ORDER BY existing_seq");
    $st->execute([$ward_id]);
    foreach ($st->fetchAll() as $p) { $points[(int) $p['point_id']] = $p; }

    // Pickup estimates start from today's main collection (Daily or today's weekday, 'All' waste first)
    $today = date('l');
    foreach ([[$today, 'Daily'], ['Daily']] as $days) {
        foreach ($schedules as $s) {
            if (in_array($s['collection_day'], $days, true) && $s['waste_type'] === 'All') { $base_time = $s['start_time']; break 2; }
        }
    }
    if (!$base_time && $schedules) $base_time = $schedules[0]['start_time'];

    if ($route) {
        foreach (json_decode($route['stops_json'], true) as $i => $s) {
            if (!isset($points[$s['p']])) continue;           // point removed since the route was published
            $p = $points[$s['p']];
            $stops[] = [
                'n' => $i + 1, 'id' => (int) $s['p'], 'name' => $p['point_name'], 'landmark' => $p['landmark'],
                'lat' => (float) $p['latitude'], 'lng' => (float) $p['longitude'], 'type' => $p['waste_type'], 'trip' => (int) $s['t'],
                'eta' => $base_time ? date('g:i A', strtotime($base_time) + 60 * (int) $s['min']) : null,
            ];
        }
    }
}

$map = [
    'depot' => $ward ? ['lat' => (float) $ward['depot_lat'], 'lng' => (float) $ward['depot_lng'], 'name' => $ward['depot_name']] : null,
    'stops' => $stops,
    'points' => $route ? [] : array_values(array_map(function ($p) {
        return ['name' => $p['point_name'], 'lat' => (float) $p['latitude'], 'lng' => (float) $p['longitude'], 'type' => $p['waste_type']];
    }, $points)),
    'geometry' => $route && $route['geometry_json'] ? json_decode($route['geometry_json'], true) : null,
];
$today = date('l');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Waste collection timings<?= $ward ? ' · ' . e($ward['ward_name']) : '' ?></title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="plain">
<header class="pub-bar">
  <a class="brand dark" href="index.php"><span class="brand-mark"><?= icon('route') ?></span><span><b>Smart Waste</b><small>Citizen view</small></span></a>
  <nav><a href="login.php" class="btn btn-small btn-ghost">Admin login</a></nav>
</header>

<section class="cz-top">
  <h1>When does the waste vehicle reach my street?</h1>
  <form method="get" class="cz-pick">
    <label for="ward">Your ward</label>
    <select id="ward" name="ward" onchange="this.form.submit()">
      <?php foreach ($wards as $w): ?>
        <option value="<?= (int) $w['ward_id'] ?>" <?= (int) $w['ward_id'] === $ward_id ? 'selected' : '' ?>><?= e($w['ward_no'] . ' · ' . $w['ward_name']) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-accent">Show</button></noscript>
  </form>
</section>

<?php if (!$ward): ?>
  <main class="cz-main"><p class="empty">No wards have been added yet.</p></main>
<?php else: ?>
<main class="cz-main">
  <div class="cz-grid">
    <div class="cz-side">
      <section class="card">
        <div class="card-head"><h2>Collection days and times</h2></div>
        <?php if (!$schedules): ?>
          <p class="empty">No timings published for this ward yet.</p>
        <?php else: ?>
          <ul class="sched">
            <?php foreach ($schedules as $s): $on = ($s['collection_day'] === 'Daily' || $s['collection_day'] === $today); ?>
              <li class="<?= $on ? 'on' : '' ?>">
                <b><?= e($s['collection_day'] === 'Daily' ? 'Every day' : $s['collection_day']) ?></b>
                <span class="nowrap"><?= e(fmt_time($s['start_time'])) ?> – <?= e(fmt_time($s['end_time'])) ?></span>
                <em><?= e($s['waste_type'] === 'All' ? 'All waste' : $s['waste_type'] . ' waste only') ?></em>
                <?= $on ? '<span class="chip chip-ok">Today</span>' : '' ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

      <section class="card">
        <div class="card-head"><h2>Stops in order</h2><?php if ($route): ?><span class="muted small">Updated <?= e(fmt_datetime($route['published_at'])) ?></span><?php endif; ?></div>
        <?php if (!$route): ?>
          <p class="empty">The route for this ward is not published yet. The map shows the collection points without an order.</p>
        <?php else: ?>
          <ol class="stoplist" id="stopList">
            <?php foreach ($stops as $s): ?>
              <li data-stop="<?= (int) $s['n'] ?>">
                <span class="num t<?= (int) $s['trip'] ?>"><?= (int) $s['n'] ?></span>
                <span class="nm"><b><?= e($s['name']) ?></b><?php if ($s['landmark']): ?><small><?= e($s['landmark']) ?></small><?php endif; ?></span>
                <span class="eta"><?= $s['eta'] ? '~' . e($s['eta']) : '' ?></span>
              </li>
            <?php endforeach; ?>
          </ol>
          <p class="hint">Times are estimates from the route plan<?= $base_time ? ', counted from the ' . e(fmt_time($base_time)) . ' start' : '' ?>. Traffic can make the vehicle earlier or later.</p>
        <?php endif; ?>
      </section>
    </div>

    <section class="card cz-mapcard">
      <div class="card-head"><h2><?= e($ward['ward_name']) ?></h2>
        <button type="button" class="btn btn-small btn-ghost" id="locateBtn"><?= icon('point') ?>Use my location</button>
      </div>
      <div id="nearest" class="nearest">Tap the map where you live to find your nearest stop.</div>
      <div id="citizenMap" class="map map-tall"></div>
    </section>
  </div>
</main>
<?php endif; ?>

<footer class="pub-foot">Collection data from the municipality · Map data © OpenStreetMap contributors</footer>
<script type="application/json" id="page-data"><?= json_for_script($map) ?></script>
<script src="assets/vendor/leaflet/leaflet.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/citizen.js"></script>
</body>
</html>
