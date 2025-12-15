<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role(['passenger']);
$pdo = require __DIR__ . '/../../../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // Inputs
    $pickup_lat = isset($_GET['pickup_lat']) ? trim((string)$_GET['pickup_lat']) : null;
    $pickup_lng = isset($_GET['pickup_lng']) ? trim((string)$_GET['pickup_lng']) : null;
    $city = isset($_GET['city']) ? trim((string)$_GET['city']) : '';
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    if ($limit <= 0) $limit = 50;
    if ($limit > 200) $limit = 200;

    $hasCoords = false;
    $plat = null; $plng = null;
    if ($pickup_lat !== null && $pickup_lat !== '' && $pickup_lng !== null && $pickup_lng !== '') {
        if (!is_numeric($pickup_lat) || !is_numeric($pickup_lng)) {
            echo json_encode(['ok' => false, 'error' => 'BAD_COORDS', 'message' => 'Coordinates must be numeric']);
            exit;
        }
        $plat = (float)$pickup_lat;
        $plng = (float)$pickup_lng;
        if ($plat < -90 || $plat > 90 || $plng < -180 || $plng > 180) {
            echo json_encode(['ok' => false, 'error' => 'COORDS_RANGE', 'message' => 'Coordinates out of range']);
            exit;
        }
        $hasCoords = true;
    }

    $params = [];
    $distanceExpr = 'NULL';
    $orderBy = 'u.first_name, u.last_name';

    if ($hasCoords) {
        // Haversine distance in KM; handle null ul.lat/lng by resulting NULL
        $distanceExpr = "(6371 * ACOS(COS(RADIANS(:plat)) * COS(RADIANS(ul.lat)) * COS(RADIANS(ul.lng) - RADIANS(:plng)) + SIN(RADIANS(:plat)) * SIN(RADIANS(ul.lat))))";
        $params[':plat'] = $plat;
        $params[':plng'] = $plng;
        $orderBy = "CASE WHEN ul.lat IS NULL OR ul.lng IS NULL THEN 1 ELSE 0 END ASC, distance_km ASC, u.first_name, u.last_name";
    } elseif ($city !== '') {
        // Approximate by same city text match in driver profile address or users.address
        $params[':city'] = '%' . $city . '%';
        $orderBy = "(CASE WHEN (dp.address LIKE :city OR u.address LIKE :city) THEN 0 ELSE 1 END), u.first_name, u.last_name";
    }

    $sql = "SELECT u.id AS driver_id,
                   u.first_name, u.middle_name, u.last_name,
                   COALESCE(dp.is_available, 0) AS online,
                   ul.lat, ul.lng,
                   " . ($hasCoords ? ($distanceExpr . ' AS distance_km') : 'NULL AS distance_km') . "
            FROM users u
            INNER JOIN driver_profiles dp ON dp.user_id = u.id
            LEFT JOIN user_locations ul ON ul.user_id = u.id
            WHERE u.role = 'driver' AND u.is_active = 1 AND dp.is_available = 1
            ORDER BY $orderBy
            LIMIT $limit";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $data = array_map(function($r) use ($hasCoords) {
        $name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
        $distance = $r['distance_km'] !== null ? (float)$r['distance_km'] : null;
        if ($hasCoords && $distance !== null) {
            // sanitize NaN/INF if acos domain errors happen
            if (!is_finite($distance)) $distance = null;
        }
        return [
            'driver_id' => (int)$r['driver_id'],
            'name' => $name,
            'distance_km' => $distance,
            'online' => (int)($r['online'] ?? 0) === 1,
            'lat' => $r['lat'] !== null ? (float)$r['lat'] : null,
            'lng' => $r['lng'] !== null ? (float)$r['lng'] : null,
        ];
    }, $rows);

    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}
