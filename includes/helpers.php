<?php
// Generic helpers: validation, sanitization, output escaping, redirect

function e(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

function valid_email(string $email): bool {
    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validate_password_policy(string $password): bool {
    if (strlen($password) < 8) return false;
    if (!preg_match('/[A-Za-z]/', $password)) return false;
    if (!preg_match('/\d/', $password)) return false;
    return true;
}

function sanitize_string(?string $value): string {
    return trim((string)$value);
}

function old(string $key): string {
    return e($_POST[$key] ?? '');
}
