<?php
require_once __DIR__ . '/../../includes/auth.php';
$pdo = require __DIR__ . '/../../includes/db.php';
require_role(['admin']);
$config = require __DIR__ . '/../../includes/config.php';
$base = rtrim($config['base_url'], '/');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(400); echo 'Invalid passenger ID'; exit; }

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'delete_passenger') {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'passenger'");
        $stmt->execute([$id]);
        flash('success', 'Passenger deleted');
        redirect($base . '/admin/passengers.php');
    }
}

$stmt = $pdo->prepare("SELECT u.*, u.profile_picture_path AS profile_pic
                       FROM users u
                       WHERE u.id = ? AND u.role = 'passenger' LIMIT 1");
$stmt->execute([$id]);
$passenger = $stmt->fetch();
if (!$passenger) { http_response_code(404); echo 'Passenger not found'; exit; }
$profileImg = $passenger['profile_pic'] ? ($base . '/' . ltrim($passenger['profile_pic'], '/')) : ($base . '/assets/img/avatar.png');

// Booking history
$limit = 50;
$offset = max(0, (int)($_GET['offset'] ?? 0));
$stmtB = $pdo->prepare("SELECT b.id, b.pickup_barangay, b.destination_barangay, b.created_at, b.status,
                               CONCAT(d.first_name, ' ', d.last_name) AS driver_name
                        FROM bookings b
                        JOIN users d ON d.id = b.driver_id
                        WHERE b.passenger_id = ?
                        ORDER BY b.created_at DESC
                        LIMIT ? OFFSET ?");
$stmtB->bindValue(1, $id, PDO::PARAM_INT);
$stmtB->bindValue(2, $limit, PDO::PARAM_INT);
$stmtB->bindValue(3, $offset, PDO::PARAM_INT);
$stmtB->execute();
$bookings = $stmtB->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?><style>
/* ===== PAGE TITLE ===== */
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

/* ===== STATUS ===== */
.status {
  padding: .3rem .65rem;
  border-radius: 999px;
  font-size: .7rem;
  font-weight: 700;
  text-transform: capitalize;
}
.status.completed { background: rgba(34,197,94,.15); color:#16A34A; }
.status.canceled { background: rgba(239,68,68,.15); color:#DC2626; }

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

<h2 class="page-title">Passenger Details</h2>

<div class="details-grid">

  <!-- PROFILE -->
  <div class="card">
    <h3>Profile</h3>

    <img src="<?= e($profileImg) ?>"
         class="profile-img"
         onclick="openImgModal('<?= e($profileImg) ?>')">

    <div class="profile-info">
      <p><strong>Name:</strong>
        <?= e(trim(($passenger['first_name'] ?? '').' '.($passenger['last_name'] ?? ''))) ?>
      </p>
      <p><strong>Email:</strong> <?= e($passenger['email']) ?></p>
      <p><strong>Address:</strong> <?= e($passenger['address'] ?? '-') ?></p>
    </div>
  </div>

</div>

<!-- BOOKINGS -->
<div class="card" style="margin-top:1.5rem;">
  <h3>Past Bookings</h3>

  <?php if (empty($bookings)): ?>
    <p class="muted">No bookings yet.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Driver</th>
          <th>Pickup</th>
          <th>Destination</th>
          <th>Date</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($bookings as $b): ?>
          <tr>
            <td><?= (int)$b['id'] ?></td>
            <td><?= e($b['driver_name']) ?></td>
            <td><?= e($b['pickup_barangay']) ?></td>
            <td><?= e($b['destination_barangay']) ?></td>
            <td><?= e($b['created_at']) ?></td>
            <td>
              <span class="status <?= e($b['status']) ?>">
                <?= e($b['status']) ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<!-- IMAGE MODAL -->
<div id="imgModal" onclick="this.style.display='none'">
  <img id="imgModalImg">
</div>

<script>
function openImgModal(src){
  document.getElementById('imgModalImg').src = src;
  document.getElementById('imgModal').style.display = 'flex';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
