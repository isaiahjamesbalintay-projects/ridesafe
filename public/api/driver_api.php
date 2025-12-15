<?php
// Driver API: bookings assigned to the driver + availability toggle
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
$driverId = (int)$user['id'];

function respond($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function bad_request($message) { respond(['ok' => false, 'error' => 'VALIDATION', 'message' => $message], 422); }
function not_found() { respond(['ok' => false, 'error' => 'NOT_FOUND'], 404); }
function method_not_allowed() { respond(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405); }

try {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/api'), '/');
    $path = parse_url($uri, PHP_URL_PATH);
    if ($base && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    $parts = array_values(array_filter(explode('/', $path)));
    // parts: ['api','driver', ...]
    $resource = strtolower($parts[2] ?? ''); // 'bookings' | 'availability'
    $id = isset($parts[3]) && is_numeric($parts[3]) ? (int)$parts[3] : null;
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($resource === 'bookings') {
        if ($method === 'GET' && $id === null) {
            // List bookings assigned to this driver (recent first)
            $stmt = $pdo->prepare("SELECT id, passenger_id, status, pickup_address, dropoff_address, created_at, updated_at FROM bookings WHERE driver_id = ? ORDER BY created_at DESC LIMIT 200");
            $stmt->execute([$driverId]);
            $rows = $stmt->fetchAll();
            respond(['ok' => true, 'data' => $rows]);
        }

        if ($method === 'GET' && $id !== null) {
            $stmt = $pdo->prepare("SELECT id, passenger_id, status, pickup_address, dropoff_address, created_at, updated_at FROM bookings WHERE id = ? AND driver_id = ? LIMIT 1");
            $stmt->execute([$id, $driverId]);
            $row = $stmt->fetch();
            if (!$row) not_found();
            respond(['ok' => true, 'data' => $row]);
        }

        if ($method === 'PUT' && $id !== null) {
            verify_csrf();
            $raw = file_get_contents('php://input');
            $body = json_decode($raw, true) ?: [];
            $action = strtolower(trim((string)($body['action'] ?? '')));
            if (!in_array($action, ['accept','decline','complete'], true)) bad_request('Invalid action');

            $stmt = $pdo->prepare("SELECT passenger_id, status FROM bookings WHERE id = ? AND driver_id = ? LIMIT 1");
            $stmt->execute([$id, $driverId]);
            $bk = $stmt->fetch();
            if (!$bk) not_found();

            $current = $bk['status'];
            $new = $current;
            if ($action === 'accept' && $current === 'pending') $new = 'accepted';
            elseif ($action === 'decline' && $current === 'pending') $new = 'declined';
            elseif ($action === 'complete' && $current === 'accepted') $new = 'completed';
            else bad_request('Invalid status transition');

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE id = ?");
            $stmt->execute([$new, $id]);

            // Notify passenger
            $pid = (int)$bk['passenger_id'];
            $type = 'booking.' . $new;
            try {
                $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, JSON_OBJECT('booking_id', ?, 'status', ?))");
                $stmt->execute([$pid, $type, $id, $new]);
            } catch (Throwable $e) {
                $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, ?)");
                $stmt->execute([$pid, $type, json_encode(['booking_id' => $id, 'status' => $new])]);
            }
            $pdo->commit();

            respond(['ok' => true, 'status' => $new]);
        }

        method_not_allowed();
    }

    if ($resource === 'availability') {
        if ($method === 'GET') {
            $stmt = $pdo->prepare("SELECT is_available FROM driver_profiles WHERE user_id = ? LIMIT 1");
            $stmt->execute([$driverId]);
            $row = $stmt->fetch();
            respond(['ok' => true, 'data' => ['is_available' => (int)($row['is_available'] ?? 0) === 1]]);
        }

        if ($method === 'PUT' || $method === 'POST') {
            verify_csrf();
            $raw = file_get_contents('php://input');
            $body = json_decode($raw, true) ?: $_POST;
            $isAvailable = isset($body['is_available']) ? (int)$body['is_available'] : null;
            if ($isAvailable === null) bad_request('is_available required');
            $isAvailable = $isAvailable ? 1 : 0;
            $stmt = $pdo->prepare("UPDATE driver_profiles SET is_available = ? WHERE user_id = ?");
            $stmt->execute([$isAvailable, $driverId]);
            respond(['ok' => true, 'data' => ['is_available' => $isAvailable === 1]]);
        }

        method_not_allowed();
    }

    not_found();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}
