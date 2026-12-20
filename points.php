<?php
/* points.php — INSERT, UPDATE, DELETE and DISPLAY collection points */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

$wards = $pdo->query('SELECT ward_id, ward_no, ward_name, depot_lat, depot_lng FROM wards ORDER BY ward_no')->fetchAll();
$ward_options = [];
foreach ($wards as $w) { $ward_options[$w['ward_id']] = $w['ward_no'] . ' · ' . $w['ward_name']; }
$filter = isset($_GET['ward']) ? (int) $_GET['ward'] : 0;

/* ---------- INSERT / UPDATE / DELETE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    $id     = (int) input('point_id');
    $back   = 'points.php' . ($filter ? '?ward=' . $filter : '');

    try {
        if ($action === 'insert' || $action === 'update') {
            $ward_id = (int) input('ward_id');
            $name    = input('point_name');
            $landmark = input('landmark');
            $lat     = input('latitude');
            $lng     = input('longitude');
            $type    = input('waste_type');
            $kg      = (int) input('est_kg_per_day');
            $seq     = input('existing_seq');
            $status  = input('status') === 'Inactive' ? 'Inactive' : 'Active';

            $errors = [];
            if (!isset($ward_options[$ward_id])) $errors[] = 'Choose a ward.';
            if ($name === '') $errors[] = 'Enter a point name.';
            if (!valid_lat($lat) || !valid_lng($lng)) $errors[] = 'Click the map to set the location.';
            if (!in_array($type, $WASTE_TYPES, true)) $errors[] = 'Choose a waste type.';
            if ($kg < 1 || $kg > 5000) $errors[] = 'Waste per day must be between 1 and 5000 kg.';
            if ($errors) {
                remember_input();
                flash('error', implode(' ', $errors));
                redirect('points.php?' . ($action === 'update' ? 'edit=' . $id . '&' : '') . ($filter ? 'ward=' . $filter : ''));
            }

            // Blank sequence = put the point at the end of the ward's existing route
            if ($seq === '' || !ctype_digit($seq)) {
                $st = $pdo->prepare('SELECT COALESCE(MAX(existing_seq), 0) + 1 FROM collection_points WHERE ward_id = ?');
                $st->execute([$ward_id]);
                $seq = (int) $st->fetchColumn();
            }

            if ($action === 'insert') {
                $sql = 'INSERT INTO collection_points
                          (ward_id, point_name, landmark, latitude, longitude, waste_type, est_kg_per_day, existing_seq, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';
                $pdo->prepare($sql)->execute([$ward_id, $name, $landmark, $lat, $lng, $type, $kg, (int) $seq, $status]);
                log_activity('INSERT', "Collection point '$name' added to " . $ward_options[$ward_id]);
                flash('success', "Collection point '$name' added.");
            } else {
                $sql = 'UPDATE collection_points
                        SET ward_id = ?, point_name = ?, landmark = ?, latitude = ?, longitude = ?,
                            waste_type = ?, est_kg_per_day = ?, existing_seq = ?, status = ?
                        WHERE point_id = ?';
                $pdo->prepare($sql)->execute([$ward_id, $name, $landmark, $lat, $lng, $type, $kg, (int) $seq, $status, $id]);
                log_activity('UPDATE', "Collection point '$name' updated");
                flash('success', "Collection point '$name' updated.");
            }
        } elseif ($action === 'delete') {
            $row = $pdo->prepare('SELECT point_name FROM collection_points WHERE point_id = ?');
            $row->execute([$id]);
            $name = $row->fetchColumn();

            $st = $pdo->prepare('DELETE FROM collection_points WHERE point_id = ?');
            $st->execute([$id]);
            if ($st->rowCount() > 0) {
                log_activity('DELETE', "Collection point '$name' deleted");
                flash('success', "Collection point '$name' deleted. Re-run the optimizer for its ward to update the route.");
            } else {
                flash('error', 'That point was already deleted.');
            }
        }
    } catch (PDOException $ex) {
        remember_input();
        flash('error', db_error_message($ex));
    }
    redirect($back);
}

/* ---------- DISPLAY (SELECT with JOIN, optional ward filter) ---------- */
$sql = 'SELECT p.*, w.ward_no, w.ward_name
        FROM collection_points p
        JOIN wards w ON w.ward_id = p.ward_id';
$params = [];
if ($filter) { $sql .= ' WHERE p.ward_id = ?'; $params[] = $filter; }
$sql .= ' ORDER BY w.ward_no, p.existing_seq';
$st = $pdo->prepare($sql);
$st->execute($params);
$points = $st->fetchAll();

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM collection_points WHERE point_id = ?');
    $st->execute([(int) $_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

$page_title = 'Collection points';
$active = 'points';
include __DIR__ . '/includes/header.php';
?>
<?php if (!$wards): ?>
  <div class="alert alert-error">Add a ward first. Every collection point belongs to a ward.</div>
<?php endif; ?>
<div class="crud">
  <section class="card form-card" id="form">
    <div class="card-head">
      <h2><?= $edit ? 'Edit point' : 'Add a collection point' ?></h2>
      <?php if ($edit): ?><a href="points.php<?= $filter ? '?ward=' . $filter : '' ?>" class="small">Cancel edit</a><?php endif; ?>
    </div>
    <form method="post" class="form" action="points.php<?= $filter ? '?ward=' . $filter : '' ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'insert' ?>">
      <input type="hidden" name="point_id" value="<?= $edit ? (int) $edit['point_id'] : '' ?>">
      <label>Ward
        <select name="ward_id" required><?= options($ward_options, val('ward_id', $edit, $filter), true) ?></select>
      </label>
      <label>Point name <input name="point_name" value="<?= e(val('point_name', $edit)) ?>" placeholder="11th Main Road point" maxlength="100" required></label>
      <label>Landmark <span class="optional">optional</span> <input name="landmark" value="<?= e(val('landmark', $edit)) ?>" placeholder="Near the park gate" maxlength="150"></label>
      <div class="two">
        <label>Waste type <select name="waste_type"><?= options($WASTE_TYPES, val('waste_type', $edit, 'Mixed')) ?></select></label>
        <label>Waste per day (kg) <input name="est_kg_per_day" type="number" min="1" max="5000" value="<?= e(val('est_kg_per_day', $edit, 60)) ?>" required></label>
      </div>
      <div class="two">
        <label>Existing route order <input name="existing_seq" type="number" min="1" value="<?= e(val('existing_seq', $edit)) ?>" placeholder="Blank = last"></label>
        <label>Status <select name="status"><?= options(['Active', 'Inactive'], val('status', $edit, 'Active')) ?></select></label>
      </div>
      <p class="hint">Click the map where the bin or pickup spot is. Grey dots are existing points.</p>
      <div class="map map-pick map-picker" data-lat="#latitude" data-lng="#longitude" data-kind="point"></div>
      <div class="two">
        <label>Latitude <input id="latitude" name="latitude" type="number" step="0.000001" min="-90" max="90" value="<?= e(val('latitude', $edit)) ?>" required></label>
        <label>Longitude <input id="longitude" name="longitude" type="number" step="0.000001" min="-180" max="180" value="<?= e(val('longitude', $edit)) ?>" required></label>
      </div>
      <button class="btn btn-primary btn-wide" <?= $wards ? '' : 'disabled' ?>><?= $edit ? 'Save changes' : 'Insert point' ?></button>
    </form>
  </section>

  <section class="card table-card">
    <div class="card-head">
      <h2>Collection points <span class="count" data-count-for="pointTable"><?= count($points) ?></span></h2>
      <div class="filters">
        <form method="get" class="inline-form">
          <select name="ward" aria-label="Filter by ward" onchange="this.form.submit()">
            <?= options([0 => 'All wards'] + $ward_options, $filter, true) ?>
          </select>
          <noscript><button class="btn btn-small">Filter</button></noscript>
        </form>
        <input class="search" type="search" placeholder="Search points" data-filter="pointTable" aria-label="Search points">
      </div>
    </div>
    <?php if (!$points): ?>
      <p class="empty">No collection points<?= $filter ? ' in this ward' : '' ?> yet.</p>
    <?php else: ?>
    <div class="scroll">
      <table class="table" id="pointTable">
        <thead><tr><th class="num">Order</th><th>Point</th><th>Ward</th><th>Type</th><th class="num">kg/day</th><th>Status</th><th>Location</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($points as $p): ?>
          <tr class="<?= $p['status'] === 'Inactive' ? 'dim' : '' ?> <?= $edit && $edit['point_id'] == $p['point_id'] ? 'editing' : '' ?>">
            <td class="num"><?= (int) $p['existing_seq'] ?></td>
            <td><b><?= e($p['point_name']) ?></b><?php if ($p['landmark']): ?><br><span class="muted small"><?= e($p['landmark']) ?></span><?php endif; ?></td>
            <td class="nowrap"><?= e($p['ward_no']) ?></td>
            <td><span class="chip t-<?= e($p['waste_type']) ?>"><?= e($p['waste_type']) ?></span></td>
            <td class="num"><?= (int) $p['est_kg_per_day'] ?></td>
            <td><?= e($p['status']) ?></td>
            <td class="small muted nowrap"><?= e($p['latitude']) ?>,<br><?= e($p['longitude']) ?></td>
            <td class="actions">
              <a class="btn-icon" href="points.php?edit=<?= (int) $p['point_id'] ?><?= $filter ? '&ward=' . $filter : '' ?>#form" title="Edit"><?= icon('edit') ?><span>Edit</span></a>
              <form method="post" action="points.php<?= $filter ? '?ward=' . $filter : '' ?>" class="js-confirm" data-confirm="Delete collection point '<?= e($p['point_name']) ?>' from <?= e($p['ward_no']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="point_id" value="<?= (int) $p['point_id'] ?>">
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
</div>
<?php
$all = $pdo->query("SELECT latitude AS lat, longitude AS lng, point_name AS label FROM collection_points")->fetchAll();
$context = [
    'points' => $all,
    'depots' => array_map(function ($w) { return ['lat' => $w['depot_lat'], 'lng' => $w['depot_lng'], 'label' => $w['ward_no'] . ' depot']; }, $wards),
];
?>
<script type="application/json" id="page-data"><?= json_for_script($context) ?></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
