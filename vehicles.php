<?php
/* vehicles.php — INSERT, UPDATE, DELETE and DISPLAY vehicles */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

/* ---------- INSERT / UPDATE / DELETE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    $id     = (int) input('vehicle_id');

    try {
        if ($action === 'insert' || $action === 'update') {
            $reg    = strtoupper(preg_replace('/\s+/', '-', input('reg_no')));
            $type   = input('vehicle_type');
            $cap    = (int) input('capacity_kg');
            $driver = input('driver_name');
            $phone  = preg_replace('/\D/', '', input('driver_phone'));
            $status = input('status') === 'Maintenance' ? 'Maintenance' : 'Available';

            $errors = [];
            if (!preg_match('/^[A-Z]{2}-?\d{1,2}-?[A-Z]{0,3}-?\d{1,4}$/', $reg)) $errors[] = 'Registration number looks wrong (example: KA-05-AB-1234).';
            if (!in_array($type, $VEHICLE_TYPES, true)) $errors[] = 'Choose a vehicle type.';
            if ($cap < 50 || $cap > 20000) $errors[] = 'Capacity must be between 50 and 20000 kg.';
            if ($driver === '') $errors[] = 'Enter the driver name.';
            if ($phone !== '' && strlen($phone) !== 10) $errors[] = 'Phone number must have 10 digits.';
            if ($errors) {
                remember_input();
                flash('error', implode(' ', $errors));
                redirect('vehicles.php' . ($action === 'update' ? '?edit=' . $id : ''));
            }

            if ($action === 'insert') {
                $sql = 'INSERT INTO vehicles (reg_no, vehicle_type, capacity_kg, driver_name, driver_phone, status)
                        VALUES (?, ?, ?, ?, ?, ?)';
                $pdo->prepare($sql)->execute([$reg, $type, $cap, $driver, $phone ?: null, $status]);
                log_activity('INSERT', "Vehicle $reg added");
                flash('success', "Vehicle $reg added.");
            } else {
                $sql = 'UPDATE vehicles SET reg_no = ?, vehicle_type = ?, capacity_kg = ?, driver_name = ?, driver_phone = ?, status = ?
                        WHERE vehicle_id = ?';
                $pdo->prepare($sql)->execute([$reg, $type, $cap, $driver, $phone ?: null, $status, $id]);
                log_activity('UPDATE', "Vehicle $reg updated");
                flash('success', "Vehicle $reg updated.");
            }
        } elseif ($action === 'delete') {
            $row = $pdo->prepare('SELECT reg_no FROM vehicles WHERE vehicle_id = ?');
            $row->execute([$id]);
            $reg = $row->fetchColumn();

            $st = $pdo->prepare('DELETE FROM vehicles WHERE vehicle_id = ?');
            $st->execute([$id]);
            if ($st->rowCount() > 0) {
                log_activity('DELETE', "Vehicle $reg deleted");
                flash('success', "Vehicle $reg deleted, with its schedules and routes.");
            } else {
                flash('error', 'That vehicle was already deleted.');
            }
        }
    } catch (PDOException $ex) {
        remember_input();
        flash('error', db_error_message($ex));
        redirect('vehicles.php' . ($action === 'update' ? '?edit=' . $id : ''));
    }
    redirect('vehicles.php');
}

/* ---------- DISPLAY ---------- */
$vehicles = $pdo->query('SELECT v.*,
        (SELECT COUNT(*) FROM schedules s WHERE s.vehicle_id = v.vehicle_id) AS schedule_count,
        (SELECT GROUP_CONCAT(DISTINCT w.ward_no ORDER BY w.ward_no SEPARATOR \', \')
           FROM schedules s JOIN wards w ON w.ward_id = s.ward_id WHERE s.vehicle_id = v.vehicle_id) AS wards
    FROM vehicles v
    ORDER BY v.reg_no')->fetchAll();

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM vehicles WHERE vehicle_id = ?');
    $st->execute([(int) $_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

$page_title = 'Vehicles';
$active = 'vehicles';
include __DIR__ . '/includes/header.php';
?>
<div class="crud">
  <section class="card form-card" id="form">
    <div class="card-head">
      <h2><?= $edit ? 'Edit vehicle ' . e($edit['reg_no']) : 'Add a vehicle' ?></h2>
      <?php if ($edit): ?><a href="vehicles.php" class="small">Cancel edit</a><?php endif; ?>
    </div>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'insert' ?>">
      <input type="hidden" name="vehicle_id" value="<?= $edit ? (int) $edit['vehicle_id'] : '' ?>">
      <label>Registration no. <input name="reg_no" value="<?= e(val('reg_no', $edit)) ?>" placeholder="KA-05-AB-1234" maxlength="20" required></label>
      <div class="two">
        <label>Type <select name="vehicle_type"><?= options($VEHICLE_TYPES, val('vehicle_type', $edit, 'Auto tipper')) ?></select></label>
        <label>Capacity (kg) <input name="capacity_kg" type="number" min="50" max="20000" value="<?= e(val('capacity_kg', $edit, 750)) ?>" required></label>
      </div>
      <label>Driver name <input name="driver_name" value="<?= e(val('driver_name', $edit)) ?>" maxlength="100" required></label>
      <div class="two">
        <label>Driver phone <span class="optional">optional</span> <input name="driver_phone" inputmode="numeric" value="<?= e(val('driver_phone', $edit)) ?>" placeholder="10 digits" maxlength="12"></label>
        <label>Status <select name="status"><?= options($VEHICLE_STATUS, val('status', $edit, 'Available')) ?></select></label>
      </div>
      <p class="hint">Capacity decides how many trips a route needs: the vehicle returns to the depot to unload when it is full.</p>
      <button class="btn btn-primary btn-wide"><?= $edit ? 'Save changes' : 'Insert vehicle' ?></button>
    </form>
  </section>

  <section class="card table-card">
    <div class="card-head">
      <h2>All vehicles <span class="count" data-count-for="vehicleTable"><?= count($vehicles) ?></span></h2>
      <input class="search" type="search" placeholder="Search vehicles" data-filter="vehicleTable" aria-label="Search vehicles">
    </div>
    <?php if (!$vehicles): ?>
      <p class="empty">No vehicles yet. Add the first one with the form.</p>
    <?php else: ?>
    <div class="scroll">
      <table class="table" id="vehicleTable">
        <thead><tr><th>Registration</th><th>Type</th><th class="num">Capacity</th><th>Driver</th><th>Status</th><th>Wards</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($vehicles as $v): ?>
          <tr class="<?= $edit && $edit['vehicle_id'] == $v['vehicle_id'] ? 'editing' : '' ?>">
            <td class="nowrap"><b><?= e($v['reg_no']) ?></b></td>
            <td><?= e($v['vehicle_type']) ?></td>
            <td class="num nowrap"><?= number_format($v['capacity_kg']) ?> kg</td>
            <td><?= e($v['driver_name']) ?><?php if ($v['driver_phone']): ?><br><span class="muted small"><?= e($v['driver_phone']) ?></span><?php endif; ?></td>
            <td><span class="chip <?= $v['status'] === 'Available' ? 'chip-ok' : 'chip-warn' ?>"><?= e($v['status']) ?></span></td>
            <td class="small"><?= $v['wards'] ? e($v['wards']) . ' <span class="muted">(' . (int) $v['schedule_count'] . ' schedules)</span>' : '<span class="muted">Not scheduled</span>' ?></td>
            <td class="actions">
              <a class="btn-icon" href="vehicles.php?edit=<?= (int) $v['vehicle_id'] ?>#form" title="Edit"><?= icon('edit') ?><span>Edit</span></a>
              <form method="post" class="js-confirm" data-confirm="Delete vehicle <?= e($v['reg_no']) ?>? Its <?= (int) $v['schedule_count'] ?> schedules and any routes using it will be deleted too.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="vehicle_id" value="<?= (int) $v['vehicle_id'] ?>">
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
<?php include __DIR__ . '/includes/footer.php'; ?>
