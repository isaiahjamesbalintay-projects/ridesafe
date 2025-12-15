<?php
// Passenger Ratings API (GET/POST)
// GET  /api/passenger/ratings?booking_id=...
// POST /api/passenger/ratings (JSON or form)
// JSON-only responses, no redirects, no HTML.
ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/auth.php';
$pdo = require __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

// Auth guard (no redirects)
if (!is_logged_in()) { http_response_code(401); echo json_encode(['ok'=>false,'error'=>'UNAUTHORIZED','message'=>'Unauthorized']); exit; }
$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'passenger') { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'FORBIDDEN','message'=>'Forbidden']); exit; }
$passengerId = (int)$user['id'];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Ensure ratings table exists (idempotent)
try {
  $pdo->exec("CREATE TABLE IF NOT EXISTS driver_ratings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    passenger_id INT UNSIGNED NOT NULL,
    driver_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_booking (booking_id),
    INDEX idx_driver (driver_id),
    INDEX idx_passenger (passenger_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) { /* ignore */ }

try {
  if ($method === 'GET') {
    // Check existing rating for a booking (owned by passenger)
    $bookingId = isset($_GET['booking_id']) ? (int)$_GET['booking_id'] : 0;
    if ($bookingId <= 0) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'VALIDATION','message'=>'booking_id required']); exit; }

    // Validate booking ownership
    $stmt = $pdo->prepare("SELECT driver_id FROM bookings WHERE id = ? AND passenger_id = ? LIMIT 1");
    $stmt->execute([$bookingId, $passengerId]);
    $bk = $stmt->fetch();
    if (!$bk) { http_response_code(404); echo json_encode(['ok'=>false,'error'=>'BOOKING_NOT_FOUND']); exit; }

    $stmt = $pdo->prepare("SELECT rating, comment, created_at FROM driver_ratings WHERE booking_id = ? AND passenger_id = ? LIMIT 1");
    $stmt->execute([$bookingId, $passengerId]);
    $row = $stmt->fetch();
    if (!$row) { http_response_code(404); echo json_encode(['ok'=>false,'error'=>'RATING_NOT_FOUND']); exit; }

    echo json_encode(['ok'=>true,'data'=>[
      'rating'=>(int)$row['rating'],
      'comment'=>$row['comment'],
      'created_at'=>$row['created_at']
    ]]);
    exit;
  }

  if ($method === 'POST') {
    // Accept JSON or form
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    $csrf = $json['csrf_token'] ?? ($_POST['csrf_token'] ?? '');
    $bookingId = isset($json['booking_id']) ? (int)$json['booking_id'] : (int)($_POST['booking_id'] ?? 0);
    $rating = isset($json['rating']) ? (int)$json['rating'] : (int)($_POST['rating'] ?? 0);
    $comment = isset($json['comment']) ? trim((string)$json['comment']) : trim((string)($_POST['comment'] ?? ''));

    // CSRF validate
    if (!$csrf || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
      http_response_code(422); echo json_encode(['ok'=>false,'error'=>'VALIDATION','message'=>'Invalid CSRF token']); exit;
    }
    // Inputs validate
    if ($bookingId <= 0) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'VALIDATION','message'=>'booking_id required']); exit; }
    if ($rating < 1 || $rating > 5) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'VALIDATION','message'=>'rating must be 1-5']); exit; }
    if (strlen($comment) > 2000) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'VALIDATION','message'=>'comment too long']); exit; }

    // Validate booking ownership and status
    $stmt = $pdo->prepare("SELECT driver_id, status FROM bookings WHERE id = ? AND passenger_id = ? LIMIT 1");
    $stmt->execute([$bookingId, $passengerId]);
    $bk = $stmt->fetch();
    if (!$bk) { http_response_code(404); echo json_encode(['ok'=>false,'error'=>'BOOKING_NOT_FOUND']); exit; }
    if ($bk['status'] !== 'completed') { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'VALIDATION','message'=>'Only completed bookings can be rated']); exit; }

    // Ensure not already rated
    $stmt = $pdo->prepare("SELECT 1 FROM driver_ratings WHERE booking_id = ? LIMIT 1");
    $stmt->execute([$bookingId]);
    if ($stmt->fetch()) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'VALIDATION','message'=>'This booking has already been rated']); exit; }

    // Insert rating
    $driverId = (int)$bk['driver_id'];
    $stmt = $pdo->prepare("INSERT INTO driver_ratings (booking_id, passenger_id, driver_id, rating, comment) VALUES (?,?,?,?,?)");
    $stmt->execute([$bookingId, $passengerId, $driverId, $rating, $comment !== '' ? $comment : null]);

    echo json_encode(['ok'=>true,'message'=>'Rating submitted']);
    exit;
  }

  // Method not allowed
  http_response_code(405); echo json_encode(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED']);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'SERVER_ERROR','message'=>'An error occurred']);
}
