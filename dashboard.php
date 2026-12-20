<?php
/* dashboard.php — summary of the whole database (all queries are SELECTs) */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

// Counts for the KPI cards (one query with sub-queries)
$k = $pdo->query("SELECT
    (SELECT COUNT(*) FROM wards) AS wards,
    (SELECT COUNT(*) FROM collection_points WHERE status = 'Active') AS points,
    (SELECT COUNT(*) FROM collection_points WHERE status = 'Inactive') AS inactive_points,
    (SELECT COUNT(*) FROM vehicles) AS vehicles,
    (SELECT COUNT(*) FROM vehicles WHERE status = 'Available') AS available,
    (SELECT COUNT(*) FROM schedules) AS schedules,
    (SELECT COALESCE(SUM(est_kg_per_day), 0) FROM collection_points WHERE status = 'Active') AS kg,
    (SELECT COUNT(*) FROM routes WHERE status = 'Published') AS published")->fetch();

// Published routes: existing vs optimised distance per ward
$saved = $pdo->query("SELECT w.ward_no, w.ward_name, v.reg_no, r.trips, r.existing_km, r.optimized_km
    FROM routes r
    JOIN wards w    ON w.ward_id = r.ward_id
    JOIN vehicles v ON v.vehicle_id = r.vehicle_id
    WHERE r.status = 'Published'
    ORDER BY w.ward_no")->fetchAll();
$tot_old = 0; $tot_new = 0;
foreach ($saved as $s) { $tot_old += $s['existing_km']; $tot_new += $s['optimized_km']; }
$max_km = 0;
foreach ($saved as $s) { $max_km = max($max_km, $s['existing_km'], $s['optimized_km']); }

// Points and waste per ward (from the ward_summary VIEW)
$per_ward = $pdo->query('SELECT * FROM ward_summary ORDER BY ward_no')->fetchAll();
$max_ward_kg = 1;
foreach ($per_ward as $w) { $max_ward_kg = max($max_ward_kg, $w['kg_per_day']); }

// Waste type mix (GROUP BY)
$mix = $pdo->query("SELECT waste_type, COUNT(*) AS n, SUM(est_kg_per_day) AS kg
    FROM collection_points WHERE status = 'Active'
    GROUP BY waste_type ORDER BY kg DESC")->fetchAll();

// Today's collections: schedules for 'Daily' or today's weekday
$today = date('l');
$st = $pdo->prepare("SELECT s.*, w.ward_no, w.ward_name, v.reg_no, v.driver_name, v.status AS vstatus
    FROM schedules s
    JOIN wards w    ON w.ward_id = s.ward_id
    JOIN vehicles v ON v.vehicle_id = s.vehicle_id
    WHERE s.collection_day IN ('Daily', ?)
    ORDER BY s.start_time");
$st->execute([$today]);
$todays = $st->fetchAll();

// Recent activity
$log = $pdo->query('SELECT l.action, l.details, l.created_at, a.full_name
    FROM activity_log l LEFT JOIN admins a ON a.admin_id = l.admin_id
    ORDER BY l.log_id DESC LIMIT 8')->fetchAll();

// Data for the map (read by assets/js/dashboard.js)
$map = [
    'wards'  => $pdo->query('SELECT ward_id, ward_no, ward_name, depot_name, depot_lat, depot_lng FROM wards')->fetchAll(),
    'points' => $pdo->query("SELECT p.point_id, p.ward_id, p.point_name, p.latitude, p.longitude, p.waste_type, p.est_kg_per_day, w.ward_no
                             FROM collection_points p JOIN wards w ON w.ward_id = p.ward_id WHERE p.status = 'Active'")->fetchAll(),
    'routes' => $pdo->query("SELECT ward_id, geometry_json FROM routes WHERE status = 'Published'")->fetchAll(),
];

$page_title = 'Dashboard';
$active = 'dashboard';
$page_scripts = ['assets/js/dashboard.js'];
include __DIR__ . '/includes/header.php';
?>
<section class="finding">
  <?php if ($saved): ?>
    <h2>Published routes drive <?= number_format($tot_new, 1) ?> km a day instead of <?= number_format($tot_old, 1) ?> km, <?= number_format((1 - $tot_new / $tot_old) * 100, 0) ?>% less</h2>
    <p><?= count($saved) ?> of <?= (int) $k['wards'] ?> wards have a published route. Distances are road distances on OpenStreetMap, compared with the order drivers follow today.</p>
  <?php else: ?>
    <h2>No route is published yet</h2>
    <p>Add collection points, then open the <a href="routes.php">Route optimizer</a> to plan and publish a route.</p>
  <?php endif; ?>
</section>

<section class="kpis">
  <a class="kpi" href="wards.php"><span>Wards</span><b><?= (int) $k['wards'] ?></b><small><?= (int) $k['published'] ?> with a published route</small></a>
  <a class="kpi" href="points.php"><span>Collection points</span><b><?= (int) $k['points'] ?></b><small><?= (int) $k['inactive_points'] ?> inactive</small></a>
  <a class="kpi" href="vehicles.php"><span>Vehicles available</span><b><?= (int) $k['available'] ?><i>/<?= (int) $k['vehicles'] ?></i></b><small><?= (int) $k['vehicles'] - (int) $k['available'] ?> in maintenance</small></a>
  <a class="kpi" href="schedules.php"><span>Schedules</span><b><?= (int) $k['schedules'] ?></b><small><?= count($todays) ?> running today</small></a>
  <div class="kpi"><span>Waste to collect</span><b><?= number_format($k['kg']) ?><i> kg/day</i></b><small>estimated, active points</small></div>
  <div class="kpi accent"><span>Distance saved</span><b><?= $saved ? number_format($tot_old - $tot_new, 1) : '0' ?><i> km/day</i></b><small>published vs existing routes</small></div>
</section>

<section class="grid-map">
  <div class="card">
    <div class="card-head"><h2>Collection points and published routes</h2>
      <div class="legend"><span class="dot t-Wet"></span>Wet <span class="dot t-Dry"></span>Dry <span class="dot t-Mixed"></span>Mixed <span class="dot t-Bulk"></span>Bulk <span class="sq"></span>Depot</div>
    </div>
    <div id="dashMap" class="map map-tall"></div>
  </div>
  <div class="card">
    <div class="card-head"><h2>Today, <?= e($today) ?></h2><a href="schedules.php" class="small">All schedules</a></div>
    <?php if (!$todays): ?>
      <p class="empty">No collections scheduled today.</p>
    <?php else: ?>
      <ul class="timeline">
        <?php foreach ($todays as $t): ?>
          <li>
            <time><?= e(fmt_time($t['start_time'])) ?></time>
            <div><b><?= e($t['ward_no'] . ' · ' . $t['ward_name']) ?></b>
              <span><?= e($t['waste_type'] === 'All' ? 'All waste' : $t['waste_type'] . ' waste') ?> until <?= e(fmt_time($t['end_time'])) ?> · <?= e($t['reg_no']) ?>, <?= e($t['driver_name']) ?></span>
              <?php if ($t['vstatus'] === 'Maintenance'): ?><em class="chip chip-warn">Vehicle in maintenance</em><?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>

<section class="grid-3">
  <div class="card">
    <div class="card-head"><h2>Route distance by ward</h2></div>
    <?php if (!$saved): ?><p class="empty">No published routes yet.</p><?php endif; ?>
    <?php foreach ($saved as $s): ?>
      <div class="bar-group">
        <div class="bar-label"><b><?= e($s['ward_no']) ?></b> <?= e($s['ward_name']) ?> <span class="good"><?= number_format((1 - $s['optimized_km'] / $s['existing_km']) * 100, 0) ?>% shorter</span></div>
        <div class="row-bar"><span class="rb-label">Existing</span><span class="rb-track"><span class="rb-fill old" style="width: <?= round($s['existing_km'] / $max_km * 100, 1) ?>%"></span></span><span class="rb-val"><?= number_format($s['existing_km'], 2) ?> km</span></div>
        <div class="row-bar"><span class="rb-label">Optimised</span><span class="rb-track"><span class="rb-fill new" style="width: <?= round($s['optimized_km'] / $max_km * 100, 1) ?>%"></span></span><span class="rb-val"><?= number_format($s['optimized_km'], 2) ?> km</span></div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-head"><h2>Waste per ward</h2></div>
    <?php foreach ($per_ward as $w): ?>
      <div class="row-bar">
        <span class="rb-label"><b><?= e($w['ward_no']) ?></b> <?= (int) $w['active_points'] ?> points</span>
        <span class="rb-track"><span class="rb-fill" style="width: <?= round($w['kg_per_day'] / $max_ward_kg * 100, 1) ?>%"></span></span>
        <span class="rb-val"><?= number_format($w['kg_per_day']) ?> kg</span>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-head"><h2>Waste type mix</h2></div>
    <?php foreach ($mix as $m): ?>
      <div class="row-bar">
        <span class="rb-label"><span class="dot t-<?= e($m['waste_type']) ?>"></span><?= e($m['waste_type']) ?> · <?= (int) $m['n'] ?></span>
        <span class="rb-track"><span class="rb-fill t-<?= e($m['waste_type']) ?>" style="width: <?= $k['kg'] ? round($m['kg'] / $k['kg'] * 100, 1) : 0 ?>%"></span></span>
        <span class="rb-val"><?= $k['kg'] ? round($m['kg'] / $k['kg'] * 100) : 0 ?>%</span>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="card">
  <div class="card-head"><h2>Recent activity</h2></div>
  <div class="scroll">
    <table class="table">
      <thead><tr><th>When</th><th>Action</th><th>Details</th><th>By</th></tr></thead>
      <tbody>
      <?php foreach ($log as $l): ?>
        <tr><td class="nowrap"><?= e(fmt_datetime($l['created_at'])) ?></td><td><span class="chip chip-<?= e(strtolower($l['action'])) ?>"><?= e($l['action']) ?></span></td><td><?= e($l['details']) ?></td><td><?= e($l['full_name'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<p class="muted small">Sample data: 3 wards in Jayanagar, Bengaluru. Points sit on real roads; loads, vehicles and drivers are demo values.</p>

<script type="application/json" id="page-data"><?= json_for_script($map) ?></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
