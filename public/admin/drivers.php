<?php
require_once __DIR__ . '/../../includes/auth.php';
$pdo = require __DIR__ . '/../../includes/db.php';
require_role(['admin']);
$config = require __DIR__ . '/../../includes/config.php';
$base = rtrim($config['base_url'], '/');

// Fetch all drivers with profile, phone, status
$sql = "SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.is_approved, u.profile_picture_path
        FROM users u
        WHERE u.role = 'driver'
        ORDER BY u.created_at DESC";
$stmt = $pdo->query($sql);
$drivers = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?><style>
/* ===== DRIVERS MODERN UI ===== */
.drivers-wrapper {
  background: #fff;
  border-radius: 16px;
  padding: 1.5rem;
  border: 1px solid #E2E8F0;
}

.drivers-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.drivers-header h2 {
  font-size: 1.6rem;
  font-weight: 800;
}

/* TABLE */
.drivers-table {
  width: 100%;
  border-collapse: collapse;
}

.drivers-table th {
  text-align: left;
  font-size: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #64748B;
  padding: 0.75rem;
  background: #F8FAFC;
}

.drivers-table td {
  padding: 0.9rem 0.75rem;
  border-bottom: 1px solid #E2E8F0;
  vertical-align: middle;
}

.driver-photo {
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: 12px;
  cursor: pointer;
  transition: transform .2s;
}
.driver-photo:hover { transform: scale(1.05); }

/* NAME */
.driver-name {
  font-weight: 700;
}

/* BADGES */
.badge {
  padding: .35rem .75rem;
  border-radius: 999px;
  font-size: .7rem;
  font-weight: 700;
  text-transform: capitalize;
}

.badge.green { background: rgba(34,197,94,.15); color:#16A34A; }
.badge.red { background: rgba(239,68,68,.15); color:#DC2626; }
.badge.gray { background: #E5E7EB; color:#475569; }

/* BUTTONS */
.btn {
  border: none;
  border-radius: .6rem;
  padding: .45rem .8rem;
  font-size: .75rem;
  font-weight: 700;
  cursor: pointer;
  text-decoration: none;
  display: inline-block;
}

.btn.primary {
  background: #6366F1;
  color: #fff;
}
.btn.secondary {
  background: #F1F5F9;
  color: #0F172A;
}
.btn.primary:hover { background:#4F46E5; }

/* ACTIONS */
.driver-actions {
  display: flex;
  gap: .4rem;
  flex-wrap: wrap;
}

/* ===== MOBILE CARD VIEW ===== */
@media (max-width: 768px) {
  .drivers-table,
  .drivers-table thead {
    display: none;
  }

  .driver-card {
    display: flex;
    gap: 1rem;
    padding: 1rem;
    border-bottom: 1px solid #E2E8F0;
  }

  .driver-card:last-child { border-bottom: none; }

  .driver-card img {
    width: 64px;
    height: 64px;
  }

  .driver-card-info {
    flex: 1;
  }

  .driver-card-info small {
    color: #64748B;
    display: block;
    margin-bottom: .2rem;
  }
}
</style>

<div class="drivers-wrapper">
  <div class="drivers-header">
    <h2>Drivers</h2>
  </div>

  <!-- DESKTOP TABLE -->
  <table class="drivers-table">
    <thead>
      <tr>
        <th>Photo</th>
        <th>Full name</th>
        <th>Email</th>
        <th>Phone</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($drivers as $d): ?>
        <?php
          $img = $d['profile_picture_path']
            ? ($base.'/'.ltrim($d['profile_picture_path'],'/'))
            : ($base.'/assets/img/avatar.png');
          $ap = (int)($d['is_approved'] ?? 0);
        ?>
        <tr>
          <td>
            <img src="<?= e($img) ?>" class="driver-photo"
                 onclick="openImgModal('<?= e($img) ?>')">
          </td>
          <td class="driver-name"><?= e(trim(($d['first_name']??'').' '.($d['last_name']??''))) ?></td>
          <td><?= e($d['email']) ?></td>
          <td><?= e($d['phone'] ?? '-') ?></td>
          <td>
            <span class="badge <?= $ap===1?'green':($ap===2?'red':'gray') ?>">
              <?= $ap===1?'approved':($ap===2?'rejected':'pending') ?>
            </span>
          </td>
          <td>
            <div class="driver-actions">
              <a class="btn primary" href="<?= $base ?>/admin/driver-view.php?id=<?= (int)$d['id'] ?>">View</a>
              <form method="post" action="<?= $base ?>/admin/driver-view.php"
                onsubmit="return confirm('Delete this driver?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_driver">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <button class="btn secondary">Delete</button>
              </form>
            </div>
          </td>
        </tr>

      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- IMAGE MODAL -->
<div id="imgModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;align-items:center;justify-content:center">
  <img id="imgModalImg" style="max-width:90vw;max-height:90vh;border-radius:12px">
</div>

<script>
function openImgModal(src){
  const m=document.getElementById('imgModal');
  document.getElementById('imgModalImg').src=src;
  m.style.display='flex';
  m.onclick=()=>m.style.display='none';
}
</script>
