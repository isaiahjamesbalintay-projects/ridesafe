<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $user = current_user();
    $driverId = (int)$user['id'];

    // Optional limit parameter (default 20, max 50)
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
    if ($limit <= 0) $limit = 20;
    if ($limit > 50) $limit = 50;

    // Fetch active bookings for this driver (pending, accepted, arrived)
    $sql = "SELECT b.id AS booking_id, b.status, b.created_at, b.pickup_address, b.dropoff_address, b.passenger_note,
                   b.pickup_barangay, b.destination_barangay, b.num_passengers, b.cash_on_hand,
                   up.id AS passenger_id, up.first_name, up.last_name, up.email,
                   COALESCE(pp.address, up.address) AS passenger_address,
                   pp.profile_picture AS passenger_profile_picture,
                   ul.lat AS passenger_lat, ul.lng AS passenger_lng, ul.updated_at AS passenger_loc_updated,
                   (SELECT COUNT(*) FROM bookings bx WHERE bx.passenger_id = up.id AND bx.status = 'completed') AS passenger_completed
            FROM bookings b
            INNER JOIN users up ON up.id = b.passenger_id
            LEFT JOIN passenger_profiles pp ON pp.user_id = up.id
            LEFT JOIN user_locations ul ON ul.user_id = up.id
            WHERE b.driver_id = ? AND b.status IN ('pending','accepted')
            ORDER BY b.created_at ASC
            LIMIT $limit";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$driverId]);
    $rows = $stmt->fetchAll();

    $data = array_map(function($r){
        return [
            'booking_id' => (int)$r['booking_id'],
            'status' => $r['status'],
            'created_at' => $r['created_at'],
            'pickup_address' => $r['pickup_address'],
            'dropoff_address' => $r['dropoff_address'],
            'pickup_barangay' => $r['pickup_barangay'],
            'destination_barangay' => $r['destination_barangay'],
            'num_passengers' => $r['num_passengers'] !== null ? (int)$r['num_passengers'] : null,
            'cash_on_hand' => $r['cash_on_hand'] !== null ? (float)$r['cash_on_hand'] : null,
            'passenger_note' => $r['passenger_note'],
            'passenger' => [
                'id' => (int)$r['passenger_id'],
                'first_name' => $r['first_name'],
                'last_name' => $r['last_name'],
                'full_name' => trim($r['first_name'] . ' ' . $r['last_name']),
                'email' => $r['email'],
                'address' => $r['passenger_address'],
                'profile_picture' => $r['passenger_profile_picture'],
                'completed' => isset($r['passenger_completed']) ? (int)$r['passenger_completed'] : 0,
                'location' => $r['passenger_lat'] !== null && $r['passenger_lng'] !== null ? [
                    'lat' => (float)$r['passenger_lat'],
                    'lng' => (float)$r['passenger_lng'],
                    'updated_at' => $r['passenger_loc_updated']
                ] : null,
            ],
        ];
    }, $rows);

    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}
