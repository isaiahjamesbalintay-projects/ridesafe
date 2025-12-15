<?php
require_once __DIR__ . '/../../../includes/auth.php';
require_login();
$pdo = require __DIR__ . '/../../../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $user = current_user();
    $uid = (int)$user['id'];

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Optional: limit
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
        if ($limit <= 0) $limit = 20;
        if ($limit > 100) $limit = 100;

        $stmt = $pdo->prepare("SELECT id, user_id, type, payload, is_read, created_at FROM notifications WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC LIMIT $limit");
        $stmt->execute([$uid]);
        $rows = $stmt->fetchAll();
        $data = array_map(function($r){
            $payload = null;
            if (isset($r['payload'])) {
                $p = $r['payload'];
                if (is_string($p)) {
                    $decoded = json_decode($p, true);
                    $payload = json_last_error() === JSON_ERROR_NONE ? $decoded : $p;
                } else {
                    $payload = $p; // may be already decoded
                }
            }
            return [
                'id' => (int)$r['id'],
                'type' => $r['type'],
                'payload' => $payload,
                'is_read' => (int)$r['is_read'] === 1,
                'created_at' => $r['created_at'],
            ];
        }, $rows);

        echo json_encode(['ok' => true, 'unread_count' => count($data), 'items' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $ids = $_POST['ids'] ?? '';
        if (is_string($ids)) {
            $ids = array_filter(array_map('intval', explode(',', $ids)), function($v){ return $v > 0; });
        } elseif (is_array($ids)) {
            $ids = array_values(array_filter(array_map('intval', $ids), function($v){ return $v > 0; }));
        } else {
            $ids = [];
        }
        if (!$ids) {
            echo json_encode(['ok' => true, 'updated' => 0]);
            exit;
        }
        // Mark only notifications that belong to this user
        $in = implode(',', array_fill(0, count($ids), '?'));
        $params = $ids;
        array_unshift($params, $uid);
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id IN ($in)");
        $stmt->execute($params);
        echo json_encode(['ok' => true, 'updated' => $stmt->rowCount()]);
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SERVER_ERROR', 'message' => $e->getMessage()]);
}
