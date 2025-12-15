<?php
require_once __DIR__ . '/../../includes/auth.php';
$pdo = require __DIR__ . '/../../includes/db.php';
require_role(['admin']);
$config = require __DIR__ . '/../../includes/config.php';
$base = rtrim($config['base_url'], '/');

$sql = "SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.profile_picture_path
        FROM users u
        WHERE u.role = 'passenger'
        ORDER BY u.created_at DESC";
$stmt = $pdo->query($sql);
$passengers = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?><style>
/* ===== PASSENGERS MODERN UI ===== */
.passengers-wrapper {
  background: #fff;
  border-radius: 16px;
  padding: 1.5rem;
  border: 1px solid #E2E8F0;
}

.passengers-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.passengers-header h2 {
  font-size: 1.6rem;
  font-weight: 800;
}

/* TABLE */
.passengers-table {
  width: 100%;
  border-collapse: collapse;
}

.passengers-table th {
  text-align: left;
  font-size: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #64748B;
  padding: 0.75rem;
  background: #F8FAFC;
}

.passengers-table td {
  padding: 0.9rem 0.75rem;
  border-bottom: 1px solid #E2E8F0;
  vertical-align: middle;
}

/* PHOTO */
.passenger-photo {
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: 12px;
  cursor: pointer;
  transition: transform .2s;
}
.passenger-photo:hover { transform: scale(1.05); }

/* NAME */
.passenger-name {
  font-weight: 700;
}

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
.passenger-actions {
  display: flex;
  gap: .4rem;
  flex-wrap: wrap;
}

/* ===== MOBILE CARD VIEW ===== */
@media (max-width: 768px) {
  .passengers-table,
  .passengers-table thead {
    display: none;
  }

  .passenger-card {
    display: flex;
    gap: 1rem;
    padding: 1rem;
    border-bottom: 1px solid #E2E8F0;
  }

  .passenger-card:last-child {
    border-bottom: none;
  }

  .passenger-card img {
    width: 64px;
    height: 64px;
  }

  .passenger-card-info {
    flex: 1;
  }

  .passenger-card-info small {
    color: #64748B;
    display: block;
    margin-bottom: .25rem;
  }
}

/* IMAGE MODAL */
#imgModal {
  display:none;
  position:fixed;
  inset:0;
  background:rgba(0,0,0,.85);
  z-index:9999;
  align-items:center;
  justify-content:center;
}
#imgModal img {
  max-width:90vw;
  max-height:90vh;
  border-radius:12px;
}
</style>

<div class="passengers-wrapper">
  <div class="passengers-header">
    <h2>Passengers</h2>
  </div>

  <!-- DESKTOP TABLE -->
  <table class="passengers-table">
    <thead>
      <tr>
        <th>Photo</th>
        <th>Full name</th>
        <th>Email</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($passengers as $p): ?>
        <?php
          $img = $p['profile_picture_path']
            ? ($base.'/'.ltrim($p['profile_picture_path'],'/'))
            : ($base.'/assets/img/avatar.png');
        ?>
        <tr>
          <td>
            <img src="<?= e($img) ?>" class="passenger-photo"
                 onclick="openImgModal('<?= e($img) ?>')">
          </td>
          <td class="passenger-name">
            <?= e(trim(($p['first_name']??'').' '.($p['last_name']??''))) ?>
          </td>
          <td><?= e($p['email']) ?></td>
          <td>
            <div class="passenger-actions">
              <a class="btn primary"
                 href="<?= $base ?>/admin/passenger-view.php?id=<?= (int)$p['id'] ?>">
                 View
              </a>
              <form method="post"
                    action="<?= $base ?>/admin/passenger-view.php"
                    onsubmit="return confirm('Delete this passenger? This cannot be undone.');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_passenger">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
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
