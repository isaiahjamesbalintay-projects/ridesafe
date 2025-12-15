<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo 'Method Not Allowed';
    exit;
}

verify_csrf();
$user = current_user();
$driverId = (int)$user['id'];
$bookingId = (int)($_POST['booking_id'] ?? 0);

if ($bookingId <= 0) {
    flash('error', 'Invalid booking.');
    redirect($config['base_url'] . '/driver/dashboard.php');
}

// Ensure booking is pending and belongs to this driver
$stmt = $pdo->prepare("SELECT passenger_id, status FROM bookings WHERE id = ? AND driver_id = ? LIMIT 1");
$stmt->execute([$bookingId, $driverId]);
$bk = $stmt->fetch();
if (!$bk || $bk['status'] !== 'pending') {
    flash('error', 'Booking cannot be declined.');
    redirect($config['base_url'] . '/driver/dashboard.php');
}

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("UPDATE bookings SET status = 'declined' WHERE id = ?");
    $stmt->execute([$bookingId]);

    // Notify passenger
    $pid = (int)$bk['passenger_id'];
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, JSON_OBJECT('booking_id', ?, 'status', 'declined'))");
        $stmt->execute([$pid, 'booking.declined', $bookingId]);
    } catch (Throwable $e) {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, ?)");
        $stmt->execute([$pid, 'booking.declined', json_encode(['booking_id' => $bookingId, 'status' => 'declined'])]);
    }

    $pdo->commit();
    flash('success', 'Booking declined.');
} catch (Throwable $e) {
    $pdo->rollBack();
    flash('error', 'Failed to decline booking.');
}

redirect($config['base_url'] . '/driver/dashboard.php');
