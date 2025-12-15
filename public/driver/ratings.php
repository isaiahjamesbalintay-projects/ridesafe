<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/header.php';

$user = current_user();
$driverId = (int)$user['id'];
$baseUrl = $config['base_url'];

// Ensure ratings table exists (idempotent safety)
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS driver_ratings (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        booking_id INT UNSIGNED NOT NULL,
        passenger_id INT UNSIGNED NOT NULL,
        driver_id INT UNSIGNED NOT NULL,
        rating TINYINT UNSIGNED NOT NULL,
        comment TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_booking (booking_id),
        INDEX idx_driver (driver_id),
        INDEX idx_passenger (passenger_id),
        CONSTRAINT fk_driver_ratings_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_driver_ratings_passenger FOREIGN KEY (passenger_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_driver_ratings_driver FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    // ignore; page will show no ratings if not available
}

// Aggregates
$avg = null; $count = 0;
try {
    $stmt = $pdo->prepare("SELECT ROUND(AVG(rating),2) AS avg_rating, COUNT(*) AS total FROM driver_ratings WHERE driver_id = ?");
    $stmt->execute([$driverId]);
    $agg = $stmt->fetch();
    $avg = $agg && $agg['avg_rating'] !== null ? (float)$agg['avg_rating'] : null;
    $count = (int)($agg['total'] ?? 0);
} catch (Throwable $e) { $avg = null; $count = 0; }

// Pagination
$perPage = max(5, (int)($_GET['per_page'] ?? 5));
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;
$totalPages = max(1, (int)ceil(($count ?: 0) / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

// Page data
$rows = [];
try {
    $stmt = $pdo->prepare("SELECT r.booking_id, r.rating, r.comment, r.created_at FROM driver_ratings r WHERE r.driver_id = ? ORDER BY r.created_at DESC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $driverId, PDO::PARAM_INT);
    $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
} catch (Throwable $e) { $rows = []; }

function render_stars($n) {
    $n = (int)$n; $n = max(0, min(5, $n));
    $filled = str_repeat('★', $n);
    $empty = str_repeat('☆', 5 - $n);
    return $filled . $empty;
}
?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
    <h2 style="margin:0">My Ratings</h2>
  </div>

  <div class="grid cols-3" style="margin-bottom:1rem">
    <div class="card">
      <div class="muted">Average Rating</div>
      <div style="font-size:1.5rem;font-weight:bold;line-height:1.2">
        <?= $avg !== null ? e(number_format($avg, 2)) : '—' ?> / 5
      </div>
      <div style="color:#f59e0b;font-size:1.25rem;"><?= $avg !== null ? render_stars((int)round($avg)) : '' ?></div>
    </div>
    <div class="card">
      <div class="muted">Total Ratings</div>
      <div style="font-size:1.5rem;font-weight:bold;line-height:1.2"><?= (int)$count ?></div>
    </div>
    <div class="card">
      <div class="muted">Showing</div>
      <div><?= (int)$perPage ?> per page</div>
    </div>
  </div>

  <?php if (!$rows): ?>
    <p class="muted">No ratings to display.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>Booking #</th>
          <th>Rating</th>
          <th>Comment</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td>#<?= (int)$r['booking_id'] ?></td>
            <td>
              <span title="<?= (int)$r['rating'] ?>/5"><?= render_stars((int)$r['rating']) ?></span>
              <span class="muted">(<?= (int)$r['rating'] ?>/5)</span>
            </td>
            <td><?= e($r['comment']) ?></td>
            <td><?= e($r['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php $q = $_GET; ?>
    <div class="grid cols-2">
      <div class="muted">Page <?= (int)$page ?> of <?= (int)$totalPages ?> (<?= (int)$count ?> ratings)</div>
      <div style="text-align:right">
        <?php if ($page > 1) { $q['page'] = $page - 1; echo '<a class="btn secondary" href="' . e($baseUrl . '/driver/ratings.php?' . http_build_query($q)) . '">Previous</a> '; }
              if ($page < $totalPages) { $q['page'] = $page + 1; echo '<a class="btn" href="' . e($baseUrl . '/driver/ratings.php?' . http_build_query($q)) . '">Next</a>'; } ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
