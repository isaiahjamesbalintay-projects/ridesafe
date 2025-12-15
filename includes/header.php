<?php
require_once __DIR__ . '/auth.php';
$config = require __DIR__ . '/config.php';
$user = current_user();
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>TBS RBAC</title>
  <link rel="stylesheet" href="<?= e($config['base_url']) ?>/assets/css/styles.css">
  <!-- Leaflet global CSS (safe to include once, used in on-demand modals) -->
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" data-leaflet>
</head>
<body>
<header>
  <nav class="navbar">
    <div class="container">
      <a class="brand" href="<?= e($config['base_url']) ?>/">TBS</a>
      <ul class="nav">
        <?php if ($user): ?>
          <?php if ($user['role'] === 'admin'): ?>
            <li><a href="<?= e($config['base_url']) ?>/admin/dashboard.php">Admin Dashboard</a></li>
            <li><a href="<?= e($config['base_url']) ?>/admin/drivers.php">Drivers</a></li>
            <li><a href="<?= e($config['base_url']) ?>/admin/passengers.php">Passengers</a></li>
          <?php elseif ($user['role'] === 'passenger'): ?>
            <li><a href="<?= e($config['base_url']) ?>/passenger/dashboard.php">Passenger Dashboard</a></li>
            <li><a href="<?= e($config['base_url']) ?>/passenger/bookings.php">My Bookings</a></li>
          <?php elseif ($user['role'] === 'driver'): ?>
            <li><a href="<?= e($config['base_url']) ?>/driver/dashboard.php">Driver Dashboard</a></li>
            <li><a href="<?= e($config['base_url']) ?>/driver/bookings.php">My Bookings</a></li>
            <li><a href="<?= e($config['base_url']) ?>/driver/ratings.php">Ratings</a></li>
            <li><a href="<?= e($config['base_url']) ?>/driver/reports.php">Reports</a></li>
          <?php endif; ?>
          <li><a href="<?= e($config['base_url']) ?>/logout.php">Logout</a></li>
        <?php else: ?>
          <li><a href="<?= e($config['base_url']) ?>/login.php">Login</a></li>
          <li><a href="<?= e($config['base_url']) ?>/register.php">Register</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </nav>
</header>
<main class="container">
  <?php if ($msg = get_flash('success')): ?>
    <div class="alert success" role="alert" aria-live="polite"><?= e($msg) ?></div>
  <?php endif; ?>
  <?php if ($msg = get_flash('error')): ?>
    <div class="alert error" role="alert" aria-live="assertive"><?= e($msg) ?></div>
  <?php endif; ?>
