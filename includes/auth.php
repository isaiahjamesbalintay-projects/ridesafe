<?php
/**
 * Authentication, sessions, CSRF, flash messages
 */

require_once __DIR__ . '/helpers.php';

$config = require __DIR__ . '/config.php';
$pdo = require __DIR__ . '/db.php'; // Use this for any DB queries

// Start secure session
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', (string)$config['session']['use_strict_mode']);
    session_name($config['session']['name']);
    session_set_cookie_params([
        'lifetime' => (int)$config['session']['cookie_lifetime'],
        'path' => $config['session']['cookie_path'],
        'domain' => '',
        'secure' => (bool)$config['session']['cookie_secure'],
        'httponly' => (bool)$config['session']['cookie_httponly'],
        'samesite' => $config['session']['cookie_samesite'],
    ]);
    session_start();
}

// helper to re-open session after logout flash
if (!function_exists('start_secure_session')) {
    function start_secure_session(): void {
        if (session_status() === PHP_SESSION_NONE) {
            $cfg = require __DIR__ . '/config.php';
            session_name($cfg['session']['name']);
            session_set_cookie_params([
                'lifetime' => (int)$cfg['session']['cookie_lifetime'],
                'path' => $cfg['session']['cookie_path'],
                'domain' => '',
                'secure' => (bool)$cfg['session']['cookie_secure'],
                'httponly' => (bool)$cfg['session']['cookie_httponly'],
                'samesite' => $cfg['session']['cookie_samesite'],
            ]);
            session_start();
        }
    }
}

// Flash messages
function flash(string $key, string $message): void {
    $_SESSION['flash'][$key] = $message;
}
function get_flash(string $key): ?string {
    if (!empty($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    return null;
}

// CSRF token
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!$token || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(400);
            echo 'Invalid CSRF token';
            exit;
        }
    }
}

// User authentication
function login_user(array $user): void {
    $_SESSION['user'] = [
        'id' => (int)$user['id'],
        'email' => $user['email'],
        'role' => $user['role'],
        'first_name' => $user['first_name'],
        'last_name' => $user['last_name'],
        'must_reset_password' => (int)($user['must_reset_password'] ?? 0),
        'is_active' => (int)($user['is_active'] ?? 1),
    ];
    session_regenerate_id(true);
}
function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}
function is_logged_in(): bool {
    return !empty($_SESSION['user']);
}

// Access control
function require_login(): void {
    if (!is_logged_in()) {
        $config = require __DIR__ . '/config.php';
        flash('error', 'Please log in to continue.');
        header('Location: ' . $config['base_url'] . '/login.php');
        exit;
    }
}
function require_role(array $roles): void {
    require_login();
    $user = current_user();
    if (!in_array($user['role'], $roles, true)) {
        $config = require __DIR__ . '/config.php';
        switch ($user['role']) {
            case 'admin':
                header('Location: ' . $config['base_url'] . '/admin/dashboard.php'); break;
            case 'driver':
                header('Location: ' . $config['base_url'] . '/driver/dashboard.php'); break;
            case 'passenger':
                header('Location: ' . $config['base_url'] . '/passenger/dashboard.php'); break;
            default:
                http_response_code(403);
                echo 'Forbidden';
        }
        exit;
    }
}

// Redirect if already logged in
function redirect_if_authenticated(): void {
    if (!is_logged_in()) return;
    $config = require __DIR__ . '/config.php';
    $user = current_user();
    switch ($user['role']) {
        case 'admin': header('Location: ' . $config['base_url'] . '/admin/dashboard.php'); break;
        case 'driver': header('Location: ' . $config['base_url'] . '/driver/dashboard.php'); break;
        case 'passenger': header('Location: ' . $config['base_url'] . '/passenger/dashboard.php'); break;
        default: header('Location: ' . $config['base_url'] . '/login.php'); break;
    }
    exit;
}

// Simple rate limit (login)
function is_rate_limited(string $key, int $maxAttempts, int $windowSeconds): bool {
    $now = time();
    $_SESSION['rate'][$key] = array_filter($_SESSION['rate'][$key] ?? [], fn($ts) => ($now - $ts) < $windowSeconds);
    return count($_SESSION['rate'][$key]) >= $maxAttempts;
}
function add_rate_attempt(string $key): void {
    $_SESSION['rate'][$key][] = time();
}
function clear_rate_attempts(string $key): void {
    unset($_SESSION['rate'][$key]);
}
