<?php
// Test script to debug registration issues
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Registration System Test</h2>";
echo "<hr>";

// Test 1: Database connection
echo "<h3>1. Testing Database Connection:</h3>";
try {
    $pdo = require __DIR__ . '/includes/db.php';
    echo "<p style='color: green;'>✓ Database connection successful</p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Database connection failed: " . $e->getMessage() . "</p>";
    exit;
}

// Test 2: Check if users table exists
echo "<h3>2. Checking Users Table:</h3>";
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM users");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "<p style='color: green;'>✓ Users table exists with columns:</p>";
    echo "<ul>";
    foreach ($columns as $col) {
        echo "<li>$col</li>";
    }
    echo "</ul>";
} catch (PDOException $e) {
    echo "<p style='color: red;'>✗ Users table error: " . $e->getMessage() . "</p>";
}

// Test 3: Check if passenger_profiles table exists
echo "<h3>3. Checking Passenger Profiles Table:</h3>";
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM passenger_profiles");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "<p style='color: green;'>✓ Passenger profiles table exists with columns:</p>";
    echo "<ul>";
    foreach ($columns as $col) {
        echo "<li>$col</li>";
    }
    echo "</ul>";
} catch (PDOException $e) {
    echo "<p style='color: orange;'>⚠ Passenger profiles table not found (will be created if needed): " . $e->getMessage() . "</p>";
    
    // Try to create the table
    echo "<p>Attempting to create passenger_profiles table...</p>";
    try {
        $sql = "CREATE TABLE IF NOT EXISTS passenger_profiles (
            user_id INT UNSIGNED NOT NULL,
            address TEXT NOT NULL,
            profile_picture VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id),
            CONSTRAINT fk_passenger_profiles_user
                FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        
        $pdo->exec($sql);
        echo "<p style='color: green;'>✓ Passenger profiles table created successfully</p>";
    } catch (PDOException $e) {
        echo "<p style='color: red;'>✗ Failed to create table: " . $e->getMessage() . "</p>";
    }
}

// Test 4: Check session functionality
echo "<h3>4. Checking Session Functionality:</h3>";
session_start();
if (session_id()) {
    echo "<p style='color: green;'>✓ Sessions are working (ID: " . session_id() . ")</p>";
} else {
    echo "<p style='color: red;'>✗ Sessions are not working</p>";
}

// Test 5: Check includes/auth.php functions
echo "<h3>5. Checking Auth Functions:</h3>";
require_once __DIR__ . '/includes/auth.php';

if (function_exists('login_user')) {
    echo "<p style='color: green;'>✓ login_user() function exists</p>";
} else {
    echo "<p style='color: red;'>✗ login_user() function not found</p>";
}

if (function_exists('redirect')) {
    echo "<p style='color: green;'>✓ redirect() function exists</p>";
} else {
    echo "<p style='color: red;'>✗ redirect() function not found</p>";
}

if (function_exists('csrf_field')) {
    echo "<p style='color: green;'>✓ csrf_field() function exists</p>";
} else {
    echo "<p style='color: red;'>✗ csrf_field() function not found</p>";
}

// Test 6: Test user creation
echo "<h3>6. Testing User Creation:</h3>";
$testEmail = 'test_' . time() . '@example.com';
try {
    $stmt = $pdo->prepare('INSERT INTO users (first_name, middle_name, last_name, email, gender, age, address, password_hash, role, is_active, must_reset_password) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $success = $stmt->execute([
        'Test',
        null,
        'User',
        $testEmail,
        'Other',
        25,
        'Test Address',
        password_hash('Test123!', PASSWORD_DEFAULT),
        'passenger',
        1,
        0
    ]);
    
    if ($success) {
        $userId = $pdo->lastInsertId();
        echo "<p style='color: green;'>✓ Test user created successfully (ID: $userId)</p>";
        
        // Clean up test user
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        echo "<p style='color: gray;'>Test user deleted</p>";
    } else {
        echo "<p style='color: red;'>✗ Failed to create test user</p>";
    }
} catch (PDOException $e) {
    echo "<p style='color: red;'>✗ User creation error: " . $e->getMessage() . "</p>";
}

// Test 7: Check existing users
echo "<h3>7. Existing Users in Database:</h3>";
try {
    $stmt = $pdo->query("SELECT id, email, role, is_active FROM users ORDER BY id DESC LIMIT 5");
    $users = $stmt->fetchAll();
    
    if (empty($users)) {
        echo "<p>No users found in database</p>";
    } else {
        echo "<table border='1' cellpadding='5'>";
        echo "<tr><th>ID</th><th>Email</th><th>Role</th><th>Active</th></tr>";
        foreach ($users as $user) {
            echo "<tr>";
            echo "<td>{$user['id']}</td>";
            echo "<td>{$user['email']}</td>";
            echo "<td>{$user['role']}</td>";
            echo "<td>" . ($user['is_active'] ? 'Yes' : 'No') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} catch (PDOException $e) {
    echo "<p style='color: red;'>✗ Error fetching users: " . $e->getMessage() . "</p>";
}

// Test 8: Check PHP error log
echo "<h3>8. PHP Configuration:</h3>";
echo "<p>PHP Version: " . phpversion() . "</p>";
echo "<p>Error Reporting: " . error_reporting() . "</p>";
echo "<p>Display Errors: " . ini_get('display_errors') . "</p>";
echo "<p>Error Log: " . ini_get('error_log') . "</p>";

echo "<hr>";
echo "<h3>Summary:</h3>";
echo "<p>If all tests pass, registration should work. Check the browser console for JavaScript errors and the PHP error log for any runtime errors.</p>";
echo "<p><a href='/online_tbs_bot/register.php'>Go to Registration Page</a></p>";
?>