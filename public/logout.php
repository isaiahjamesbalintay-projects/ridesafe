<?php
require_once __DIR__ . '/../includes/auth.php';
$config = require __DIR__ . '/../includes/config.php';
logout_user();
// Start a fresh session to carry the flash message after logout
start_secure_session();
flash('success', 'Logged out.');
redirect($config['base_url'] . '/login.php');
