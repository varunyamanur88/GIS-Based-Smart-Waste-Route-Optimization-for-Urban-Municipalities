<?php
/* logout.php — end the admin session */
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    log_activity('LOGOUT', 'Admin logged out');
}
$_SESSION = [];
session_destroy();
redirect('index.php');
