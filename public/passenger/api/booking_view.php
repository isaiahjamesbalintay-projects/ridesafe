<?php
// Strict JSON API for passenger to view a single booking's live positions
ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/auth.php';
$pdo = require __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

// Authentication guard without redirects
if (!is_logged_in()) {
  http_response_code(401);
  echo json_encode(['error' => 'Unauthorized']);
  exit;
}
$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'passenger') {
  http_response_code(403);
  echo json_encode(['error' => 'Forbidden']);
  exit;
}
$passengerId = (int)$user['id'];

try {
  $bookingId = isset($_GET['booking_id']) ? (int)$_GET['booking_id'] : 0;
  if ($bookingId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'booking_id is required']);
    exit;
  }

  $stmt = $pdo->prepare(
    "SELECT b.id, b.status, b.pickup_lat, b.pickup_lng,
            ul.lat AS driver_lat, ul.lng AS driver_lng
     FROM bookings b
     LEFT JOIN user_locations ul ON ul.user_id = b.driver_id
     WHERE b.id = ? AND b.passenger_id = ?
     LIMIT 1"
  );
  $stmt->execute([$bookingId, $passengerId]);
  $row = $stmt->fetch();
  if (!$row) {
    http_response_code(404);
    echo json_encode(['error' => 'NOT_FOUND']);
    exit;
  }

  $driver = [ 'lat' => $row['driver_lat'] !== null ? (float)$row['driver_lat'] : null,
              'lng' => $row['driver_lng'] !== null ? (float)$row['driver_lng'] : null ];
  $passenger = [ 'lat' => $row['pickup_lat'] !== null ? (float)$row['pickup_lat'] : null,
                 'lng' => $row['pickup_lng'] !== null ? (float)$row['pickup_lng'] : null ];
  $status = (string)$row['status'];

  echo json_encode(['driver' => $driver, 'passenger' => $passenger, 'status' => $status], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error' => 'SERVER_ERROR']);
}
