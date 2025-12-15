<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();
$pdo = require __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/header.php';

$user = current_user();
$config = require __DIR__ . '/../includes/config.php';
$baseUrl = $config['base_url'];

// Handle profile photo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'upload_photo') {
        $uploadDir = __DIR__ . '/../public/uploads/users/';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);

        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['profile_photo']['tmp_name'];
            $size = (int)$_FILES['profile_photo']['size'];
            $ext = strtolower(pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png'];

            if (!in_array($ext, $allowed, true)) {
                flash('error', 'Invalid file type. Only JPG/PNG allowed.');
                redirect($baseUrl . '/profile.php');
            }
            if ($size > 4*1024*1024) {
                flash('error', 'File too large. Max 4MB.');
                redirect($baseUrl . '/profile.php');
            }

            $fname = 'user_'.$user['id'].'_'.time().'.'.$ext;
            $rel = 'uploads/users/'.$fname;

            if (@move_uploaded_file($tmp, $uploadDir.$fname)) {
                // Save in DB
                $stmt = $pdo->prepare("UPDATE users SET profile_picture_path = ? WHERE id = ?");
                $stmt->execute([$rel, $user['id']]);

                flash('success', 'Profile photo updated.');
                redirect($baseUrl.'/profile.php');
            } else {
                flash('error','Failed to move uploaded file.');
            }
        } else {
            flash('error','Please select a file.');
            redirect($baseUrl.'/profile.php');
        }
    }

    // Handle profile info update
    if ($action === 'update_profile') {
        $first_name = sanitize_string($_POST['first_name'] ?? '');
        $last_name = sanitize_string($_POST['last_name'] ?? '');
        $email = sanitize_string($_POST['email'] ?? '');
        $address = sanitize_string($_POST['address'] ?? '');

        $errors = [];
        if ($first_name === '') $errors[] = 'First name is required.';
        if ($last_name === '') $errors[] = 'Last name is required.';
        if ($email === '') $errors[] = 'Email is required.';
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format.';

        if (!$errors) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET first_name=?, last_name=?, email=?, address=? WHERE id=?");
                $stmt->execute([$first_name,$last_name,$email,$address,(int)$user['id']]);
                flash('success','Profile updated successfully.');
                redirect($baseUrl.'/profile.php');
            } catch(PDOException $e) {
                if ($e->getCode()==='23000') flash('error','Email address is already in use.');
                else flash('error','Failed to update profile.');
            }
        } else {
            flash('error',implode(' ',$errors));
        }
    }
}

// Fetch current user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([(int)$user['id']]);
$userData = $stmt->fetch();

$first = $userData['first_name'] ?? '';
$last = $userData['last_name'] ?? '';
$fullName = trim($first.' '.$last);
$imgUrl = !empty($userData['profile_picture_path']) ? $baseUrl.'/'.ltrim($userData['profile_picture_path'],'/') : '';

function initials_from_name($first,$last){
    $i1 = $first!==''?strtoupper(mb_substr($first,0,1)):'';
    $i2 = $last!==''?strtoupper(mb_substr($last,0,1)):'';
    return $i1.$i2 ?: 'U';
}
$initials = initials_from_name($first,$last);
?>

<style>
.avatar-circle {width:100px;height:100px;border-radius:50%;background:#9ca3af;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:36px;overflow:hidden}
.avatar-circle img {width:100%;height:100%;object-fit:cover}
.card {background:#fff;padding:20px;border-radius:12px;margin-bottom:1rem}
.grid.cols-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.panel-info {display:grid;grid-template-columns:200px 1fr;gap:.5rem}
.panel-info .label {color:#6c757d;font-weight:600}
@media(max-width:700px){.panel-info{grid-template-columns:1fr}}
.btn-upload{background:#007bff;color:#fff;border:none;padding:.4rem .8rem;border-radius:6px;margin-top:.5rem;cursor:pointer}
.btn-request{background:#5ec0ff;color:#fff;border:none;padding:.5rem 1rem;border-radius:6px;text-decoration:none}
.btn-request:hover,.btn-upload:hover{filter:brightness(0.9)}
</style>

<div class="card" style="display:flex;align-items:center;gap:1rem;justify-content:space-between">
    <div style="display:flex;align-items:center;gap:1rem">
        <div class="avatar-circle">
            <?php if($imgUrl): ?>
                <img src="<?= e($imgUrl) ?>" alt="Profile">
            <?php else: ?>
                <?= e($initials) ?>
            <?php endif; ?>
        </div>
        <div>
            <div style="font-weight:700;font-size:1.1rem"><?= e($fullName ?: 'User') ?></div>
            <div class="muted"><?= e($userData['email']) ?></div>
        </div>
    </div>
    <div>
        <a class="btn-request" href="<?= e($baseUrl) ?>/<?= e($userData['role']) ?>/dashboard.php">Dashboard</a>
    </div>
</div>

<div class="card">
    <h2>My Profile</h2>

    <div style="display:flex;gap:1rem;align-items:center;margin-bottom:1rem;">
        <div style="width:90px;height:90px;">
            <img src="<?= $imgUrl ?: $baseUrl.'/public/default-user.png' ?>" alt="Profile Photo" style="width:100%;height:100%;object-fit:cover;border-radius:50%;border:2px solid #ddd;">
        </div>
        <form method="post" enctype="multipart/form-data" style="flex:1;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_photo">
            <label for="profile_photo" style="font-weight:500;">Update Profile Photo</label>
            <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png" required style="display:block;margin-top:.4rem">
            <button type="submit" class="btn-upload">Upload</button>
        </form>
    </div>

    <form method="post" class="grid cols-2" style="gap:1rem;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">

        <div>
            <label for="first_name">First Name *</label>
            <input type="text" id="first_name" name="first_name" value="<?= e($userData['first_name']) ?>" required maxlength="50">
        </div>

        <div>
            <label for="last_name">Last Name *</label>
            <input type="text" id="last_name" name="last_name" value="<?= e($userData['last_name']) ?>" required maxlength="50">
        </div>

        <div>
            <label for="email">Email *</label>
            <input type="email" id="email" name="email" value="<?= e($userData['email']) ?>" required maxlength="100">
        </div>

        <div>
            <label for="role">Role</label>
            <input type="text" id="role" value="<?= e(ucfirst($userData['role'])) ?>" readonly style="background-color:#f5f5f5;">
        </div>

        <div style="grid-column:1 / -1;">
            <label for="address">Address</label>
            <textarea id="address" name="address" rows="3" maxlength="500"><?= e($userData['address'] ?? '') ?></textarea>
        </div>

        <div style="grid-column:1 / -1;">
            <button type="submit" class="btn-upload">Update Profile</button>
        </div>
    </form>
</div>

<div class="card">
    <h3>Account Information</h3>
    <div class="panel-info">
        <div class="label">Account Created</div><div class="muted"><?= e($userData['created_at']) ?></div>
        <div class="label">Last Updated</div><div class="muted"><?= e($userData['updated_at']) ?></div>
        <div class="label">Account Status</div>
        <div>
            <?php if((int)$userData['is_active']===1): ?>
                <span class="badge green">Active</span>
            <?php else: ?>
                <span class="badge gray">Inactive</span>
            <?php endif; ?>
        </div>
        <div class="label">User ID</div><div class="muted">#<?= (int)$userData['id'] ?></div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
