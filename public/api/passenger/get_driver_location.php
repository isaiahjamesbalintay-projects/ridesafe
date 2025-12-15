<?php
// Passenger API: Get driver's live location for a specific booking (JSON-only)
// Requirements: Always return JSON; no redirects; strict output shape.
ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/auth.php';
$pdo = require __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

// Auth guard without redirects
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
  // booking_id validation (JSON-only)
  $bookingId = isset($_GET['booking_id']) ? (int)$_GET['booking_id'] : 0;
  if ($bookingId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'booking_id is required']);
    exit;
  }

  // Fetch booking owned by passenger
  $stmt = $pdo->prepare("SELECT id, driver_id, status, pickup_lat, pickup_lng FROM bookings WHERE id = ? AND passenger_id = ? LIMIT 1");
  $stmt->execute([$bookingId, $passengerId]);
  $bk = $stmt->fetch();
  if (!$bk) {
    http_response_code(404);
    echo json_encode(['error' => 'NOT_FOUND']);
    exit;
  }

  $driverId = (int)$bk['driver_id'];
  $status   = (string)$bk['status'];

  // Live driver coordinates
  $stmtD = $pdo->prepare("SELECT lat, lng FROM user_locations WHERE user_id = ? LIMIT 1");
  $stmtD->execute([$driverId]);
  $dloc = $stmtD->fetch();
  $driver = [
    'lat' => isset($dloc['lat']) ? (float)$dloc['lat'] : null,
    'lng' => isset($dloc['lng']) ? (float)$dloc['lng'] : null,
  ];

  // Passenger (pickup) coordinates from booking
  $passenger = [
    'lat' => $bk['pickup_lat'] !== null ? (float)$bk['pickup_lat'] : null,
    'lng' => $bk['pickup_lng'] !== null ? (float)$bk['pickup_lng'] : null,
  ];

  echo json_encode([
    'driver' => $driver,
    'passenger' => $passenger,
    'status' => $status,
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['error' => 'SERVER_ERROR']);
}
