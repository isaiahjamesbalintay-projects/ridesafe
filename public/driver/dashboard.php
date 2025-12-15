<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['driver']);
$pdo = require __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/header.php';
$config = require __DIR__ . '/../../includes/config.php';
$baseUrl = $config['base_url'];
$user = current_user();
$driverId = (int)$user['id'];

// Fetch driver profile + location
$stmt = $pdo->prepare("SELECT u.first_name, u.middle_name, u.last_name, u.email, u.age, u.address AS u_address,
                              dp.address AS d_address, dp.toda_member, dp.profile_picture, dp.is_available,
                              ul.lat, ul.lng, ul.updated_at
                       FROM users u
                       LEFT JOIN driver_profiles dp ON dp.user_id = u.id
                       LEFT JOIN user_locations ul ON ul.user_id = u.id
                       WHERE u.id = ? LIMIT 1");
$stmt->execute([$driverId]);
$me = $stmt->fetch();

$fullName = trim(($me['first_name'] ?? '') . ' ' . (($me['middle_name'] ?? '') ? ($me['middle_name'] . ' ') : '') . ($me['last_name'] ?? ''));
$address = $me['d_address'] ?: ($me['u_address'] ?? '');
$img = $me['profile_picture'] ?: '';

// Past bookings (exclude pending). Optional filter by status via GET + pagination
$allowedStatuses = ['accepted','declined','canceled','completed'];
$statusFilter = $_GET['status'] ?? '';
$statusClause = '';
$params = [$driverId];
if ($statusFilter && in_array($statusFilter, $allowedStatuses, true)) {
    $statusClause = " AND b.status = ?";
    $params[] = $statusFilter;
} else {
    $statusClause = " AND b.status <> 'pending'";
}
// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;
// Count total
$sqlCount = "SELECT COUNT(*) FROM bookings b WHERE b.driver_id = ? $statusClause";
$stmt = $pdo->prepare($sqlCount);
$stmt->execute($params);
$totalRows = (int)$stmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }
// Fetch paginated
$sqlPast = "SELECT b.id, b.status, b.created_at, b.updated_at,
                   b.pickup_barangay, b.destination_barangay,
                   b.pickup_lat, b.pickup_lng, b.dropoff_lat, b.dropoff_lng,
                   up.first_name AS p_first, up.last_name AS p_last
            FROM bookings b
            INNER JOIN users up ON up.id = b.passenger_id
            WHERE b.driver_id = ? $statusClause
            ORDER BY b.created_at DESC
            LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sqlPast);
for ($i = 0; $i < count($params); $i++) { $stmt->bindValue($i+1, $params[$i]); }
$stmt->bindValue(count($params)+1, $perPage, PDO::PARAM_INT);
$stmt->bindValue(count($params)+2, $offset, PDO::PARAM_INT);
$stmt->execute();
$pastBookings = $stmt->fetchAll();

$csrf = csrf_token();

// Detect latest active booking (accepted) to auto-open map on load
$activeBookingId = null;
try {
  $stmtAB = $pdo->prepare("SELECT id FROM bookings WHERE driver_id = ? AND status = 'accepted' ORDER BY updated_at DESC LIMIT 1");
  $stmtAB->execute([$driverId]);
  $activeBookingId = (int)($stmtAB->fetchColumn() ?: 0) ?: null;
} catch (Throwable $e) {
  $activeBookingId = null;
}
?>

<div class="card">
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
    <div>
      <h2>Driver Dashboard</h2>
      <p>Welcome, <?= e($user['first_name']) ?>.</p>
    </div>
    <div style="display: flex; align-items: center; gap: 1rem;">
      <!-- Notifications Bell -->
      <div style="position: relative;">
        <button id="drvNotificationBell" class="btn secondary" style="padding: 0.5rem; border-radius: 50%; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;" aria-label="Notifications">
          🔔
          <span id="drvNotificationCount" class="notification-badge" style="display: none; position: absolute; top: -5px; right: -5px; background: red; color: white; border-radius: 50%; width: 20px; height: 20px; font-size: 12px; display: flex; align-items: center; justify-content: center;"></span>
        </button>
      </div>
      
      <!-- Profile Avatar -->
      <a href="<?= e($baseUrl) ?>/driver/profile.php" aria-label="Open Profile" style="text-decoration: none;">
        <div class="profile-avatar" style="width: 40px; height: 40px; border-radius: 50%; overflow: hidden; border: 2px solid #ddd; display: flex; align-items: center; justify-content: center; background: #f0f0f0; cursor: pointer; transition: border-color 0.2s;" onmouseover="this.style.borderColor='#28a745'" onmouseout="this.style.borderColor='#ddd'">
          <?php if ($img): ?>
            <?php 
              // Ensure the image path is correct
              $imgPath = $img;
              if (strpos($imgPath, '/online_tbs_bot/') !== 0 && strpos($imgPath, 'http') !== 0) {
                  $imgPath = '/online_tbs_bot/public/uploads/drivers/' . basename($img);
              }
            ?>
            <img src="<?= e($imgPath) ?>" alt="Profile Picture" style="width: 100%; height: 100%; object-fit: cover;">
          <?php else: ?>
            <?php 
              // Generate initials for fallback avatar
              $initials = strtoupper(substr($me['first_name'] ?? '', 0, 1) . substr($me['last_name'] ?? '', 0, 1));
              if (!$initials) $initials = 'D';
            ?>
            <span style="font-weight: bold; color: #666;"><?= e($initials) ?></span>
          <?php endif; ?>
        </div>
      </a>
    </div>
  </div>
</div>

<!-- Driver Notifications Modal -->
<div id="drvNotificationsModal" class="modal" style="display:none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
  <div class="modal-content" style="background-color: #fefefe; margin: 5% auto; padding: 20px; border: 1px solid #888; width: 90%; max-width: 600px; border-radius: 8px;">
    <div class="flex items-center justify-between mb-4">
      <h3>Pending Booking Requests</h3>
      <button type="button" id="drvCloseNotifications" class="text-2xl" style="background: none; border: none; cursor: pointer;">&times;</button>
    </div>
    <div id="drvNotificationsList"><p class="muted">Loading requests...</p></div>
  </div>
</div>

<div class="card">
  <h3>Share My Location</h3>
  <p class="muted">Share your latest location so passengers can locate you. Your consent is required each time.</p>
  <div id="locStatus" class="muted" style="margin:.25rem 0 .5rem">
    <?php if (($me['lat'] ?? null) !== null && ($me['lng'] ?? null) !== null): ?>
      📍 Location Shared ✅ <?php if (!empty($me['updated_at'])): ?><span class="muted">Updated: <?= e($me['updated_at']) ?></span><?php endif; ?>
    <?php else: ?>
      📍 Location Not Shared ⚠️
    <?php endif; ?>
  </div>
  <form id="frmShareLocation" method="post" action="<?= e($baseUrl) ?>/common/location_update.php" style="margin-top:.25rem">
    <?= csrf_field() ?>
    <input type="hidden" name="lat" id="loc_lat">
    <input type="hidden" name="lng" id="loc_lng">
    <button type="button" class="btn" id="btnShareLoc">Share Current Location</button>
  </form>
</div>

<!-- Mission & Vision -->
<div class="card">
  <h3>Our Mission & Vision</h3>
  <div style="margin-top:.5rem">
    <div style="margin-bottom:.5rem"><strong>Mission</strong></div>
    <blockquote style="border-left:3px solid #e5e7eb;padding-left:.75rem;color:#4b5563">
      To make everyday travel in Botolan safe, simple, and reliable by using smart, locally-tuned technology that connects riders and trusted drivers, reduces commute complexity, and improves community mobility.
    </blockquote>
    <div style="margin:.75rem 0 .5rem"><strong>Vision</strong></div>
    <blockquote style="border-left:3px solid #e5e7eb;padding-left:.75rem;color:#4b5563">
      A Botolan where everyone moves confidently — low wait times, transparent fares, and safer journeys powered by innovation that understands our town.
    </blockquote>
  </div>
</div>

<div class="card">
  <h3>Incoming Booking Requests</h3>
  <p class="muted">This list refreshes every 10 seconds.</p>
  <div id="requestsContainer"><p class="muted">Loading...</p></div>
</div>

<div class="card">
  <h3>Past Bookings</h3>
  <form method="get" class="grid cols-2" style="margin-bottom:.5rem">
    <div>
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="">All (except pending)</option>
        <?php foreach ($allowedStatuses as $st): ?>
          <option value="<?= e($st) ?>" <?= $statusFilter===$st?'selected':'' ?>><?= e(ucfirst($st)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="align-self:end">
      <button class="btn" type="submit">Filter</button>
    </div>
  </form>
  <?php if (!$pastBookings): ?>
    <p class="muted">No past bookings.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Passenger</th>
          <th>Pickup</th>
          <th>Dropoff</th>
          <th>Fare</th>
          <th>Distance</th>
          <th>Status</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pastBookings as $b): ?>
          <?php
            $distanceKm = null;
            $dist = '—';
            if ($b['pickup_lat'] !== null && $b['pickup_lng'] !== null && $b['dropoff_lat'] !== null && $b['dropoff_lng'] !== null) {
              $R = 6371; // km
              $dLat = deg2rad((float)$b['dropoff_lat'] - (float)$b['pickup_lat']);
              $dLon = deg2rad((float)$b['dropoff_lng'] - (float)$b['pickup_lng']);
              $a = sin($dLat/2) * sin($dLat/2) + cos(deg2rad((float)$b['pickup_lat'])) * cos(deg2rad((float)$b['dropoff_lat'])) * sin($dLon/2) * sin($dLon/2);
              $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
              $distanceKm = $R * $c;
              $dist = number_format($distanceKm, 2) . ' km';
            }
            $fare = '—';
            if ($distanceKm !== null) {
              // Simple fare formula: base 30 + 10 per km
              $fareVal = 30 + (10 * $distanceKm);
              $fare = '₱' . number_format($fareVal, 2);
            }
          ?>
          <tr>
            <td>#<?= (int)$b['id'] ?></td>
            <td><?= e($b['p_first'] . ' ' . $b['p_last']) ?></td>
            <td><?= e($b['pickup_barangay']) ?></td>
            <td><?= e($b['destination_barangay']) ?></td>
            <td><?= e($fare) ?></td>
            <td><?= e($dist) ?></td>
            <td>
              <?php $status = $b['status']; ?>
              <?php if ($status === 'accepted'): ?><span class="badge green">Accepted</span>
              <?php elseif ($status === 'declined'): ?><span class="badge gray">Declined</span>
              <?php elseif ($status === 'canceled'): ?><span class="badge gray">Canceled</span>
              <?php elseif ($status === 'completed'): ?><span class="badge green">Completed</span>
              <?php else: ?><?= e($status) ?><?php endif; ?>
            </td>
            <td><?= e($b['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="grid cols-2">
      <div class="muted">Page <?= (int)$page ?> of <?= (int)$totalPages ?> (<?= (int)$totalRows ?> records)</div>
      <div style="text-align:right">
        <?php
          $query = $_GET;
          if ($page > 1) {
            $query['page'] = $page - 1;
            echo '<a class="btn secondary" href="' . e($baseUrl . '/driver/dashboard.php?' . http_build_query($query)) . '">Previous</a> ';
          }
          if ($page < $totalPages) {
            $query['page'] = $page + 1;
            echo '<a class="btn" href="' . e($baseUrl . '/driver/dashboard.php?' . http_build_query($query)) . '">Next</a>';
          }
        ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
    <h3 style="margin:0">Passenger Ratings & Reports</h3>
  </div>
  <?php
  // Ratings (if table exists)
  $ratings = [];
  try {
    $stmtR = $pdo->prepare("SELECT r.id, r.rating, r.comment, r.created_at, r.booking_id, CONCAT(u.first_name,' ',u.last_name) AS passenger_name
                             FROM driver_ratings r JOIN users u ON u.id = r.passenger_id
                             WHERE r.driver_id = ? ORDER BY r.created_at DESC LIMIT 5");
    $stmtR->execute([$driverId]);
    $ratings = $stmtR->fetchAll();
  } catch (Throwable $e) { $ratings = []; }

  // Reports
  $reports = [];
  try {
    $stmtRep = $pdo->prepare("SELECT rep.booking_id, reason, details, created_at
                               FROM reports rep
                               WHERE rep.role_of_reported = 'driver' AND rep.reported_user_id = ?
                               ORDER BY created_at DESC LIMIT 5");
    $stmtRep->execute([$driverId]);
    $reports = $stmtRep->fetchAll();
  } catch (Throwable $e) { $reports = []; }
  ?>

  <div class="grid cols-2">
    <div>
      <h4>Ratings</h4>
      <?php if (!$ratings): ?><p class="muted">No ratings found.</p><?php else: ?>
      <table class="table">
        <thead><tr><th>Rating</th><th>Comment</th><th>Booking</th><th>Date</th></tr></thead>
        <tbody>
          <?php foreach ($ratings as $r): ?>
            <tr>
              <td><?= (int)$r['rating'] ?>/5</td>
              <td><?= e($r['comment']) ?></td>
              <td>#<?= (int)$r['booking_id'] ?></td>
              <td><?= e($r['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
    <div>
      <h4>Reports</h4>
      <?php if (!$reports): ?><p class="muted">No reports.</p><?php else: ?>
      <table class="table">
        <thead><tr><th>Booking</th><th>Reason</th><th>Details</th><th>Date</th></tr></thead>
        <tbody>
          <?php foreach ($reports as $r): ?>
            <tr>
              <td><?= $r['booking_id'] ? ('#' . (int)$r['booking_id']) : '—' ?></td>
              <td><?= e($r['reason']) ?></td>
              <td><?= e($r['details']) ?></td>
              <td><?= e($r['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Passenger Location Modal (Leaflet map) -->
<div id="passengerLocModal" class="modal" style="display:none; position: fixed; z-index: 1001; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
  <div class="modal-content" style="background-color: #fefefe; margin: 5% auto; padding: 12px 12px 16px; border: 1px solid #888; width: 95%; max-width: 700px; border-radius: 8px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
      <h3 style="margin:0">Passenger Location</h3>
      <button type="button" id="passengerLocClose" class="text-2xl" style="background:none;border:none;cursor:pointer">&times;</button>
    </div>
    <div id="activeBookingInfo" class="muted" style="margin:.25rem 0 .5rem">
      <div><strong>Passenger:</strong> <span id="ab_passenger">—</span></div>
      <div><strong>Pickup:</strong> <span id="ab_pickup">��</span></div>
      <div><strong>Status:</strong> <span id="ab_status" class="badge">—</span></div>
      <div style="margin-top:.5rem; display:flex; gap:.5rem; flex-wrap:wrap">
        <button type="button" id="btnMarkArrived" class="btn secondary">Mark as Arrived</button>
        <button type="button" id="btnCompleteTrip" class="btn">Complete Trip</button>
        <button type="button" id="btnCancelTrip" class="btn danger">Cancel Booking</button>
      </div>
    </div>
    <div id="passengerMap" style="height: 360px; border-radius:6px; overflow:hidden; background:#e5e7eb"></div>
    <div id="passengerMapMsg" class="muted" style="margin-top:.5rem"></div>
  </div>
</div>

<script>
  const BASE_URL = <?= json_encode($baseUrl) ?>;
  const CSRF_TOKEN = <?= json_encode($csrf) ?>;
  const ACTIVE_BOOKING_ID = <?= $activeBookingId ? (int)$activeBookingId : 'null' ?>;
  const DRIVER_LOC = {
    lat: <?= isset($me['lat']) && $me['lat'] !== null ? json_encode((float)$me['lat']) : 'null' ?>,
    lng: <?= isset($me['lng']) && $me['lng'] !== null ? json_encode((float)$me['lng']) : 'null' ?>
  };

  // Driver notifications handlers
  const drvBell = document.getElementById('drvNotificationBell');
  const drvBadge = document.getElementById('drvNotificationCount');
  const drvModal = document.getElementById('drvNotificationsModal');
  const drvClose = document.getElementById('drvCloseNotifications');
  const drvList = document.getElementById('drvNotificationsList');

  function setDrvBadge(count){
    if (!drvBadge) return;
    if (count > 0) {
      drvBadge.textContent = count > 99 ? '99+' : String(count);
      drvBadge.style.display = 'flex';
    } else {
      drvBadge.style.display = 'none';
    }
  }

  function openDrvModal(){ if (drvModal) drvModal.style.display = 'block'; }
  function closeDrvModal(){ if (drvModal) drvModal.style.display = 'none'; }

  function renderDrvRequests(items){
    if (!items || items.length === 0){
      drvList.innerHTML = '<p class="muted">No pending booking requests.</p>';
      return;
    }
    drvList.innerHTML = items.map(function(it){
      const p = it.passenger || {};
      const loc = p.location;
      const locHtml = loc ? (`<div class=\"muted text-xs\">Last Location: ${loc.lat}, ${loc.lng} • ${escapeHtml(loc.updated_at || '')}</div>`) : '<div class="muted text-xs">Last Location: —</div>';
      const pax = (it.num_passengers != null ? it.num_passengers : 1);
      const cash = (it.cash_on_hand != null ? `₱${Number(it.cash_on_hand).toFixed(2)}` : '—');
      const prioClass = pax >= 4 ? 'style="border-color:#d97706;background:#fff7ed"' : '';
      return `
        <div class="border border-gray-200 rounded-md p-3 mb-3" ${prioClass}>
          <div class="flex items-start justify-between gap-3">
            <div class="flex-1">
              <div><strong>Passenger:</strong> ${escapeHtml(p.full_name || '')} ${p.completed ? `<span class=\"badge\" title=\"completed trips\">${p.completed} trips</span>` : ''}</div>
              <div><strong>Pickup:</strong> ${escapeHtml(it.pickup_barangay || it.pickup_address || '')}</div>
              <div><strong>Destination:</strong> ${escapeHtml(it.destination_barangay || it.dropoff_address || '')}</div>
              <div><strong>Passengers:</strong> ${pax} <span class="muted">(max 4)</span></div>
              <div><strong>Cash on Hand:</strong> ${cash}</div>
              ${it.passenger_note ? (`<div class="text-sm"><strong>Note:</strong> ${escapeHtml(it.passenger_note)}</div>`) : ''}
              ${locHtml}
              <div class="muted text-xs">Requested: ${escapeHtml(it.created_at || '')}</div>
            </div>
            <div class="shrink-0 flex flex-col gap-2">
              <button class="btn !py-1 !px-2" data-action="accept" data-id="${it.booking_id}">Accept</button>
              <button class="btn secondary !py-1 !px-2" data-action="decline" data-id="${it.booking_id}">Decline</button>
            </div>
          </div>
        </div>`;
    }).join('');

    // Bind action buttons
    drvList.querySelectorAll('button[data-action]')
      .forEach(btn => btn.addEventListener('click', function(){
        const id = this.getAttribute('data-id');
        const action = this.getAttribute('data-action');
        updateBookingStatus(id, action)
          .then((resp) => {
            // refresh lists and badge
            pollRequests();
            loadDrvNotifications();
            if (action === 'accept') {
              try { startActiveTracking(id); } catch(_) {}
            }
          })
          .catch(err => alert(err.message || 'Failed'));
      }));
  }

  function renderRequests(container, items) {
    if (!items || items.length === 0) {
      container.innerHTML = '<p class="muted">No active bookings.</p>';
      return;
    }
    const rows = items.map(function(it){
      const passenger = it.passenger || {};
      const loc = passenger.location;
      const locHtml = loc ? ('<div>Lat: ' + loc.lat + ', Lng: ' + loc.lng + '</div>' + (loc.updated_at ? '<div class="muted">Updated: ' + loc.updated_at + '</div>' : '')) : '<span class="muted">No location</span>';
      const pax = (it.num_passengers != null ? it.num_passengers : 1);
      const cash = (it.cash_on_hand != null ? ('₱' + Number(it.cash_on_hand).toFixed(2)) : '—');
      const st = (it.status || 'pending').toLowerCase();
      let badge = '<span class="badge">Pending</span>';
      if (st === 'accepted') badge = '<span class="badge green">Accepted</span>';
      else if (st === 'arrived') badge = '<span class="badge blue">Arrived</span>';

      let actions = '';
      if (st === 'pending') {
        actions = `
          <button class="btn" type="button" data-action="accept" data-id="${it.booking_id}">Accept</button>
          <button class="btn secondary" type="button" data-action="decline" data-id="${it.booking_id}" style="margin-left:.25rem">Decline</button>`;
      } else if (st === 'accepted') {
        actions = `<button class="btn secondary" type="button" data-action="complete-local" data-id="${it.booking_id}">Mark as Arrived</button>`;
      } else if (st === 'arrived') {
        actions = ``;
      }

      const viewBtn = `<button class="btn" style="margin-left:.25rem" type="button" data-view-booking="${it.booking_id}" data-pass-lat="${(passenger && passenger.location && passenger.location.lat) ? passenger.location.lat : ''}" data-pass-lng="${(passenger && passenger.location && passenger.location.lng) ? passenger.location.lng : ''}">View Passenger Location</button>`;

      const card = `
        <div class="card" style="margin: .5rem 0">
          <div class="grid cols-2">
            <div>
              <div><strong>Passenger:</strong> ${escapeHtml(passenger.full_name || '')} ${passenger.completed ? ('<span class="badge" title="completed trips">' + passenger.completed + ' trips</span>') : ''}</div>
              <div><strong>Pickup:</strong> ${escapeHtml(it.pickup_barangay || it.pickup_address || '')}</div>
              <div><strong>Destination:</strong> ${escapeHtml(it.destination_barangay || it.dropoff_address || '')}</div>
              <div><strong>Passengers:</strong> ${pax}</div>
              <div><strong>Cash on Hand:</strong> ${cash}</div>
              ${it.passenger_note ? ('<div><strong>Note:</strong> ' + escapeHtml(it.passenger_note) + '</div>') : ''}
              <div class="muted">Requested: ${escapeHtml(it.created_at || '')}</div>
            </div>
            <div>
              <div><strong>Status:</strong> ${badge}</div>
              <div><strong>Passenger Address:</strong> ${escapeHtml(passenger.address || '')}</div>
              <div><strong>Passenger Last Location:</strong><br>${locHtml}</div>
              <div style="margin-top:.5rem">
                ${actions}
                ${viewBtn}
              </div>
              <details style="margin-top:.5rem">
                <summary>Report Passenger</summary>
                <form method="post" action="${BASE_URL}/reports/create.php" class="grid cols-2" novalidate>
                  <input type="hidden" name="csrf_token" value="${CSRF_TOKEN}">
                  <input type="hidden" name="reported_user_id" value="${passenger.id}">
                  <input type="hidden" name="role_of_reported" value="passenger">
                  <input type="hidden" name="booking_id" value="${it.booking_id}">
                  <div>
                    <label>Reason *</label>
                    <select name="reason" required>
                      <option value="">-- Select --</option>
                      <option>Rude behavior</option>
                      <option>Harassment</option>
                      <option>No-show</option>
                      <option>Other</option>
                    </select>
                  </div>
                  <div style="grid-column:1/-1">
                    <label>Details (optional)</label>
                    <textarea name="details" rows="3" maxlength="2000"></textarea>
                  </div>
                  <div>
                    <button class="btn danger" type="submit">Submit Report</button>
                  </div>
                </form>
              </details>
            </div>
          </div>
        </div>`;
      return card;
    });
    container.innerHTML = rows.join('');

    // Bind action buttons
    container.querySelectorAll('button[data-action="accept"], button[data-action="decline"]').forEach(btn => {
      btn.addEventListener('click', function(){
        const id = this.getAttribute('data-id');
        const action = this.getAttribute('data-action');
        updateBookingStatus(id, action)
          .then(() => { pollRequests(); loadDrvNotifications(); })
          .catch(err => alert(err.message || 'Failed'));
      });
    });
    // Local-only actions to keep UI active and map accessible
    container.querySelectorAll('button[data-action="complete-local"]').forEach(btn => {
      btn.addEventListener('click', async function(){
        const id = this.getAttribute('data-id');
        try {
          await updateBookingStatus(id, 'complete');
          // Ensure it disappears from Incoming and appears in Past immediately
          window.location.reload();
        } catch(e) {
          alert(e.message || 'Failed to complete');
        }
      });
    });
    container.querySelectorAll('button[data-action="start-local"]').forEach(btn => {
      btn.addEventListener('click', function(){
        alert('Trip started. Continue to pickup and complete the ride when done.');
      });
    });
  }

  function pollRequests() {
    const container = document.getElementById('requestsContainer');
    fetch(`${BASE_URL}/driver/requests_poll.php?limit=20`, {credentials: 'same-origin'})
      .then(r => r.json())
      .then(json => {
        if (!json || json.ok !== true) throw new Error('Bad response');
        renderRequests(container, json.data);
      })
      .catch(() => {
        container.innerHTML = '<div class="alert error">Failed to load booking requests.</div>';
      });
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"]+/g, function(c){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c] || c;
    });
  }

  async function loadDrvNotifications(){
    try {
      const r = await fetch(`${BASE_URL}/driver/requests_poll.php?limit=20`, {credentials:'same-origin'});
      const j = await r.json();
      if (j && j.ok === true) {
        const pending = (j.data || []).filter(x => x.status === 'pending' || !x.status);
        setDrvBadge(pending.length);
        renderDrvRequests(pending);
      }
    } catch(e) {
      // silent
    }
  }

  // Lazy-load Leaflet assets once
  let leafletLoading = null;
  function loadLeaflet() {
    if (window.L && window.L.map) return Promise.resolve();
    if (leafletLoading) return leafletLoading;
    leafletLoading = new Promise((resolve, reject) => {
      // Inject CSS
      if (!document.querySelector('link[data-leaflet]')) {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        link.integrity = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
        link.crossOrigin = '';
        link.setAttribute('data-leaflet', '1');
        document.head.appendChild(link);
      }
      // Inject JS
      if (!document.querySelector('script[data-leaflet]')) {
        const script = document.createElement('script');
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
        script.crossOrigin = '';
        script.defer = true;
        script.setAttribute('data-leaflet', '1');
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('Failed to load Leaflet'));
        document.body.appendChild(script);
      } else {
        resolve();
      }
    });
    return leafletLoading;
  }

  let passengerMap = null;
  let passengerMapDriverMarker = null;
  let passengerMapPassengerMarker = null;
  let passengerLocPollTimer = null;
  function destroyPassengerMap(){
    try { if (passengerMap) { passengerMap.remove(); } } catch(_) {}
    passengerMap = null;
    if (passengerLocPollTimer) { try { clearInterval(passengerLocPollTimer); } catch(_) {}
      passengerLocPollTimer = null;
    }
    passengerMapDriverMarker = null;
    passengerMapPassengerMarker = null;
    const msg = document.getElementById('passengerMapMsg');
    if (msg) msg.textContent = '';
  }

  async function openPassengerMapModal(bookingId, fallbackLat, fallbackLng){
    const modal = document.getElementById('passengerLocModal');
    const msg = document.getElementById('passengerMapMsg');
    const mapDiv = document.getElementById('passengerMap');
    destroyPassengerMap();
    modal.style.display = 'block';
    msg.textContent = 'Loading map...';

    try {
      await loadLeaflet();
      // Fetch booking details to get stored pickup coordinates
      const res = await fetch(`${BASE_URL}/api/driver/bookings/${encodeURIComponent(bookingId)}`, {credentials:'same-origin'});
      if (!res.ok) throw new Error('Failed to load booking');
      const data = await res.json();
      if (!data || data.ok !== true) throw new Error('Invalid response');
      const b = data.data || {};
      // Populate Active Booking info
      const paxName = [b.first_name, b.last_name].filter(Boolean).join(' ');
      const pickup = b.pickup_barangay || b.pickup_address || '—';
      const st = (b.status || '').toUpperCase();
      const abP = document.getElementById('ab_passenger'); if (abP) abP.textContent = paxName || '—';
      const abPk = document.getElementById('ab_pickup'); if (abPk) abPk.textContent = pickup;
      const abSt = document.getElementById('ab_status'); if (abSt) abSt.textContent = st;

      // Prefer stored booking pickup coords
      let pLat = (b.pickup_lat != null) ? parseFloat(b.pickup_lat) : null;
      let pLng = (b.pickup_lng != null) ? parseFloat(b.pickup_lng) : null;
      if ((pLat == null || isNaN(pLat)) && (fallbackLat != null && fallbackLat !== '')) pLat = parseFloat(fallbackLat);
      if ((pLng == null || isNaN(pLng)) && (fallbackLng != null && fallbackLng !== '')) pLng = parseFloat(fallbackLng);

      // Initialize map
      passengerMap = L.map(mapDiv);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(passengerMap);

      const markers = [];
      // Passenger marker (red) using L.marker with a divIcon
      if (isFinite(pLat) && isFinite(pLng)) {
        const passengerIcon = L.divIcon({
          className: 'passenger-ico',
          html: '<div style="width:14px;height:14px;background:#dc2626;border:2px solid #991b1b;border-radius:50%"></div>',
          iconSize: [18,18], iconAnchor: [9,9]
        });
        passengerMapPassengerMarker = L.marker([pLat, pLng], { icon: passengerIcon }).addTo(passengerMap);
        passengerMapPassengerMarker.bindPopup('Passenger');
        markers.push(passengerMapPassengerMarker);
      }
      // Driver marker (blue) using default L.marker icon
      if (DRIVER_LOC && isFinite(DRIVER_LOC.lat) && isFinite(DRIVER_LOC.lng)) {
        passengerMapDriverMarker = L.marker([DRIVER_LOC.lat, DRIVER_LOC.lng]).addTo(passengerMap);
        passengerMapDriverMarker.bindPopup('You (Driver)');
        markers.push(passengerMapDriverMarker);
      }

      if (markers.length === 0) {
        passengerMap.setView([15.5878, 120.9142], 12);
        msg.textContent = 'No location data available yet.';
      } else if (markers.length === 1) {
        passengerMap.setView(markers[0].getLatLng(), 16);
        msg.textContent = '';
      } else {
        const group = L.featureGroup(markers);
        passengerMap.fitBounds(group.getBounds(), { padding: [24,24], maxZoom: 17 });
        msg.textContent = '';
      }
      try { startPassengerLocPoll(bookingId); } catch(_) {}
    } catch (e) {
      msg.textContent = e && e.message ? e.message : 'Failed to load map.';
    }
  }

  async function fetchActiveBookings() {
    try {
      const r = await fetch(`${BASE_URL}/driver/requests_poll.php?limit=50`, {credentials:'same-origin'});
      const j = await r.json();
      if (j && j.ok === true && Array.isArray(j.data)) return j.data;
    } catch(_) {}
    return [];
  }

  function startPassengerLocPoll(bookingId) {
    if (passengerLocPollTimer) { try { clearInterval(passengerLocPollTimer); } catch(_) {} passengerLocPollTimer = null; }
    const apply = (it) => {
      const passenger = it && it.passenger ? it.passenger : null;
      const loc = passenger && passenger.location ? passenger.location : null;
      if (!loc || !isFinite(loc.lat) || !isFinite(loc.lng)) return false;
      const lat = parseFloat(loc.lat); const lng = parseFloat(loc.lng);
      if (!passengerMap) return true;
      if (!passengerMapPassengerMarker) {
        const passengerIcon = L.divIcon({
          className: 'passenger-ico',
          html: '<div style="width:14px;height:14px;background:#dc2626;border:2px solid #991b1b;border-radius:50%"></div>',
          iconSize: [18,18], iconAnchor: [9,9]
        });
        passengerMapPassengerMarker = L.marker([lat, lng], { icon: passengerIcon }).addTo(passengerMap).bindPopup('Passenger');
      } else {
        passengerMapPassengerMarker.setLatLng([lat, lng]);
      }
      // Re-fit bounds when both markers exist
      if (passengerMapDriverMarker && passengerMapPassengerMarker) {
        const group = L.featureGroup([passengerMapDriverMarker, passengerMapPassengerMarker]);
        passengerMap.fitBounds(group.getBounds(), { padding: [24,24], maxZoom: 17 });
      }
      return true;
    };
    const tick = async () => {
      const items = await fetchActiveBookings();
      const found = items.find(x => x && String(x.booking_id) === String(bookingId));
      if (found) apply(found);
    };
    tick();
    passengerLocPollTimer = setInterval(tick, 10000);
  }

  // Active tracking loops
  let driverUpdateTimer = null;
  let bookingPollTimer = null;
  function stopActiveTracking(){
    if (driverUpdateTimer) { clearInterval(driverUpdateTimer); driverUpdateTimer = null; }
    if (bookingPollTimer) { clearInterval(bookingPollTimer); bookingPollTimer = null; }
  }
  function startActiveTracking(bookingId){
    openPassengerMapModal(bookingId);
    // Update driver location every 10s and update marker
    driverUpdateTimer = setInterval(() => {
      if (!('geolocation' in navigator)) return;
      navigator.geolocation.getCurrentPosition(async function(pos){
        const lat = parseFloat(pos.coords.latitude.toFixed(7));
        const lng = parseFloat(pos.coords.longitude.toFixed(7));
        try {
          const fd = new FormData();
          fd.append('csrf_token', CSRF_TOKEN);
          fd.append('lat', String(lat));
          fd.append('lng', String(lng));
          await fetch(`${BASE_URL}/common/location_update.php`, {method:'POST', body: fd, credentials:'same-origin'});
          if (passengerMap && passengerMapDriverMarker) {
            passengerMapDriverMarker.setLatLng([lat, lng]);
          }
        } catch(_) {}
      }, null, {enableHighAccuracy:true, timeout:8000, maximumAge:0});
    }, 10000);
    // Poll booking status
    bookingPollTimer = setInterval(async () => {
      try {
        const r = await fetch(`${BASE_URL}/api/driver/bookings/${encodeURIComponent(bookingId)}`, {credentials:'same-origin'});
        const j = await r.json();
        if (j && j.ok && j.data) {
          const st = (j.data.status || '').toLowerCase();
          const abSt = document.getElementById('ab_status'); if (abSt) abSt.textContent = st.toUpperCase();
          if (st === 'completed' || st === 'canceled' || st === 'declined') {
            stopActiveTracking();
            document.getElementById('passengerLocModal').style.display = 'none';
            destroyPassengerMap();
          }
        }
      } catch(_) {}
    }, 10000);

    // Buttons handlers
    const btnArr = document.getElementById('btnMarkArrived');
    const btnCmp = document.getElementById('btnCompleteTrip');
    const btnCxl = document.getElementById('btnCancelTrip');

    if (btnArr) btnArr.onclick = async function(){
      try {
        const res = await fetch(`${BASE_URL}/api/driver/bookings/${encodeURIComponent(bookingId)}`, {
          method:'PUT', credentials:'same-origin', headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
          body: JSON.stringify({ action: 'arrived', csrf_token: CSRF_TOKEN })
        });
        const j = await res.json();
        if (!res.ok || !j || j.ok !== true) throw new Error(j && j.message ? j.message : 'Failed');
        const abSt = document.getElementById('ab_status'); if (abSt) abSt.textContent = 'ARRIVED';
      } catch(e) { alert(e.message || 'Failed to mark arrived'); }
    };
    if (btnCmp) btnCmp.onclick = async function(){
      try {
        const res = await fetch(`${BASE_URL}/api/driver/bookings/${encodeURIComponent(bookingId)}`, {
          method:'PUT', credentials:'same-origin', headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
          body: JSON.stringify({ action: 'complete', csrf_token: CSRF_TOKEN })
        });
        const j = await res.json();
        if (!res.ok || !j || j.ok !== true) throw new Error(j && j.message ? j.message : 'Failed');
        stopActiveTracking();
        const abSt = document.getElementById('ab_status'); if (abSt) abSt.textContent = 'COMPLETED';
        alert('Trip completed');
        document.getElementById('passengerLocModal').style.display = 'none';
        destroyPassengerMap();
      } catch(e) { alert(e.message || 'Failed to complete'); }
    };
    if (btnCxl) btnCxl.onclick = function(){
      alert('Cancel not supported via API yet.');
    };
  }
  document.addEventListener('DOMContentLoaded', function(){
    const btn = document.getElementById('btnShareLoc');
    if (btn) {
      btn.addEventListener('click', function(){
        if (!('geolocation' in navigator)) {
          alert('Geolocation is not supported by your browser.');
          return;
        }
        const consent = confirm('Do you allow sharing your current location with the service?');
        if (!consent) return;
        navigator.geolocation.getCurrentPosition(function(pos){
          const lat = pos.coords.latitude.toFixed(7);
          const lng = pos.coords.longitude.toFixed(7);
          document.getElementById('loc_lat').value = lat;
          document.getElementById('loc_lng').value = lng;
          const form = document.getElementById('frmShareLocation');
          const fd = new FormData(form);
          // Prefer AJAX update; fallback to form submit if it fails
          fetch(`${BASE_URL}/common/location_update.php`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
          }).then(async (r) => {
            const ct = (r.headers.get('content-type')||'').toLowerCase();
            if (!ct.includes('application/json')) throw new Error('Non-JSON');
            const j = await r.json();
            if (j && j.success) {
              const st = document.getElementById('locStatus');
              if (st) st.textContent = '📍 Location Shared ✅';
              alert('Location updated successfully');
            } else {
              throw new Error('Bad response');
            }
          }).catch(() => {
            form.submit();
          });
        }, function(err){
          alert('Unable to get location: ' + err.message);
        }, {enableHighAccuracy:true, timeout:10000, maximumAge:0});
      });
    }

    if (drvBell) drvBell.addEventListener('click', function(){ openDrvModal(); loadDrvNotifications(); });

    // Auto-open active booking if any
    if (ACTIVE_BOOKING_ID) {
      try { startActiveTracking(ACTIVE_BOOKING_ID); } catch(_) {}
    }

    // Open passenger map modal
    document.addEventListener('click', function(e){
      const btn = e.target.closest('button[data-view-booking]');
      if (!btn) return;
      const bid = btn.getAttribute('data-view-booking');
      const plat = btn.getAttribute('data-pass-lat');
      const plng = btn.getAttribute('data-pass-lng');
      openPassengerMapModal(bid, plat, plng);
    });

    // Close passenger map modal
    document.getElementById('passengerLocClose').addEventListener('click', function(){
      document.getElementById('passengerLocModal').style.display = 'none';
      destroyPassengerMap();
    });
    window.addEventListener('click', function(e){
      const modal = document.getElementById('passengerLocModal');
      if (e.target === modal){ modal.style.display = 'none'; destroyPassengerMap(); }
    });
    if (drvClose) drvClose.addEventListener('click', closeDrvModal);
    window.addEventListener('click', function(e){ if (e.target === drvModal) closeDrvModal(); });

    pollRequests();
    setInterval(pollRequests, 10000);
    loadDrvNotifications();
    setInterval(loadDrvNotifications, 10000);
  });

  async function updateBookingStatus(bookingId, action){
    const allowed = ['accept','decline','arrived','complete'];
    if (!allowed.includes(action)) throw new Error('Invalid action');
    
    try {
      const res = await fetch(`${BASE_URL}/api/driver/bookings/${encodeURIComponent(bookingId)}`, {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin',
        body: JSON.stringify({ action: action, csrf_token: CSRF_TOKEN })
      });
      
      // Check if response is JSON
      const contentType = res.headers.get('content-type');
      if (!contentType || !contentType.includes('application/json')) {
        console.error('Non-JSON response received');
        throw new Error('Server returned an invalid response. Please refresh and try again.');
      }
      
      const data = await res.json();
      
      if (!res.ok || !data || data.ok !== true) {
        throw new Error(data && data.message ? data.message : 'Request failed');
      }
      
      // Show success message
      alert(`Booking ${action}ed successfully!`);
      
      return data;
    } catch (error) {
      console.error('Error updating booking status:', error);
      throw error;
    }
  }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
