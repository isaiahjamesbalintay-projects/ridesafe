<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['passenger']);
$pdo = require __DIR__ . '/../../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

try {
$user = current_user();
$userId = (int)$user['id'];

// Optional debug flag
$debug = isset($_GET['debug']) && ($_GET['debug'] === '1' || strtolower($_GET['debug']) === 'true');

// Read optional explicit coordinates
$pickupLat = isset($_GET['pickup_lat']) ? trim((string)$_GET['pickup_lat']) : null;
$pickupLng = isset($_GET['pickup_lng']) ? trim((string)$_GET['pickup_lng']) : null;

// Get radius parameter (1-30 km, default 5)
$radiusKm = (float)($_GET['radius_km'] ?? 5);
if (!is_finite($radiusKm)) $radiusKm = 5;
if ($radiusKm < 1) $radiusKm = 1;
if ($radiusKm > 30) $radiusKm = 30;

$plat = null; $plng = null; $source = 'stored';
if ($pickupLat !== null && $pickupLat !== '' && $pickupLng !== null && $pickupLng !== '') {
    if (!is_numeric($pickupLat) || !is_numeric($pickupLng)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Coordinates must be numeric', 'drivers' => [], 'meta' => $debug ? ['pickup_lat' => $pickupLat, 'pickup_lng' => $pickupLng] : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $plat = (float)$pickupLat;
    $plng = (float)$pickupLng;
    if ($plat < -90 || $plat > 90 || $plng < -180 || $plng > 180) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Coordinates out of range', 'drivers' => [], 'meta' => $debug ? ['pickup_lat' => $plat, 'pickup_lng' => $plng] : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $source = 'client';
} else {
    // Get passenger's current location
    $stmt = $pdo->prepare("SELECT lat, lng FROM user_locations WHERE user_id = ? AND lat IS NOT NULL AND lng IS NOT NULL");
    $stmt->execute([$userId]);
    $passengerLocation = $stmt->fetch();

    if (!$passengerLocation) {
        echo json_encode([
            'success' => false,
            'error' => 'No location found. Please share your location first.',
            'drivers' => [],
            'meta' => $debug ? ['reason' => 'no_stored_location'] : null
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $plat = (float)$passengerLocation['lat'];
    $plng = (float)$passengerLocation['lng'];
}

// Haversine formula to calculate distance
$sql = "SELECT u.id, u.first_name, u.last_name, 
               dp.toda_member, dp.address, 
               ul.lat, ul.lng, ul.updated_at,
               (6371 * acos(
                   LEAST(1.0,
                       cos(radians(?)) * cos(radians(ul.lat)) * cos(radians(ul.lng) - radians(?)) +
                       sin(radians(?)) * sin(radians(ul.lat))
                   )
               )) AS distance_km
        FROM users u
        INNER JOIN driver_profiles dp ON dp.user_id = u.id
        INNER JOIN user_locations ul ON ul.user_id = u.id
        WHERE u.role = 'driver' 
          AND u.is_active = 1 
          AND ((u.station_id IS NOT NULL AND u.station_id > 0) OR dp.toda_member = 1)
          AND ul.lat IS NOT NULL 
          AND ul.lng IS NOT NULL
          AND NOT EXISTS (
            SELECT 1 FROM bookings b
            WHERE b.driver_id = u.id
              AND b.status IN ('pending','accepted','arrived','ongoing')
          )
        HAVING distance_km <= ?
        ORDER BY distance_km ASC
        LIMIT 50";

$stmt = $pdo->prepare($sql);
$stmt->execute([$plat, $plng, $plat, $radiusKm]);
$drivers = $stmt->fetchAll();

$result = [];
foreach ($drivers as $driver) {
    $result[] = [
        'id' => (int)$driver['id'],
        'name' => $driver['first_name'] . ' ' . $driver['last_name'],
        'toda_member' => (bool)$driver['toda_member'],
        'address' => $driver['address'],
        'lat' => $driver['lat'] !== null ? (float)$driver['lat'] : null,
        'lng' => $driver['lng'] !== null ? (float)$driver['lng'] : null,
        'distance_km' => round((float)$driver['distance_km'], 2),
        'updated_at' => $driver['updated_at']
    ];
}

$response = [
    'success' => true,
    'drivers' => $result,
    'passenger_location' => [
        'lat' => $plat,
        'lng' => $plng,
        'source' => $source
    ],
    'radius_km' => $radiusKm
];
if ($debug) {
    // Diagnostic counts using automatic availability
    $totalDrivers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver'")->fetchColumn();
    $activeDrivers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver' AND is_active = 1")->fetchColumn();
    $onlineDrivers = (int)$pdo->query("SELECT COUNT(*) FROM users u INNER JOIN user_locations ul ON ul.user_id = u.id WHERE u.role='driver' AND u.is_active=1 AND ul.lat IS NOT NULL AND ul.lng IS NOT NULL")->fetchColumn();
    $withStation = (int)$pdo->query("SELECT COUNT(*) FROM users u LEFT JOIN driver_profiles dp ON dp.user_id=u.id WHERE u.role='driver' AND u.is_active=1 AND ((u.station_id IS NOT NULL AND u.station_id > 0) OR dp.toda_member = 1)")->fetchColumn();
    $busyDrivers = (int)$pdo->query("SELECT COUNT(DISTINCT b.driver_id) FROM bookings b INNER JOIN users u ON u.id = b.driver_id WHERE u.role='driver' AND b.status IN ('pending','accepted','arrived','ongoing')")->fetchColumn();

    $response['meta'] = [
        'inputs' => ['pickup_lat' => $pickupLat, 'pickup_lng' => $pickupLng],
        'filters' => ['auto_availability' => true, 'radius_km' => $radiusKm],
        'count' => count($result),
        'diagnostics' => [
            'total_drivers' => $totalDrivers,
            'active_drivers' => $activeDrivers,
            'online_drivers' => $onlineDrivers,
            'with_station' => $withStation,
            'busy_drivers' => $busyDrivers
        ]
    ];

    // Provide nearest distance from eligible online drivers if none in radius
    if (count($result) === 0) {
        $nearestStmt = $pdo->prepare("
            SELECT MIN(6371 * acos(
                LEAST(1.0,
                    cos(radians(?)) * cos(radians(ul.lat)) * cos(radians(ul.lng) - radians(?)) +
                    sin(radians(?)) * sin(radians(ul.lat))
                )
            )) AS min_distance
            FROM users u
            LEFT JOIN driver_profiles dp ON dp.user_id = u.id
            INNER JOIN user_locations ul ON ul.user_id = u.id
            WHERE u.role='driver' AND u.is_active=1 AND ((u.station_id IS NOT NULL AND u.station_id > 0) OR dp.toda_member = 1) AND ul.lat IS NOT NULL AND ul.lng IS NOT NULL
        ");
        $nearestStmt->execute([$plat, $plng, $plat]);
        $minDist = $nearestStmt->fetchColumn();
        $response['meta']['nearest_driver_km'] = $minDist !== null ? round((float)$minDist, 2) : null;
    }
}

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}