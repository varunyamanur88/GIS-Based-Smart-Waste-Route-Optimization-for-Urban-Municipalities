<?php
/*
 * includes/header.php — top of every admin page (sidebar + title bar + messages)
 * Set $page_title and $active before including this file.
 */
$nav = [
    'dashboard' => ['Dashboard', 'dashboard.php', 'dashboard'],
    'wards'     => ['Wards', 'wards.php', 'ward'],
    'points'    => ['Collection points', 'points.php', 'point'],
    'vehicles'  => ['Vehicles', 'vehicles.php', 'truck'],
    'schedules' => ['Schedules', 'schedules.php', 'calendar'],
    'routes'    => ['Route optimizer', 'routes.php', 'route'],
];
$active = isset($active) ? $active : '';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title) ?> · Smart Waste Admin</title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="admin">
<aside class="sidebar" id="sidebar">
  <a class="brand" href="dashboard.php">
    <span class="brand-mark"><?= icon('route') ?></span>
    <span><b>Smart Waste</b><small>Municipality admin</small></span>
  </a>
  <nav>
    <?php foreach ($nav as $key => $item): ?>
      <a href="<?= e($item[1]) ?>" class="<?= $key === $active ? 'on' : '' ?>"><?= icon($item[2]) ?><?= e($item[0]) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="side-foot">
    <a href="citizen.php" target="_blank" rel="noopener"><?= icon('people') ?>Citizen view</a>
    <a href="logout.php"><?= icon('logout') ?>Log out</a>
  </div>
</aside>
<div class="scrim" data-close-sidebar></div>
<div class="main">
  <header class="topbar">
    <button class="menu-btn" type="button" aria-label="Open menu" data-open-sidebar><?= icon('menu') ?></button>
    <h1><?= e($page_title) ?></h1>
    <span class="who">Signed in as <b><?= e(isset($_SESSION['admin_name']) ? $_SESSION['admin_name'] : 'Admin') ?></b></span>
  </header>
  <main class="content">
    <?php foreach (get_flashes() as $f): ?>
      <div class="alert alert-<?= e($f[0]) ?>" role="status"><?= e($f[1]) ?></div>
    <?php endforeach; ?>
