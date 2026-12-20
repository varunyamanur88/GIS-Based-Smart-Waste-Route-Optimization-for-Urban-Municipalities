<?php
/* wards.php — INSERT, UPDATE, DELETE and DISPLAY wards */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

/* ---------- INSERT / UPDATE / DELETE (the form posts back to this page) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    $id     = (int) input('ward_id');

    try {
        if ($action === 'insert' || $action === 'update') {
            $ward_no    = strtoupper(input('ward_no'));
            $ward_name  = input('ward_name');
            $zone       = input('zone');
            $depot_name = input('depot_name');
            $lat        = input('depot_lat');
            $lng        = input('depot_lng');

            $errors = [];
            if ($ward_no === '' || $ward_name === '' || $zone === '' || $depot_name === '') $errors[] = 'Fill in every field.';
            if (!valid_lat($lat) || !valid_lng($lng)) $errors[] = 'Click the map to set the depot location.';
            if ($errors) {
                remember_input();
                flash('error', implode(' ', $errors));
                redirect('wards.php' . ($action === 'update' ? '?edit=' . $id : ''));
            }

            if ($action === 'insert') {
                $sql = 'INSERT INTO wards (ward_no, ward_name, zone, depot_name, depot_lat, depot_lng)
                        VALUES (?, ?, ?, ?, ?, ?)';
                $pdo->prepare($sql)->execute([$ward_no, $ward_name, $zone, $depot_name, $lat, $lng]);
                log_activity('INSERT', "Ward $ward_no ($ward_name) added");
                flash('success', "Ward $ward_no added.");
            } else {
                $sql = 'UPDATE wards SET ward_no = ?, ward_name = ?, zone = ?, depot_name = ?, depot_lat = ?, depot_lng = ?
                        WHERE ward_id = ?';
                $pdo->prepare($sql)->execute([$ward_no, $ward_name, $zone, $depot_name, $lat, $lng, $id]);
                log_activity('UPDATE', "Ward $ward_no ($ward_name) updated");
                flash('success', "Ward $ward_no updated.");
            }
        } elseif ($action === 'delete') {
            $row = $pdo->prepare('SELECT ward_no FROM wards WHERE ward_id = ?');
            $row->execute([$id]);
            $ward_no = $row->fetchColumn();

            // ON DELETE CASCADE also removes this ward's points, schedules and routes
            $st = $pdo->prepare('DELETE FROM wards WHERE ward_id = ?');
            $st->execute([$id]);
            if ($st->rowCount() > 0) {
                log_activity('DELETE', "Ward $ward_no deleted");
                flash('success', "Ward $ward_no deleted, with its collection points, schedules and routes.");
            } else {
                flash('error', 'That ward was already deleted.');
            }
        }
    } catch (PDOException $ex) {
        remember_input();
        flash('error', db_error_message($ex));
        redirect('wards.php' . ($action === 'update' ? '?edit=' . $id : ''));
    }
    redirect('wards.php');
}

/* ---------- DISPLAY (SELECT) ---------- */
$wards = $pdo->query('SELECT w.*, s.active_points, s.kg_per_day,
        (SELECT COUNT(*) FROM schedules sc WHERE sc.ward_id = w.ward_id) AS schedule_count,
        (SELECT COUNT(*) FROM routes r WHERE r.ward_id = w.ward_id AND r.status = \'Published\') AS published
    FROM wards w
    JOIN ward_summary s ON s.ward_id = w.ward_id
    ORDER BY w.ward_no')->fetchAll();

// Row being edited (when ?edit=ID is in the URL)
$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM wards WHERE ward_id = ?');
    $st->execute([(int) $_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

$page_title = 'Wards';
$active = 'wards';
include __DIR__ . '/includes/header.php';
?>
<div class="crud">
  <section class="card form-card" id="form">
    <div class="card-head">
      <h2><?= $edit ? 'Edit ward ' . e($edit['ward_no']) : 'Add a ward' ?></h2>
      <?php if ($edit): ?><a href="wards.php" class="small">Cancel edit</a><?php endif; ?>
    </div>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'insert' ?>">
      <input type="hidden" name="ward_id" value="<?= $edit ? (int) $edit['ward_id'] : '' ?>">
      <div class="two">
        <label>Ward no. <input name="ward_no" value="<?= e(val('ward_no', $edit)) ?>" placeholder="W-04" maxlength="10" required></label>
        <label>Zone <input name="zone" value="<?= e(val('zone', $edit, 'South')) ?>" maxlength="50" required></label>
      </div>
      <label>Ward name <input name="ward_name" value="<?= e(val('ward_name', $edit)) ?>" placeholder="Jayanagar 3rd Block" maxlength="100" required></label>
      <label>Depot / start point name <input name="depot_name" value="<?= e(val('depot_name', $edit)) ?>" placeholder="Ward depot, 11th Main Road" maxlength="150" required></label>
      <p class="hint">Click the map to place the depot. Routes start and end here.</p>
      <div class="map map-pick map-picker" data-lat="#depot_lat" data-lng="#depot_lng" data-kind="depot"></div>
      <div class="two">
        <label>Latitude <input id="depot_lat" name="depot_lat" type="number" step="0.000001" min="-90" max="90" value="<?= e(val('depot_lat', $edit)) ?>" required></label>
        <label>Longitude <input id="depot_lng" name="depot_lng" type="number" step="0.000001" min="-180" max="180" value="<?= e(val('depot_lng', $edit)) ?>" required></label>
      </div>
      <button class="btn btn-primary btn-wide"><?= $edit ? 'Save changes' : 'Insert ward' ?></button>
    </form>
  </section>

  <section class="card table-card">
    <div class="card-head">
      <h2>All wards <span class="count" data-count-for="wardTable"><?= count($wards) ?></span></h2>
      <input class="search" type="search" placeholder="Search wards" data-filter="wardTable" aria-label="Search wards">
    </div>
    <?php if (!$wards): ?>
      <p class="empty">No wards yet. Add the first one with the form.</p>
    <?php else: ?>
    <div class="scroll">
      <table class="table" id="wardTable">
        <thead><tr><th>Ward</th><th>Zone</th><th>Depot</th><th class="num">Points</th><th class="num">Waste/day</th><th class="num">Schedules</th><th>Route</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($wards as $w): ?>
          <tr class="<?= $edit && $edit['ward_id'] == $w['ward_id'] ? 'editing' : '' ?>">
            <td><b><?= e($w['ward_no']) ?></b><br><?= e($w['ward_name']) ?></td>
            <td><?= e($w['zone']) ?></td>
            <td class="small"><?= e($w['depot_name']) ?><br><span class="muted"><?= e($w['depot_lat']) ?>, <?= e($w['depot_lng']) ?></span></td>
            <td class="num"><a href="points.php?ward=<?= (int) $w['ward_id'] ?>"><?= (int) $w['active_points'] ?></a></td>
            <td class="num nowrap"><?= number_format($w['kg_per_day']) ?> kg</td>
            <td class="num"><?= (int) $w['schedule_count'] ?></td>
            <td><?= $w['published'] ? '<span class="chip chip-ok">Published</span>' : '<span class="chip">None</span>' ?></td>
            <td class="actions">
              <a class="btn-icon" href="wards.php?edit=<?= (int) $w['ward_id'] ?>#form" title="Edit"><?= icon('edit') ?><span>Edit</span></a>
              <form method="post" class="js-confirm" data-confirm="Delete ward <?= e($w['ward_no']) ?> (<?= e($w['ward_name']) ?>)? Its <?= (int) $w['active_points'] ?> collection points, schedules and routes will be deleted too.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="ward_id" value="<?= (int) $w['ward_id'] ?>">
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
// Other depots shown faintly on the picker map
$context = ['depots' => array_map(function ($w) { return ['lat' => $w['depot_lat'], 'lng' => $w['depot_lng'], 'label' => $w['ward_no']]; }, $wards)];
?>
<script type="application/json" id="page-data"><?= json_for_script($context) ?></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
