<?php
/* login.php — admin login (password checked with password_verify against a bcrypt hash) */
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = input('username');
    $password = isset($_POST['password']) ? (string) $_POST['password'] : '';

    $st = db()->prepare('SELECT admin_id, password_hash, full_name FROM admins WHERE username = ?');
    $st->execute([$username]);
    $admin = $st->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);               // new session id after login
        $_SESSION['admin_id']   = (int) $admin['admin_id'];
        $_SESSION['admin_name'] = $admin['full_name'];
        log_activity('LOGIN', $username . ' logged in');
        redirect('dashboard.php');
    }
    $error = 'Wrong username or password.';
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin login · Smart Waste</title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="plain login-page">
<main class="login-card">
  <a class="brand dark" href="index.php"><span class="brand-mark"><?= icon('route') ?></span><span><b>Smart Waste</b><small>Municipality admin</small></span></a>
  <h1>Log in</h1>
  <?php foreach (get_flashes() as $f): ?>
    <div class="alert alert-<?= e($f[0]) ?>"><?= e($f[1]) ?></div>
  <?php endforeach; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Username <input name="username" value="<?= e($username) ?>" required autocomplete="username" autofocus></label>
    <label>Password <input name="password" type="password" required autocomplete="current-password"></label>
    <button class="btn btn-primary btn-wide">Log in</button>
  </form>
  <p class="muted small">Demo login: <b>admin</b> / <b>admin123</b></p>
  <p class="small"><a href="citizen.php">Looking for collection timings? Open the citizen view</a></p>
</main>
</body>
</html>
