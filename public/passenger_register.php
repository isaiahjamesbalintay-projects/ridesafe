<?php
require_once __DIR__ . '/../includes/auth.php';
$pdo = require __DIR__ . '/../includes/db.php';
$config = require __DIR__ . '/../includes/config.php';

// Prevent authenticated users
redirect_if_authenticated();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

    // Validation
    if ($first_name === '') $errors['first_name'] = 'First name is required';
    if ($last_name === '') $errors['last_name'] = 'Last name is required';
    if (!valid_email($email)) $errors['email'] = 'Valid email is required';
    if (!in_array($gender, ['Male','Female','Other'], true)) $errors['gender'] = 'Select a valid gender';
    if ($age < 13) $errors['age'] = 'Age must be at least 13';
    if ($address === '') $errors['address'] = 'Address is required';
    if (!validate_password_policy($password)) $errors['password'] = 'Password must be at least 8 chars and include letters and numbers';
    if ($password !== $confirm) $errors['confirm_password'] = 'Passwords do not match';

    // Profile picture upload (required)
    $profile_path = null;
    $passengerUploadsDir = __DIR__ . '/uploads/passengers';
    if (!is_dir($passengerUploadsDir)) {
        @mkdir($passengerUploadsDir, 0775, true);
    }
    if (!empty($_FILES['profile_picture']['name'])) {
        $ext = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png'];
        if (!in_array($ext, $allowed, true)) {
            $errors['profile_picture'] = 'Invalid profile picture type. Only JPG or PNG allowed.';
        } else if (($_FILES['profile_picture']['size'] ?? 0) > 4 * 1024 * 1024) {
            $errors['profile_picture'] = 'Profile picture too large. Max 4MB.';
        } else {
            $profile_path = 'uploads/passengers/passenger_' . time() . '_photo.' . $ext;
        }
    } else {
        $errors['profile_picture'] = 'Profile picture is required';
    }

    // Unique email
    if (!$errors) {
        try {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            if ($stmt->fetchColumn()) {
                $errors['email'] = 'Email already in use';
            }
        } catch (PDOException $e) {
            $errors['database'] = 'Database error: ' . $e->getMessage();
            error_log('Registration email check error: ' . $e->getMessage());
        }
    }

    if (!$errors) {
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
            
            if ($newUserId <= 0) {
                throw new Exception('Failed to get new user ID');
            }

            // Move uploaded file now that we're proceeding
            if ($profile_path && !empty($_FILES['profile_picture']['tmp_name'])) {
                @move_uploaded_file($_FILES['profile_picture']['tmp_name'], __DIR__ . '/' . $profile_path);
            }
            // Ensure passenger profile exists (with profile picture if column is available)
            try {
                $stmt = $pdo->prepare('INSERT INTO passenger_profiles (user_id, address, profile_picture) VALUES (?, ?, ?)');
                $stmt->execute([$newUserId, $address, $profile_path]);
            } catch (PDOException $e) {
                // Fallback if column not present
                try {
                    $stmt = $pdo->prepare('INSERT INTO passenger_profiles (user_id, address) VALUES (?, ?)');
                    $stmt->execute([$newUserId, $address]);
                } catch (PDOException $e2) {
                    error_log('Passenger profile creation warning: ' . $e2->getMessage());
                }
            }
            // Also attempt to persist to users.profile_picture_path if available
            try {
                $stmtU = $pdo->prepare('UPDATE users SET profile_picture_path = ? WHERE id = ?');
                $stmtU->execute([$profile_path, $newUserId]);
            } catch (Throwable $e) {
                // ignore if column not present
            }
            
            // Commit transaction
            $pdo->commit();

            // Auto-login and redirect to passenger profile page
            $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$newUserId]);
            $newUser = $stmt->fetch();
            
            if ($newUser) {
                login_user($newUser);
                flash('success', 'Registration successful! Welcome to the platform.');
                redirect($config['base_url'] . '/passenger/dashboard.php');
            } else {
                throw new Exception('Failed to retrieve new user data');
            }
            
        } catch (Exception $e) {
            // Rollback transaction on error
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors['registration'] = 'Registration failed: ' . $e->getMessage();
            error_log('Registration error: ' . $e->getMessage());
        }
    }
}
?><!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Passenger Registration</title>

<!-- FONT AWESOME -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>

<style>
:root{
    --primary:#2563eb;
    --primary-dark:#1e40af;
    --danger:#dc2626;
    --muted:#64748b;
    --border:#e5e7eb;
    --bg:linear-gradient(135deg,#dbeafe,#eff6ff);
}

*{margin:0;padding:0;box-sizing:border-box}

body{
    font-family:Inter,'Segoe UI',system-ui,sans-serif;
    background:var(--bg);
    min-height:100vh;
    display:flex;
    justify-content:center;
    align-items:center;
    padding:20px;
}

/* CARD */
.card{
    background:rgba(255,255,255,.95);
    backdrop-filter:blur(12px);
    border-radius:20px;
    box-shadow:0 30px 60px rgba(0,0,0,.12);
    padding:36px 34px;
    width:100%;
    max-width:680px;
    animation:fadeUp .4s ease;
}

@keyframes fadeUp{
    from{opacity:0;transform:translateY(20px)}
    to{opacity:1;transform:none}
}

h2{
    text-align:center;
    font-size:26px;
    color:var(--primary-dark);
}

.desc{
    text-align:center;
    font-size:14px;
    color:var(--muted);
    margin:10px 0 26px;
}

/* ALERTS */
.alert{
    padding:14px;
    border-radius:12px;
    font-size:14px;
    margin-bottom:18px;
}
.alert.error{
    background:#fee2e2;
    color:var(--danger);
}

/* FORM */
form{
    display:flex;
    flex-wrap:wrap;
    gap:18px;
}

.form-group{flex:1 1 48%}
.form-group-full{flex:1 1 100%}

label{
    font-size:13px;
    font-weight:600;
    margin-bottom:6px;
    display:block;
}

/* INPUTS WITH ICON */
.input-wrap{
    position:relative;
}

.input-wrap i{
    position:absolute;
    top:50%;
    left:14px;
    transform:translateY(-50%);
    color:#94a3b8;
}

.input-wrap .toggle{
    left:auto;
    right:14px;
    cursor:pointer;
}

input,select,textarea{
    width:100%;
    padding:14px 44px;
    border-radius:14px;
    border:1px solid var(--border);
    background:#f8fafc;
    font-size:14px;
    transition:.25s;
}

textarea{resize:vertical;padding-left:44px}

input:focus,select:focus,textarea:focus{
    outline:none;
    border-color:var(--primary);
    box-shadow:0 0 0 4px rgba(37,99,235,.12);
}

/* FILE UPLOAD */
.file-box{
    border:2px dashed var(--border);
    border-radius:14px;
    padding:18px;
    text-align:center;
    background:#f8fafc;
    transition:.25s;
}
.file-box:hover{border-color:var(--primary)}
.file-box input{border:none;padding:0}

/* TEXT */
.muted{
    font-size:13px;
    color:var(--muted);
    margin-top:6px;
}

/* BUTTON */
.btn{
    width:100%;
    padding:16px;
    border:none;
    border-radius:16px;
    font-size:16px;
    font-weight:800;
    background:var(--primary);
    color:#fff;
    cursor:pointer;
    transition:.25s;
}

.btn:hover{
    background:var(--primary-dark);
    transform:translateY(-1px);
}

/* FOOTER */
.note{
    text-align:center;
    font-size:13px;
    margin-top:14px;
}

.note a{
    color:var(--primary);
    font-weight:600;
    text-decoration:none;
}

.note a:hover{text-decoration:underline}

@media(max-width:768px){
    .form-group{flex:1 1 100%}
    .card{padding:28px 22px}
}
</style>
</head>

<body>

<div class="card">
<h2>🚕 Rehistro ng Pasahero</h2>
<p class="desc">
    Punan ang mga detalye nang tama. Lahat ay required maliban sa Gitnang Pangalan.
</p>

<?php if (!empty($errors['database']) || !empty($errors['registration'])): ?>
<div class="alert error"><?= e($errors['database'] ?? $errors['registration']) ?></div>
<?php endif; ?>

<?php if(count($errors) > 0): ?>
<div class="alert error">
    <strong>Pakisuri ang sumusunod:</strong>
    <ul>
    <?php foreach($errors as $err): ?>
        <li><?= e($err) ?></li>
    <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" novalidate>
<?= csrf_field() ?>

<div class="form-group">
<label>Unang Pangalan</label>
<div class="input-wrap">
<i class="fa-solid fa-user"></i>
<input name="first_name" value="<?= old('first_name') ?>" required>
</div>
</div>

<div class="form-group">
<label>Gitnang Pangalan</label>
<div class="input-wrap">
<i class="fa-solid fa-user"></i>
<input name="middle_name" value="<?= old('middle_name') ?>">
</div>
</div>

<div class="form-group-full">
<label>Apelyido</label>
<div class="input-wrap">
<i class="fa-solid fa-user"></i>
<input name="last_name" value="<?= old('last_name') ?>" required>
</div>
</div>

<div class="form-group-full">
<label>Email</label>
<div class="input-wrap">
<i class="fa-solid fa-envelope"></i>
<input type="email" name="email" value="<?= old('email') ?>" required>
</div>
</div>

<div class="form-group">
<label>Kasarian</label>
<div class="input-wrap">
<i class="fa-solid fa-venus-mars"></i>
<select name="gender" required>
<option value="">Piliin</option>
<option value="Male">Lalaki</option>
<option value="Female">Babae</option>
<option value="Other">Iba</option>
</select>
</div>
</div>

<div class="form-group">
<label>Edad</label>
<div class="input-wrap">
<i class="fa-solid fa-hashtag"></i>
<input type="number" min="13" name="age" required>
</div>
</div>

<div class="form-group-full">
<label>Tirahan</label>
<div class="input-wrap">
<i class="fa-solid fa-location-dot"></i>
<textarea name="address" rows="3" required><?= old('address') ?></textarea>
</div>
</div>

<div class="form-group">
<label>Password</label>
<div class="input-wrap">
<i class="fa-solid fa-lock"></i>
<input type="password" id="password" name="password" required>
<i class="fa-solid fa-eye toggle" id="togglePassword"></i>
</div>
<div class="muted">Dapat ay may 8 karakter, may letra at numero</div>
</div>

<div class="form-group">
<label>Kumpirmahin ang Password</label>
<div class="input-wrap">
<i class="fa-solid fa-lock"></i>
<input type="password" id="confirm_password" name="confirm_password" required>
</div>
</div>

<div class="form-group-full">
<label>Profile Picture</label>
<div class="file-box">
<i class="fa-solid fa-image"></i><br>
<input type="file" name="profile_picture" accept="image/jpeg,image/png" required>
</div>
<div class="muted">
Kinakailangan ang malinaw na litrato para makita ka ng driver.
</div>
</div>

<div class="form-group-full">
<button class="btn">Magrehistro</button>
<p class="note">
May account na? <a href="login.php">Mag-login dito</a>
</p>
</div>

</form>
</div>

<script>
/* SHOW/HIDE PASSWORD */
togglePassword.onclick = () => {
    password.type = password.type === 'password' ? 'text' : 'password';
    togglePassword.classList.toggle('fa-eye');
    togglePassword.classList.toggle('fa-eye-slash');
};

/* PASSWORD MATCH */
document.querySelector('form').addEventListener('submit', e=>{
    if(password.value !== confirm_password.value){
        e.preventDefault();
        alert('Password at Confirm Password ay hindi tugma.');
    }
});
</script>

</body>
</html>
