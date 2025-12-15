<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['passenger']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Method Not Allowed';
    exit;
}

verify_csrf();
$user = current_user();
$uid = (int)$user['id'];

// Check if this is an AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Simple rate limit: 10 booking attempts per 10 minutes
if (is_rate_limited('booking_create_' . $uid, 10, 600)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Too many booking attempts. Please wait a few minutes and try again.']);
        exit;
    }
    flash('error', 'Too many booking attempts. Please wait a few minutes and try again.');
    redirect($config['base_url'] . '/passenger/dashboard.php');
}
add_rate_attempt('booking_create_' . $uid);

$driver_id = (int)($_POST['driver_id'] ?? 0);
$pickup_address = sanitize_string($_POST['pickup_address'] ?? '');
$dropoff_address = sanitize_string($_POST['dropoff_address'] ?? '');
$passenger_note = trim((string)($_POST['passenger_note'] ?? ''));
// New fields: barangays, passengers count, cash on hand
$pickup_barangay = sanitize_string($_POST['pickup_barangay'] ?? '');
$destination_barangay = sanitize_string($_POST['destination_barangay'] ?? '');
$num_passengers = isset($_POST['num_passengers']) && $_POST['num_passengers'] !== '' ? (int)$_POST['num_passengers'] : null;
$cash_on_hand_raw = $_POST['cash_on_hand'] ?? null;
// Normalize cash input
if ($cash_on_hand_raw !== null && $cash_on_hand_raw !== '') {
    if (is_string($cash_on_hand_raw)) {
        $cash_on_hand_raw = trim($cash_on_hand_raw);
        $cash_on_hand_raw = preg_replace('/[^0-9.\-]/', '', $cash_on_hand_raw);
    }
}
$cash_on_hand = ($cash_on_hand_raw === null || $cash_on_hand_raw === '') ? null : (is_numeric($cash_on_hand_raw) ? (float)$cash_on_hand_raw : false);

$pickup_lat = $_POST['pickup_lat'] ?? null;
$pickup_lng = $_POST['pickup_lng'] ?? null;
$dropoff_lat = $_POST['dropoff_lat'] ?? null;
$dropoff_lng = $_POST['dropoff_lng'] ?? null;

$errors = [];
// Auto-assignment if no driver specified
$autoAssign = ($driver_id <= 0);
// Free-text addresses are optional now; validate length only when provided
if ($pickup_address !== '' && strlen($pickup_address) > 500) $errors['pickup_address_len'] = 'Pickup address too long.';
if ($dropoff_address !== '' && strlen($dropoff_address) > 500) $errors['dropoff_address_len'] = 'Dropoff address too long.';
if (strlen($passenger_note) > 1000) $errors['passenger_note_len'] = 'Note too long.';
// Validate new fields
if ($pickup_barangay === '') $errors['pickup_barangay'] = 'Pickup barangay is required.';
if ($destination_barangay === '') $errors['destination_barangay'] = 'Destination barangay is required.';
if ($num_passengers !== null && ($num_passengers < 1 || $num_passengers > 4)) $errors['num_passengers'] = 'Number of passengers must be between 1 and 4.';
if ($cash_on_hand === false) $errors['cash_on_hand'] = 'Cash on hand must be a valid number.';
if ($cash_on_hand !== null && $cash_on_hand < 0) $errors['cash_on_hand_min'] = 'Cash on hand cannot be negative.';
// Truncate barangay strings to safe length
if (strlen($pickup_barangay) > 100) $pickup_barangay = substr($pickup_barangay, 0, 100);
if (strlen($destination_barangay) > 100) $destination_barangay = substr($destination_barangay, 0, 100);

$toFloat = function($v) {
    if ($v === null || $v === '') return null;
    if (!is_numeric($v)) return false;
    return (float)$v;
};

$pickup_lat_f = $toFloat($pickup_lat);
$pickup_lng_f = $toFloat($pickup_lng);
$dropoff_lat_f = $toFloat($dropoff_lat);
$dropoff_lng_f = $toFloat($dropoff_lng);

$checkRange = function($lat, $lng, $prefix) use (&$errors) {
    if ($lat === false || $lng === false) {
        $errors[$prefix . '_coords'] = 'Coordinates must be numeric.';
        return;
    }
    if ($lat !== null && ($lat < -90 || $lat > 90)) $errors[$prefix . '_lat'] = 'Latitude out of range.';
    if ($lng !== null && ($lng < -180 || $lng > 180)) $errors[$prefix . '_lng'] = 'Longitude out of range.';
};
$checkRange($pickup_lat_f, $pickup_lng_f, 'pickup');
$checkRange($dropoff_lat_f, $dropoff_lng_f, 'dropoff');

// Default number of passengers to 1 if not provided
if ($num_passengers === null) $num_passengers = 1;

if ($errors) {
    if ($isAjax) {
        header('Content-Type: application/json');
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Could not create booking: ' . implode(' ', $errors)]);
        exit;
    }
    flash('error', 'Could not create booking: ' . implode(' ', $errors));
    redirect($config['base_url'] . '/passenger/dashboard.php');
}

// Auto-assign driver if not specified
if ($autoAssign) {
    // Get passenger's location for auto-assignment
    $stmt = $pdo->prepare("SELECT lat, lng FROM user_locations WHERE user_id = ? AND lat IS NOT NULL AND lng IS NOT NULL");
    $stmt->execute([$uid]);
    $passengerLocation = $stmt->fetch();
    
    // Debug logging
    error_log("Auto-assign attempt for passenger ID: {$uid}");
    
    if (!$passengerLocation) {
        // Try to use pickup coordinates if passenger location not available
        if ($pickup_lat_f !== null && $pickup_lng_f !== null) {
            $passengerLat = $pickup_lat_f;
            $passengerLng = $pickup_lng_f;
            error_log("Using pickup coordinates: Lat={$passengerLat}, Lng={$passengerLng}");
        } else {
            if ($isAjax) {
                header('Content-Type: application/json');
                http_response_code(422);
                echo json_encode(['success' => false, 'error' => 'Cannot auto-assign driver. Please share your location or provide pickup coordinates.']);
                exit;
            }
            flash('error', 'Cannot auto-assign driver. Please share your location or provide pickup coordinates.');
            redirect($config['base_url'] . '/passenger/dashboard.php');
        }
    } else {
        $passengerLat = (float)$passengerLocation['lat'];
        $passengerLng = (float)$passengerLocation['lng'];
        error_log("Using passenger location: Lat={$passengerLat}, Lng={$passengerLng}");
    }
    
    // First, check if there are any eligible online drivers at all
    $checkStmt = $pdo->query("
        SELECT COUNT(*) as count 
        FROM users u
        LEFT JOIN driver_profiles dp ON dp.user_id = u.id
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
    ");
    $availableCount = $checkStmt->fetch()['count'];
    error_log("Available drivers with locations: {$availableCount}");
    
    // Find nearest available driver within 10km (increased from 5km)
    $maxDistance = 10; // Increased search radius
    $sql = "SELECT u.id,
                   u.first_name,
                   u.last_name,
                   ul.lat,
                   ul.lng,
                   (6371 * acos(
                       LEAST(1.0, 
                           cos(radians(?)) * cos(radians(ul.lat)) * cos(radians(ul.lng) - radians(?)) + 
                           sin(radians(?)) * sin(radians(ul.lat))
                       )
                   )) AS distance_km
            FROM users u
            LEFT JOIN driver_profiles dp ON dp.user_id = u.id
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
            LIMIT 1";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$passengerLat, $passengerLng, $passengerLat, $maxDistance]);
    $nearestDriver = $stmt->fetch();
    
    // Debug: Log query results
    error_log("Query executed with params: [{$passengerLat}, {$passengerLng}, {$passengerLat}, {$maxDistance}]");
    
    if (!$nearestDriver) {
        // Try without distance limit to see if there are any drivers
        $debugSql = "SELECT u.id,
                           CONCAT(u.first_name, ' ', u.last_name) as name,
                           ul.lat,
                           ul.lng,
                           (6371 * acos(
                               LEAST(1.0,
                                   cos(radians(?)) * cos(radians(ul.lat)) * cos(radians(ul.lng) - radians(?)) + 
                                   sin(radians(?)) * sin(radians(ul.lat))
                               )
                           )) AS distance_km
                    FROM users u
                    LEFT JOIN driver_profiles dp ON dp.user_id = u.id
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
                    ORDER BY distance_km ASC
                    LIMIT 5";
        
        $debugStmt = $pdo->prepare($debugSql);
        $debugStmt->execute([$passengerLat, $passengerLng, $passengerLat]);
        $allDrivers = $debugStmt->fetchAll();
        
        if (!empty($allDrivers)) {
            $distances = array_map(function($d) { return round($d['distance_km'], 2) . 'km'; }, $allDrivers);
            error_log("Found drivers but all beyond {$maxDistance}km. Nearest distances: " . implode(', ', $distances));
            $errorMsg = "No available drivers found within {$maxDistance}km. Nearest driver is " . round($allDrivers[0]['distance_km'], 1) . "km away.";
        } else {
            error_log("No available drivers found at all in the system.");
            $errorMsg = "No available drivers found. Please try again later.";
        }
        
        if ($isAjax) {
            header('Content-Type: application/json');
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $errorMsg]);
            exit;
        }
        flash('error', $errorMsg);
        redirect($config['base_url'] . '/passenger/dashboard.php');
    }
    
    $driver_id = (int)$nearestDriver['id'];
    error_log("Auto-assigned driver ID: {$driver_id} (Distance: " . round($nearestDriver['distance_km'], 2) . "km)");
} else {
    // Validate manually selected driver
    $stmt = $pdo->prepare("SELECT u.id, u.is_active, u.role, u.station_id, dp.toda_member FROM users u LEFT JOIN driver_profiles dp ON dp.user_id = u.id WHERE u.id = ? LIMIT 1");
    $stmt->execute([$driver_id]);
    $driver = $stmt->fetch();
    if (!$driver || (int)$driver['is_active'] !== 1 || $driver['role'] !== 'driver') {
        flash('error', 'Selected driver is invalid or inactive.');
        redirect($config['base_url'] . '/passenger/dashboard.php');
    }
    // Validate automatic availability
    $hasStation = (($driver['station_id'] ?? null) && (int)$driver['station_id'] > 0) || ((int)($driver['toda_member'] ?? 0) === 1);
    if (!$hasStation) {
        flash('error', 'Selected driver is not a TODA member.');
        redirect($config['base_url'] . '/passenger/dashboard.php');
    }
    $stmtB = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE driver_id = ? AND status IN ('pending','accepted','arrived','ongoing')");
    $stmtB->execute([$driver_id]);
    if ($stmtB->fetchColumn() > 0) {
        flash('error', 'Selected driver is currently busy with another booking.');
        redirect($config['base_url'] . '/passenger/dashboard.php');
    }
}

// Create booking (pending)
$stmt = $pdo->prepare("INSERT INTO bookings (passenger_id, driver_id, pickup_address, dropoff_address, pickup_lat, pickup_lng, dropoff_lat, dropoff_lng, pickup_barangay, destination_barangay, num_passengers, cash_on_hand, status, passenger_note) VALUES (?,?,?,?,?,?,?,?, ?, ?, ?, ?, 'pending', ?)");
$stmt->execute([
    $uid,
    $driver_id,
    $pickup_address !== '' ? $pickup_address : null,
    $dropoff_address !== '' ? $dropoff_address : null,
    $pickup_lat_f,
    $pickup_lng_f,
    $dropoff_lat_f,
    $dropoff_lng_f,
    $pickup_barangay !== '' ? $pickup_barangay : null,
    $destination_barangay !== '' ? $destination_barangay : null,
    $num_passengers,
    $cash_on_hand,
    $passenger_note !== '' ? $passenger_note : null,
]);
$bookingId = (int)$pdo->lastInsertId();

// Notify driver
$payload = json_encode([
    'booking_id' => $bookingId,
    'passenger_id' => $uid,
    'pickup_address' => $pickup_address,
    'dropoff_address' => $dropoff_address,
    'pickup_barangay' => $pickup_barangay,
    'destination_barangay' => $destination_barangay,
    'num_passengers' => $num_passengers,
    'cash_on_hand' => $cash_on_hand,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
try {
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, JSON_OBJECT('booking_id', ?, 'passenger_id', ?, 'pickup_address', ?, 'dropoff_address', ?, 'pickup_barangay', ?, 'destination_barangay', ?, 'num_passengers', ?, 'cash_on_hand', ?))");
    $stmt->execute([$driver_id, 'booking.request', $bookingId, $uid, $pickup_address, $dropoff_address, $pickup_barangay, $destination_barangay, $num_passengers, $cash_on_hand]);
} catch (Throwable $e) {
    // Fallback for environments without JSON_OBJECT (should be present on MySQL 8)
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, ?)");
    $stmt->execute([$driver_id, 'booking.request', $payload]);
}

// Check if this is an AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'booking_id' => $bookingId,
        'message' => 'Booking request sent to driver.'
    ]);
} else {
    flash('success', 'Booking request sent to driver.');
    redirect($config['base_url'] . '/passenger/dashboard.php');
}
