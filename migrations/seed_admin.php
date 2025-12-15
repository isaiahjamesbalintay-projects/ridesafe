<?php
// Seed or repair an initial admin user
// Usage:
// - Browser: http://localhost/online_tbs_bot/migrations/seed_admin.php
// - CLI: php migrations/seed_admin.php

$root = dirname(__DIR__);
$configPath = $root . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'config.php';
if (!file_exists($configPath)) {
    die("Missing includes/config.php. Copy includes/config.sample.php to includes/config.php and set DB credentials.\n");
}
$cfg = require $configPath;

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $cfg['db']['host'],
    $cfg['db']['port'],
    $cfg['db']['dbname'],
    $cfg['db']['charset']
);

try {
    $pdo = new PDO($dsn, $cfg['db']['username'], $cfg['db']['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('DB connection failed: ' . $e->getMessage() . "\n");
}

$pdo->exec("SET NAMES utf8mb4");

$adminEmail = 'admin@example.com';
$firstName = 'Admin';
$lastName = 'User';
$gender = 'Other';
$age = 30;
$address = 'Head Office';
$plainPassword = 'S3cureP@ss_2025!';
$role = 'admin';

try {
    // Check if admin exists
    $stmt = $pdo->prepare('SELECT id, password_hash, role, is_active, is_approved, must_reset_password FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$adminEmail]);
    $row = $stmt->fetch();

    if ($row) {
        // Determine if password_hash is a valid hash (bcrypt preferred)
        $ph = (string)($row['password_hash'] ?? '');
        $info = function_exists('password_get_info') ? password_get_info($ph) : ['algo' => 0, 'algoName' => 'unknown'];
        $isBcrypt = is_array($info) && !empty($info['algo']) && stripos((string)$info['algoName'], 'bcrypt') !== false;
        $looksHashed = (strpos($ph, '$2y$') === 0) || $isBcrypt;

        // Always ensure flags are correct
        $needsFlagUpdate = false;
        $updates = [];
        if (strtolower((string)$row['role']) !== 'admin') { $updates['role'] = 'admin'; $needsFlagUpdate = true; }
        if ((int)$row['is_active'] !== 1) { $updates['is_active'] = 1; $needsFlagUpdate = true; }
        if ((int)($row['is_approved'] ?? 0) !== 1) { $updates['is_approved'] = 1; $needsFlagUpdate = true; }
        if ((int)($row['must_reset_password'] ?? 0) !== 0) { $updates['must_reset_password'] = 0; $needsFlagUpdate = true; }

        // If password is not a bcrypt hash, fix it now
        if (!$looksHashed) {
            $newHash = password_hash($plainPassword, PASSWORD_DEFAULT);
            if (strpos($newHash, '$2y$') !== 0) {
                throw new RuntimeException('password_hash() did not produce a bcrypt hash.');
            }
            $updates['password_hash'] = $newHash;
            $needsFlagUpdate = true;
        }

        if ($needsFlagUpdate) {
            // Build dynamic UPDATE
            $fields = [];
            $params = [];
            foreach ($updates as $k => $v) { $fields[] = "$k = ?"; $params[] = $v; }
            $params[] = $adminEmail;
            $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE email = ? LIMIT 1';
            $upd = $pdo->prepare($sql);
            $upd->execute($params);
            echo "Updated existing admin (flags/password repaired) for {$adminEmail}.\n";
        } else {
            echo "Admin already valid for {$adminEmail}. No changes made.\n";
        }
        exit(0);
    }

    // Admin does not exist: insert it with the correct fields
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    if (strpos($hash, '$2y$') !== 0) {
        throw new RuntimeException('password_hash() did not produce a bcrypt hash.');
    }

    $ins = $pdo->prepare('INSERT INTO users (first_name, last_name, email, gender, age, address, password_hash, role, is_active, is_approved, must_reset_password) VALUES (?,?,?,?,?,?,?,?,1,1,0)');
    $ins->execute([$firstName, $lastName, $adminEmail, $gender, $age, $address, $hash, $role]);

    echo "Seeded admin: {$adminEmail} / {$plainPassword}\n";
    exit(0);

} catch (Throwable $e) {
    echo 'Seeder error: ' . $e->getMessage() . "\n";
    exit(1);
}
