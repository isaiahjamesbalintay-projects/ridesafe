<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_role(['driver']);
$config = require __DIR__ . '/../../includes/config.php';

$errors = [];
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (!validate_password_policy($password)) $errors['password'] = 'Password must be at least 8 chars and include letters and numbers';
    if ($password !== $confirm) $errors['confirm_password'] = 'Passwords do not match';

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ?, must_reset_password = 0 WHERE id = ?');
        $stmt->execute([$hash, $user['id']]);
        $_SESSION['user']['must_reset_password'] = 0;
        flash('success', 'Password updated.');
        redirect($config['base_url'] . '/driver/dashboard.php');
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="card">
  <h2>Reset Password</h2>
  <p class="muted">You must set a new password before proceeding.</p>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <div class="grid cols-2">
      <div>
        <label for="password">New Password</label>
        <input id="password" type="password" name="password" required>
        <?php if (!empty($errors['password'])): ?><div class="muted"><?= e($errors['password']) ?></div><?php endif; ?>
      </div>
      <div>
        <label for="confirm_password">Confirm Password</label>
        <input id="confirm_password" type="password" name="confirm_password" required>
        <?php if (!empty($errors['confirm_password'])): ?><div class="muted"><?= e($errors['confirm_password']) ?></div><?php endif; ?>
      </div>
    </div>
    <div>
      <button class="btn" type="submit">Update Password</button>
    </div>
  </form>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
