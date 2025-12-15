<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
        exit;
    }

    verify_csrf();

    $user = current_user();
    $driverId = (int)$user['id'];

    $request_id = (int)($_POST['request_id'] ?? 0);
    $action = strtolower(trim((string)($_POST['action'] ?? '')));

    if ($request_id <= 0 || !in_array($action, ['accept','decline'], true)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'VALIDATION', 'message' => 'Invalid request_id or action']);
        exit;
    }

    // Ensure booking is pending and belongs to this driver
    $stmt = $pdo->prepare("SELECT passenger_id, status FROM bookings WHERE id = ? AND driver_id = ? LIMIT 1");
    $stmt->execute([$request_id, $driverId]);
    $bk = $stmt->fetch();
    if (!$bk || $bk['status'] !== 'pending') {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'NOT_FOUND']);
        exit;
    }

    $newStatus = $action === 'accept' ? 'accepted' : 'declined';

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE id = ?");
    $stmt->execute([$newStatus, $request_id]);

    // Notify passenger
    $pid = (int)$bk['passenger_id'];
    $type = $action === 'accept' ? 'booking.accepted' : 'booking.declined';
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, JSON_OBJECT('booking_id', ?, 'status', ?))");
        $stmt->execute([$pid, $type, $request_id, $newStatus]);
    } catch (Throwable $e) {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, ?)");
        $stmt->execute([$pid, $type, json_encode(['booking_id' => $request_id, 'status' => $newStatus])]);
    }

    $pdo->commit();
    echo json_encode(['ok' => true, 'status' => $newStatus]);
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}
