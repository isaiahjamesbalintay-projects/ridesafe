<?php
// Central API router: /api/*
// Routes:
//  - /api/passenger/... -> passenger_api.php
//  - /api/driver/...    -> driver_api.php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');

function json_error(int $code, string $error, string $message = ''): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error, 'message' => $message]);
    exit;
}

try {
    // Normalize path
    $uri = $_SERVER['REQUEST_URI'] ?? '/api';
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/api'), '/');
    $path = parse_url($uri, PHP_URL_PATH);
    if ($base && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    $path = '/' . ltrim($path, '/');

    // Expected: /api/(passenger|driver)/...
    $parts = array_values(array_filter(explode('/', $path)));
    // $parts[0] should be 'api'
    if (!isset($parts[0]) || strtolower($parts[0]) !== 'api') {
        json_error(404, 'NOT_FOUND', 'Invalid API base');
    }
    $scope = strtolower($parts[1] ?? '');
    if ($scope === 'passenger') {
        require __DIR__ . '/passenger_api.php';
        exit;
    } elseif ($scope === 'driver') {
        require __DIR__ . '/driver_api.php';
        exit;
    }
    json_error(404, 'NOT_FOUND', 'Unknown API scope');
} catch (Throwable $e) {
    json_error(500, 'SERVER_ERROR', $e->getMessage());
}
