<?php
require_once __DIR__ . '/../../includes/auth.php';
$pdo = require __DIR__ . '/../../includes/db.php';
require_role(['admin']);
$config = require __DIR__ . '/../../includes/config.php';
$base = rtrim($config['base_url'], '/');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(400); echo 'Invalid driver ID'; exit; }

// Handle actions: approve / reject / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'approve') {
        $stmt = $pdo->prepare("UPDATE users SET is_approved = 1 WHERE id = ? AND role = 'driver'");
        $stmt->execute([$id]);
        flash('success', 'Driver approved');
        redirect($base . '/admin/driver-view.php?id=' . $id);
    } elseif ($action === 'reject') {
        $stmt = $pdo->prepare("UPDATE users SET is_approved = 2 WHERE id = ? AND role = 'driver'");
        $stmt->execute([$id]);
        flash('success', 'Driver rejected');
        redirect($base . '/admin/driver-view.php?id=' . $id);
    } elseif ($action === 'delete_driver') {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'driver'");
        $stmt->execute([$id]);
        flash('success', 'Driver deleted');
        redirect($base . '/admin/drivers.php');
    }
}

// Fetch driver details
$stmt = $pdo->prepare("SELECT u.*, u.profile_picture_path AS profile_pic
                       FROM users u
                       WHERE u.id = ? AND u.role = 'driver' LIMIT 1");
$stmt->execute([$id]);
$driver = $stmt->fetch();
if (!$driver) { http_response_code(404); echo 'Driver not found'; exit; }

$profileImg = $driver['profile_pic'] ? ($base . '/' . ltrim($driver['profile_pic'], '/')) : ($base . '/assets/img/avatar.png');

// Attempt to fetch document images (best-effort by glob pattern if stored under uploads/drivers)
$docImages = [];
$uploadsDir = realpath(__DIR__ . '/../uploads/drivers');
if ($uploadsDir) {
    // Collect files that contain driver ID or use generic driver_ prefix
    $patterns = [
        $uploadsDir . DIRECTORY_SEPARATOR . 'driver_' . $id . '_*.*',
        $uploadsDir . DIRECTORY_SEPARATOR . 'driver_*.*',
    ];
    foreach ($patterns as $pattern) {
        foreach (glob($pattern) ?: [] as $f) {
            $rel = 'uploads/drivers/' . basename($f);
            // Exclude profile if it is same as profile_picture_path
            if ($driver['profile_pic'] && str_contains($driver['profile_pic'], basename($f))) continue;
            $docImages[] = $base . '/' . $rel;
        }
    }
}

// Fetch completed/canceled bookings for this driver with passenger name
$limit = 50;
$offset = max(0, (int)($_GET['offset'] ?? 0));
$stmtB = $pdo->prepare("SELECT b.id, b.pickup_barangay, b.destination_barangay, b.created_at, b.status,
                               CONCAT(p.first_name, ' ', p.last_name) AS passenger_name
                        FROM bookings b
                        JOIN users p ON p.id = b.passenger_id
                        WHERE b.driver_id = ? AND b.status IN ('completed','canceled')
                        ORDER BY b.created_at DESC
                        LIMIT ? OFFSET ?");
$stmtB->bindValue(1, $id, PDO::PARAM_INT);
$stmtB->bindValue(2, $limit, PDO::PARAM_INT);
$stmtB->bindValue(3, $offset, PDO::PARAM_INT);
$stmtB->execute();
$bookings = $stmtB->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
/* ===== GLOBAL ===== */
.page-title {
  font-size: 1.8rem;
  font-weight: 800;
  margin-bottom: 1.5rem;
}

/* ===== GRID ===== */
.details-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 1.5rem;
}

@media (max-width: 900px) {
  .details-grid {
    grid-template-columns: 1fr;
  }
}

/* ===== CARD ===== */
.card {
  background: #fff;
  border-radius: 16px;
  border: 1px solid #E2E8F0;
  padding: 1.5rem;
}

.card h3 {
  font-size: 1.2rem;
  font-weight: 800;
  margin-bottom: 1rem;
}

/* ===== PROFILE ===== */
.profile-img {
  width: 140px;
  height: 140px;
  border-radius: 16px;
  object-fit: cover;
  margin-bottom: 1rem;
  cursor: pointer;
}

.profile-info p {
  margin: .35rem 0;
  font-size: .9rem;
}

/* ===== BADGES ===== */
.badge {
  padding: .35rem .75rem;
  border-radius: 999px;
  font-size: .7rem;
  font-weight: 800;
  text-transform: capitalize;
}
.badge.green { background: rgba(34,197,94,.15); color:#16A34A; }
.badge.red { background: rgba(239,68,68,.15); color:#DC2626; }
.badge.gray { background:#E5E7EB; color:#475569; }

/* ===== BUTTONS ===== */
.btn {
  border: none;
  border-radius: .6rem;
  padding: .45rem .9rem;
  font-size: .75rem;
  font-weight: 800;
  cursor: pointer;
}
.btn.primary { background:#6366F1; color:#fff; }
.btn.secondary { background:#F1F5F9; color:#0F172A; }
.btn.primary:hover { background:#4F46E5; }

/* ===== GALLERY ===== */
.gallery {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(120px,1fr));
  gap: 12px;
}

.gallery img {
  width: 100%;
  aspect-ratio: 1 / 1;
  object-fit: cover;
  border-radius: 12px;
  cursor: pointer;
  transition: transform .2s;
}
.gallery img:hover { transform: scale(1.05); }

/* ===== TABLE ===== */
.table {
  width: 100%;
  border-collapse: collapse;
  margin-top: .5rem;
}

.table th {
  font-size: .7rem;
  text-transform: uppercase;
  letter-spacing: .05em;
  color: #64748B;
  padding: .75rem;
  background: #F8FAFC;
  text-align: left;
}

.table td {
  padding: .85rem .75rem;
  border-bottom: 1px solid #E2E8F0;
  font-size: .85rem;
}

/* ===== PAGINATION ===== */
.pagination {
  display: flex;
  justify-content: center;
  gap: .4rem;
  margin-top: 1.2rem;
  flex-wrap: wrap;
}

.pagination a,
.pagination span {
  padding: .45rem .75rem;
  border-radius: .6rem;
  font-size: .75rem;
  font-weight: 800;
  border: 1px solid #E2E8F0;
  text-decoration: none;
  color: #0F172A;
  background: #fff;
}

.pagination a:hover { background:#F1F5F9; }

.pagination .active {
  background:#6366F1;
  color:#fff;
  border-color:#6366F1;
}

.pagination .disabled {
  opacity:.4;
  pointer-events:none;
}

/* ===== IMAGE MODAL ===== */
#imgModal {
  display:none;
  position:fixed;
  inset:0;
  background:rgba(0,0,0,.85);
  align-items:center;
  justify-content:center;
  z-index:9999;
}
#imgModal img {
  max-width:90vw;
  max-height:90vh;
  border-radius:16px;
}
</style>


<h2>Driver Details</h2>
<div class="grid cols-2">
  <div class="card">
    <h3>Profile</h3>
    <img src="<?= e($profileImg) ?>" alt="Profile" class="thumb">
    <p><strong>Name:</strong> <?= e(trim(($driver['first_name'] ?? '') . ' ' . ($driver['last_name'] ?? ''))) ?></p>
    <p><strong>Email:</strong> <?= e($driver['email']) ?></p>
    <p><strong>Phone:</strong> <?= e($driver['phone'] ?? '') ?></p>
    <p><strong>Address:</strong> <?= e($driver['address'] ?? '') ?></p>
    <p><strong>Status:</strong>
      <?php $ap=(int)($driver['is_approved']??0); if($ap===1){echo '<span class="badge green">approved</span>';} elseif($ap===2){echo '<span class="badge red">rejected</span>';} else {echo '<span class="badge gray">pending</span>'; } ?>
    </p>
    <?php if ((int)($driver['is_approved'] ?? 0) === 0): ?>
      <form method="post" style="display:inline-block; margin-right:6px;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="approve">
        <input type="hidden" name="id" value="<?= (int)$driver['id'] ?>">
        <button class="btn" type="submit">Approve</button>
      </form>
      <form method="post" style="display:inline-block;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reject">
        <input type="hidden" name="id" value="<?= (int)$driver['id'] ?>">
        <button class="btn secondary" type="submit">Reject</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="card">
    <h3>Documents</h3>
    <?php if (empty($docImages)): ?>
      <p class="muted">No documents found.</p>
    <?php else: ?>
      <div class="gallery">
        <?php foreach ($docImages as $img): ?>
          <img src="<?= e($img) ?>" alt="doc" onclick="openImgModal('<?= e($img) ?>')">
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <h3>Completed/Canceled Bookings</h3>
  <?php if (empty($bookings)): ?>
    <p class="muted">No history found.</p>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr>
        <th>Booking ID</th>
        <th>Passenger</th>
        <th>Pickup</th>
        <th>Drop-off</th>
        <th>Date</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($bookings as $b): ?>
        <tr>
          <td><?= (int)$b['id'] ?></td>
          <td><?= e($b['passenger_name']) ?></td>
          <td><?= e($b['pickup_barangay']) ?></td>
          <td><?= e($b['destination_barangay']) ?></td>
          <td><?= e($b['created_at']) ?></td>
          <td><?= e($b['status']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<div id="imgModal" onclick="this.style.display='none'">
  <img id="imgModalImg" src="" alt="preview">
</div>
<script>
function openImgModal(src){
  const m=document.getElementById('imgModal');
  document.getElementById('imgModalImg').src=src;
  m.style.display='flex';
}
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
