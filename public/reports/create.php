<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();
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

$reported_user_id = (int)($_POST['reported_user_id'] ?? 0);
$role_of_reported = $_POST['role_of_reported'] ?? '';
$reason = trim((string)($_POST['reason'] ?? ''));
$details = trim((string)($_POST['details'] ?? ''));
$booking_id = isset($_POST['booking_id']) && $_POST['booking_id'] !== '' ? (int)$_POST['booking_id'] : null;

$errors = [];
if ($reported_user_id <= 0) $errors[] = 'Invalid reported user.';
if (!in_array($role_of_reported, ['driver','passenger'], true)) $errors[] = 'Invalid role of reported.';
if ($reason === '') $errors[] = 'Reason is required.';
if (strlen($reason) > 255) $errors[] = 'Reason too long.';
if (strlen($details) > 2000) $errors[] = 'Details too long.';

// Verify the reported user exists and matches role if specified
if (!$errors) {
    $stmt = $pdo->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$reported_user_id]);
    $u = $stmt->fetch();
    if (!$u) {
        $errors[] = 'Reported user not found.';
    } elseif ($u['role'] !== $role_of_reported) {
        $errors[] = 'Reported user role mismatch.';
    }
}

// If booking_id is provided, ensure it relates to the reporter and the reported user
if (!$errors && $booking_id !== null) {
    $stmt = $pdo->prepare('SELECT id FROM bookings WHERE id = ? AND (passenger_id = ? OR driver_id = ?) AND (passenger_id = ? OR driver_id = ?)');
    // Ensures the booking is associated with reporter and reported user in either role
    $stmt->execute([$booking_id, $uid, $uid, $reported_user_id, $reported_user_id]);
    if (!$stmt->fetch()) {
        $errors[] = 'Booking reference is invalid for this report.';
    }
}

if ($errors) {
    flash('error', 'Report failed: ' . implode(' ', $errors));
    redirect($config['base_url'] . '/' . ($user['role'] === 'driver' ? 'driver' : 'passenger') . '/dashboard.php');
}

$stmt = $pdo->prepare('INSERT INTO reports (reporter_id, reported_user_id, booking_id, role_of_reported, reason, details) VALUES (?,?,?,?,?,?)');
$stmt->execute([$uid, $reported_user_id, $booking_id, $role_of_reported, $reason, $details !== '' ? $details : null]);

flash('success', 'Report submitted.');
redirect($config['base_url'] . '/' . ($user['role'] === 'driver' ? 'driver' : 'passenger') . '/dashboard.php');
