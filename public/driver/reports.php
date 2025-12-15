<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/header.php';

$user = current_user();
$driverId = (int)$user['id'];
$baseUrl = $config['base_url'];

// Count total reports about this driver
$stmt = $pdo->prepare("SELECT COUNT(*) FROM reports WHERE role_of_reported = 'driver' AND reported_user_id = ?");
$stmt->execute([$driverId]);
$total = (int)$stmt->fetchColumn();

$perPage = max(5, (int)($_GET['per_page'] ?? 5));
$page = max(1, (int)($_GET['page'] ?? 1));
$totalPages = max(1, (int)ceil(($total ?: 0) / $perPage));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("SELECT booking_id, reason, details, created_at FROM reports WHERE role_of_reported = 'driver' AND reported_user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $driverId, PDO::PARAM_INT);
$stmt->bindValue(2, $perPage, PDO::PARAM_INT);
$stmt->bindValue(3, $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();
?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
    <h2 style="margin:0">Reports About Me</h2>
  </div>

  <?php if (!$rows): ?>
    <p class="muted">No reports found.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>Booking #</th>
          <th>Reason</th>
          <th>Details</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= $r['booking_id'] ? ('#' . (int)$r['booking_id']) : '—' ?></td>
            <td><?= e($r['reason']) ?></td>
            <td><?= e($r['details']) ?></td>
            <td><?= e($r['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php $q = $_GET; ?>
    <div class="grid cols-2">
      <div class="muted">Page <?= (int)$page ?> of <?= (int)$totalPages ?> (<?= (int)$total ?> reports)</div>
      <div style="text-align:right">
        <?php if ($page > 1) { $q['page'] = $page - 1; echo '<a class="btn secondary" href="' . e($baseUrl . '/driver/reports.php?' . http_build_query($q)) . '">Previous</a> '; }
              if ($page < $totalPages) { $q['page'] = $page + 1; echo '<a class="btn" href="' . e($baseUrl . '/driver/reports.php?' . http_build_query($q)) . '">Next</a>'; } ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
