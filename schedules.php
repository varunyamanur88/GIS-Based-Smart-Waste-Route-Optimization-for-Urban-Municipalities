<?php
/* schedules.php — INSERT, UPDATE, DELETE and DISPLAY collection schedules */
require_once __DIR__ . '/includes/functions.php';
require_login();
$pdo = db();

$ward_options = [];
foreach ($pdo->query('SELECT ward_id, ward_no, ward_name FROM wards ORDER BY ward_no') as $w) {
    $ward_options[$w['ward_id']] = $w['ward_no'] . ' · ' . $w['ward_name'];
}
$vehicle_options = [];
foreach ($pdo->query('SELECT vehicle_id, reg_no, vehicle_type, status FROM vehicles ORDER BY reg_no') as $v) {
    $vehicle_options[$v['vehicle_id']] = $v['reg_no'] . ' · ' . $v['vehicle_type'] . ($v['status'] === 'Maintenance' ? ' (maintenance)' : '');
}

/* ---------- INSERT / UPDATE / DELETE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = input('action');
    $id     = (int) input('schedule_id');

    try {
        if ($action === 'insert' || $action === 'update') {
            $ward_id    = (int) input('ward_id');
            $vehicle_id = (int) input('vehicle_id');
            $day        = input('collection_day');
            $waste      = input('waste_type');
            $start      = input('start_time');
            $end        = input('end_time');

            $errors = [];
            if (!isset($ward_options[$ward_id])) $errors[] = 'Choose a ward.';
            if (!isset($vehicle_options[$vehicle_id])) $errors[] = 'Choose a vehicle.';
            if (!in_array($day, $DAYS, true)) $errors[] = 'Choose a day.';
            if (!in_array($waste, $SCHEDULE_WASTE, true)) $errors[] = 'Choose a waste type.';
            if (!preg_match('/^\d{2}:\d{2}/', $start) || !preg_match('/^\d{2}:\d{2}/', $end) || $end <= $start) $errors[] = 'End time must be after start time.';

            // The same vehicle cannot be in two places at once:
            // look for another schedule of this vehicle on an overlapping day and time
            if (!$errors) {
                $sql = "SELECT COUNT(*) FROM schedules
                        WHERE vehicle_id = ? AND schedule_id <> ?
                          AND (collection_day = ? OR collection_day = 'Daily' OR ? = 'Daily')
                          AND start_time < ? AND end_time > ?";
                $st = $pdo->prepare($sql);
                $st->execute([$vehicle_id, $id, $day, $day, $end, $start]);
                if ($st->fetchColumn() > 0) $errors[] = 'This vehicle already has a collection at that time.';
            }
            if ($errors) {
                remember_input();
                flash('error', implode(' ', $errors));
                redirect('schedules.php' . ($action === 'update' ? '?edit=' . $id : ''));
            }

            if ($action === 'insert') {
                $sql = 'INSERT INTO schedules (ward_id, vehicle_id, collection_day, waste_type, start_time, end_time)
                        VALUES (?, ?, ?, ?, ?, ?)';
                $pdo->prepare($sql)->execute([$ward_id, $vehicle_id, $day, $waste, $start, $end]);
                log_activity('INSERT', "Schedule added: {$ward_options[$ward_id]}, $day $start-$end");
                flash('success', 'Schedule added.');
            } else {
                $sql = 'UPDATE schedules SET ward_id = ?, vehicle_id = ?, collection_day = ?, waste_type = ?, start_time = ?, end_time = ?
                        WHERE schedule_id = ?';
                $pdo->prepare($sql)->execute([$ward_id, $vehicle_id, $day, $waste, $start, $end, $id]);
                log_activity('UPDATE', "Schedule #$id updated");
                flash('success', 'Schedule updated.');
            }
        } elseif ($action === 'delete') {
            $st = $pdo->prepare('DELETE FROM schedules WHERE schedule_id = ?');
            $st->execute([$id]);
            if ($st->rowCount() > 0) {
                log_activity('DELETE', "Schedule #$id deleted");
                flash('success', 'Schedule deleted.');
            } else {
                flash('error', 'That schedule was already deleted.');
            }
        }
    } catch (PDOException $ex) {
        remember_input();
        flash('error', db_error_message($ex));
        redirect('schedules.php' . ($action === 'update' ? '?edit=' . $id : ''));
    }
    redirect('schedules.php');
}

/* ---------- DISPLAY (3-table JOIN) ---------- */
$rows = $pdo->query("SELECT s.*, w.ward_no, w.ward_name, v.reg_no, v.driver_name, v.status AS vstatus
    FROM schedules s
    JOIN wards w    ON w.ward_id = s.ward_id
    JOIN vehicles v ON v.vehicle_id = s.vehicle_id
    ORDER BY w.ward_no, FIELD(s.collection_day, 'Daily','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), s.start_time")->fetchAll();

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM schedules WHERE schedule_id = ?');
    $st->execute([(int) $_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$today = date('l');

$page_title = 'Schedules';
$active = 'schedules';
include __DIR__ . '/includes/header.php';
?>
<?php if (!$ward_options || !$vehicle_options): ?>
  <div class="alert alert-error">Add at least one ward and one vehicle before creating schedules.</div>
<?php endif; ?>
<div class="crud">
  <section class="card form-card" id="form">
    <div class="card-head">
      <h2><?= $edit ? 'Edit schedule' : 'Add a schedule' ?></h2>
      <?php if ($edit): ?><a href="schedules.php" class="small">Cancel edit</a><?php endif; ?>
    </div>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $edit ? 'update' : 'insert' ?>">
      <input type="hidden" name="schedule_id" value="<?= $edit ? (int) $edit['schedule_id'] : '' ?>">
      <label>Ward <select name="ward_id" required><?= options($ward_options, val('ward_id', $edit), true) ?></select></label>
      <label>Vehicle <select name="vehicle_id" required><?= options($vehicle_options, val('vehicle_id', $edit), true) ?></select></label>
      <div class="two">
        <label>Day <select name="collection_day"><?= options($DAYS, val('collection_day', $edit, 'Daily')) ?></select></label>
        <label>Waste type <select name="waste_type"><?= options($SCHEDULE_WASTE, val('waste_type', $edit, 'All')) ?></select></label>
      </div>
      <div class="two">
        <label>Start time <input name="start_time" type="time" value="<?= e(substr(val('start_time', $edit, '06:30'), 0, 5)) ?>" required></label>
        <label>End time <input name="end_time" type="time" value="<?= e(substr(val('end_time', $edit, '09:30'), 0, 5)) ?>" required></label>
      </div>
      <p class="hint">Citizens see these timings on the citizen page. A vehicle can’t be booked twice for the same time.</p>
      <button class="btn btn-primary btn-wide" <?= $ward_options && $vehicle_options ? '' : 'disabled' ?>><?= $edit ? 'Save changes' : 'Insert schedule' ?></button>
    </form>
  </section>

  <section class="card table-card">
    <div class="card-head">
      <h2>All schedules <span class="count" data-count-for="scheduleTable"><?= count($rows) ?></span></h2>
      <input class="search" type="search" placeholder="Search schedules" data-filter="scheduleTable" aria-label="Search schedules">
    </div>
    <?php if (!$rows): ?>
      <p class="empty">No schedules yet.</p>
    <?php else: ?>
    <div class="scroll">
      <table class="table" id="scheduleTable">
        <thead><tr><th>Ward</th><th>Day</th><th>Time</th><th>Waste</th><th>Vehicle</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $is_today = ($r['collection_day'] === 'Daily' || $r['collection_day'] === $today); ?>
          <tr class="<?= $edit && $edit['schedule_id'] == $r['schedule_id'] ? 'editing' : '' ?>">
            <td><b><?= e($r['ward_no']) ?></b><br><span class="small"><?= e($r['ward_name']) ?></span></td>
            <td class="nowrap"><?= e($r['collection_day']) ?><?= $is_today ? ' <span class="chip chip-ok">Today</span>' : '' ?></td>
            <td class="nowrap"><?= e(fmt_time($r['start_time'])) ?> – <?= e(fmt_time($r['end_time'])) ?></td>
            <td><?= e($r['waste_type']) ?></td>
            <td class="nowrap"><?= e($r['reg_no']) ?><br><span class="muted small"><?= e($r['driver_name']) ?></span><?= $r['vstatus'] === 'Maintenance' ? '<br><span class="chip chip-warn">Maintenance</span>' : '' ?></td>
            <td class="actions">
              <a class="btn-icon" href="schedules.php?edit=<?= (int) $r['schedule_id'] ?>#form" title="Edit"><?= icon('edit') ?><span>Edit</span></a>
              <form method="post" class="js-confirm" data-confirm="Delete the <?= e($r['collection_day']) ?> <?= e(fmt_time($r['start_time'])) ?> schedule for <?= e($r['ward_no']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="schedule_id" value="<?= (int) $r['schedule_id'] ?>">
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
