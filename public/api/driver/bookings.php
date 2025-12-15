<?php
// Driver Bookings API endpoint
require_once __DIR__ . '/../../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
$driverId = (int)$user['id'];

function respond($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function bad_request($message) { 
    respond(['ok' => false, 'error' => 'VALIDATION', 'message' => $message], 422); 
}

function not_found() { 
    respond(['ok' => false, 'error' => 'NOT_FOUND', 'message' => 'Booking not found'], 404); 
}

function method_not_allowed() { 
    respond(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405); 
}

try {
    // Parse the booking ID from the URL if present
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = parse_url($uri, PHP_URL_PATH);
    
    // Extract booking ID from path like /api/driver/bookings/123
    preg_match('/\/bookings\/(\d+)/', $path, $matches);
    $bookingId = isset($matches[1]) ? (int)$matches[1] : null;
    
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    
    // Handle OPTIONS request for CORS
    if ($method === 'OPTIONS') {
        header('Access-Control-Allow-Methods: GET, PUT, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
        respond(['ok' => true]);
    }
    
    // GET /api/driver/bookings - List all bookings for this driver
    if ($method === 'GET' && $bookingId === null) {
        $stmt = $pdo->prepare("
            SELECT b.id, b.passenger_id, b.status, b.pickup_address, b.dropoff_address, 
                   b.passenger_note, b.created_at, b.updated_at,
                   u.first_name, u.last_name, u.email
            FROM bookings b
            INNER JOIN users u ON u.id = b.passenger_id
            WHERE b.driver_id = ? 
            ORDER BY b.created_at DESC 
            LIMIT 200
        ");
        $stmt->execute([$driverId]);
        $rows = $stmt->fetchAll();
        respond(['ok' => true, 'data' => $rows]);
    }
    
    // GET /api/driver/bookings/{id} - Get specific booking
    if ($method === 'GET' && $bookingId !== null) {
        $stmt = $pdo->prepare("
            SELECT b.*, u.first_name, u.last_name, u.email
            FROM bookings b
            INNER JOIN users u ON u.id = b.passenger_id
            WHERE b.id = ? AND b.driver_id = ? 
            LIMIT 1
        ");
        $stmt->execute([$bookingId, $driverId]);
        $row = $stmt->fetch();
        if (!$row) not_found();
        respond(['ok' => true, 'data' => $row]);
    }
    
    // PUT /api/driver/bookings/{id} - Update booking status (accept/decline/complete)
    if ($method === 'PUT' && $bookingId !== null) {
        // Get input data
        $raw = file_get_contents('php://input');
        $body = json_decode($raw, true) ?: [];
        
        // Verify CSRF token
        $csrfToken = $body['csrf_token'] ?? $_POST['csrf_token'] ?? '';
        if (!$csrfToken || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
            bad_request('Invalid CSRF token');
        }
        
        $action = strtolower(trim((string)($body['action'] ?? '')));
        
        if (!in_array($action, ['accept', 'decline', 'complete', 'arrived', 'cancel'], true)) {
            bad_request('Invalid action. Must be: accept, decline, arrived, complete, or cancel');
        }
        
        // Check if booking exists and belongs to this driver
        $stmt = $pdo->prepare("SELECT passenger_id, status FROM bookings WHERE id = ? AND driver_id = ? LIMIT 1");
        $stmt->execute([$bookingId, $driverId]);
        $booking = $stmt->fetch();
        
        if (!$booking) {
            not_found();
        }
        
        $currentStatus = $booking['status'];
        $newStatus = $currentStatus;
        
        // Validate status transitions
        if ($action === 'accept' && $currentStatus === 'pending') {
            $newStatus = 'accepted';
        } elseif ($action === 'decline' && $currentStatus === 'pending') {
            $newStatus = 'declined';
        } elseif ($action === 'arrived' && $currentStatus === 'accepted') {
            $newStatus = 'arrived';
        } elseif ($action === 'complete' && in_array($currentStatus, ['accepted','arrived'], true)) {
            $newStatus = 'completed';
        } elseif ($action === 'cancel' && in_array($currentStatus, ['pending','accepted','arrived'], true)) {
            $newStatus = 'canceled';
        } else {
            bad_request("Cannot $action booking with status: $currentStatus");
        }
        
        // Start transaction
        $pdo->beginTransaction();
        
        try {
            // Capture coordinates and compute fare/distance when appropriate
            if ($action === 'accept') {
                try {
                    // Ensure pickup coordinates exist; if missing, capture from passenger's last known location
                    $stmtChk = $pdo->prepare("SELECT pickup_lat, pickup_lng FROM bookings WHERE id = ? FOR UPDATE");
                    $stmtChk->execute([$bookingId]);
                    $bkRow = $stmtChk->fetch();
                    if ($bkRow && ($bkRow['pickup_lat'] === null || $bkRow['pickup_lng'] === null)) {
                        $stmtLoc = $pdo->prepare("SELECT lat, lng FROM user_locations WHERE user_id = ? LIMIT 1");
                        $stmtLoc->execute([(int)$booking['passenger_id']]);
                        $loc = $stmtLoc->fetch();
                        if ($loc && $loc['lat'] !== null && $loc['lng'] !== null) {
                            $stmtUp = $pdo->prepare("UPDATE bookings SET pickup_lat = ?, pickup_lng = ? WHERE id = ?");
                            $stmtUp->execute([(float)$loc['lat'], (float)$loc['lng'], $bookingId]);
                        }
                    }
                } catch (Throwable $e) { /* ignore pickup capture failure */ }
            }
            if ($action === 'arrived') {
                try {
                    // If pickup missing by the time of arrival, capture it
                    $stmtChk = $pdo->prepare("SELECT pickup_lat, pickup_lng FROM bookings WHERE id = ? FOR UPDATE");
                    $stmtChk->execute([$bookingId]);
                    $bkRow = $stmtChk->fetch();
                    if ($bkRow && ($bkRow['pickup_lat'] === null || $bkRow['pickup_lng'] === null)) {
                        $stmtLoc = $pdo->prepare("SELECT lat, lng FROM user_locations WHERE user_id = ? LIMIT 1");
                        $stmtLoc->execute([(int)$booking['passenger_id']]);
                        $loc = $stmtLoc->fetch();
                        if ($loc && $loc['lat'] !== null && $loc['lng'] !== null) {
                            $stmtUp = $pdo->prepare("UPDATE bookings SET pickup_lat = ?, pickup_lng = ? WHERE id = ?");
                            $stmtUp->execute([(float)$loc['lat'], (float)$loc['lng'], $bookingId]);
                        }
                    }
                } catch (Throwable $e) { /* ignore */ }
            }
            if ($action === 'complete') {
                try {
                    // Capture dropoff from driver's last known location
                    $stmtLocD = $pdo->prepare("SELECT lat, lng FROM user_locations WHERE user_id = ? LIMIT 1");
                    $stmtLocD->execute([$driverId]);
                    $dloc = $stmtLocD->fetch();
                    if ($dloc && $dloc['lat'] !== null && $dloc['lng'] !== null) {
                        $stmtUp = $pdo->prepare("UPDATE bookings SET dropoff_lat = ?, dropoff_lng = ? WHERE id = ?");
                        $stmtUp->execute([(float)$dloc['lat'], (float)$dloc['lng'], $bookingId]);
                    }
                    // Compute distance and fare if both coordinates are available
                    $stmtCoords = $pdo->prepare("SELECT pickup_lat, pickup_lng, dropoff_lat, dropoff_lng FROM bookings WHERE id = ?");
                    $stmtCoords->execute([$bookingId]);
                    $crd = $stmtCoords->fetch();
                    if ($crd && $crd['pickup_lat'] !== null && $crd['pickup_lng'] !== null && $crd['dropoff_lat'] !== null && $crd['dropoff_lng'] !== null) {
                        $R = 6371; // km
                        $dLat = deg2rad((float)$crd['dropoff_lat'] - (float)$crd['pickup_lat']);
                        $dLon = deg2rad((float)$crd['dropoff_lng'] - (float)$crd['pickup_lng']);
                        $a = sin($dLat/2) * sin($dLat/2) + cos(deg2rad((float)$crd['pickup_lat'])) * cos(deg2rad((float)$crd['dropoff_lat'])) * sin($dLon/2) * sin($dLon/2);
                        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
                        $distanceKm = 6371 * $c;
                        $fareVal = 30 + (10 * $distanceKm);
                        // Store if columns exist
                        try {
                            $stmtCost = $pdo->prepare("UPDATE bookings SET distance_km = ?, fare = ? WHERE id = ?");
                            $stmtCost->execute([round($distanceKm, 3), round($fareVal, 2), $bookingId]);
                        } catch (Throwable $e) { /* ignore if columns missing */ }
                    }
                } catch (Throwable $e) { /* ignore compute failure */ }
            }
            
            // Update booking status
            $stmt = $pdo->prepare("UPDATE bookings SET status = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$newStatus, $bookingId]);
            
            // Create notification for passenger
            $passengerId = (int)$booking['passenger_id'];
            $notificationType = 'booking.' . $newStatus;
            
            // Try MySQL 8 JSON_OBJECT first
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, type, payload, created_at) 
                    VALUES (?, ?, JSON_OBJECT('booking_id', ?, 'status', ?, 'driver_id', ?), NOW())
                ");
                $stmt->execute([$passengerId, $notificationType, $bookingId, $newStatus, $driverId]);
            } catch (Throwable $e) {
                // Fallback for older MySQL versions
                $payload = json_encode([
                    'booking_id' => $bookingId, 
                    'status' => $newStatus,
                    'driver_id' => $driverId
                ]);
                $stmt = $pdo->prepare("
                    INSERT INTO notifications (user_id, type, payload, created_at) 
                    VALUES (?, ?, ?, NOW())
                ");
                $stmt->execute([$passengerId, $notificationType, $payload]);
            }
            
            $pdo->commit();
            
            respond([
                'ok' => true, 
                'message' => "Booking $newStatus successfully",
                'status' => $newStatus,
                'booking_id' => $bookingId
            ]);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
    
    // POST /api/driver/bookings/{id} - Alternative for PUT (for compatibility)
    if ($method === 'POST' && $bookingId !== null) {
        $_SERVER['REQUEST_METHOD'] = 'PUT';
        include __FILE__;
        exit;
    }
    
    method_not_allowed();
    
} catch (Throwable $e) {
    error_log("Driver Bookings API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false, 
        'error' => 'SERVER_ERROR', 
        'message' => 'An error occurred while processing your request'
    ]);
}
?>