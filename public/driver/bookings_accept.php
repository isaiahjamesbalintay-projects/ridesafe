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

$pdo->beginTransaction();
try {
    // Verify booking belongs to this driver and is pending (lock row to prevent race)
    $stmt = $pdo->prepare("SELECT passenger_id, status FROM bookings WHERE id = ? AND driver_id = ? FOR UPDATE");
    $stmt->execute([$bookingId, $driverId]);
    $bk = $stmt->fetch();
    if (!$bk) {
        $pdo->rollBack();
        flash('error', 'Invalid booking.');
        redirect($config['base_url'] . '/driver/dashboard.php');
    }
    if ($bk['status'] !== 'pending') {
        $pdo->rollBack();
        flash('error', 'Booking cannot be accepted. Current status: ' . $bk['status']);
        redirect($config['base_url'] . '/driver/dashboard.php');
    }

    // Atomic update guard to avoid race conditions
    $stmt = $pdo->prepare("UPDATE bookings SET status = 'accepted', updated_at = NOW() WHERE id = ? AND driver_id = ? AND status = 'pending'");
    $stmt->execute([$bookingId, $driverId]);
    if ($stmt->rowCount() === 0) {
        $pdo->rollBack();
        flash('error', 'Booking cannot be accepted. It may have been processed already.');
        redirect($config['base_url'] . '/driver/dashboard.php');
    }

    // Notify passenger
    $pid = (int)$bk['passenger_id'];
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, JSON_OBJECT('booking_id', ?, 'status', 'accepted'))");
        $stmt->execute([$pid, 'booking.accepted', $bookingId]);
    } catch (Throwable $e) {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, payload) VALUES (?,?, ?)");
        $stmt->execute([$pid, 'booking.accepted', json_encode(['booking_id' => $bookingId, 'status' => 'accepted'])]);
    }

    $pdo->commit();
    flash('success', 'Booking accepted.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('error', 'Failed to accept booking.');
}

redirect($config['base_url'] . '/driver/dashboard.php');
