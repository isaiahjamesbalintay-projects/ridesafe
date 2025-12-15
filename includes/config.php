<?php
/**
 * Global Configuration + Database Connection + Autoload
 */
/**
 * Global Configuration Only
 */

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'dbname' => 'tbs_rbac',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],

    // Base URL for your system
    'base_url' => 'http://localhost/online_tbs_bot/public',

    // Session settings
    'session' => [
        'name' => 'RBACSESSID',
        'cookie_lifetime' => 0,
        'cookie_path' => '/',
        'cookie_secure' => false,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => 1,
    ],

    // Rate limiting
    'rate_limit' => [
        'login' => [
            'max_attempts' => 5,
            'window_seconds' => 600,
        ],
    ],
];


/**
 * Start Secure Session
 */
if (session_status() === PHP_SESSION_NONE) {
    session_name($config['session']['name']);
    session_set_cookie_params([
        'lifetime' => $config['session']['cookie_lifetime'],
        'path' => $config['session']['cookie_path'],
        'secure' => $config['session']['cookie_secure'],
        'httponly' => $config['session']['cookie_httponly'],
        'samesite' => $config['session']['cookie_samesite'],
    ]);
    session_start();
}

/**
 * Database Connection (PDO)
 */
try {
    $db = new PDO(
        "mysql:host={$config['db']['host']};
         port={$config['db']['port']};
         dbname={$config['db']['dbname']};
         charset={$config['db']['charset']}",
        $config['db']['username'],
        $config['db']['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Return config + db handler when included
return [
    'config' => $config,
    'db' => $db,
];
