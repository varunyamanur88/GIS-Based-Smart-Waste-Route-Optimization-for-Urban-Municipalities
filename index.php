<?php
/* index.php — public landing page: choose the admin portal or the citizen view */
require_once __DIR__ . '/includes/functions.php';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Smart Waste Route Optimization</title>
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="plain">
<header class="pub-bar">
  <a class="brand dark" href="index.php"><span class="brand-mark"><?= icon('route') ?></span><span><b>Smart Waste</b><small>Route optimization</small></span></a>
  <nav><a href="citizen.php">Collection timings</a><a href="login.php" class="btn btn-small">Admin login</a></nav>
</header>

<section class="hero">
  <div class="hero-text">
    <h1>Shorter waste collection routes, and timings every citizen can see</h1>
    <p>A GIS tool for urban municipalities. Admins record wards, collection points, vehicles and schedules, then plan
      the shortest route on real roads. Citizens look up when the vehicle reaches their street.</p>
    <div class="hero-actions">
      <a class="btn btn-accent" href="login.php"><?= icon('dashboard') ?>Open admin portal</a>
      <a class="btn btn-ghost" href="citizen.php"><?= icon('people') ?>See collection timings</a>
    </div>
  </div>
  <!-- Illustration: a street grid with the old route (dashed) and the optimised route -->
  <svg class="hero-art" viewBox="0 0 520 380" role="img" aria-label="Map sketch: dashed old route and shorter optimised route between collection points">
    <rect width="520" height="380" rx="22" fill="#e9efe9"/>
    <g stroke="#fff" stroke-width="14" stroke-linecap="round">
      <path d="M40 80H480M40 190H480M40 300H480M110 30V350M250 30V350M390 30V350"/>
    </g>
    <g fill="#d5e2d6"><rect x="128" y="98" width="104" height="74" rx="8"/><rect x="268" y="98" width="104" height="74" rx="8"/><rect x="128" y="208" width="104" height="74" rx="8"/><rect x="268" y="208" width="104" height="74" rx="8"/></g>
    <path d="M110 300 H250 V80 H110 V190 H390 V80 V300 H110" fill="none" stroke="#7b8780" stroke-width="4" stroke-dasharray="10 9"/>
    <path d="M110 300 L110 190 L110 80 L250 80 L390 80 L390 190 L390 300 L250 300 Z" fill="none" stroke="#f26b1d" stroke-width="6" stroke-linejoin="round"/>
    <g font-family="Figtree, sans-serif" font-weight="700" font-size="15" text-anchor="middle">
      <rect x="92" y="282" width="36" height="36" rx="8" fill="#0f3d2e"/><text x="110" y="305" fill="#fff">D</text>
      <g fill="#f26b1d"><circle cx="110" cy="190" r="15"/><circle cx="110" cy="80" r="15"/><circle cx="250" cy="80" r="15"/><circle cx="390" cy="80" r="15"/><circle cx="390" cy="190" r="15"/><circle cx="390" cy="300" r="15"/><circle cx="250" cy="300" r="15"/></g>
      <g fill="#fff"><text x="110" y="195">1</text><text x="110" y="85">2</text><text x="250" y="85">3</text><text x="390" y="85">4</text><text x="390" y="195">5</text><text x="390" y="305">6</text><text x="250" y="305">7</text></g>
    </g>
    <g font-family="Figtree, sans-serif" font-size="14" font-weight="600">
      <rect x="300" y="336" width="196" height="30" rx="15" fill="#fff"/>
      <line x1="316" y1="351" x2="342" y2="351" stroke="#f26b1d" stroke-width="5"/><text x="350" y="356" fill="#1b2421">Optimised</text>
      <line x1="424" y1="351" x2="446" y2="351" stroke="#7b8780" stroke-width="3" stroke-dasharray="6 5"/><text x="452" y="356" fill="#1b2421">Old</text>
    </g>
  </svg>
</section>

<section class="band features">
  <article><?= icon('ward') ?><h2>Record everything once</h2><p>Wards, depots, collection points, vehicles and schedules are stored in one MySQL database with insert, edit, delete and display screens.</p></article>
  <article><?= icon('route') ?><h2>Plan on real roads</h2><p>Road distances come from OpenStreetMap through OSRM. The optimizer respects vehicle capacity and compares the new route with the existing one.</p></article>
  <article><?= icon('people') ?><h2>Publish for citizens</h2><p>Only published routes appear on the citizen page, with the stop list, collection days and an estimated pickup time for each stop.</p></article>
</section>

<footer class="pub-foot">CSE Mini Project 2026-27 · Map data © OpenStreetMap contributors</footer>
</body>
</html>
