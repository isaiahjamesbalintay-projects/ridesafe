<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';
$base = $config['base_url'];

$bookingId = (int)($_GET['booking_id'] ?? 0);
if ($bookingId <= 0) { http_response_code(400); echo 'Invalid booking ID'; exit; }

$stmt = $pdo->prepare("SELECT b.id, b.passenger_id, ul.lat, ul.lng, ul.updated_at,
                              CONCAT(u.first_name,' ',u.last_name) AS passenger_name
                       FROM bookings b
                       JOIN users u ON u.id = b.passenger_id
                       LEFT JOIN user_locations ul ON ul.user_id = b.passenger_id
                       WHERE b.id = ? LIMIT 1");
$stmt->execute([$bookingId]);
$row = $stmt->fetch();
if (!$row) { http_response_code(404); echo 'Booking not found'; exit; }

$lat = $row['lat'];
$lng = $row['lng'];
$name = $row['passenger_name'];
?><!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Passenger Location</title>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <style> #map{height:80vh;width:100%} .card{padding:12px} </style>
</head>
<body>
  <div class="card">
    <h3>Passenger Location – <?= htmlspecialchars($name) ?></h3>
    <?php if ($lat === null || $lng === null): ?>
      <p>No location available for this passenger.</p>
    <?php else: ?>
      <div id="map"></div>
      <script>
        const lat = <?= json_encode((float)$lat) ?>;
        const lng = <?= json_encode((float)$lng) ?>;
        const map = L.map('map').setView([lat,lng], 15);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
        L.marker([lat,lng]).addTo(map).bindPopup('Passenger: <?= htmlspecialchars($name, ENT_QUOTES) ?>').openPopup();
      </script>
    <?php endif; ?>
    <p><a href="<?= htmlspecialchars($base) ?>/driver/dashboard.php">Back to Dashboard</a></p>
  </div>
</body>
</html>
