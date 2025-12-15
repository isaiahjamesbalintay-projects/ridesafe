<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['passenger']);
$pdo = require __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/header.php';
$config = require __DIR__ . '/../../includes/config.php';
$baseUrl = $config['base_url'];

$driverId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($driverId <= 0) {
    http_response_code(400);
    echo '<div class="card"><div class="alert error">Invalid driver.</div></div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

// Fetch driver details
$stmt = $pdo->prepare("SELECT u.id, u.first_name, u.middle_name, u.last_name, u.email, u.age, u.address AS u_address, u.is_active,
                              dp.address AS d_address, dp.toda_member, dp.profile_picture, dp.is_available,
                              ul.lat, ul.lng, ul.updated_at
                       FROM users u
                       LEFT JOIN driver_profiles dp ON dp.user_id = u.id
                       LEFT JOIN user_locations ul ON ul.user_id = u.id
                       WHERE u.id = ? AND u.role = 'driver' LIMIT 1");
$stmt->execute([$driverId]);
$driver = $stmt->fetch();

if (!$driver || (int)$driver['is_active'] !== 1) {
    http_response_code(404);
    echo '<div class="card"><div class="alert error">Driver not found or inactive.</div></div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$fullName = trim($driver['first_name'] . ' ' . ($driver['middle_name'] ? $driver['middle_name'] . ' ' : '') . $driver['last_name']);
$address = $driver['d_address'] ?: $driver['u_address'];
$img = $driver['profile_picture'] ?: '';
?>

<div class="card">
  <a href="<?= e($baseUrl) ?>/passenger/dashboard.php">&larr; Back to Available Drivers</a>
  <h2>Driver Profile</h2>
  <div class="grid cols-2">
    <div>
      <div style="width:160px;height:160px;border:1px solid #e5e7eb;border-radius:8px;display:flex;align-items:center;justify-content:center;background:#fafafa;overflow:hidden">
        <?php if ($img): ?>
          <img src="<?= e($img) ?>" alt="Profile picture of <?= e($fullName) ?>" style="max-width:100%;max-height:100%">
        <?php else: ?>
          <span class="muted">No photo</span>
        <?php endif; ?>
      </div>
      <p style="margin-top:.5rem">
        Availability:
        <?php if ((int)$driver['is_available'] === 1): ?>
          <span class="badge green">Available</span>
        <?php else: ?>
          <span class="badge gray">Unavailable</span>
        <?php endif; ?>
      </p>
      <p>
        TODA Member:
        <?php if ((int)$driver['toda_member'] === 1): ?>
          <span class="badge green">Yes</span>
        <?php else: ?>
          <span class="badge gray">No</span>
        <?php endif; ?>
      </p>
    </div>
    <div>
      <p><strong>Name:</strong> <?= e($fullName) ?></p>
      <p><strong>Age:</strong> <?= (int)$driver['age'] ?></p>
      <p><strong>Address:</strong> <?= e($address) ?></p>
      <div>
        <strong>Last Known Location:</strong><br>
        <?php if ($driver['lat'] !== null && $driver['lng'] !== null): ?>
          <div>Lat: <?= e($driver['lat']) ?>, Lng: <?= e($driver['lng']) ?></div>
          <?php if (!empty($driver['updated_at'])): ?><div class="muted">Updated: <?= e($driver['updated_at']) ?></div><?php endif; ?>
        <?php else: ?>
          <span class="muted">No location</span>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <h3>Request Booking</h3>
  <form method="post" action="<?= e($baseUrl) ?>/passenger/bookings_create.php" class="grid cols-2" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="driver_id" value="<?= (int)$driver['id'] ?>">
    <div>
      <label>Pickup Address *</label>
      <input name="pickup_address" required maxlength="500">
    </div>
    <div>
      <label>Dropoff Address *</label>
      <input name="dropoff_address" required maxlength="500">
    </div>
    <div>
      <label>Pickup Lat (optional)</label>
      <input name="pickup_lat" type="number" step="any" min="-90" max="90">
    </div>
    <div>
      <label>Pickup Lng (optional)</label>
      <input name="pickup_lng" type="number" step="any" min="-180" max="180">
    </div>
    <div>
      <label>Dropoff Lat (optional)</label>
      <input name="dropoff_lat" type="number" step="any" min="-90" max="90">
    </div>
    <div>
      <label>Dropoff Lng (optional)</label>
      <input name="dropoff_lng" type="number" step="any" min="-180" max="180">
    </div>
    <div style="grid-column:1/-1">
      <label>Passenger Note (optional)</label>
      <textarea name="passenger_note" rows="3" maxlength="1000"></textarea>
    </div>
    <div>
      <button class="btn" type="submit">Send Booking Request</button>
    </div>
  </form>
</div>

<div class="card">
  <h3>Report Driver</h3>
  <form method="post" action="<?= e($baseUrl) ?>/reports/create.php" class="grid cols-2" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="reported_user_id" value="<?= (int)$driver['id'] ?>">
    <input type="hidden" name="role_of_reported" value="driver">
    <div>
      <label>Reason *</label>
      <select name="reason" required>
        <option value="">-- Select --</option>
        <option>Rude behavior</option>
        <option>Unsafe driving</option>
        <option>Scam</option>
        <option>Other</option>
      </select>
    </div>
    <div>
      <label>Related Booking ID (optional)</label>
      <input name="booking_id" type="number" min="1">
    </div>
    <div style="grid-column:1/-1">
      <label>Details (optional)</label>
      <textarea name="details" rows="3" maxlength="2000"></textarea>
    </div>
    <div>
      <button class="btn danger" type="submit">Submit Report</button>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
