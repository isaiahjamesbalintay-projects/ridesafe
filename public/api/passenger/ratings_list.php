<?php
// Passenger API: List ratings for a driver (JSON-only)
// Ensures strict JSON responses, no redirects, no HTML.
ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/auth.php';
$pdo = require __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

// Auth guard without redirects
if (!is_logged_in()) {
  http_response_code(401);
  echo json_encode(['ok' => false, 'error' => 'UNAUTHORIZED', 'message' => 'Unauthorized']);
  exit;
}
$user = current_user();
if (!$user || ($user['role'] ?? '') !== 'passenger') {
  http_response_code(403);
  echo json_encode(['ok' => false, 'error' => 'FORBIDDEN', 'message' => 'Forbidden']);
  exit;
}

try {
  $driverId = isset($_GET['driver_id']) ? (int)$_GET['driver_id'] : 0;
  if ($driverId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'VALIDATION', 'message' => 'driver_id is required']);
    exit;
  }

  // Pagination params
  $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
  $perPage = isset($_GET['per_page']) ? max(1, min(50, (int)$_GET['per_page'])) : 10;
  $offset = ($page - 1) * $perPage;

  // Ensure table exists (optional defensive; ignore failure)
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

  // Count total ratings
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM driver_ratings WHERE driver_id = ?");
  $stmt->execute([$driverId]);
  $total = (int)$stmt->fetchColumn();

  // Fetch ratings page (with passenger name)
  $stmt = $pdo->prepare("SELECT r.booking_id, r.rating, r.comment, r.created_at,
                                u.first_name AS passenger_first, u.last_name AS passenger_last
                         FROM driver_ratings r
                         JOIN users u ON u.id = r.passenger_id
                         WHERE r.driver_id = ?
                         ORDER BY r.created_at DESC
                         LIMIT ? OFFSET ?");
  $stmt->bindValue(1, $driverId, PDO::PARAM_INT);
  $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
  $stmt->bindValue(3, $offset, PDO::PARAM_INT);
  $stmt->execute();
  $rows = $stmt->fetchAll();

  // Stats
  $stmt = $pdo->prepare("SELECT ROUND(AVG(rating),2) AS avg_rating, COUNT(*) AS total FROM driver_ratings WHERE driver_id = ?");
  $stmt->execute([$driverId]);
  $stats = $stmt->fetch() ?: ['avg_rating' => null, 'total' => 0];

  echo json_encode([
    'ok' => true,
    'data' => array_map(function($r){
      return [
        'booking_id' => (int)$r['booking_id'],
        'rating' => (int)$r['rating'],
        'comment' => $r['comment'],
        'created_at' => $r['created_at'],
        'passenger_name' => trim(($r['passenger_first'] ?? '') . ' ' . ($r['passenger_last'] ?? '')),
      ];
    }, $rows),
    'stats' => [
      'avg_rating' => isset($stats['avg_rating']) ? (float)$stats['avg_rating'] : null,
      'total' => (int)($stats['total'] ?? 0),
    ],
    'pagination' => [
      'page' => $page,
      'per_page' => $perPage,
      'total' => $total,
      'total_pages' => $perPage > 0 ? (int)max(1, ceil($total / $perPage)) : 1
    ]
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => 'Failed to fetch ratings']);
}
