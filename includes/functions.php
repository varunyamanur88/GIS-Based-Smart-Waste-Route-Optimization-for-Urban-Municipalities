<?php
/*
 * includes/functions.php — helpers shared by every page
 * (session, login check, CSRF protection, flash messages, form values, logging)
 */
require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kolkata');

// Values allowed by the ENUM columns in the database
$WASTE_TYPES     = ['Mixed', 'Wet', 'Dry', 'Bulk'];
$VEHICLE_TYPES   = ['Auto tipper', 'Tractor trailer', 'Compactor'];
$VEHICLE_STATUS  = ['Available', 'Maintenance'];
$DAYS            = ['Daily', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$SCHEDULE_WASTE  = ['All', 'Wet', 'Dry', 'Bulk'];

// Form values kept after a failed submit, so the user does not retype everything
$OLD = isset($_SESSION['old']) ? $_SESSION['old'] : [];
unset($_SESSION['old']);

/* ---------- output ---------- */

// Escape text before printing it into HTML (prevents XSS)
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Safe way to hand PHP data to JavaScript inside <script type="application/json">
function json_for_script($data)
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

function fmt_time($time)
{
    return date('g:i A', strtotime($time));
}

function fmt_datetime($dt)
{
    return $dt ? date('j M Y, g:i A', strtotime($dt)) : '—';
}

/* ---------- flash messages (shown once after a redirect) ---------- */

function flash($type, $message)
{
    $_SESSION['flash'][] = [$type, $message];
}

function get_flashes()
{
    $list = isset($_SESSION['flash']) ? $_SESSION['flash'] : [];
    unset($_SESSION['flash']);
    return $list;
}

/* ---------- login ---------- */

function is_logged_in()
{
    return !empty($_SESSION['admin_id']);
}

function require_login()
{
    if (!is_logged_in()) {
        flash('error', 'Please log in to open the admin portal.');
        redirect('login.php');
    }
}

/* ---------- CSRF protection: every POST form carries a secret token ---------- */

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function verify_csrf()
{
    $sent = isset($_POST['csrf']) ? $_POST['csrf'] : '';
    if (!hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('The form expired. Go back, reload the page and try again.');
    }
}

/* ---------- form input ---------- */

function input($key)
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : '';
}

function remember_input()
{
    $_SESSION['old'] = $_POST;
}

// Value for a form field: what the user just typed > the row being edited > default
function val($key, $row = null, $default = '')
{
    global $OLD;
    if (array_key_exists($key, $OLD)) return $OLD[$key];
    if ($row && array_key_exists($key, $row)) return $row[$key];
    return $default;
}

// <option> tags. Plain list: value = label. $keyed = true: array keys are the values (e.g. ward_id => name).
function options($items, $selected, $keyed = false)
{
    $html = '';
    foreach ($items as $value => $label) {
        if (!$keyed) $value = $label;
        $sel = ((string) $value === (string) $selected) ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $html;
}

function valid_lat($v) { return is_numeric($v) && $v >= -90 && $v <= 90; }
function valid_lng($v) { return is_numeric($v) && $v >= -180 && $v <= 180; }

/* ---------- activity log ---------- */

function log_activity($action, $details)
{
    $st = db()->prepare('INSERT INTO activity_log (admin_id, action, details) VALUES (?, ?, ?)');
    $details = function_exists('mb_substr') ? mb_substr($details, 0, 255) : substr($details, 0, 255);
    $st->execute([isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : null, $action, $details]);
}

/* ---------- database errors in plain words ---------- */

function db_error_message(PDOException $ex)
{
    $code = isset($ex->errorInfo[1]) ? (int) $ex->errorInfo[1] : 0;
    if ($code === 1062) return 'That value already exists. Ward numbers and vehicle registration numbers must be unique.';
    if ($code === 1452) return 'The selected ward or vehicle does not exist any more.';
    if ($code === 4025 || $code === 3819) return 'A value is outside the allowed range (check coordinates, capacity or times).';
    return 'Database error: ' . $ex->getMessage();
}

// Friendly page if MySQL is not running or the database was not imported
set_exception_handler(function ($ex) {
    http_response_code(500);
    $code = 0;
    if ($ex instanceof PDOException) {
        $code = isset($ex->errorInfo[1]) ? (int) $ex->errorInfo[1] : (int) $ex->getCode();
    }
    $hint = 'Start Apache and MySQL in the XAMPP Control Panel.';
    if ($code === 1049 || $code === 1146) {
        $hint = 'The database is missing. Open phpMyAdmin, choose Import and import database/smart_waste.sql.';
    } elseif ($ex instanceof PDOException && strpos($ex->getMessage(), '2002') !== false) {
        $hint = 'MySQL is not running. Start it in the XAMPP Control Panel.';
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Setup needed</title>'
        . '<link rel="stylesheet" href="assets/css/style.css"></head><body class="plain">'
        . '<main class="setup-box"><h1>Can’t reach the database</h1><p>' . e($hint) . '</p>'
        . '<p class="muted">Details: ' . e($ex->getMessage()) . '</p></main></body></html>';
});

/* ---------- small inline icons ---------- */

function icon($name)
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'ward'      => '<path d="M9 4 3 6.5v13L9 17l6 2.5 6-2.5v-13L15 6.5z"/><path d="M9 4v13M15 6.5v13"/>',
        'point'     => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'truck'     => '<path d="M3 6h11v10H3zM14 9h4l3 3.5V16h-7z"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'calendar'  => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'route'     => '<circle cx="6" cy="18" r="2.5"/><circle cx="18" cy="6" r="2.5"/><path d="M8.5 18H15a3.5 3.5 0 0 0 0-7H9a3.5 3.5 0 0 1 0-7h6.5"/>',
        'people'    => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c.6-3.6 3-5.5 6-5.5s5.4 1.9 6 5.5"/><circle cx="17" cy="9" r="2.4"/><path d="M16 14.6c2.6.1 4.4 1.8 5 5.4"/>',
        'logout'    => '<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M10 16l-4-4 4-4M6 12h10"/>',
        'menu'      => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'edit'      => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'trash'     => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
    ];
    $p = isset($paths[$name]) ? $paths[$name] : '';
    return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">' . $p . '</svg>';
}
