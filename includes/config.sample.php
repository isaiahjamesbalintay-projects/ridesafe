<?php
// Copy this file to config.php and adjust values for your environment.
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'dbname' => 'tbs_rbac',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
    // Base URL to your public directory (no trailing slash)
    // Example for XAMPP: http://localhost/online_tbs_bot/public
    'base_url' => 'http://localhost/online_tbs_bot/public',

    // Security & session
    'session' => [
        'name' => 'RBACSESSID',
        'cookie_lifetime' => 0, // session cookie
        'cookie_path' => '/',
        'cookie_secure' => false, // set true if using HTTPS
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax', // 'Strict' or 'None' (with secure)
        'use_strict_mode' => 1,
    ],

    // Rate limiting
    'rate_limit' => [
        'login' => [
            'max_attempts' => 5,
            'window_seconds' => 600, // 10 minutes
        ],
    ],
];
