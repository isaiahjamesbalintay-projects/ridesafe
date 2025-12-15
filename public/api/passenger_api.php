<?php
// Passenger API: CRUD for bookings owned by the current passenger + ratings
// Force JSON and suppress PHP error output for API responses
ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/auth.php';
$pdo = require __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

// Authentication guard without redirects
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
$passengerId = (int)$user['id'];

function respond($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function bad_request($message) { respond(['ok' => false, 'error' => 'VALIDATION', 'message' => $message], 422); }
function not_found($message = 'NOT_FOUND') { respond(['ok' => false, 'error' => 'NOT_FOUND', 'message' => $message], 404); }
function method_not_allowed() { respond(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405); }

try {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/api'), '/');
    $path = parse_url($uri, PHP_URL_PATH);
    if ($base && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    $parts = array_values(array_filter(explode('/', $path)));
    // parts: ['api','passenger', ...]
    $resource = strtolower($parts[2] ?? ''); // e.g., 'bookings' | 'ratings'
    $id = isset($parts[3]) ? (int)$parts[3] : null;
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    // Helper: get JSON body (if any)
    $raw = file_get_contents('php://input');
    $jsonBody = json_decode($raw, true);
    if (!is_array($jsonBody)) $jsonBody = [];

    if ($resource === 'active') {
        if ($method !== 'GET') method_not_allowed();
        // Find latest accepted booking for this passenger and include driver's live location
        $stmt = $pdo->prepare(
            "SELECT b.id AS booking_id, b.status, b.pickup_lat, b.pickup_lng, b.pickup_address, b.pickup_barangay,
                    u.id AS driver_id, u.first_name AS driver_first, u.last_name AS driver_last,
                    dp.toda_member,
                    ul.lat AS driver_lat, ul.lng AS driver_lng, ul.updated_at AS driver_updated
             FROM bookings b
             JOIN users u ON u.id = b.driver_id
             LEFT JOIN driver_profiles dp ON dp.user_id = u.id
             LEFT JOIN user_locations ul ON ul.user_id = u.id
             WHERE b.passenger_id = ? AND b.status = 'accepted'
             ORDER BY b.updated_at DESC
             LIMIT 1"
        );
        $stmt->execute([$passengerId]);
        $row = $stmt->fetch();
        if (!$row) {
            respond(['ok' => true, 'data' => null]);
        }
        respond(['ok' => true, 'data' => $row]);
    }

    if ($resource === 'bookings') {
        if ($method === 'GET' && $id === null) {
            // List own bookings
            $stmt = $pdo->prepare("SELECT id, driver_id, status, pickup_address, dropoff_address, created_at, updated_at FROM bookings WHERE passenger_id = ? ORDER BY created_at DESC LIMIT 200");
            $stmt->execute([$passengerId]);
            $rows = $stmt->fetchAll();
            respond(['ok' => true, 'data' => $rows]);
        }

        if ($method === 'GET' && $id !== null) {
            // Return booking plus driver's live location and pickup coordinates
            $stmt = $pdo->prepare(
                "SELECT b.id, b.driver_id, b.status,
                        b.pickup_address, b.dropoff_address,
                        b.pickup_lat, b.pickup_lng, b.dropoff_lat, b.dropoff_lng,
                        b.pickup_barangay, b.destination_barangay,
                        b.created_at, b.updated_at,
                        u.first_name AS driver_first, u.last_name AS driver_last,
                        ul.lat AS driver_lat, ul.lng AS driver_lng, ul.updated_at AS driver_updated
                 FROM bookings b
                 JOIN users u ON u.id = b.driver_id
                 LEFT JOIN user_locations ul ON ul.user_id = b.driver_id
                 WHERE b.id = ? AND b.passenger_id = ?
                 LIMIT 1"
            );
            $stmt->execute([$id, $passengerId]);
            $row = $stmt->fetch();
            if (!$row) not_found();
            respond(['ok' => true, 'data' => $row]);
        }

        if ($method === 'POST' && $id === null) {
            verify_csrf();
            $input = $_POST;
            $pickup = trim((string)($input['pickup_address'] ?? ''));
            $dropoff = trim((string)($input['dropoff_address'] ?? ''));
            $driverId = isset($input['driver_id']) && $input['driver_id'] !== '' ? (int)$input['driver_id'] : null;
            $note = trim((string)($input['passenger_note'] ?? ''));
            if ($pickup === '' || $dropoff === '') bad_request('pickup_address and dropoff_address are required');

            $stmt = $pdo->prepare("INSERT INTO bookings (passenger_id, driver_id, pickup_address, dropoff_address, status, passenger_note) VALUES (?,?,?,?, 'pending', ?)");
            $stmt->execute([$passengerId, $driverId, $pickup, $dropoff, $note]);
            $bid = (int)$pdo->lastInsertId();
            respond(['ok' => true, 'id' => $bid], 201);
        }

        if ($method === 'PUT' && $id !== null) {
            verify_csrf();
            // Read JSON body
            $pickup = isset($jsonBody['pickup_address']) ? trim((string)$jsonBody['pickup_address']) : null;
            $dropoff = isset($jsonBody['dropoff_address']) ? trim((string)$jsonBody['dropoff_address']) : null;

            $stmt = $pdo->prepare("SELECT status FROM bookings WHERE id = ? AND passenger_id = ? LIMIT 1");
            $stmt->execute([$id, $passengerId]);
            $row = $stmt->fetch();
            if (!$row) not_found();
            if ($row['status'] !== 'pending') bad_request('Only pending bookings can be updated');

            $fields = [];
            $params = [];
            if ($pickup !== null) { $fields[] = 'pickup_address = ?'; $params[] = $pickup; }
            if ($dropoff !== null) { $fields[] = 'dropoff_address = ?'; $params[] = $dropoff; }
            if (!$fields) bad_request('No updatable fields provided');
            $params[] = $id;

            $stmt = $pdo->prepare("UPDATE bookings SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($params);
            respond(['ok' => true]);
        }

        if ($method === 'DELETE' && $id !== null) {
            verify_csrf();
            $stmt = $pdo->prepare("SELECT status FROM bookings WHERE id = ? AND passenger_id = ? LIMIT 1");
            $stmt->execute([$id, $passengerId]);
            $row = $stmt->fetch();
            if (!$row) not_found();
            if (!in_array($row['status'], ['pending','accepted'], true)) bad_request('Cannot cancel this booking');
            $stmt = $pdo->prepare("UPDATE bookings SET status = 'canceled' WHERE id = ?");
            $stmt->execute([$id]);
            respond(['ok' => true]);
        }

        method_not_allowed();
    }

    if ($resource === 'ratings') {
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
                INDEX idx_passenger (passenger_id),
                CONSTRAINT fk_driver_ratings_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_driver_ratings_passenger FOREIGN KEY (passenger_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT fk_driver_ratings_driver FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (Throwable $e) {
            // If creation fails, continue; subsequent queries will error clearly
        }

        if ($method === 'GET') {
            // Optional: lookup by booking_id for current passenger
            $bookingId = isset($_GET['booking_id']) ? (int)$_GET['booking_id'] : 0;
            if ($bookingId <= 0) bad_request('booking_id required');
            $stmt = $pdo->prepare("SELECT rating, comment, created_at FROM driver_ratings WHERE booking_id = ? AND passenger_id = ? LIMIT 1");
            $stmt->execute([$bookingId, $passengerId]);
            $row = $stmt->fetch();
            if (!$row) not_found('RATING_NOT_FOUND');
            respond(['ok' => true, 'data' => $row]);
        }

        if ($method === 'POST') {
            // Support JSON or form
            $csrf = $jsonBody['csrf_token'] ?? ($_POST['csrf_token'] ?? '');
            if (!$csrf || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
                bad_request('Invalid CSRF token');
            }

            $bookingId = isset($jsonBody['booking_id']) ? (int)$jsonBody['booking_id'] : (int)($_POST['booking_id'] ?? 0);
            $rating = isset($jsonBody['rating']) ? (int)$jsonBody['rating'] : (int)($_POST['rating'] ?? 0);
            $comment = isset($jsonBody['comment']) ? trim((string)$jsonBody['comment']) : trim((string)($_POST['comment'] ?? ''));
            if ($bookingId <= 0) bad_request('booking_id required');
            if ($rating < 1 || $rating > 5) bad_request('rating must be 1-5');
            if (strlen($comment) > 2000) bad_request('comment too long');

            // Validate booking belongs to passenger and is completed
            $stmt = $pdo->prepare("SELECT driver_id, status FROM bookings WHERE id = ? AND passenger_id = ? LIMIT 1");
            $stmt->execute([$bookingId, $passengerId]);
            $bk = $stmt->fetch();
            if (!$bk) not_found('BOOKING_NOT_FOUND');
            if ($bk['status'] !== 'completed') bad_request('Only completed bookings can be rated');

            // Ensure not already rated
            $stmt = $pdo->prepare("SELECT 1 FROM driver_ratings WHERE booking_id = ? LIMIT 1");
            $stmt->execute([$bookingId]);
            if ($stmt->fetch()) bad_request('This booking has already been rated');

            $driverId = (int)$bk['driver_id'];
            $stmt = $pdo->prepare("INSERT INTO driver_ratings (booking_id, passenger_id, driver_id, rating, comment) VALUES (?,?,?,?,?)");
            $stmt->execute([$bookingId, $passengerId, $driverId, $rating, $comment !== '' ? $comment : null]);

            // Optionally compute aggregates
            $stmt = $pdo->prepare("SELECT ROUND(AVG(rating),2) AS avg_rating, COUNT(*) AS total FROM driver_ratings WHERE driver_id = ?");
            $stmt->execute([$driverId]);
            $agg = $stmt->fetch() ?: ['avg_rating' => null, 'total' => 0];

            respond(['ok' => true, 'message' => 'Rating submitted', 'data' => ['avg_rating' => (float)($agg['avg_rating'] ?? 0), 'total' => (int)($agg['total'] ?? 0)]] , 201);
        }

        method_not_allowed();
    }

    not_found();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}
