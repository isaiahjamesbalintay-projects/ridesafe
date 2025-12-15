<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/header.php';

$user = current_user();
$uid = (int)$user['id'];
$baseUrl = $config['base_url'];

// Handle profile update
$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        // Update address only; TODA membership and availability are automatic
        $address = sanitize_string($_POST['address'] ?? '');
        
        try {
            $stmt = $pdo->prepare("INSERT INTO driver_profiles (user_id, address) 
                                   VALUES (?, ?) 
                                   ON DUPLICATE KEY UPDATE 
                                   address = VALUES(address)");
            $stmt->execute([$uid, $address]);
            
            $message = 'Profile updated successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error updating profile: ' . $e->getMessage();
            $messageType = 'error';
        }
    } elseif ($action === 'upload_photo') {
        // Handle photo upload
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../uploads/drivers/';
            $webPath = '/online_tbs_bot/public/uploads/drivers/';
            
            // Create directory if it doesn't exist
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            $file = $_FILES['profile_photo'];
            $fileName = $file['name'];
            $fileTmp = $file['tmp_name'];
            $fileSize = $file['size'];
            
            // Validate file type
            $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
            $fileType = mime_content_type($fileTmp);
            
            if (!in_array($fileType, $allowedTypes)) {
                $message = 'Invalid file type. Only JPG, PNG, and GIF are allowed.';
                $messageType = 'error';
            } elseif ($fileSize > 5 * 1024 * 1024) { // 5MB limit
                $message = 'File size too large. Maximum size is 5MB.';
                $messageType = 'error';
            } else {
                // Generate unique filename
                $extension = pathinfo($fileName, PATHINFO_EXTENSION);
                $newFileName = 'driver_' . $uid . '_' . time() . '.' . $extension;
                $uploadPath = $uploadDir . $newFileName;
                $webFilePath = $webPath . $newFileName;
                
                // Delete old photo if exists
                $stmt = $pdo->prepare("SELECT profile_picture FROM driver_profiles WHERE user_id = ?");
                $stmt->execute([$uid]);
                $oldPhoto = $stmt->fetchColumn();
                
                if ($oldPhoto) {
                    // Extract just the filename from the path
                    $oldFileName = basename($oldPhoto);
                    $oldPath = $uploadDir . $oldFileName;
                    if (file_exists($oldPath)) {
                        unlink($oldPath);
                    }
                }
                
                // Move uploaded file
                if (move_uploaded_file($fileTmp, $uploadPath)) {
                    // Update database
                    $stmt = $pdo->prepare("INSERT INTO driver_profiles (user_id, profile_picture, address) 
                                          VALUES (?, ?, '') 
                                          ON DUPLICATE KEY UPDATE profile_picture = VALUES(profile_picture)");
                    $stmt->execute([$uid, $webFilePath]);
                    
                    $message = 'Profile photo uploaded successfully!';
                    $messageType = 'success';
                } else {
                    $message = 'Error uploading file.';
                    $messageType = 'error';
                }
            }
        } else {
            $message = 'Please select a file to upload.';
            $messageType = 'error';
        }
    } elseif ($action === 'remove_photo') {
        // Remove profile photo
        try {
            $stmt = $pdo->prepare("SELECT profile_picture FROM driver_profiles WHERE user_id = ?");
            $stmt->execute([$uid]);
            $oldPhoto = $stmt->fetchColumn();
            
            if ($oldPhoto) {
                $uploadDir = __DIR__ . '/../uploads/drivers/';
                // Extract just the filename from the path
                $oldFileName = basename($oldPhoto);
                $oldPath = $uploadDir . $oldFileName;
                if (file_exists($oldPath)) {
                    unlink($oldPath);
                }
            }
            
            $stmt = $pdo->prepare("UPDATE driver_profiles SET profile_picture = NULL WHERE user_id = ?");
            $stmt->execute([$uid]);
            
            $message = 'Profile photo removed successfully!';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error removing photo: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Fetch driver profile data
$stmt = $pdo->prepare("SELECT u.id, u.first_name, u.middle_name, u.last_name, u.email, u.gender, u.age, 
                              u.address AS u_address, u.created_at, u.station_id, u.profile_picture_path,
                              dp.address AS d_address, dp.profile_picture, dp.toda_member, dp.is_available, dp.birthdate,
                              ul.lat, ul.lng, ul.updated_at
                       FROM users u
                       LEFT JOIN driver_profiles dp ON dp.user_id = u.id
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
$address = $profile['d_address'] ?: ($profile['u_address'] ?? '');
$img = $profile['profile_picture'] ?: ($profile['profile_picture_path'] ?? '');

// Automatic TODA membership: if station set or any certificate on file (checked via users.toda_certificate_path later if present)
$toda_member = (int)($profile['toda_member'] ?? 0);
if (!$toda_member) {
  try {
    $stmtT = $pdo->prepare('SELECT (CASE WHEN station_id IS NOT NULL AND station_id > 0 THEN 1 ELSE 0 END) as m FROM users WHERE id = ?');
    $stmtT->execute([$uid]);
    $toda_member = (int)$stmtT->fetchColumn();
  } catch (Throwable $e) { /* ignore */ }
}

// Automatic availability: available if no active (pending/accepted/arrived) bookings
$is_available = 1;
try {
  $stmtA = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE driver_id = ? AND status IN ('pending','accepted','arrived')");
  $stmtA->execute([$uid]);
  $is_available = $stmtA->fetchColumn() == 0 ? 1 : 0;
} catch (Throwable $e) {
  $is_available = (int)($profile['is_available'] ?? 0);
}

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
    return ($j1 . $j2) ?: 'D';
}
$initials = initials_from_name($first, $middle, $last);

// Count completed trips
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE driver_id = ? AND status = 'completed'");
$stmt->execute([$uid]);
$completedTrips = $stmt->fetchColumn();

$csrf = csrf_token();
?>
<style>
  .avatar-circle{width:120px;height:120px;border-radius:50%;background:#4a5568;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:36px;overflow:hidden;position:relative}
  .avatar-circle img{width:100%;height:100%;object-fit:cover}
  .panel-info{display:grid;grid-template-columns:200px 1fr;gap:.5rem}
  .panel-info .label{color:#6c757d;font-weight:600}
  @media(max-width:700px){.panel-info{grid-template-columns:1fr}}
  .btn-dashboard{background:#28a745 !important;color:#fff;border:none}
  .btn-dashboard:hover{filter:brightness(0.95)}
  .profile-header{display:flex;align-items:center;gap:1.5rem;margin-bottom:2rem}
  .profile-photo-section{text-align:center}
  .upload-btn{margin-top:0.5rem}
  .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;margin:1rem 0}
  .stat-card{background:#f8f9fa;padding:1rem;border-radius:8px;text-align:center}
  .stat-value{font-size:2rem;font-weight:bold;color:#333}
  .stat-label{color:#6c757d;font-size:0.9rem}
  .edit-form{background:#f8f9fa;padding:1.5rem;border-radius:8px;margin-top:1rem}
  .form-group{margin-bottom:1rem}
  .form-group label{display:block;margin-bottom:0.25rem;font-weight:600}
  .form-group input[type="text"],.form-group textarea{width:100%;padding:0.5rem;border:1px solid #ddd;border-radius:4px}
  .checkbox-group{display:flex;align-items:center;gap:0.5rem;margin:0.5rem 0}
  .photo-upload-form{background:#fff;border:2px dashed #ddd;padding:1rem;border-radius:8px;margin-top:1rem}
  .current-photo{max-width:200px;margin:1rem auto;display:block}
</style>

<div class="card" style="display:flex;align-items:center;justify-content:space-between">
  <div style="display:flex;align-items:center;gap:1rem">
    <div class="avatar-circle" aria-hidden="true">
      <?php if ($img): ?>
        <?php 
          // Ensure the image path is correct
          $imgPath = $img;
          if (strpos($imgPath, '/online_tbs_bot/') !== 0 && strpos($imgPath, 'http') !== 0) {
              $imgPath = '/online_tbs_bot/public/uploads/drivers/' . basename($img);
          }
        ?>
        <img src="<?= e($imgPath) ?>" alt="Profile photo">
      <?php else: ?>
        <?= e($initials) ?>
      <?php endif; ?>
    </div>
    <div>
      <div style="font-weight:700;font-size:1.2rem"><?= e($fullName ?: 'Driver') ?></div>
      <div class="muted"><?= e($email) ?></div>
      <div style="margin-top:0.25rem">
        <?php if ($is_available): ?>
          <span class="badge green">Available</span>
        <?php else: ?>
          <span class="badge gray">Unavailable</span>
        <?php endif; ?>
        <?php if ($toda_member): ?>
          <span class="badge blue">TODA Member</span>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($message): ?>
<div class="alert <?= $messageType === 'success' ? 'success' : 'error' ?>">
  <?= e($message) ?>
</div>
<?php endif; ?>

<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-value"><?= $completedTrips ?></div>
    <div class="stat-label">Completed Trips</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= $age ?></div>
    <div class="stat-label">Age</div>
  </div>
  <div class="stat-card">
    <div class="stat-value"><?= date('Y', strtotime($profile['created_at'] ?? 'now')) ?></div>
    <div class="stat-label">Member Since</div>
  </div>
</div>

<div class="card">
  <h2>My Profile</h2>
  <div class="panel-info">
    <div class="label">Full Name</div><div><?= e($fullName) ?></div>
    <div class="label">Email</div><div><?= e($email) ?></div>
    <div class="label">Gender</div><div><?= e($gender) ?></div>
    <div class="label">Age</div><div><?= $age > 0 ? (int)$age : '-' ?></div>
    <div class="label">Address</div><div><?= e($address) ?></div>
    <div class="label">TODA Member</div><div><?= $toda_member ? 'Yes' : 'No' ?></div>
    <div class="label">Availability Status</div><div><?= $is_available ? 'Available' : 'Not Available' ?></div>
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
</div>

<div class="card">
  <h3>Profile Photo</h3>
  
  <?php if ($img): ?>
    <?php 
      // Ensure the image path is correct
      $imgPath = $img;
      if (strpos($imgPath, '/online_tbs_bot/') !== 0 && strpos($imgPath, 'http') !== 0) {
          $imgPath = '/online_tbs_bot/public/uploads/drivers/' . basename($img);
      }
    ?>
    <img src="<?= e($imgPath) ?>" alt="Current profile photo" class="current-photo">
    <form method="POST" style="margin-top:1rem">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="remove_photo">
      <button type="submit" class="btn danger" onclick="return confirm('Are you sure you want to remove your profile photo?')">Remove Photo</button>
    </form>
  <?php endif; ?>
  
  <div class="photo-upload-form">
    <form method="POST" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload_photo">
      <div class="form-group">
        <label for="profile_photo">Upload New Photo</label>
        <input type="file" id="profile_photo" name="profile_photo" accept="image/*" required>
        <div class="muted" style="margin-top:0.25rem">Maximum file size: 5MB. Supported formats: JPG, PNG, GIF</div>
      </div>
      <button type="submit" class="btn">Upload Photo</button>
    </form>
  </div>
</div>

<div class="card" style="padding: 20px; border-radius: 10px; background: #fff;">
  <h3 style="margin-bottom: 15px;">Edit Profile</h3>

  <div class="edit-form">
    <form method="POST" style="display: flex; flex-direction: column; gap: 20px;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">

      <!-- Address -->
      <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
        <label for="address" style="font-weight: 500;">Address</label>
        <textarea 
          id="address" 
          name="address" 
          rows="3" 
          style="padding: 10px; border: 1px solid #ccc; border-radius: 6px;"
        ><?= e($address) ?></textarea>
      </div>

      <!-- Automatic statuses; no manual checkboxes -->
      <div class="panel-info">
        <div class="label">TODA Member</div><div><?= $toda_member ? 'Yes' : 'No' ?></div>
        <div class="label">Available for Bookings</div><div><?= $is_available ? 'Available' : 'Not Available' ?></div>
      </div>

      <button 
        type="submit" 
        class="btn" 
        style="padding: 10px 18px; background: #007bff; color: #fff; border: none; border-radius: 6px; cursor: pointer;"
      >
        Update Profile
      </button>
    </form>
  </div>
</div>

</div>

<script>
// Preview image before upload
document.getElementById('profile_photo')?.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        // Check file size
        if (file.size > 5 * 1024 * 1024) {
            alert('File size too large. Maximum size is 5MB.');
            e.target.value = '';
            return;
        }
        
        // Check file type
        if (!file.type.match('image.*')) {
            alert('Please select an image file.');
            e.target.value = '';
            return;
        }
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>