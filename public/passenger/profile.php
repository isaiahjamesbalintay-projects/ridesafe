<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['passenger']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/header.php';

$user = current_user();
$uid = (int)$user['id'];
$baseUrl = (require __DIR__ . '/../../includes/config.php')['base_url'];

// Handle profile photo upload/update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'upload_photo') {
        $uploadDir = __DIR__ . '/../uploads/passengers/';
        if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0775, true); }
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['profile_photo']['tmp_name'];
            $size = (int)$_FILES['profile_photo']['size'];
            $ext = strtolower(pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png'];
            if (!in_array($ext, $allowed, true)) {
                flash('error', 'Invalid file type. Only JPG/PNG allowed.');
                redirect($baseUrl . '/passenger/profile.php');
            }
            if ($size > 4 * 1024 * 1024) {
                flash('error', 'File too large. Max 4MB.');
                redirect($baseUrl . '/passenger/profile.php');
            }
            $fname = 'passenger_' . $uid . '_' . time() . '.' . $ext;
            $rel = 'uploads/passengers/' . $fname;
            if (@move_uploaded_file($tmp, __DIR__ . '/../' . $rel)) {
                // Delete previous file if tracked in passenger_profiles
                try {
                    $stmt = $pdo->prepare('SELECT profile_picture FROM passenger_profiles WHERE user_id = ?');
                    $stmt->execute([$uid]);
                    $old = $stmt->fetchColumn();
                    if ($old) {
                        $oldPath = __DIR__ . '/../' . ltrim($old, '/');
                        if (is_file($oldPath)) @unlink($oldPath);
                    }
                } catch (Throwable $e) {}
                // Persist new path
                try {
                    $stmt = $pdo->prepare('INSERT INTO passenger_profiles (user_id, profile_picture, address) VALUES (?,?,"") ON DUPLICATE KEY UPDATE profile_picture = VALUES(profile_picture)');
                    $stmt->execute([$uid, $rel]);
                } catch (Throwable $e) {
                    // fallback just update if table exists
                    try {
                        $stmt = $pdo->prepare('UPDATE passenger_profiles SET profile_picture = ? WHERE user_id = ?');
                        $stmt->execute([$rel, $uid]);
                    } catch (Throwable $e2) {}
                }
                // Also mirror to users.profile_picture_path if column exists
                try {
                    $stmt = $pdo->prepare('UPDATE users SET profile_picture_path = ? WHERE id = ?');
                    $stmt->execute([$rel, $uid]);
                } catch (Throwable $e) {}
                flash('success', 'Profile photo updated.');
                redirect($baseUrl . '/passenger/profile.php');
            } else {
                flash('error', 'Failed to move uploaded file.');
            }
        } else {
            flash('error', 'Please select a file.');
            redirect($baseUrl . '/passenger/profile.php');
        }
    }
}

// Fetch joined user + passenger profile if exists
$stmt = $pdo->prepare("SELECT u.id, u.first_name, u.middle_name, u.last_name, u.email, u.gender, u.age, u.address AS u_address,
                              pp.address AS p_address, pp.profile_picture, ul.lat, ul.lng, ul.updated_at
                       FROM users u
                       LEFT JOIN passenger_profiles pp ON pp.user_id = u.id
                       LEFT JOIN user_locations ul ON ul.user_id = u.id
                       WHERE u.id = ? LIMIT 1");
$stmt->execute([$uid]);
$profile = $stmt->fetch() ?: [];

$first = trim((string)($profile['first_name'] ?? ''));
$middle = trim((string)($profile['middle_name'] ?? ''));
$last = trim((string)($profile['last_name'] ?? ''));
$fullName = trim($first . ' ' . ($middle !== '' ? ($middle . ' ') : '') . $last);
$email = (string)($profile['email'] ?? '');
$gender = (string)($profile['gender'] ?? '');
$age = (int)($profile['age'] ?? 0);
$address = $profile['p_address'] ?: ($profile['u_address'] ?? '');
$img = $profile['profile_picture'] ?: '';
$imgUrl = $img ? ($baseUrl . '/' . ltrim($img, '/')) : '';

function initials_from_name(string $first, string $middle, string $last): string {
    $i1 = $first !== '' ? strtoupper(mb_substr($first, 0, 1)) : '';
    $i2 = $middle !== '' ? strtoupper(mb_substr($middle, 0, 1)) : '';
    $i3 = $last !== '' ? strtoupper(mb_substr($last, 0, 1)) : '';
    if ($i1 && $i3) {
        return $i1 . ($i2 ?: '') . $i3;
    }
    // fallback: first two letters from first+last
    $j1 = $i1;
    $j2 = $last !== '' ? strtoupper(mb_substr($last, 0, 1)) : '';
    return ($j1 . $j2) ?: 'U';
}
$initials = initials_from_name($first, $middle, $last);
?>
<style>
  .avatar-circle{width:120px;height:120px;border-radius:50%;background:#9ca3af;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:36px;overflow:hidden}
  .avatar-circle img{width:100%;height:100%;object-fit:cover}
  .panel-info{display:grid;grid-template-columns:200px 1fr;gap:.5rem}
  .panel-info .label{color:#6c757d}
  @media(max-width:700px){.panel-info{grid-template-columns:1fr}}
  .btn-request{background:#5ec0ff !important;color:#fff;border:none}
  .btn-request:hover{filter:brightness(0.95)}
</style>

<div class="card" style="display:flex;align-items:center;justify-content:space-between">
  <div style="display:flex;align-items:center;gap:.75rem">
    <div class="avatar-circle" aria-hidden="true">
      <?php if ($imgUrl): ?>
        <img src="<?= e($imgUrl) ?>" alt="Profile">
      <?php else: ?>
        <?= e($initials) ?>
      <?php endif; ?>
    </div>
    <div>
      <div style="font-weight:700;font-size:1.1rem"><?= e($fullName ?: 'Passenger') ?></div>
      <div class="muted"><?= e($email) ?></div>
    </div>
  </div>
  <div>
    <a class="btn btn-request" href="<?= e($config['base_url']) ?>/passenger/dashboard.php">Request</a>
  </div>
</div>

<div class="card">
  <h2>My Profile</h2>
  <form method="post" enctype="multipart/form-data" style="margin:.5rem 0 1rem 0">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="upload_photo">
    <label for="profile_photo">Update Profile Photo</label>
    <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png" required>
    <button type="submit" class="btn" style="margin-top:.5rem">Upload</button>
  </form>
  <div class="panel-info">
    <div class="label">Full Name</div><div><?= e($fullName) ?></div>
    <div class="label">Email</div><div><?= e($email) ?></div>
    <div class="label">Gender</div><div><?= e($gender) ?></div>
    <div class="label">Age</div><div><?= $age > 0 ? (int)$age : '-' ?></div>
    <div class="label">Address</div><div><?= e($address) ?></div>
    <div class="label">Last Location</div>
    <div>
      <?php if (($profile['lat'] ?? null) !== null && ($profile['lng'] ?? null) !== null): ?>
        <div>Lat: <?= e($profile['lat']) ?>, Lng: <?= e($profile['lng']) ?></div>
        <?php if (!empty($profile['updated_at'])): ?><div class="muted">Updated: <?= e($profile['updated_at']) ?></div><?php endif; ?>
      <?php else: ?>
        <span class="muted">No location</span>
      <?php endif; ?>
    </div>
  </div>
  <div style="margin-top:1rem">
    <a class="btn secondary" href="#" onclick="alert('Edit coming soon');return false;">Edit</a>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
