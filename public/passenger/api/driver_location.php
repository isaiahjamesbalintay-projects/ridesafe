<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role(['passenger']);
$pdo = require __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $user = current_user();
    $passengerId = (int)$user['id'];

    $bookingId = isset($_GET['booking_id']) ? (int)$_GET['booking_id'] : 0;
    if ($bookingId <= 0) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'VALIDATION', 'message' => 'booking_id is required']);
        exit;
    }

    // Validate booking belongs to this passenger and fetch driver
    $stmt = $pdo->prepare("SELECT b.id, b.status, b.driver_id, b.updated_at AS booking_updated,
                                  u.first_name, u.last_name, u.email,
                                  dp.profile_picture, dp.toda_member,
                                  ul.lat, ul.lng, ul.updated_at AS driver_updated
                           FROM bookings b
                           JOIN users u ON u.id = b.driver_id
                           LEFT JOIN driver_profiles dp ON dp.user_id = u.id
                           LEFT JOIN user_locations ul ON ul.user_id = b.driver_id
                           WHERE b.id = ? AND b.passenger_id = ?
                           LIMIT 1");
    $stmt->execute([$bookingId, $passengerId]);
    $row = $stmt->fetch();

    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'NOT_FOUND', 'message' => 'Booking not found']);
        exit;
    }

    // Prepare response
    $driverName = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    $data = [
        'booking_id' => (int)$row['id'],
        'status' => (string)$row['status'],
        'driver_id' => (int)$row['driver_id'],
        'driver_name' => $driverName,
        'driver_email' => $row['email'] ?? null,
        'toda_member' => isset($row['toda_member']) ? (bool)$row['toda_member'] : null,
        'profile_picture' => $row['profile_picture'] ?? null,
        'lat' => $row['lat'] !== null ? (float)$row['lat'] : null,
        'lng' => $row['lng'] !== null ? (float)$row['lng'] : null,
        'driver_updated' => $row['driver_updated'] ?? null,
        'booking_updated' => $row['booking_updated'] ?? null,
    ];

    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}
