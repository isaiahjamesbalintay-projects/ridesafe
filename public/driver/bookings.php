<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/header.php';

$user = current_user();
$driverId = (int)$user['id'];
$baseUrl = $config['base_url'];

$allowedTabs = ['pending','completed','canceled'];
$tab = strtolower(trim((string)($_GET['tab'] ?? 'completed')));
if (!in_array($tab, $allowedTabs, true)) $tab = 'completed';

// Pagination (min 5 per page)
$perPage = (int)($_GET['per_page'] ?? 10);
if ($perPage < 5) $perPage = 5;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

// Count
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE driver_id = ? AND status = ?");
$stmt->execute([$driverId, $tab]);
$total = (int)$stmt->fetchColumn();
$totalPages = max(1, (int)ceil(($total ?: 0) / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

// Data
$sql = "SELECT b.id, b.status,
               b.pickup_barangay, b.destination_barangay,
               b.created_at, b.updated_at,
               p.first_name AS p_first, p.last_name AS p_last
        FROM bookings b
        JOIN users p ON p.id = b.passenger_id
        WHERE b.driver_id = ? AND b.status = ?
        ORDER BY b.created_at DESC
        LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
$stmt->bindValue(1, $driverId, PDO::PARAM_INT);
$stmt->bindValue(2, $tab, PDO::PARAM_STR);
$stmt->bindValue(3, $perPage, PDO::PARAM_INT);
$stmt->bindValue(4, $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

function tab_link($baseUrl, $tab, $label, $active){
  $q = $_GET; $q['tab'] = $tab; unset($q['page']);
  $href = $baseUrl . '/driver/bookings.php?' . http_build_query($q);
  $cls = 'btn' . ($active ? '' : ' secondary');
  return '<a class="' . e($cls) . '" href="' . e($href) . '">' . e($label) . '</a>';
}
?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
    <h2 style="margin:0">My Bookings</h2>
  </div>

  <div style="display:flex;gap:.5rem;margin-bottom:.75rem">
    <?= tab_link($baseUrl, 'pending', 'Pending', $tab==='pending') ?>
    <?= tab_link($baseUrl, 'completed', 'Completed', $tab==='completed') ?>
    <?= tab_link($baseUrl, 'canceled', 'Cancelled', $tab==='canceled') ?>
  </div>

  <?php if (!$rows): ?>
    <p class="muted">No <?= e(ucfirst($tab)) ?> bookings.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Passenger</th>
          <th>Pickup</th>
          <th>Dropoff</th>
          <th>Status</th>
          <th>Created</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $b): ?>
          <tr>
            <td>#<?= (int)$b['id'] ?></td>
            <td><?= e(trim(($b['p_first'] ?? '') . ' ' . ($b['p_last'] ?? ''))) ?></td>
            <td><?= e($b['pickup_barangay']) ?></td>
            <td><?= e($b['destination_barangay']) ?></td>
            <td>
              <?php if ($b['status'] === 'pending'): ?><span class="badge">Pending</span>
              <?php elseif ($b['status'] === 'accepted'): ?><span class="badge green">Accepted</span>
              <?php elseif ($b['status'] === 'declined'): ?><span class="badge gray">Declined</span>
              <?php elseif ($b['status'] === 'canceled'): ?><span class="badge gray">Canceled</span>
              <?php elseif ($b['status'] === 'completed'): ?><span class="badge green">Completed</span>
              <?php else: ?><?= e($b['status']) ?><?php endif; ?>
            </td>
            <td><?= e($b['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php $q = $_GET; ?>
    <div class="grid cols-2">
      <div class="muted">Page <?= (int)$page ?> of <?= (int)$totalPages ?> (<?= (int)$total ?> records)</div>
      <div style="text-align:right">
        <?php if ($page > 1) { $q['page'] = $page - 1; echo '<a class="btn secondary" href="' . e($baseUrl . '/driver/bookings.php?' . http_build_query($q)) . '">Previous</a> '; }
              if ($page < $totalPages) { $q['page'] = $page + 1; echo '<a class="btn" href="' . e($baseUrl . '/driver/bookings.php?' . http_build_query($q)) . '">Next</a>'; } ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
