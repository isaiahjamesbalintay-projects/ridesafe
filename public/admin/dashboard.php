<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_role(['admin']);
$config = require __DIR__ . '/../../includes/config.php';

// Actions: activate/deactivate, create driver, approve/reject drivers
$errors = [];
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_status') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        $new_status = (int)($_POST['new_status'] ?? 1) === 1 ? 1 : 0;
        // Prevent deactivating self admin
        $me = current_user();
        if ($user_id === (int)$me['id']) {
            $errors['general'] = 'Cannot change your own status.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?');
            $stmt->execute([$new_status, $user_id]);
            $success = 'User status updated';
        }
    }

    if ($action === 'create_driver') {
        $first_name = sanitize_string($_POST['first_name'] ?? '');
        $middle_name = sanitize_string($_POST['middle_name'] ?? '');
        $last_name = sanitize_string($_POST['last_name'] ?? '');
        $email = sanitize_string($_POST['email'] ?? '');
        $gender = sanitize_string($_POST['gender'] ?? '');
        $age = (int)($_POST['age'] ?? 0);
        $address = sanitize_string($_POST['address'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $must_reset = isset($_POST['must_reset_password']) ? 1 : 0;

        if ($first_name === '') $errors['first_name'] = 'First name is required';
        if ($last_name === '') $errors['last_name'] = 'Last name is required';
        if (!valid_email($email)) $errors['email'] = 'Valid email is required';
        if (!in_array($gender, ['Male','Female','Other'], true)) $errors['gender'] = 'Select a valid gender';
        if ($age < 18) $errors['age'] = 'Driver must be at least 18';
        if ($address === '') $errors['address'] = 'Address is required';
        if (!validate_password_policy($password)) $errors['password'] = 'Password must be at least 8 chars and include letters and numbers';
        if ($password !== $confirm) $errors['confirm_password'] = 'Passwords do not match';

        if (!$errors) {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            if ($stmt->fetchColumn()) {
                $errors['email'] = 'Email already in use';
            }
        }

        if (!$errors) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $role = 'driver'; // enforce server-side
            $stmt = $pdo->prepare('INSERT INTO users (first_name, middle_name, last_name, email, gender, age, address, password_hash, role, is_active, must_reset_password, is_approved) VALUES (?,?,?,?,?,?,?,?,?,1,?,0)');
            $stmt->execute([$first_name, $middle_name !== '' ? $middle_name : null, $last_name, $email, $gender, $age, $address, $hash, $role, $must_reset]);
            $success = 'Driver account created (pending approval)';
        }
    }

    if ($action === 'approve_driver') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE users SET is_approved = 1 WHERE id = ? AND role = "driver"');
        $stmt->execute([$user_id]);
        $success = 'Driver approved';
    }

    if ($action === 'reject_driver') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        $mode = $_POST['mode'] ?? 'status'; // 'status' or 'delete'
        if ($mode === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM users WHERE id = ? AND role = "driver"');
            $stmt->execute([$user_id]);
            $success = 'Driver registration deleted';
        } else {
            // Mark as rejected. We'll use is_approved=2 to indicate rejection.
            $stmt = $pdo->prepare('UPDATE users SET is_approved = 2 WHERE id = ? AND role = "driver"');
            $stmt->execute([$user_id]);
            $success = 'Driver rejected';
        }
    }
}

// Filters
$role_filter = $_GET['role'] ?? '';
$status_filter = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');

$where = [];
$params = [];
if (in_array($role_filter, ['admin','passenger','driver'], true)) { $where[] = 'role = ?'; $params[] = $role_filter; }
if ($status_filter === 'active') { $where[] = 'is_active = 1'; }
if ($status_filter === 'inactive') { $where[] = 'is_active = 0'; }
if ($q !== '') { $where[] = '(email LIKE ? OR first_name LIKE ? OR last_name LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Fetch users
$stmt = $pdo->prepare("SELECT id, first_name, last_name, email, role, is_active, created_at FROM users $whereSql ORDER BY created_at DESC LIMIT 200");
$stmt->execute($params);
$users = $stmt->fetchAll();

// Stats
$counts = [
  'admin' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn(),
  'passenger' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'passenger'")->fetchColumn(),
  'driver' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver'")->fetchColumn(),
  'pending_drivers' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver' AND (is_approved = 0 OR is_approved IS NULL)")->fetchColumn(),
];

// Pending drivers for approval queue
try {
    $stmtPend = $pdo->query("SELECT id, first_name, last_name, email, profile_picture_path, toda_certificate_path, created_at FROM users WHERE role='driver' AND (is_approved = 0 OR is_approved IS NULL) ORDER BY created_at DESC LIMIT 200");
    $pendingDrivers = $stmtPend->fetchAll();
} catch (Throwable $e) {
    $pendingDrivers = [];
}

require_once __DIR__ . '/../../includes/header.php';
?><style>
:root {
  --primary-color: #6366F1;
  --primary-hover: #4F46E5;
  --secondary-color: #64748B;
  --background-color: #F8FAFC;
  --card-background: #FFFFFF;
  --text-color: #0F172A;
  --muted-text-color: #64748B;
  --border-color: #E2E8F0;
  --success-color: #22C55E;
  --danger-color: #EF4444;
}

* {
  box-sizing: border-box;
}

body {
  margin: 0;
  font-family: 'Inter', system-ui, sans-serif;
  background: linear-gradient(180deg, #F8FAFC, #F1F5F9);
  color: var(--text-color);
}

/* LAYOUT */
.dashboard-layout {
  display: flex;
  min-height: 100vh;
}

/* SIDEBAR */
.sidebar {
  width: 250px;
  background: linear-gradient(180deg, #FFFFFF, #F8FAFC);
  border-right: 1px solid var(--border-color);
  padding: 1.5rem;
  position: fixed;
  inset: 0 auto 0 0;
  transition: transform 0.3s ease;
  z-index: 1100;
}

.sidebar.collapsed {
  transform: translateX(-100%);
}

.sidebar-header {
  font-size: 1.25rem;
  font-weight: 800;
  color: var(--primary-color);
  margin-bottom: 2rem;
}

.sidebar-nav a {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  border-radius: 0.5rem;
  font-weight: 500;
  text-decoration: none;
  color: var(--text-color);
  margin-bottom: 0.5rem;
  transition: all 0.2s;
}

.sidebar-nav a:hover {
  background: rgba(99,102,241,0.08);
}

.sidebar-nav a.active {
  background: rgba(99,102,241,0.15);
  color: var(--primary-color);
}

/* MAIN */
.main-content {
  flex: 1;
  margin-left: 250px;
  padding: 2rem;
  transition: margin-left 0.3s ease;
}

.sidebar.collapsed + .main-content {
  margin-left: 0;
}

h2 {
  font-size: 1.75rem;
  font-weight: 800;
  margin-bottom: 1.5rem;
}

/* HAMBURGER */
.hamburger {
  display: none;
  background: white;
  border: 1px solid var(--border-color);
  border-radius: 0.5rem;
  font-size: 1.5rem;
  padding: 0.4rem 0.7rem;
  cursor: pointer;
  position: fixed;
  top: 1rem;
  left: 1rem;
  z-index: 1200;
}

/* STAT CARDS */
.stat-cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 1.5rem;
  margin-bottom: 2rem;
}

.stat-card {
  background: var(--card-background);
  padding: 1.5rem;
  border-radius: 0.75rem;
  border: 1px solid var(--border-color);
  position: relative;
  overflow: hidden;
  transition: transform 0.25s, box-shadow 0.25s;
}

.stat-card::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(120deg, transparent, rgba(99,102,241,0.1));
  opacity: 0;
  transition: opacity 0.25s;
}

.stat-card:hover {
  transform: translateY(-4px);
  box-shadow: 0 12px 30px rgba(0,0,0,0.08);
}

.stat-card:hover::after {
  opacity: 1;
}

.stat-card h3 {
  font-size: 0.9rem;
  color: var(--muted-text-color);
  margin-bottom: 0.5rem;
}

.stat-card .value {
  font-size: 2.25rem;
  font-weight: 800;
  color: var(--primary-color);
}

/* CARD */
.users-table-card {
  background: var(--card-background);
  border: 1px solid var(--border-color);
  border-radius: 0.75rem;
  padding: 1.5rem;
  margin-bottom: 2rem;
}

/* TABLE */
.table-responsive {
  overflow-x: auto;
}

.table {
  width: 100%;
  border-collapse: collapse;
}

.table th {
  text-transform: uppercase;
  font-size: 0.75rem;
  letter-spacing: 0.05em;
  color: var(--muted-text-color);
  background: #F8FAFC;
}

.table th,
.table td {
  padding: 0.75rem 1rem;
  border-bottom: 1px solid var(--border-color);
}

.table tr:hover {
  background: #F8FAFC;
}

/* BADGES */
.badge {
  padding: 0.25rem 0.75rem;
  border-radius: 9999px;
  font-size: 0.7rem;
  font-weight: 700;
}

.badge-primary {
  background: rgba(99,102,241,0.15);
  color: var(--primary-color);
}

.badge-success {
  background: rgba(34,197,94,0.15);
  color: var(--success-color);
}

.badge-secondary {
  background: #E5E7EB;
  color: #475569;
}

/* BUTTONS */
.btn,
.btn-sm {
  border: none;
  border-radius: 0.5rem;
  padding: 0.6rem 1rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
}

.btn-sm {
  padding: 0.35rem 0.75rem;
  font-size: 0.8rem;
}

.btn-primary {
  background: var(--primary-color);
  color: #fff;
}

.btn-primary:hover {
  background: var(--primary-hover);
  transform: translateY(-1px);
}

.btn-danger {
  background: var(--danger-color);
  color: #fff;
}

.btn-success {
  background: var(--success-color);
  color: #fff;
}

/* MODAL */
.modal {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.55);
  align-items: center;
  justify-content: center;
  z-index: 2000;
}

.modal.active {
  display: flex;
}

.modal-content {
  background: #fff;
  padding: 2rem;
  border-radius: 0.75rem;
  width: 90%;
  max-width: 500px;
  box-shadow: 0 25px 50px rgba(0,0,0,0.25);
  animation: pop 0.25s ease;
}

@keyframes pop {
  from { transform: scale(0.95); opacity: 0; }
  to { transform: scale(1); opacity: 1; }
}

/* MOBILE */
@media (max-width: 768px) {
  .sidebar {
    transform: translateX(-100%);
  }
  .sidebar.active {
    transform: translateX(0);
  }
  .main-content {
    margin-left: 0;
    padding: 1rem;
  }
  .hamburger {
    display: block;
  }
}
</style>

<div class="dashboard-layout">
  <aside class="sidebar collapsed" id="sidebar">
    <div class="sidebar-header">TBS Admin</div>
    <nav class="sidebar-nav">
      <a class="active" href="#">Dashboard</a>
      <a href="#">Drivers</a>
      <a href="#">Passengers</a>
      <a href="/logout.php">Logout</a>
    </nav>
  </aside>

  <main class="main-content">

    <h2>Dashboard</h2>

    <div class="stat-cards">
      <div class="stat-card"><h3>Admins</h3><div class="value"><?= $counts['admin'] ?></div></div>
      <div class="stat-card"><h3>Passengers</h3><div class="value"><?= $counts['passenger'] ?></div></div>
      <div class="stat-card"><h3>Drivers</h3><div class="value"><?= $counts['driver'] ?></div></div>
      <div class="stat-card"><h3>Pending Drivers</h3><div class="value"><?= $counts['pending_drivers'] ?></div></div>
    </div>

    <!-- USERS TABLE -->
    <div class="users-table-card">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
        <h3>Users</h3>
      </div>

      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr>
          </thead>
          <tbody>
            <?php foreach ($users as $u): ?>
            <tr>
              <td><?= (int)$u['id'] ?></td>
              <td><?= e($u['first_name'].' '.$u['last_name']) ?></td>
              <td><?= e($u['email']) ?></td>
              <td><span class="badge badge-primary"><?= e($u['role']) ?></span></td>
              <td>
                <span class="badge <?= $u['is_active'] ? 'badge-success':'badge-secondary' ?>">
                  <?= $u['is_active'] ? 'Active':'Inactive' ?>
                </span>
              </td>
              <td>
                <?php if ($u['role'] !== 'admin'): ?>
                <button class="btn-sm btn-danger"
                  onclick="confirmToggle(<?= $u['id'] ?>,<?= $u['is_active'] ?>)">
                  <?= $u['is_active'] ? 'Deactivate':'Activate' ?>
                </button>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <!-- PENDING DRIVERS -->
<div class="users-table-card">
  <h3 style="margin-bottom:1rem;">Pending Driver Registrations</h3>

  <?php if (empty($pendingDrivers)): ?>
    <p class="muted">No pending driver registrations.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Email</th>
            <th>Submitted</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pendingDrivers as $d): ?>
          <tr>
            <td><?= (int)$d['id'] ?></td>
            <td><?= e($d['first_name'].' '.$d['last_name']) ?></td>
            <td><?= e($d['email']) ?></td>
            <td><?= e($d['created_at']) ?></td>
            <td style="display:flex;gap:.5rem;">
              <button
                class="btn-sm btn-primary"
                onclick='openDriverDetails(<?= json_encode($d) ?>)'>
                View Details
              </button>

              <button class="btn-sm btn-success"
                onclick="approveDriver(<?= (int)$d['id'] ?>)">
                Approve
              </button>

              <button class="btn-sm btn-danger"
                onclick="rejectDriver(<?= (int)$d['id'] ?>)">
                Reject
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
  </main>
</div>
<div id="driver-details-modal" class="modal">
  <div class="modal-content">
    <h3 style="margin-bottom:1rem;">Driver Details</h3>

    <div style="display:grid;gap:.75rem;">
      <div><strong>Name:</strong> <span id="dd-name"></span></div>
      <div><strong>Email:</strong> <span id="dd-email"></span></div>
      <div><strong>Submitted:</strong> <span id="dd-date"></span></div>

      <div>
        <strong>Profile Picture:</strong><br>
        <img id="dd-profile" style="max-width:100%;border-radius:.5rem;margin-top:.5rem;">
      </div>

      <div>
        <strong>TODA Certificate:</strong><br>
        <img id="dd-certificate" style="max-width:100%;border-radius:.5rem;margin-top:.5rem;">
      </div>
    </div>

    <div style="margin-top:1.5rem;text-align:right;">
      <button class="btn btn-secondary" onclick="closeModal('driver-details-modal')">
        Close
      </button>
    </div>
  </div>
</div>

<script>
function openDriverDetails(driver) {
  document.getElementById('dd-name').innerText =
    (driver.first_name ?? '') + ' ' + (driver.last_name ?? '');

  document.getElementById('dd-email').innerText = driver.email;
  document.getElementById('dd-date').innerText = driver.created_at;

  document.getElementById('dd-profile').src =
    driver.profile_picture_path || '/assets/default-profile.png';

  document.getElementById('dd-certificate').src =
    driver.toda_certificate_path || '/assets/no-document.png';

  openModal('driver-details-modal');
}

function approveDriver(id) {
  if (!confirm('Approve this driver?')) return;
  postAction('approve_driver', id);
}

function rejectDriver(id) {
  if (!confirm('Reject this driver?')) return;
  postAction('reject_driver', id);
}

function postAction(action, userId) {
  const form = document.createElement('form');
  form.method = 'POST';
  form.innerHTML = `
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="${action}">
    <input type="hidden" name="user_id" value="${userId}">
  `;
  document.body.appendChild(form);
  form.submit();
}


function openModal(id){document.getElementById(id).classList.add('active')}
function closeModal(id){document.getElementById(id).classList.remove('active')}
</script>
