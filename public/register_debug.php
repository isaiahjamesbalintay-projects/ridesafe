<?php
// Debug version of registration with detailed output
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../includes/auth.php';
$pdo = require __DIR__ . '/../includes/db.php';
$config = require __DIR__ . '/../includes/config.php';

// Prevent authenticated users
redirect_if_authenticated();

$errors = [];
$debug_info = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Show all POST data
    $debug_info['post_data'] = $_POST;
    
    verify_csrf();

    $first_name = sanitize_string($_POST['first_name'] ?? '');
    $middle_name = sanitize_string($_POST['middle_name'] ?? '');
    $last_name = sanitize_string($_POST['last_name'] ?? '');
    $email = sanitize_string($_POST['email'] ?? '');
    $gender = sanitize_string($_POST['gender'] ?? '');
    $age = (int)($_POST['age'] ?? 0);
    $address = sanitize_string($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    // Debug sanitized values
    $debug_info['sanitized'] = [
        'first_name' => $first_name,
        'last_name' => $last_name,
        'email' => $email,
        'gender' => $gender,
        'age' => $age,
        'address' => $address,
        'password_length' => strlen($password),
        'confirm_matches' => ($password === $confirm) ? 'Yes' : 'No'
    ];

    // Validation with detailed checks
    if ($first_name === '') {
        $errors['first_name'] = 'First name is required';
        $debug_info['validation'][] = 'First name is empty';
    }
    
    if ($last_name === '') {
        $errors['last_name'] = 'Last name is required';
        $debug_info['validation'][] = 'Last name is empty';
    }
    
    if (!valid_email($email)) {
        $errors['email'] = 'Valid email is required';
        $debug_info['validation'][] = "Email validation failed for: $email";
    }
    
    if (!in_array($gender, ['Male','Female','Other'], true)) {
        $errors['gender'] = 'Select a valid gender';
        $debug_info['validation'][] = "Invalid gender: $gender";
    }
    
    if ($age < 13) {
        $errors['age'] = 'Age must be at least 13';
        $debug_info['validation'][] = "Age too low: $age";
    }
    
    if ($address === '') {
        $errors['address'] = 'Address is required';
        $debug_info['validation'][] = 'Address is empty';
    }
    
    // Password validation with details
    $password_valid = validate_password_policy($password);
    $debug_info['password_check'] = [
        'length' => strlen($password),
        'has_letter' => preg_match('/[A-Za-z]/', $password) ? 'Yes' : 'No',
        'has_number' => preg_match('/\d/', $password) ? 'Yes' : 'No',
        'valid' => $password_valid ? 'Yes' : 'No'
    ];
    
    if (!$password_valid) {
        $errors['password'] = 'Password must be at least 8 chars and include letters and numbers';
        $debug_info['validation'][] = 'Password policy failed';
    }
    
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match';
        $debug_info['validation'][] = 'Password confirmation mismatch';
    }

    $debug_info['error_count'] = count($errors);

    // Unique email check
    if (!$errors) {
        try {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $existing = $stmt->fetchColumn();
            if ($existing) {
                $errors['email'] = 'Email already in use';
                $debug_info['email_check'] = "Email exists with ID: $existing";
            } else {
                $debug_info['email_check'] = 'Email is available';
            }
        } catch (PDOException $e) {
            $errors['database'] = 'Database error: ' . $e->getMessage();
            $debug_info['db_error'] = $e->getMessage();
        }
    }

    if (!$errors) {
        $debug_info['status'] = 'Ready to create user';
        try {
            // Start transaction
            $pdo->beginTransaction();
            
            // Force role passenger server-side and create account
            $role = 'passenger';
            $hash = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $pdo->prepare('INSERT INTO users (first_name, middle_name, last_name, email, gender, age, address, password_hash, role, is_active, must_reset_password) VALUES (?,?,?,?,?,?,?,?,?,1,0)');
            $success = $stmt->execute([
                $first_name, 
                $middle_name !== '' ? $middle_name : null, 
                $last_name, 
                $email, 
                $gender, 
                $age, 
                $address, 
                $hash, 
                $role
            ]);
            
            if (!$success) {
                throw new Exception('Failed to create user account');
            }
            
            $newUserId = (int)$pdo->lastInsertId();
            $debug_info['new_user_id'] = $newUserId;
            
            if ($newUserId <= 0) {
                throw new Exception('Failed to get new user ID');
            }

            // Ensure passenger profile exists
            try {
                $stmt = $pdo->prepare('INSERT INTO passenger_profiles (user_id, address) VALUES (?, ?)');
                $stmt->execute([$newUserId, $address]);
                $debug_info['profile_created'] = 'Yes';
            } catch (PDOException $e) {
                $debug_info['profile_error'] = $e->getMessage();
            }
            
            // Commit transaction
            $pdo->commit();
            $debug_info['transaction'] = 'Committed';

            // Auto-login and redirect to passenger profile page
            $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$newUserId]);
            $newUser = $stmt->fetch();
            
            if ($newUser) {
                login_user($newUser);
                flash('success', 'Registration successful! Welcome to the platform.');
                $debug_info['redirect'] = $config['base_url'] . '/passenger/dashboard.php';
                // Uncomment to enable redirect
                // redirect($config['base_url'] . '/passenger/dashboard.php');
            } else {
                throw new Exception('Failed to retrieve new user data');
            }
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors['registration'] = 'Registration failed: ' . $e->getMessage();
            $debug_info['exception'] = $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .debug-panel {
        background: #f8f9fa;
        border: 2px solid #dee2e6;
        border-radius: 5px;
        padding: 15px;
        margin: 20px 0;
    }
    .debug-panel h3 {
        margin-top: 0;
        color: #495057;
    }
    .debug-panel pre {
        background: white;
        padding: 10px;
        border: 1px solid #dee2e6;
        border-radius: 3px;
        overflow-x: auto;
    }
    .error-list {
        background: #f8d7da;
        border: 1px solid #f5c6cb;
        border-radius: 5px;
        padding: 10px;
        margin: 10px 0;
    }
    .success-msg {
        background: #d4edda;
        border: 1px solid #c3e6cb;
        color: #155724;
        padding: 10px;
        border-radius: 5px;
        margin: 10px 0;
    }
</style>

<div class="card">
  <h2>Registration Debug Mode</h2>
  
  <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
    <div class="debug-panel">
        <h3>Debug Information</h3>
        <pre><?= htmlspecialchars(json_encode($debug_info, JSON_PRETTY_PRINT)) ?></pre>
    </div>
  <?php endif; ?>
  
  <?php if (count($errors) > 0): ?>
    <div class="error-list">
      <strong>Errors Found:</strong>
      <ul>
        <?php foreach ($errors as $field => $error): ?>
          <li><strong><?= e($field) ?>:</strong> <?= e($error) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
  
  <?php if (isset($debug_info['new_user_id']) && $debug_info['new_user_id'] > 0): ?>
    <div class="success-msg">
        <strong>Success!</strong> User created with ID: <?= $debug_info['new_user_id'] ?><br>
        <a href="<?= e($config['base_url']) ?>/login.php">Click here to login</a> or 
        <a href="<?= e($config['base_url']) ?>/passenger/dashboard.php">Go to dashboard</a>
    </div>
  <?php endif; ?>
  
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <div class="grid cols-2">
      <div>
        <label for="first_name">First Name *</label>
        <input id="first_name" name="first_name" value="<?= old('first_name') ?>" required>
      </div>
      <div>
        <label for="middle_name">Middle Name</label>
        <input id="middle_name" name="middle_name" value="<?= old('middle_name') ?>">
      </div>
    </div>
    <div>
      <label for="last_name">Last Name *</label>
      <input id="last_name" name="last_name" value="<?= old('last_name') ?>" required>
    </div>
    <div>
      <label for="email">Email *</label>
      <input id="email" type="email" name="email" value="<?= old('email') ?>" required>
    </div>
    <div class="grid cols-2">
      <div>
        <label for="gender">Gender *</label>
        <select id="gender" name="gender" required>
          <?php $g = $_POST['gender'] ?? ''; ?>
          <option value="">-- Select --</option>
          <option value="Male" <?= $g==='Male'?'selected':'' ?>>Male</option>
          <option value="Female" <?= $g==='Female'?'selected':'' ?>>Female</option>
          <option value="Other" <?= $g==='Other'?'selected':'' ?>>Other</option>
        </select>
      </div>
      <div>
        <label for="age">Age *</label>
        <input id="age" type="number" min="13" name="age" value="<?= old('age') ?>" required>
      </div>
    </div>
    <div>
      <label for="address">Address *</label>
      <textarea id="address" name="address" rows="3" required><?= old('address') ?></textarea>
    </div>
    <div class="grid cols-2">
      <div>
        <label for="password">Password *</label>
        <input id="password" type="password" name="password" required>
        <small class="muted">Min 8 chars with letters and numbers (e.g., Pass1234)</small>
      </div>
      <div>
        <label for="confirm_password">Confirm Password *</label>
        <input id="confirm_password" type="password" name="confirm_password" required>
      </div>
    </div>
    <div>
      <button class="btn" type="submit">Register (Debug Mode)</button>
    </div>
  </form>
  
  <hr style="margin: 30px 0;">
  
  <div>
    <h3>Quick Links</h3>
    <p>
      <a href="/online_tbs_bot/test_registration.php">System Test</a> | 
      <a href="/online_tbs_bot/public/register_simple.php">Simple Registration</a> | 
      <a href="/online_tbs_bot/public/register.php">Main Registration</a> | 
      <a href="/online_tbs_bot/public/login.php">Login</a>
    </p>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>