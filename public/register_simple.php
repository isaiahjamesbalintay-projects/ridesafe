<?php
// Simple registration test page with detailed error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

// Include required files
require_once __DIR__ . '/../includes/helpers.php';

// Get database connection
try {
    $pdo = require __DIR__ . '/../includes/db.php';
    $config = require __DIR__ . '/../includes/config.php';
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage());
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get form data
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $gender = $_POST['gender'] ?? 'Other';
    $age = (int)($_POST['age'] ?? 18);
    $address = trim($_POST['address'] ?? 'Not specified');
    
    // Basic validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
        $message = 'All fields are required';
        $messageType = 'error';
    } else {
        try {
            // Check if email exists
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetchColumn()) {
                $message = 'Email already exists';
                $messageType = 'error';
            } else {
                // Create user
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('
                    INSERT INTO users (
                        first_name, middle_name, last_name, email, 
                        gender, age, address, password_hash, 
                        role, is_active, must_reset_password
                    ) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, 1, 0)
                ');
                
                $success = $stmt->execute([
                    $first_name,
                    $last_name,
                    $email,
                    $gender,
                    $age,
                    $address,
                    $hash,
                    'passenger'
                ]);
                
                if ($success) {
                    $userId = $pdo->lastInsertId();
                    
                    // Try to create passenger profile
                    try {
                        $stmt = $pdo->prepare('INSERT INTO passenger_profiles (user_id, address) VALUES (?, ?)');
                        $stmt->execute([$userId, $address]);
                    } catch (Exception $e) {
                        // Profile table might not exist, ignore
                    }
                    
                    $message = "Registration successful! User ID: $userId. <a href='{$config['base_url']}/login.php'>Click here to login</a>";
                    $messageType = 'success';
                } else {
                    $message = 'Failed to create user';
                    $messageType = 'error';
                }
            }
        } catch (PDOException $e) {
            $message = 'Database error: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simple Registration Test</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 500px;
            margin: 50px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h2 {
            color: #333;
            margin-bottom: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #555;
        }
        input, select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        button {
            background: #007bff;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
        }
        button:hover {
            background: #0056b3;
        }
        .message {
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .info {
            background: #e8f4fd;
            padding: 10px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Simple Registration Test</h2>
        
        <div class="info">
            This is a simplified registration form for testing. Fill in the details and click Register.
        </div>
        
        <?php if ($message): ?>
            <div class="message <?= $messageType ?>">
                <?= $message ?>
            </div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label for="first_name">First Name *</label>
                <input type="text" id="first_name" name="first_name" required 
                       value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label for="last_name">Last Name *</label>
                <input type="text" id="last_name" name="last_name" required 
                       value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label for="email">Email *</label>
                <input type="email" id="email" name="email" required 
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required>
            </div>
            
            <div class="form-group">
                <label for="gender">Gender</label>
                <select id="gender" name="gender">
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="age">Age</label>
                <input type="number" id="age" name="age" value="18" min="13" max="100">
            </div>
            
            <div class="form-group">
                <label for="address">Address</label>
                <input type="text" id="address" name="address" value="Test Address">
            </div>
            
            <button type="submit">Register</button>
        </form>
        
        <hr style="margin: 20px 0;">
        
        <p style="text-align: center;">
            <a href="/online_tbs_bot/test_registration.php">Run System Test</a> | 
            <a href="/online_tbs_bot/register.php">Main Registration</a> | 
            <a href="/online_tbs_bot/login.php">Login</a>
        </p>
    </div>
</body>
</html>