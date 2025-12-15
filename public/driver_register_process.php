<?php
require_once __DIR__ . '/../includes/auth.php';
$pdo = require __DIR__ . '/../includes/db.php';
$config = require __DIR__ . '/../includes/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $config['base_url'] . '/driver_register.php');
    exit;
}

verify_csrf();

$errors = [];

$last_name = sanitize_string($_POST['last_name'] ?? '');
$first_name = sanitize_string($_POST['first_name'] ?? '');
$middle_name = sanitize_string($_POST['middle_name'] ?? '');
$birthday = sanitize_string($_POST['birthday'] ?? '');
$gender = sanitize_string($_POST['gender'] ?? '');
$address = sanitize_string($_POST['address'] ?? '');
$email = sanitize_string($_POST['email'] ?? '');
$phone = preg_replace('/\D+/', '', $_POST['phone'] ?? '');
$plate_number = sanitize_string($_POST['plate_number'] ?? '');
$station_id = (int)($_POST['station'] ?? 0);
$password = $_POST['password'] ?? '';
$confirm = $_POST['confirm_password'] ?? '';

// Validate
if ($last_name === '') $errors['last_name'] = 'Last name is required';
if ($first_name === '') $errors['first_name'] = 'First name is required';
if ($birthday === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthday)) $errors['birthday'] = 'Valid birthday is required';
if ($gender === '') $errors['gender'] = 'Gender is required';
if ($address === '') $errors['address'] = 'Address is required';
if (!valid_email($email)) $errors['email'] = 'Valid email is required';
if (strlen($phone) !== 10) $errors['phone'] = 'Phone must be last 10 digits only';
if ($plate_number === '') $errors['plate_number'] = 'Plate number is required';
if ($station_id <= 0) $errors['station'] = 'Station is required';
if (!validate_password_policy($password)) $errors['password'] = 'Password must be at least 8 chars and include letters and numbers';
if ($password !== $confirm) $errors['confirm'] = 'Passwords do not match';

// Files
$toda_path = null;
$photo_path = null;
$uploadsDir = __DIR__ . '/uploads/drivers';
if (!is_dir($uploadsDir)) {
    @mkdir($uploadsDir, 0775, true);
}

if (!empty($_FILES['toda_certificate']['name'])) {
    $ext = strtolower(pathinfo($_FILES['toda_certificate']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','pdf'];
    $allowedMimes = ['image/jpeg','image/png','application/pdf'];
    $mime = @mime_content_type($_FILES['toda_certificate']['tmp_name']);
    if (!in_array($ext, $allowed, true) || !$mime || !in_array(strtolower($mime), $allowedMimes, true)) {
        $errors['toda_certificate'] = 'Invalid TODA certificate file type';
    } else if ($_FILES['toda_certificate']['size'] > 5 * 1024 * 1024) {
        $errors['toda_certificate'] = 'TODA certificate too large (max 5MB)';
    } else {
        $toda_path = 'drivers/driver_' . time() . '_toda.' . $ext;
    }
} else {
    $errors['toda_certificate'] = 'TODA certificate is required';
}

if (!empty($_FILES['profile_picture']['name'])) {
    $ext = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png'];
    $allowedMimes = ['image/jpeg','image/png'];
    $mime = @mime_content_type($_FILES['profile_picture']['tmp_name']);
    if (!in_array($ext, $allowed, true) || !$mime || !in_array(strtolower($mime), $allowedMimes, true)) {
        $errors['profile_picture'] = 'Invalid profile picture type';
    } else if ($_FILES['profile_picture']['size'] > 5 * 1024 * 1024) {
        $errors['profile_picture'] = 'Profile picture too large (max 5MB)';
    } else {
        $photo_path = 'drivers/driver_' . time() . '_photo.' . $ext;
    }
} else {
    $errors['profile_picture'] = 'Profile picture is required';
}

if ($errors) {
    flash('error', 'Please correct errors');
    header('Location: ' . $config['base_url'] . '/driver_register.php');
    exit;
}

// Ensure unique email and unique phone/plate
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
if ($stmt->fetchColumn()) {
    flash('error', 'Email already in use');
    header('Location: ' . $config['base_url'] . '/driver_register.php');
    exit;
}

// Optional: enforce unique phone or plate in users table if columns exist
try {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE phone = ? OR plate_number = ? LIMIT 1');
    $stmt->execute(['+63' . $phone, $plate_number]);
    if ($stmt->fetchColumn()) {
        flash('error', 'Phone or plate number already exists');
        header('Location: ' . $config['base_url'] . '/driver_register.php');
        exit;
    }
} catch (Throwable $e) {
    // columns may not exist yet; ignore
}

$hash = password_hash($password, PASSWORD_DEFAULT);

// Prepare to move files but only cleanly finalize after DB success
$didMoveToda = false; $didMovePhoto = false;
if ($toda_path) {
    $didMoveToda = @move_uploaded_file($_FILES['toda_certificate']['tmp_name'], __DIR__ . '/uploads/' . $toda_path);
}
if ($photo_path) {
    $didMovePhoto = @move_uploaded_file($_FILES['profile_picture']['tmp_name'], __DIR__ . '/uploads/' . $photo_path);
}

$pdo->beginTransaction();
try {
    // Insert driver into users (STI)
    $columns = [
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'gender',
        'age',
        'address',
        'password_hash',
        'role',
        'is_active',
        'must_reset_password'
    ];
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $sql = 'INSERT INTO users (' . implode(',', $columns) . ') VALUES (' . $placeholders . ')';
    $stmt = $pdo->prepare($sql);

    $age = null;
    if ($birthday && preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthday)) {
        $dob = new DateTime($birthday);
        $now = new DateTime('today');
        $age = max(0, $dob->diff($now)->y);
    }

    $stmt->execute([
        $first_name,
        $middle_name !== '' ? $middle_name : null,
        $last_name,
        $email,
        in_array($gender, ['Male','Female','Other'], true) ? $gender : ($gender === 'Lalaki' ? 'Male' : ($gender === 'Babae' ? 'Female' : 'Other')),
        $age,
        $address,
        $hash,
        'driver',
        1,
        1
    ]);

    $driverId = (int)$pdo->lastInsertId();

    // Persist extra fields if available
    try {
        $stmtExtra = $pdo->prepare('UPDATE users SET birthday = ?, phone = ?, plate_number = ?, station_id = ?, toda_certificate_path = ?, profile_picture_path = ?, is_approved = 0 WHERE id = ?');
        $stmtExtra->execute([
            $birthday !== '' ? $birthday : null,
            '+63' . $phone,
            $plate_number,
            $station_id,
            $toda_path ? ('uploads/' . $toda_path) : null,
            $photo_path ? ('uploads/' . $photo_path) : null,
            $driverId,
        ]);
    } catch (Throwable $e) { /* ignore */ }

    // Create/Update driver_profiles to ensure profile photo shows up immediately
    try {
        $webPhoto = $photo_path ? ('/online_tbs_bot/public/uploads/' . $photo_path) : null;
        $todaMember = ($station_id > 0 || $toda_path) ? 1 : 0;
        $stmtDP = $pdo->prepare("INSERT INTO driver_profiles (user_id, address, profile_picture, toda_member, is_available) VALUES (?, ?, ?, ?, 0)
                                  ON DUPLICATE KEY UPDATE address=VALUES(address), profile_picture=VALUES(profile_picture), toda_member=VALUES(toda_member)");
        $stmtDP->execute([$driverId, $address, $webPhoto, $todaMember]);
    } catch (Throwable $e) { /* ignore if table not present */ }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    // Cleanup moved files on failure
    if ($didMoveToda) { @unlink(__DIR__ . '/uploads/' . $toda_path); }
    if ($didMovePhoto) { @unlink(__DIR__ . '/uploads/' . $photo_path); }
    throw $e;
}

// Auto-login or show pending approval
$pendingApproval = true;
if (!$pendingApproval) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$driverId]);
    if ($user = $stmt->fetch()) {
        login_user($user);
        redirect($config['base_url'] . '/driver/dashboard.php');
    }
}

// Redirect to pending approval page
header('Location: ' . $config['base_url'] . '/driver-pending-approval.php');
exit;
