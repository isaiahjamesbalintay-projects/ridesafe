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

$lat = $_POST['lat'] ?? null;
$lng = $_POST['lng'] ?? null;

// Debug logging
error_log("Location update for user {$uid}: lat={$lat}, lng={$lng}");

$errors = [];
$toFloat = function($v) {
    if ($v === null || $v === '') return null;
    // Handle string representations of numbers
    if (is_string($v)) {
        $v = trim($v);
        // Remove any non-numeric characters except . and -
        $v = preg_replace('/[^0-9.\-]/', '', $v);
    }
    if (!is_numeric($v)) return false;
    return (float)$v;
};
$latf = $toFloat($lat);
$lngf = $toFloat($lng);

// Debug converted values
error_log("Converted values: latf={$latf}, lngf={$lngf}");

if ($latf === false || $lngf === false) {
    $errors[] = 'Coordinates must be numeric. Received: lat=' . var_export($lat, true) . ', lng=' . var_export($lng, true);
}
if ($latf !== null && ($latf < -90 || $latf > 90)) $errors[] = 'Latitude out of range (-90 to 90). Received: ' . $latf;
if ($lngf !== null && ($lngf < -180 || $lngf > 180)) $errors[] = 'Longitude out of range (-180 to 180). Received: ' . $lngf;

if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($config['base_url'] . '/' . ($user['role'] === 'driver' ? 'driver' : 'passenger') . '/dashboard.php');
}

$now = date('Y-m-d H:i:s');
// Upsert user location
$stmt = $pdo->prepare("INSERT INTO user_locations (user_id, lat, lng, updated_at) VALUES (?,?,?,?)
                       ON DUPLICATE KEY UPDATE lat = VALUES(lat), lng = VALUES(lng), updated_at = VALUES(updated_at)");
$stmt->execute([$uid, $latf, $lngf, $now]);

// Log successful update
error_log("Location updated successfully for user {$uid}: lat={$latf}, lng={$lngf}");

// If this is an AJAX request, return JSON response
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'message' => 'Location updated successfully',
        'lat' => $latf,
        'lng' => $lngf
    ]);
    exit;
}

flash('success', 'Location updated.');
redirect($config['base_url'] . '/' . ($user['role'] === 'driver' ? 'driver' : 'passenger') . '/dashboard.php');
