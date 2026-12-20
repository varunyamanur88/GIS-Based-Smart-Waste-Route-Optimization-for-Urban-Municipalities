<?php
/*
 * routes.php — Route optimizer
 * The optimisation itself runs in the browser (assets/js/route.js + optimizer.js).
 * This page saves the result (INSERT), publishes it (UPDATE inside a transaction),
 * shows saved routes (SELECT) and deletes them (DELETE).
 */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

/* ---------- SAVE / PUBLISH / UNPUBLISH / DELETE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');

    try {
        if ($action === 'save') {
            $ward_id    = (int) input('ward_id');
            $vehicle_id = (int) input('vehicle_id');
            $publish    = input('publish') === '1';
            $source     = input('distance_source') === 'road' ? 'road' : 'straight-line';
            $trips      = (int) input('trips');
            $old_km     = (float) input('existing_km');
            $new_km     = (float) input('optimized_km');

            // Every stop must be an active point of this ward
            $st = $pdo->prepare("SELECT point_id FROM collection_points WHERE ward_id = ? AND status = 'Active'");
            $st->execute([$ward_id]);
            $valid_ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));

            $stops = json_decode(input('stops_json'), true);
            $clean = [];
            if (is_array($stops)) {
                foreach ($stops as $s) {
                    if (!isset($s['p'], $s['t'], $s['km'], $s['min']) || !in_array((int) $s['p'], $valid_ids, true)) { $clean = []; break; }
                    $clean[] = ['p' => (int) $s['p'], 't' => (int) $s['t'], 'km' => round((float) $s['km'], 2), 'min' => (int) $s['min']];
                }
            }
            $geometry = null;
            $g = json_decode(input('geometry_json'), true);
            if (is_array($g) && count($g) > 1) {
                $geometry = [];
                foreach ($g as $c) {
                    if (is_array($c) && count($c) === 2 && valid_lat($c[0]) && valid_lng($c[1])) $geometry[] = [round($c[0], 5), round($c[1], 5)];
                }
            }

            $st = $pdo->prepare('SELECT COUNT(*) FROM vehicles WHERE vehicle_id = ?');
            $st->execute([$vehicle_id]);
            if (!$clean || $old_km <= 0 || $new_km <= 0 || $trips < 1 || !$st->fetchColumn()) {
                flash('error', 'The route could not be saved. Run the optimizer again and then save.');
                redirect('routes.php?ward=' . $ward_id);
            }

            // Transaction: un-publish the ward's old route and insert the new one together
            $pdo->beginTransaction();
            if ($publish) {
                $pdo->prepare("UPDATE routes SET status = 'Draft', published_at = NULL WHERE ward_id = ? AND status = 'Published'")
                    ->execute([$ward_id]);
            }
            $sql = 'INSERT INTO routes (ward_id, vehicle_id, stops_json, trips, existing_km, optimized_km,
                                        distance_source, geometry_json, status, published_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ' . ($publish ? 'NOW()' : 'NULL') . ')';
            $pdo->prepare($sql)->execute([
                $ward_id, $vehicle_id, json_encode($clean), $trips, round($old_km, 2), round($new_km, 2),
                $source, $geometry ? json_encode($geometry) : null, $publish ? 'Published' : 'Draft',
            ]);
            $pdo->commit();

            log_activity($publish ? 'PUBLISH' : 'INSERT', sprintf('Route saved for ward #%d: %.2f km → %.2f km', $ward_id, $old_km, $new_km));
            flash('success', $publish ? 'Route saved and published. Citizens can see it now.' : 'Route saved as a draft.');
            redirect('routes.php?ward=' . $ward_id);
        }

        $id = (int) input('route_id');
        $st = $pdo->prepare('SELECT r.route_id, r.ward_id, w.ward_no FROM routes r JOIN wards w ON w.ward_id = r.ward_id WHERE r.route_id = ?');
        $st->execute([$id]);
        $route = $st->fetch();
        if (!$route) {
            flash('error', 'That route no longer exists.');
            redirect('routes.php');
        }

        if ($action === 'publish') {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE routes SET status = 'Draft', published_at = NULL WHERE ward_id = ? AND status = 'Published'")
                ->execute([$route['ward_id']]);
            $pdo->prepare("UPDATE routes SET status = 'Published', published_at = NOW() WHERE route_id = ?")->execute([$id]);
            $pdo->commit();
            log_activity('PUBLISH', "Route #$id published for {$route['ward_no']}");
            flash('success', "Route #$id is now the published route for {$route['ward_no']}.");
        } elseif ($action === 'unpublish') {
            $pdo->prepare("UPDATE routes SET status = 'Draft', published_at = NULL WHERE route_id = ?")->execute([$id]);
            log_activity('UPDATE', "Route #$id unpublished");
            flash('success', "Route #$id moved back to draft. Citizens no longer see it.");
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM routes WHERE route_id = ?')->execute([$id]);
            log_activity('DELETE', "Route #$id deleted ({$route['ward_no']})");
            flash('success', "Route #$id deleted.");
        }
        redirect('routes.php?ward=' . $route['ward_id']);
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', db_error_message($ex));
        redirect('routes.php');
    }
}

/* ---------- DISPLAY ---------- */
$wards = $pdo->query('SELECT ward_id, ward_no, ward_name, depot_name, depot_lat, depot_lng FROM wards ORDER BY ward_no')->fetchAll();
$points = $pdo->query("SELECT point_id, ward_id, point_name, latitude, longitude, waste_type, est_kg_per_day, existing_seq
    FROM collection_points WHERE status = 'Active' ORDER BY ward_id, existing_seq, point_id")->fetchAll();
$vehicles = $pdo->query('SELECT vehicle_id, reg_no, vehicle_type, capacity_kg, status FROM vehicles ORDER BY reg_no')->fetchAll();
$routes = $pdo->query('SELECT r.*, w.ward_no, w.ward_name, v.reg_no, v.vehicle_type
    FROM routes r
    JOIN wards w    ON w.ward_id = r.ward_id
    JOIN vehicles v ON v.vehicle_id = r.vehicle_id
    ORDER BY w.ward_no, r.status = \'Published\' DESC, r.created_at DESC')->fetchAll();

$selected_ward = isset($_GET['ward']) ? (int) $_GET['ward'] : ($wards ? (int) $wards[0]['ward_id'] : 0);
$ward_options = [];
foreach ($wards as $w) { $ward_options[$w['ward_id']] = $w['ward_no'] . ' · ' . $w['ward_name']; }
$vehicle_options = [];
foreach ($vehicles as $v) {
    $vehicle_options[$v['vehicle_id']] = $v['reg_no'] . ' · ' . number_format($v['capacity_kg']) . ' kg' . ($v['status'] === 'Maintenance' ? ' (maintenance)' : '');
}
// Default vehicle: the one scheduled 'Daily' for the selected ward, if any
$st = $pdo->prepare("SELECT vehicle_id FROM schedules WHERE ward_id = ? ORDER BY collection_day = 'Daily' DESC, start_time LIMIT 1");
$st->execute([$selected_ward]);
$default_vehicle = $st->fetchColumn();

$data = [
    'wards' => $wards, 'points' => $points, 'vehicles' => $vehicles,
    'routes' => array_map(function ($r) {
        return [
            'id' => (int) $r['route_id'], 'ward_id' => (int) $r['ward_id'], 'vehicle_id' => (int) $r['vehicle_id'],
            'stops' => json_decode($r['stops_json'], true), 'geometry' => $r['geometry_json'] ? json_decode($r['geometry_json'], true) : null,
            'existing_km' => (float) $r['existing_km'], 'optimized_km' => (float) $r['optimized_km'], 'trips' => (int) $r['trips'],
            'source' => $r['distance_source'], 'status' => $r['status'], 'vehicle_type' => $r['vehicle_type'],
        ];
    }, $routes),
];

$page_title = 'Route optimizer';
$active = 'routes';
$page_scripts = ['assets/js/route.js', 'assets/js/optimizer.js'];
include __DIR__ . '/includes/header.php';
?>
<section class="opt">
  <div class="card opt-panel">
    <form id="optForm" class="form">
      <label>Ward <select id="optWard"><?= options($ward_options, $selected_ward, true) ?></select></label>
      <label>Vehicle <select id="optVehicle"><?= options($vehicle_options, $default_vehicle, true) ?></select></label>
      <fieldset class="seg">
        <legend>Distances</legend>
        <label><input type="radio" name="source" value="road" checked> Real roads (OSRM, needs internet)</label>
        <label><input type="radio" name="source" value="straight"> Straight line × 1.3 (offline)</label>
      </fieldset>
      <button class="btn btn-accent btn-wide" id="optBtn" <?= $wards && $vehicles ? '' : 'disabled' ?>><?= icon('route') ?>Optimise route</button>
    </form>
    <p id="optStatus" class="status" aria-live="polite">Pick a ward and a vehicle, then optimise. The existing route follows the “existing route order” of each point.</p>

    <div id="optResult" hidden>
      <table class="table compare">
        <thead><tr><th></th><th class="num">Existing</th><th class="num">Optimised</th><th class="num">Change</th></tr></thead>
        <tbody id="compareBody"></tbody>
      </table>
      <p id="optNote" class="hint"></p>
      <form method="post" id="saveForm" class="save-row">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="ward_id"><input type="hidden" name="vehicle_id">
        <input type="hidden" name="stops_json"><input type="hidden" name="geometry_json">
        <input type="hidden" name="trips"><input type="hidden" name="existing_km"><input type="hidden" name="optimized_km">
        <input type="hidden" name="distance_source">
        <button class="btn btn-ghost" name="publish" value="0">Save as draft</button>
        <button class="btn btn-primary" name="publish" value="1">Save and publish</button>
      </form>
    </div>
  </div>

  <div class="card opt-mapcard">
    <div class="card-head"><h2 id="mapTitle">Map</h2>
      <div class="legend"><span class="ln new"></span>Optimised <span class="ln old"></span>Existing <span class="sq"></span>Depot</div>
    </div>
    <div id="optMap" class="map map-tall"></div>
  </div>
</section>

<section class="card" id="stopsCard" hidden>
  <div class="card-head"><h2>Stop order</h2><span class="muted small" id="stopsMeta"></span></div>
  <div class="scroll"><table class="table"><thead><tr><th class="num">Stop</th><th>Trip</th><th>Collection point</th><th>Type</th><th class="num">kg</th><th class="num">Load after</th><th class="num">Km so far</th><th class="num">Arrives after</th></tr></thead><tbody id="stopsBody"></tbody></table></div>
</section>

<section class="card">
  <div class="card-head"><h2>Saved routes <span class="count"><?= count($routes) ?></span></h2></div>
  <?php if (!$routes): ?>
    <p class="empty">No routes saved yet. Optimise a ward and save the result.</p>
  <?php else: ?>
  <div class="scroll">
    <table class="table">
      <thead><tr><th>#</th><th>Ward</th><th>Vehicle</th><th class="num">Existing</th><th class="num">Optimised</th><th class="num">Saving</th><th class="num">Trips</th><th>Status</th><th>Saved</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($routes as $r): ?>
        <tr>
          <td><?= (int) $r['route_id'] ?></td>
          <td class="nowrap"><b><?= e($r['ward_no']) ?></b> <?= e($r['ward_name']) ?></td>
          <td class="nowrap"><?= e($r['reg_no']) ?></td>
          <td class="num nowrap"><?= number_format($r['existing_km'], 2) ?> km</td>
          <td class="num nowrap"><?= number_format($r['optimized_km'], 2) ?> km</td>
          <td class="num good"><?= number_format((1 - $r['optimized_km'] / $r['existing_km']) * 100, 1) ?>%</td>
          <td class="num"><?= (int) $r['trips'] ?></td>
          <td><span class="chip <?= $r['status'] === 'Published' ? 'chip-ok' : '' ?>"><?= e($r['status']) ?></span><?= $r['distance_source'] === 'straight-line' ? '<br><span class="muted small">straight-line</span>' : '' ?></td>
          <td class="small nowrap"><?= e(fmt_datetime($r['created_at'])) ?></td>
          <td class="actions">
            <button type="button" class="btn-icon" data-show-route="<?= (int) $r['route_id'] ?>"><?= icon('route') ?><span>View</span></button>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="route_id" value="<?= (int) $r['route_id'] ?>">
              <?php if ($r['status'] === 'Published'): ?>
                <button class="btn-icon" name="action" value="unpublish"><span>Unpublish</span></button>
              <?php else: ?>
                <button class="btn-icon ok" name="action" value="publish"><span>Publish</span></button>
              <?php endif; ?>
            </form>
            <form method="post" class="js-confirm" data-confirm="Delete route #<?= (int) $r['route_id'] ?> for <?= e($r['ward_no']) ?>?<?= $r['status'] === 'Published' ? ' It is published, so citizens will stop seeing it.' : '' ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="route_id" value="<?= (int) $r['route_id'] ?>">
              <button class="btn-icon danger" title="Delete"><?= icon('trash') ?><span>Delete</span></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<p class="muted small">Estimates use 15 km/h average speed, 3 minutes per stop and 10 minutes to unload per trip; fuel uses assumed mileage per vehicle type (see assets/js/route.js).</p>
<script type="application/json" id="page-data"><?= json_for_script($data) ?></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
