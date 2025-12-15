<?php
/**
 * Debug endpoint to check driver data and diagnose nearby drivers issues
 * Access: /common/debug_drivers.php
 */
require_once __DIR__ . '/../../includes/auth.php';
require_login();
$pdo = require __DIR__ . '/../../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
$userId = (int)$user['id'];

$debug = [];

// 1. Check passenger's stored location
$stmt = $pdo->prepare("SELECT lat, lng, updated_at FROM user_locations WHERE user_id = ?");
$stmt->execute([$userId]);
$passengerLoc = $stmt->fetch();
$debug['passenger_location'] = $passengerLoc ?: ['error' => 'No location stored for passenger'];

// 2. Count all drivers
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver'");
$debug['total_drivers'] = (int)$stmt->fetchColumn();

// 3. Count active drivers
$stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver' AND is_active = 1");
$debug['active_drivers'] = (int)$stmt->fetchColumn();

// 4. Count drivers with profiles
$stmt = $pdo->query("SELECT COUNT(*) FROM users u INNER JOIN driver_profiles dp ON dp.user_id = u.id WHERE u.role = 'driver'");
$debug['drivers_with_profiles'] = (int)$stmt->fetchColumn();

// 5. Count available drivers (is_available = 1)
$stmt = $pdo->query("SELECT COUNT(*) FROM users u INNER JOIN driver_profiles dp ON dp.user_id = u.id WHERE u.role = 'driver' AND u.is_active = 1 AND dp.is_available = 1");
$debug['available_drivers'] = (int)$stmt->fetchColumn();

// 6. Count drivers with locations
$stmt = $pdo->query("SELECT COUNT(*) FROM users u INNER JOIN driver_profiles dp ON dp.user_id = u.id INNER JOIN user_locations ul ON ul.user_id = u.id WHERE u.role = 'driver' AND u.is_active = 1 AND dp.is_available = 1 AND ul.lat IS NOT NULL AND ul.lng IS NOT NULL");
$debug['available_drivers_with_location'] = (int)$stmt->fetchColumn();

// 7. List all available drivers with their data
$stmt = $pdo->query("
    SELECT u.id, u.first_name, u.last_name, u.is_active,
           dp.is_available, dp.address,
           ul.lat, ul.lng, ul.updated_at as loc_updated
    FROM users u
    LEFT JOIN driver_profiles dp ON dp.user_id = u.id
    LEFT JOIN user_locations ul ON ul.user_id = u.id
    WHERE u.role = 'driver'
    ORDER BY u.id
    LIMIT 20
");
$debug['driver_details'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 8. If passenger has location, calculate distances
if ($passengerLoc && $passengerLoc['lat'] && $passengerLoc['lng']) {
    $plat = (float)$passengerLoc['lat'];
    $plng = (float)$passengerLoc['lng'];
    
    $stmt = $pdo->prepare("
        SELECT u.id, u.first_name, u.last_name,
               dp.is_available,
               ul.lat, ul.lng,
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
          AND dp.is_available = 1
          AND ul.lat IS NOT NULL
          AND ul.lng IS NOT NULL
        ORDER BY distance_km ASC
        LIMIT 10
    ");
    $stmt->execute([$plat, $plng, $plat]);
    $debug['nearby_drivers_with_distance'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// 9. Check table structures
try {
    $stmt = $pdo->query("DESCRIBE driver_profiles");
    $debug['driver_profiles_columns'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $debug['driver_profiles_columns'] = ['error' => $e->getMessage()];
}

try {
    $stmt = $pdo->query("DESCRIBE user_locations");
    $debug['user_locations_columns'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $debug['user_locations_columns'] = ['error' => $e->getMessage()];
}

echo json_encode([
    'success' => true,
    'debug' => $debug,
    'diagnosis' => [
        'has_passenger_location' => !empty($passengerLoc['lat']),
        'has_any_drivers' => $debug['total_drivers'] > 0,
        'has_active_drivers' => $debug['active_drivers'] > 0,
        'has_available_drivers' => $debug['available_drivers'] > 0,
        'has_drivers_with_location' => $debug['available_drivers_with_location'] > 0,
    ],
    'recommendations' => getRecommendations($debug, $passengerLoc)
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

function getRecommendations($debug, $passengerLoc) {
    $recs = [];
    
    if (empty($passengerLoc['lat'])) {
        $recs[] = "CRITICAL: Passenger has no stored location. Click 'Share Current Location' button first.";
    }
    
    if ($debug['total_drivers'] === 0) {
        $recs[] = "CRITICAL: No drivers exist in the database.";
    }
    
    if ($debug['active_drivers'] === 0 && $debug['total_drivers'] > 0) {
        $recs[] = "CRITICAL: All drivers have is_active = 0. Set is_active = 1 for drivers.";
    }
    
    if ($debug['drivers_with_profiles'] === 0 && $debug['total_drivers'] > 0) {
        $recs[] = "CRITICAL: No drivers have profiles in driver_profiles table.";
    }
    
    if ($debug['available_drivers'] === 0 && $debug['active_drivers'] > 0) {
        $recs[] = "CRITICAL: No drivers have is_available = 1. Drivers need to set themselves as available.";
    }
    
    if ($debug['available_drivers_with_location'] === 0 && $debug['available_drivers'] > 0) {
        $recs[] = "CRITICAL: Available drivers have no location data. Drivers need to share their location.";
    }
    
    if (empty($recs)) {
        $recs[] = "All checks passed. If still not working, check browser console for JavaScript errors.";
    }
    
    return $recs;
}
