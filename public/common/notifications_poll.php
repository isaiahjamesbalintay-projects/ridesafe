<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();
$pdo = require __DIR__ . '/../../includes/db.php';

header('Content-Type: application/json');

$user = current_user();
$userId = (int)$user['id'];

// Get unread count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$userId]);
$unreadCount = (int)$stmt->fetchColumn();

// Get recent notifications (last 10, unread first)
$stmt = $pdo->prepare("SELECT id, type, payload, is_read, created_at 
                       FROM notifications 
                       WHERE user_id = ? 
                       ORDER BY is_read ASC, created_at DESC 
                       LIMIT 10");
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

$items = [];
foreach ($notifications as $notification) {
    $data = null;
    if ($notification['payload']) {
        $data = json_decode($notification['payload'], true);
    }
    
    $items[] = [
        'id' => (int)$notification['id'],
        'type' => $notification['type'],
        'data' => $data,
        'is_read' => (bool)$notification['is_read'],
        'created_at' => $notification['created_at']
    ];
}

echo json_encode([
    'success' => true,
    'unread_count' => $unreadCount,
    'items' => $items
]);