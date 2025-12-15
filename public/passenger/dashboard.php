<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['passenger']);
@$pdo = require __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/header.php';
$user = current_user();

// Fetch active booking (accepted | pending | arrived | ongoing) to show booked driver card
$activeBooking = null;
try {
  // Try with optional vehicle info if table exists
  $sqlAB = "SELECT b.id AS booking_id, b.status,
                   u.id AS driver_id, u.first_name, u.last_name, u.email,
                   dp.profile_picture, dp.toda_member,
                   dveh.vehicle_make, dveh.vehicle_model, dveh.plate_number,
                   ul.lat AS driver_lat, ul.lng AS driver_lng, ul.updated_at AS driver_updated
            FROM bookings b
            JOIN users u ON u.id = b.driver_id
            LEFT JOIN driver_profiles dp ON dp.user_id = u.id
            LEFT JOIN user_locations ul ON ul.user_id = u.id
            LEFT JOIN driver_vehicles dveh ON dveh.user_id = u.id
            WHERE b.passenger_id = ? AND b.status IN ('pending','accepted','arrived','ongoing')
            ORDER BY FIELD(b.status,'accepted','arrived','ongoing','pending'), b.updated_at DESC
            LIMIT 1";
  $stmtAB = $pdo->prepare($sqlAB);
  $stmtAB->execute([(int)$user['id']]);
  $activeBooking = $stmtAB->fetch() ?: null;
} catch (Throwable $e) {
  // Fallback without vehicle table
  try {
    $stmtAB = $pdo->prepare("SELECT b.id AS booking_id, b.status,
                                    u.id AS driver_id, u.first_name, u.last_name, u.email,
                                    dp.profile_picture, dp.toda_member,
                                    ul.lat AS driver_lat, ul.lng AS driver_lng, ul.updated_at AS driver_updated
                             FROM bookings b
                             JOIN users u ON u.id = b.driver_id
                             LEFT JOIN driver_profiles dp ON dp.user_id = u.id
                             LEFT JOIN user_locations ul ON ul.user_id = u.id
                             WHERE b.passenger_id = ? AND b.status IN ('pending','accepted','arrived','ongoing')
                             ORDER BY FIELD(b.status,'accepted','arrived','ongoing','pending'), b.updated_at DESC
                             LIMIT 1");
    $stmtAB->execute([(int)$user['id']]);
    $activeBooking = $stmtAB->fetch() ?: null;
  } catch (Throwable $e2) { $activeBooking = null; }
}

// Filters & pagination for available drivers
$q = trim($_GET['q'] ?? '');
$toda = $_GET['toda'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = [
  "u.role = 'driver'",
  'u.is_active = 1',
  '((u.station_id IS NOT NULL AND u.station_id > 0) OR dp.toda_member = 1)',
  'ul.lat IS NOT NULL',
  'ul.lng IS NOT NULL',
  "NOT EXISTS (SELECT 1 FROM bookings b WHERE b.driver_id = u.id AND b.status IN ('pending','accepted','arrived','ongoing'))"
];
$params = [];
if ($q !== '') {
    $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR CONCAT(u.first_name, " ", u.last_name) LIKE ? OR dp.address LIKE ? OR u.address LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
}
if ($toda !== '' && in_array($toda, ['0','1'], true)) {
    $where[] = 'dp.toda_member = ?';
    $params[] = (int)$toda;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

// Count total
$stmt = $pdo->prepare("SELECT COUNT(*) FROM users u INNER JOIN driver_profiles dp ON dp.user_id = u.id INNER JOIN user_locations ul ON ul.user_id = u.id $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
$totalPages = (int)max(1, ceil($total / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

// Fetch page of drivers + location
$sql = "SELECT u.id, u.first_name, u.middle_name, u.last_name, u.age, u.address AS u_address,
               dp.address AS d_address, dp.toda_member, dp.profile_picture,
               ul.lat, ul.lng, ul.updated_at
        FROM users u
        INNER JOIN driver_profiles dp ON dp.user_id = u.id
        INNER JOIN user_locations ul ON ul.user_id = u.id
        $whereSql
        ORDER BY u.first_name, u.last_name
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$drivers = $stmt->fetchAll();

// Fetch last 5 past bookings (exclude pending)
$stmt = $pdo->prepare("SELECT b.id, b.status, b.created_at,
                              u.first_name AS d_first, u.last_name AS d_last
                       FROM bookings b
                       INNER JOIN users u ON u.id = b.driver_id
                       WHERE b.passenger_id = ? AND b.status <> 'pending'
                       ORDER BY b.created_at DESC
                       LIMIT 5");
$stmt->execute([(int)$user['id']]);
$myBookings = $stmt->fetchAll();

$baseUrl = (require __DIR__ . '/../../includes/config.php')['base_url'];

// Get user's profile picture for avatar from passenger_profiles
$stmt = $pdo->prepare("SELECT profile_picture FROM passenger_profiles WHERE user_id = ?");
$stmt->execute([(int)$user['id']]);
$userProfile = $stmt->fetch();
$profilePicture = $userProfile['profile_picture'] ?? null;

// Generate initials for fallback avatar
$initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'] ?? '', 0, 1));
// Fetch passenger last location for status indicator
$pLoc = null;
try {
  $stmt = $pdo->prepare("SELECT lat, lng, updated_at FROM user_locations WHERE user_id = ?");
  $stmt->execute([(int)$user['id']]);
  $pLoc = $stmt->fetch();
} catch (Throwable $e) { $pLoc = null; }
?>

<div class="card">
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
    <div>
      <h2>Passenger Dashboard</h2>
      <p>Welcome, <?= e($user['first_name']) ?>.</p>
    </div>
    <div style="display: flex; align-items: center; gap: 1rem;">
      <!-- Notifications Bell -->
      <div style="position: relative;">
        <button id="notificationBell" class="btn secondary" style="padding: 0.5rem; border-radius: 50%; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;" aria-label="Notifications">
          🔔
          <span id="notificationCount" class="notification-badge" style="display: none; position: absolute; top: -5px; right: -5px; background: red; color: white; border-radius: 50%; width: 20px; height: 20px; font-size: 12px; display: flex; align-items: center; justify-content: center;"></span>
        </button>
      </div>
      
      <!-- Profile Avatar -->
      <a href="<?= e($baseUrl) ?>/profile.php" aria-label="Open Profile" style="text-decoration: none;">
        <div class="profile-avatar" style="width: 40px; height: 40px; border-radius: 50%; overflow: hidden; border: 2px solid #ddd; display: flex; align-items: center; justify-content: center; background: #f0f0f0; cursor: pointer; transition: border-color 0.2s;" onmouseover="this.style.borderColor='#007cba'" onmouseout="this.style.borderColor='#ddd'">
          <?php if ($profilePicture): ?>
            <img src="<?= e($baseUrl . '/' . $profilePicture) ?>" alt="Profile Picture" style="width: 100%; height: 100%; object-fit: cover;">
          <?php else: ?>
            <span style="font-weight: bold; color: #666;"><?= e($initials) ?></span>
          <?php endif; ?>
        </div>
      </a>
    </div>
  </div>
</div>

<?php if ($activeBooking): ?>
<div class="card" id="bookedDriverCard">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem">
    <div style="display:flex;gap:.75rem;align-items:center">
      <div style="width:64px;height:64px;border-radius:8px;overflow:hidden;border:1px solid #e5e7eb;background:#fafafa;display:flex;align-items:center;justify-content:center">
        <?php if (!empty($activeBooking['profile_picture'])): ?>
          <img src="<?= e($activeBooking['profile_picture']) ?>" alt="Driver photo" style="width:100%;height:100%;object-fit:cover">
        <?php else: ?>
          <span class="muted" style="font-size:12px">No photo</span>
        <?php endif; ?>
      </div>
      <div>
        <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
          <h3 style="margin:0">Booked Driver: <?= e(trim(($activeBooking['first_name'] ?? '') . ' ' . ($activeBooking['last_name'] ?? ''))) ?></h3>
          <?php if ((int)($activeBooking['toda_member'] ?? 0) === 1): ?><span class="badge green">TODA</span><?php endif; ?>
          <span class="badge">#<?= (int)$activeBooking['booking_id'] ?></span>
          <span class="badge <?= in_array(($activeBooking['status'] ?? ''), ['accepted','arrived','ongoing']) ? 'green' : '' ?>"><?= e(strtoupper($activeBooking['status'] ?? '')) ?></span>
        </div>
        <div class="muted" style="font-size:12px; margin-top:2px">
          <?php if (!empty($activeBooking['vehicle_make']) || !empty($activeBooking['vehicle_model']) || !empty($activeBooking['plate_number'])): ?>
            Vehicle: <?= e(trim(($activeBooking['vehicle_make'] ?? '') . ' ' . ($activeBooking['vehicle_model'] ?? ''))) ?> <?= !empty($activeBooking['plate_number']) ? '(' . e($activeBooking['plate_number']) . ')' : '' ?>
          <?php else: ?>
            Vehicle: —
          <?php endif; ?>
        </div>
        <div class="muted" style="font-size:12px; margin-top:2px">
          Contact: <?= e($activeBooking['email'] ?? '—') ?>
        </div>
      </div>
    </div>
    <div class="shrink-0" style="display:flex;gap:.5rem">
      <button type="button" class="btn" id="btnViewBookedDriverMap" data-booking-id="<?= (int)$activeBooking['booking_id'] ?>" onclick="viewDriverLocation(<?= (int)$activeBooking['booking_id'] ?>)">View Driver Location</button>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <h3>Share My Location</h3>
  <p class="muted">Share your latest location so drivers can locate you. Your consent is required each time.</p>
  <div id="locStatus" class="muted" style="margin:.25rem 0 .5rem">
    <?php if ($pLoc && $pLoc['lat'] !== null && $pLoc['lng'] !== null): ?>
      📍 Location Shared ✅ <?php if (!empty($pLoc['updated_at'])): ?><span class="muted">Updated: <?= e($pLoc['updated_at']) ?></span><?php endif; ?>
    <?php else: ?>
      📍 Location Not Shared ⚠️
    <?php endif; ?>
  </div>
  <form id="frmShareLocation" method="post" action="<?= e($baseUrl) ?>/common/location_update.php">
    <?= csrf_field() ?>
    <input type="hidden" name="lat" id="loc_lat">
    <input type="hidden" name="lng" id="loc_lng">
    <button type="button" class="btn" id="btnShareLoc">Share Current Location</button>
  </form>
  <noscript><p class="muted">Enable JavaScript to share location automatically. You can also input manually on your profile page.</p></noscript>
</div>

<div class="card">
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
    <h3>Available Drivers</h3>
    <div class="flex items-center gap-2">
      <button type="button" class="btn secondary" id="btnViewDriversMap">View Map</button>
      <button type="button" class="btn" id="btnCreateBooking">Create Booking</button>
    </div>
  </div>
  <form method="get" class="grid cols-2" style="margin-bottom: .5rem">
    <div>
      <label for="q">Search by name or address</label>
      <input id="q" name="q" value="<?= e($q) ?>" placeholder="e.g., Juan or Main Street">
    </div>
    <div class="grid cols-2">
      <div>
        <label for="toda">TODA Member</label>
        <select id="toda" name="toda">
          <option value="">Any</option>
          <option value="1" <?= $toda==='1'?'selected':'' ?>>Yes</option>
          <option value="0" <?= $toda==='0'?'selected':'' ?>>No</option>
        </select>
      </div>
      <div style="align-self:end">
        <button class="btn" type="submit">Filter</button>
      </div>
    </div>
  </form>

  <?php if ($total === 0): ?>
    <p class="muted">No available drivers match your filters.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>Driver</th>
          <th>Age</th>
          <th>Address</th>
          <th>TODA</th>
          <th>Last Location</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($drivers as $d): ?>
        <tr>
          <td>
            <strong><?= e($d['first_name'] . ' ' . $d['last_name']) ?></strong>
          </td>
          <td><?= (int)$d['age'] ?></td>
          <td><?= e($d['d_address'] ?: $d['u_address']) ?></td>
          <td>
            <?php if ((int)$d['toda_member'] === 1): ?>
              <span class="badge green">Yes</span>
            <?php else: ?>
              <span class="badge gray">No</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($d['lat'] !== null && $d['lng'] !== null): ?>
              <div>Lat: <?= e($d['lat']) ?>, Lng: <?= e($d['lng']) ?></div>
              <?php if (!empty($d['updated_at'])): ?><div class="muted">Updated: <?= e($d['updated_at']) ?></div><?php endif; ?>
            <?php else: ?>
              <span class="muted">No location</span>
            <?php endif; ?>
          </td>
          <td>
            <button type="button" class="btn btnViewProfile"
              data-name="<?= e($d['first_name'] . ' ' . $d['last_name']) ?>"
              data-age="<?= (int)$d['age'] ?>"
              data-address="<?= e($d['d_address'] ?: $d['u_address']) ?>"
              data-toda="<?= (int)$d['toda_member'] ?>"
              data-lat="<?= e($d['lat']) ?>"
              data-lng="<?= e($d['lng']) ?>"
              data-updated="<?= e($d['updated_at']) ?>"
            >View Profile</button>
          </td>
        </tr>
        <tr>
          <td colspan="6">
            <details>
              <summary>Request Booking</summary>
              <form method="post" action="<?= e($baseUrl) ?>/passenger/bookings_create.php" class="grid cols-2" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="driver_id" value="<?= (int)$d['id'] ?>">
                <div>
                  <label>Pickup Address</label>
                  <input name="pickup_address" required maxlength="500">
                </div>
                <div>
                  <label>Dropoff Address</label>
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
                <div class="grid cols-2" style="grid-column:1/-1">
                  <div style="grid-column:1/-1">
                    <label>Passenger Note (optional)</label>
                    <textarea name="passenger_note" rows="3" maxlength="1000"></textarea>
                  </div>
                  <div>
                    <button class="btn" type="submit">Send Booking Request</button>
                  </div>
                </div>
              </form>
            </details>

            <details style="margin-top:.5rem">
              <summary>Report Driver</summary>
              <form method="post" action="<?= e($baseUrl) ?>/reports/create.php" class="grid cols-2" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="reported_user_id" value="<?= (int)$d['id'] ?>">
                <input type="hidden" name="role_of_reported" value="driver">
                <div>
                  <label>Reason</label>
                  <select name="reason" required>
                    <option value="">Select</option>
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
            </details>
                      </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <div class="grid cols-2">
      <div class="muted">Showing page <?= (int)$page ?> of <?= (int)$totalPages ?> (<?= (int)$total ?> drivers)</div>
      <div style="text-align:right">
        <?php
          $query = $_GET;
          if ($page > 1) {
            $query['page'] = $page - 1;
            echo '<a class="btn secondary" href="' . e($baseUrl . '/passenger/dashboard.php?' . http_build_query($query)) . '">Prev</a> ';
          }
          if ($page < $totalPages) {
            $query['page'] = $page + 1;
            echo '<a class="btn" href="' . e($baseUrl . '/passenger/dashboard.php?' . http_build_query($query)) . '">Next</a>';
          }
        ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
    <h3>My Bookings</h3>
  </div>
  <?php if (!$myBookings): ?>
    <p class="muted">No past bookings yet.</p>
  <?php else: ?>
    <ul style="list-style:none;padding:0;margin:0">
      <?php foreach ($myBookings as $b): ?>
        <li style="display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #eee;padding:.5rem 0">
          <div>
            <div><strong>#<?= (int)$b['id'] ?></strong> with <?= e($b['d_first'] . ' ' . $b['d_last']) ?></div>
            <div class="muted" style="font-size:12px">Date: <?= e($b['created_at']) ?></div>
          </div>
          <div>
            <?php $status = $b['status']; ?>
            <?php if ($status === 'accepted'): ?><span class="badge green">Accepted</span>
            <?php elseif ($status === 'declined'): ?><span class="badge gray">Declined</span>
            <?php elseif ($status === 'canceled'): ?><span class="badge gray">Canceled</span>
            <?php elseif ($status === 'completed'): ?><span class="badge green">Completed</span>
            <?php else: ?><?= e($status) ?><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<!-- Drivers Map Modal -->
<div id="driversMapModal" class="modal" style="display:none;position:fixed;z-index:1000;left:0;top:0;width:100%;height:100%;background-color:rgba(0,0,0,.5)">
  <div class="modal-content" style="background:#fff;margin:5% auto;padding:12px 12px 16px;border:1px solid #888;width:95%;max-width:900px;border-radius:8px;position:relative">
    <button id="closeDriversMap" class="modal-close" style="position:absolute;right:12px;top:10px;background:none;border:none;font-size:24px;cursor:pointer">&times;</button>
    <h3>Nearby Drivers</h3>
    <div id="driversLeafletMap" style="height:480px;border-radius:6px;overflow:hidden;background:#e5e7eb;margin-top:.5rem"></div>
    <div id="driversMapMsg" class="muted" style="margin-top:.5rem"></div>
  </div>
</div>

<!-- Driver Location Modal (single driver tracking) -->
<div id="driverLocModal" class="modal" style="display:none; position: fixed; z-index: 1001; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
  <div class="modal-content" style="background:#fff;margin:5% auto;padding:12px 12px 16px;border:1px solid #888;width:95%;max-width:700px;border-radius:8px;position:relative">
    <button id="driverLocClose" class="modal-close" style="position:absolute;right:12px;top:10px;background:none;border:none;font-size:24px;cursor:pointer">&times;</button>
    <h3 style="margin:0">Booked Driver Location</h3>
    <div id="driverLocInfo" class="muted" style="margin:.25rem 0 .5rem"></div>
    <div id="driverLocMap" style="height:360px;border-radius:6px;overflow:hidden;background:#e5e7eb"></div>
    <div id="driverLocMsg" class="muted" style="margin-top:.5rem"></div>
  </div>
</div>

<!-- Create Booking Modal -->
<div id="bookingModal" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
  <div class="modal-content" 
     style="
        background-color: #fefefe; 
        margin: 5% auto; 
        padding: 20px; 
        border: 1px solid #888; 
        width: 90%; 
        max-width: 600px; 
        border-radius: 8px;
        
        max-height: 80vh;        /* limit height */
        overflow-y: auto;        /* scroll inside */
        display: flex;
        flex-direction: column;
     ">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
      <h3>Create Booking</h3>
      <button type="button" id="closeModal" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
    </div>
    
   <form id="bookingForm" style="display: flex; flex-direction: column; height: 100%;">
      <?= csrf_field() ?>
      <div class="grid cols-2" style="gap: 1rem;">
        <div>
          <label for="modal_pickup_barangay">Pickup Barangay</label>
          <select id="modal_pickup_barangay" name="pickup_barangay" required></select>
        </div>
        <div>
          <label for="modal_destination_barangay">Destination Barangay</label>
          <select id="modal_destination_barangay" name="destination_barangay" required></select>
        </div>
      </div>
      
      <div style="margin: 1rem 0;">
        <label for="modal_driver_select">Driver</label>
        <select id="modal_driver_select" name="driver_id">
          <option value="">Auto-assign best nearby driver</option>
        </select>
      </div>
      
      <div class="grid cols-2" style="gap: 1rem; margin: 1rem 0;">
        <div>
          <label for="modal_num_passengers">Number of Passengers</label>
          <select id="modal_num_passengers" name="num_passengers" required>
            <option value="1">1</option>
            <option value="2">2</option>
            <option value="3">3</option>
            <option value="4">4</option>
          </select>
        </div>
        <div>
          <label for="modal_cash_on_hand">Cash on Hand (₱) <span class="muted">optional</span></label>
          <input type="number" id="modal_cash_on_hand" name="cash_on_hand" step="0.01" min="0" placeholder="e.g., 100">
        </div>
      </div>

      <div id="farePreview" class="muted" style="margin: .5rem 0 1rem;">Estimated fare will be shown here.</div>

      <div id="nearbyDriversList" style="margin: 1rem 0;">
        <h4>Nearby Available Drivers</h4>
        <div id="driversContainer">
          <p class="muted">Loading nearby drivers...</p>
        </div>
      </div>
      
      <div style="margin: 1rem 0;">
        <label for="modal_passenger_note">Note (optional)</label>
        <textarea id="modal_passenger_note" name="passenger_note" rows="3" maxlength="1000" placeholder="Any special instructions..."></textarea>
      </div>
      
       <div style="display: flex; gap: 1rem; justify-content: flex-end; margin-top: 1rem;">
    <button type="button" id="cancelBooking" class="btn secondary">Cancel</button>
    <button type="submit" id="submitBooking" class="btn">Send Booking Request</button>
  </div>
    </form>
  </div>
</div>

<!-- Notifications Panel -->
<div id="notificationsPanel" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
  <div class="modal-content" style="background-color: #fefefe; margin: 5% auto; padding: 20px; border: 1px solid #888; width: 90%; max-width: 500px; border-radius: 8px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
      <h3>Notifications</h3>
      <button type="button" id="closeNotifications" style="background: none; border: none; font-size: 24px; cursor: pointer;">&times;</button>
    </div>
    
    <div id="notificationsList">
      <p class="muted">Loading notifications...</p>
    </div>
  </div>
</div>

<!-- Toast Container -->
<div id="toastContainer" style="position: fixed; top: 20px; right: 20px; z-index: 1001;"></div>

<script>
  document.addEventListener('DOMContentLoaded', function() {
    const baseUrl = '<?= e($baseUrl) ?>';
    let currentLocation = null;
    let nearbyDrivers = [];
    
    // Toast notification function
    function showToast(message, type = 'info') {
      const toast = document.createElement('div');
      toast.className = `alert ${type}`;
      toast.style.cssText = 'margin-bottom: 10px; padding: 10px 15px; border-radius: 4px; box-shadow: 0 2px 5px rgba(0,0,0,0.2);';
      toast.textContent = message;
      
      const container = document.getElementById('toastContainer');
      container.appendChild(toast);
      
      setTimeout(() => {
        toast.remove();
      }, 5000);
    }
    
    // Location sharing
    const btn = document.getElementById('btnShareLoc');
    if (btn) {
      btn.addEventListener('click', async function() {
        if (!('geolocation' in navigator)) {
          alert('Geolocation is not supported by your browser.');
          return;
        }
        const consent = confirm('Do you allow sharing your current location with the service?');
        if (!consent) return;
        
        btn.disabled = true;
        btn.textContent = 'Getting location...';
        
        navigator.geolocation.getCurrentPosition(function(pos){
          const lat = pos.coords.latitude.toFixed(7);
          const lng = pos.coords.longitude.toFixed(7);
          currentLocation = { lat: parseFloat(lat), lng: parseFloat(lng) };
          document.getElementById('loc_lat').value = lat;
          document.getElementById('loc_lng').value = lng;
          const form = document.getElementById('frmShareLocation');
          const fd = new FormData(form);
          // Prefer AJAX update; fallback to form submit if it fails
          fetch(`${baseUrl}/common/location_update.php`, {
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
            } else {
              throw new Error('Bad response');
            }
          }).catch(() => {
            form.submit();
          });
        }, function(err){
          alert('Unable to get location: ' + err.message);
          btn.disabled = false;
          btn.textContent = 'Share Current Location';
        }, {enableHighAccuracy:true, timeout:10000, maximumAge:0});
      });
    }

    // View Profile (modal) handler
    document.addEventListener('click', function(e){
      const btn = e.target.closest('.btnViewProfile');
      if (!btn) return;
      const modal = document.getElementById('driverProfileModal');
      const name = btn.getAttribute('data-name') || '';
      const age = btn.getAttribute('data-age') || '';
      const address = btn.getAttribute('data-address') || '';
      const toda = btn.getAttribute('data-toda') === '1' ? 'Yes' : 'No';
      const lat = btn.getAttribute('data-lat') || '';
      const lng = btn.getAttribute('data-lng') || '';
      const updated = btn.getAttribute('data-updated') || '';
      modal.querySelector('[data-fld="name"]').textContent = name;
      modal.querySelector('[data-fld="age"]').textContent = age || '—';
      modal.querySelector('[data-fld="address"]').textContent = address || '—';
      modal.querySelector('[data-fld="toda"]').textContent = toda;
      modal.querySelector('[data-fld="latlng"]').textContent = (lat && lng) ? (lat + ', ' + lng) : '—';
      modal.querySelector('[data-fld="updated"]').textContent = updated || '—';
      modal.style.display = 'block';
    });
    document.getElementById('closeProfileModal')?.addEventListener('click', function(){
      document.getElementById('driverProfileModal').style.display = 'none';
    });
    
    // Leaflet lazy-loader
    let leafletLoading = null;
    function loadLeaflet() {
      if (window.L && window.L.map) return Promise.resolve();
      if (leafletLoading) return leafletLoading;
      leafletLoading = new Promise((resolve, reject) => {
        // CSS
        if (!document.querySelector('link[data-leaflet]')) {
          const link = document.createElement('link');
          link.rel = 'stylesheet';
          link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
          link.integrity = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
          link.crossOrigin = '';
          link.setAttribute('data-leaflet', '1');
          document.head.appendChild(link);
        }
        // JS
        if (!document.querySelector('script[data-leaflet]')) {
          const s = document.createElement('script');
          s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
          s.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
          s.crossOrigin = '';
          s.defer = true;
          s.setAttribute('data-leaflet', '1');
          s.onload = () => resolve();
          s.onerror = () => reject(new Error('Failed to load Leaflet'));
          document.body.appendChild(s);
        } else { resolve(); }
      });
      return leafletLoading;
    }

    // Drivers map modal logic
    let driversMap = null;
    function destroyDriversMap(){ try { if (driversMap) driversMap.remove(); } catch(_) {} driversMap = null; }

    // Driver location map (single driver)
    let driverMap = null;
    let driverMarker = null;
    let passengerMarker = null;
    let driverLocTimer = null;
    function destroyDriverMap(){
      try { if (driverMap) driverMap.remove(); } catch(_) {}
      driverMap = null; driverMarker = null; passengerMarker = null;
      if (driverLocTimer) { try { clearInterval(driverLocTimer); } catch(_) {} driverLocTimer = null; }
      const msg = document.getElementById('driverLocMsg'); if (msg) msg.textContent = '';
    }

    async function openDriverLocModal(bookingId){
      const modal = document.getElementById('driverLocModal');
      const msg = document.getElementById('driverLocMsg');
      const mapDiv = document.getElementById('driverLocMap');
      const info = document.getElementById('driverLocInfo');
      destroyDriverMap();
      modal.style.display = 'block';
      msg.textContent = 'Loading map...';
      try {
        await loadLeaflet();
        // Initialize map AFTER modal visible
        driverMap = L.map(mapDiv);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(driverMap);

        // Poll booking every 3s and move markers only
        const fetchLoc = async () => {
          const url = `${baseUrl}/api/passenger/get_driver_location.php?booking_id=${encodeURIComponent(bookingId)}`;
          const res = await fetch(url, {credentials:'same-origin'});
          const ct = (res.headers.get('content-type') || '').toLowerCase();
          if (!ct.includes('application/json')) {
            const raw = await res.text();
            console.error('[DriverLoc] Non-JSON response:', raw);
            throw new Error('Server did not return JSON. Please reload and try again.');
          }
          const j = await res.json();
          if (!res.ok || !j || j.error) throw new Error(j.error || 'Failed to load booking');

          const status = (j.status || '').toUpperCase();
          const driverObj = j.driver || {};
          const passObj = j.passenger || {};
          const dName = 'Driver';
          info.textContent = `Status: ${status}`;

          // Passenger (pickup) marker
          const pLat = isFinite(passObj.lat) ? Number(passObj.lat) : null;
          const pLng = isFinite(passObj.lng) ? Number(passObj.lng) : null;
          if (pLat != null && pLng != null) {
            if (!passengerMarker) {
              const paxIcon = L.divIcon({ className: 'passenger-ico', html: '<div style="width:14px;height:14px;background:#dc2626;border:2px solid #991b1b;border-radius:50%"></div>', iconSize: [18,18], iconAnchor: [9,9] });
              passengerMarker = L.marker([pLat, pLng], { icon: paxIcon }).addTo(driverMap).bindPopup('Pickup');
            } else {
              passengerMarker.setLatLng([pLat, pLng]);
            }
          }

          // Driver marker
          const dLat = isFinite(driverObj.lat) ? Number(driverObj.lat) : null;
          const dLng = isFinite(driverObj.lng) ? Number(driverObj.lng) : null;
          if (dLat != null && dLng != null) {
            if (!driverMarker) {
              driverMarker = L.marker([dLat, dLng]).addTo(driverMap).bindPopup(dName);
            } else {
              driverMarker.setLatLng([dLat, dLng]);
            }
          }

          // Fit bounds on first render when both markers exist
          if (driverMap && driverMarker && passengerMarker && !driverMap._fitOnce) {
            const group = L.featureGroup([driverMarker, passengerMarker]);
            driverMap.fitBounds(group.getBounds(), { padding: [24,24], maxZoom: 17 });
            driverMap._fitOnce = true;
          } else if (driverMap && (driverMarker || passengerMarker) && !driverMap._fitOnce) {
            const m = driverMarker || passengerMarker;
            driverMap.setView(m.getLatLng(), 15);
            driverMap._fitOnce = true;
          }

          // Message fallback
          if (!driverMarker) {
            msg.textContent = 'Waiting for driver location...';
          } else {
            msg.textContent = '';
          }
        };

        await fetchLoc();
        driverLocTimer = setInterval(fetchLoc, 3000);
      } catch (e) {
        msg.textContent = e && e.message ? e.message : 'Failed to load map.';
      }
    }

    async function openDriversMap(){
      const modal = document.getElementById('driversMapModal');
      const mapDiv = document.getElementById('driversLeafletMap');
      const msg = document.getElementById('driversMapMsg');
      destroyDriversMap();
      modal.style.display = 'block';
      msg.textContent = 'Loading map...';
      try {
        await loadLeaflet();
        driversMap = L.map(mapDiv);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(driversMap);

        // Use stored or fresh location via existing modal logic
        let plat = currentLocation?.lat;
        let plng = currentLocation?.lng;
        const url = new URL(`${baseUrl}/common/nearby_drivers.php`, window.location.origin);
        url.searchParams.set('radius_km', '10');
        url.searchParams.set('debug', '1');
        if (plat != null && plng != null) {
          url.searchParams.set('pickup_lat', plat);
          url.searchParams.set('pickup_lng', plng);
        }
        const res = await fetch(url.toString(), {credentials:'same-origin'});
        const data = await parseJsonOrThrow(res);
        if (!data.success) throw new Error(data.error || 'Failed to load drivers');

        // Center map to passenger location if available
        const p = data.passenger_location || {};
        if (p.lat && p.lng) {
          driversMap.setView([p.lat, p.lng], 14);
          L.circleMarker([p.lat, p.lng], {radius: 7, color:'#dc2626', fillColor:'#ef4444', fillOpacity:0.8}).addTo(driversMap).bindPopup('You');
        } else {
          driversMap.setView([15.288,120.02], 12);
        }

        const markers = [];
        (data.drivers || []).forEach(d => {
          if (d && isFinite(d.lat) && isFinite(d.lng)) {
            const m = L.marker([d.lat, d.lng]).addTo(driversMap);
            const toda = d.toda_member ? 'Yes' : 'No';
            const btnHtml = `<button class=\"btn\" data-request-driver=\"${d.id}\">Request Booking</button>`;
            m.bindPopup(`<div><strong>${d.name}</strong><br>TODA: ${toda}<br>${btnHtml}</div>`);
            markers.push(m);
          }
        });
        if (markers.length > 1) {
          const group = L.featureGroup(markers);
          driversMap.fitBounds(group.getBounds(), { padding: [24,24], maxZoom: 16 });
        } else if (markers.length === 1) {
          driversMap.setView(markers[0].getLatLng(), 15);
        }

        // If drivers array lacks coordinates or empty, show a helpful note.
        if (!data.drivers || data.drivers.length === 0) {
          msg.textContent = 'No nearby drivers found.';
        } else {
          msg.textContent = `${data.drivers.length} nearby drivers within ${data.radius_km}km.`;
        }
      } catch (e) {
        msg.textContent = e && e.message ? e.message : 'Failed to load map.';
      }
    }

    document.getElementById('btnViewDriversMap').addEventListener('click', openDriversMap);
    document.getElementById('closeDriversMap').addEventListener('click', function(){
      document.getElementById('driversMapModal').style.display = 'none';
      destroyDriversMap();
    });
    document.getElementById('driverLocClose').addEventListener('click', function(){
      document.getElementById('driverLocModal').style.display = 'none';
      destroyDriverMap();
    });
    window.addEventListener('click', function(e){
      const modal = document.getElementById('driversMapModal');
      if (e.target === modal) { modal.style.display = 'none'; destroyDriversMap(); }
      const dmodal = document.getElementById('driverLocModal');
      if (e.target === dmodal) { dmodal.style.display = 'none'; destroyDriverMap(); }
    });

    // Click handler to request booking from marker popup
    document.addEventListener('click', function(e){
      const btn = e.target.closest('button[data-request-driver]');
      if (!btn) return;
      const id = btn.getAttribute('data-request-driver');
      // Open Create Booking modal and preselect driver
      document.getElementById('modal_driver_select').value = id;
      document.getElementById('driversMapModal').style.display = 'none';
      destroyDriversMap();
      btnCreateBooking.click();
    });

    // Modal functionality
    const bookingModal = document.getElementById('bookingModal');
    const btnViewBookedDriverMap = document.getElementById('btnViewBookedDriverMap');
    if (btnViewBookedDriverMap) {
      btnViewBookedDriverMap.addEventListener('click', function(){
        const bid = this.dataset.bookingId || this.getAttribute('data-booking-id');
        if (!bid) { alert('Missing booking ID. Please reload the page and try again.'); return; }
        openDriverLocModal(bid);
      });
    }
    // Fallback: global function to open driver location modal when using inline onclick
    window.viewDriverLocation = function(bid){
      const id = String(bid || '').trim();
      if (!id || isNaN(Number(id)) || Number(id) <= 0) { alert('Missing booking ID. Please reload the page and try again.'); return; }
      openDriverLocModal(id);
    };
    const notificationsPanel = document.getElementById('notificationsPanel');
    const btnCreateBooking = document.getElementById('btnCreateBooking');
    const btnPassengerReset = document.getElementById('btnPassengerReset');
    const closeModal = document.getElementById('closeModal');
    const cancelBooking = document.getElementById('cancelBooking');
    const bookingForm = document.getElementById('bookingForm');

    let nearbyPollInterval = null;
    
    // Notifications functionality
    const notificationBell = document.getElementById('notificationBell');
    const closeNotifications = document.getElementById('closeNotifications');
    const notificationCount = document.getElementById('notificationCount');
    
    // Open booking modal
    btnCreateBooking.addEventListener('click', function() {
      bookingModal.style.display = 'block';

      // Try to get fresh geolocation and persist before loading drivers
      if ('geolocation' in navigator) {
        navigator.geolocation.getCurrentPosition(async function(pos){
          const lat = pos.coords.latitude.toFixed(7);
          const lng = pos.coords.longitude.toFixed(7);
          currentLocation = { lat: parseFloat(lat), lng: parseFloat(lng) };
          try {
            const form = new FormData();
            form.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);
            form.append('lat', lat);
            form.append('lng', lng);
            await fetch(`${baseUrl}/common/location_update.php`, { method: 'POST', body: form, credentials: 'same-origin' });
          } catch(_) {}
          loadNearbyDrivers(10); // widen default radius to 10km after update
        }, function(){
          loadNearbyDrivers(10);
        }, {enableHighAccuracy:true, timeout:8000, maximumAge:300000});
      } else {
        loadNearbyDrivers(10);
      }

      // Start polling nearby list while modal is open
      if (nearbyPollInterval) clearInterval(nearbyPollInterval);
      nearbyPollInterval = setInterval(() => loadNearbyDrivers(10), 15000);
    });
    
    // Close modal functions
    closeModal.addEventListener('click', () => bookingModal.style.display = 'none');
    cancelBooking.addEventListener('click', () => bookingModal.style.display = 'none');

    // Passenger reset: attempt to cancel pending bookings and refresh nearby
        
    // Close notifications panel
    closeNotifications.addEventListener('click', () => notificationsPanel.style.display = 'none');
    
    // Open notifications panel
    notificationBell.addEventListener('click', function() {
      notificationsPanel.style.display = 'block';
      loadNotifications();
    });
    
    // Close modals when clicking outside
    window.addEventListener('click', function(event) {
      if (event.target === bookingModal) {
        bookingModal.style.display = 'none';
        if (nearbyPollInterval) { clearInterval(nearbyPollInterval); nearbyPollInterval = null; }
      }
      if (event.target === notificationsPanel) {
        notificationsPanel.style.display = 'none';
      }
    });
    
    // ESC key to close modals
    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') {
        bookingModal.style.display = 'none';
        notificationsPanel.style.display = 'none';
        if (nearbyPollInterval) { clearInterval(nearbyPollInterval); nearbyPollInterval = null; }
      }
    });
    
    // Helper: parse JSON safely
    async function parseJsonOrThrow(res) {
      const ct = (res.headers.get('content-type') || '').toLowerCase();
      if (!ct.includes('application/json')) {
        const txt = await res.text();
        throw new Error('Non-JSON response: ' + txt.slice(0, 200));
      }
      return res.json();
    }

    // Load nearby drivers
    async function loadNearbyDrivers(radius = 10) {
      const driversContainer = document.getElementById('driversContainer');
      const driverSelect = document.getElementById('modal_driver_select');
      
      try {
        // Build URL with parameters
        let url = `${baseUrl}/common/nearby_drivers.php?radius_km=${encodeURIComponent(radius)}&debug=1`;
        
        // If we have current location, pass it directly to the API
        if (currentLocation && currentLocation.lat && currentLocation.lng) {
          url += `&pickup_lat=${encodeURIComponent(currentLocation.lat)}&pickup_lng=${encodeURIComponent(currentLocation.lng)}`;
          console.log('[Nearby] Using current location:', currentLocation);
        } else {
          console.log('[Nearby] No current location available, will use stored location');
        }
        
        console.log('[Nearby] Fetching:', url);
        
        const response = await fetch(url, { credentials: 'same-origin' });
        
        // Check content type
        const contentType = (response.headers.get('content-type') || '').toLowerCase();
        if (!contentType.includes('application/json')) {
          const txt = await response.text();
          console.error('[Nearby] Non-JSON response:', txt);
          throw new Error('Server did not return JSON: ' + txt.substring(0, 200));
        }
        
        const data = await response.json();
        console.log('[Nearby] Response:', data);
        
        // Clear existing options (keep auto-assign)
        while (driverSelect.children.length > 1) {
          driverSelect.removeChild(driverSelect.lastChild);
        }
        
        // Check for API error
        if (!data.success) {
          const errorMsg = data.error || 'Failed to load nearby drivers';
          console.warn('[Nearby] API error:', errorMsg, 'meta:', data.meta || null);
          
          // Show specific error message
          if (errorMsg.includes('No location found')) {
            driversContainer.innerHTML = '<p class="muted">📍 Please click "Share Current Location" first, then try again.</p>';
          } else {
            driversContainer.innerHTML = `<p class="muted">${errorMsg}</p>`;
          }
          return;
        }
        
        const drivers = Array.isArray(data.drivers) ? data.drivers : [];
        console.log('[Nearby] Found', drivers.length, 'drivers within', data.radius_km, 'km');
        
        if (drivers.length > 0) {
          nearbyDrivers = drivers;
          
          // Populate select dropdown
          drivers.forEach(driver => {
            const option = document.createElement('option');
            option.value = driver.id;
            const dist = driver.distance_km != null ? `${driver.distance_km}km away` : '';
            option.textContent = `${driver.name} (${dist})`;
            driverSelect.appendChild(option);
          });
          
          // Show drivers list (top 5)
          driversContainer.innerHTML = drivers.slice(0, 5).map(driver => `
            <div style="padding: 10px; border: 1px solid #ddd; border-radius: 4px; margin-bottom: 10px; cursor: pointer;" onclick="selectDriver(${driver.id})">
              <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <strong>${driver.name}</strong>
                  ${driver.toda_member ? '<span class="badge green" style="margin-left: 5px;">TODA</span>' : ''}
                </div>
                <div class="muted">${driver.distance_km != null ? driver.distance_km + 'km away' : ''}</div>
              </div>
              <div class="muted" style="font-size: 12px;">${driver.address || ''}</div>
              ${driver.updated_at ? `<div class="muted" style="font-size: 11px;">Updated: ${new Date(driver.updated_at).toLocaleString()}</div>` : ''}
            </div>
          `).join('');
          
          if (drivers.length > 5) {
            driversContainer.innerHTML += `<p class="muted" style="text-align: center;">Showing top 5 of ${drivers.length} nearby drivers</p>`;
          }
        } else {
          // No drivers found - show helpful message with diagnostics
          let msg = 'No nearby drivers found within ' + data.radius_km + 'km.';
          let details = '';
          
          if (data.meta && data.meta.diagnostics) {
            const d = data.meta.diagnostics;
            console.log('[Nearby] Diagnostics:', d);

            if (d.total_drivers === 0) {
              details = '<br><small>⚠️ No drivers registered in the system.</small>';
            } else if (d.active_drivers === 0) {
              details = '<br><small>⚠️ No online drivers.</small>';
            } else if (d.online_drivers === 0) {
              details = '<br><small>⚠️ No online drivers.</small>';
            } else if (d.with_station === 0) {
              details = '<br><small>⚠️ No TODA-approved drivers online.</small>';
            } else if (d.busy_drivers >= d.online_drivers) {
              details = '<br><small>⚠️ All drivers are busy.</small>';
            } else if (data.meta.nearest_driver_km) {
              details = `<br><small>📍 Nearest driver is ${data.meta.nearest_driver_km}km away. Try increasing the search radius.</small>`;
            }
          }
          
          if (data.passenger_location) {
            console.log('[Nearby] Your location:', data.passenger_location.lat, data.passenger_location.lng);
          }
          
          driversContainer.innerHTML = `<p class="muted">${msg}${details}</p>`;
        }
      } catch (error) {
        console.error('[Nearby] Error:', error);
        driversContainer.innerHTML = '<p class="muted">Error loading nearby drivers. Check browser console for details.</p>';
      }
    }
    
    // Select driver function (global scope)
    window.selectDriver = function(driverId) {
      document.getElementById('modal_driver_select').value = driverId;
      // Highlight selected driver
      document.querySelectorAll('#driversContainer > div').forEach(div => {
        div.style.backgroundColor = '';
        div.style.borderColor = '#ddd';
      });
      event.target.closest('div').style.backgroundColor = '#e8f4fd';
      event.target.closest('div').style.borderColor = '#007cba';
    };
    
    // Handle booking form submission
    bookingForm.addEventListener('submit', async function(event) {
      event.preventDefault();
      
      const submitBtn = document.getElementById('submitBooking');
      const originalText = submitBtn.textContent;
      submitBtn.disabled = true;
      submitBtn.textContent = 'Sending...';
      
      try {
        const formData = new FormData(bookingForm);
        
        // Add current location coordinates if available
        if (currentLocation) {
          formData.append('pickup_lat', currentLocation.lat);
          formData.append('pickup_lng', currentLocation.lng);
        }
        
        const response = await fetch(`${baseUrl}/passenger/bookings_create.php`, {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin',
          body: formData
        });
        
        const data = await parseJsonOrThrow(response);
        
        if (data.success) {
          showToast(data.message || 'Booking request sent successfully!', 'success');
          bookingModal.style.display = 'none';
          bookingForm.reset();
          
          // Refresh bookings table after a short delay
          setTimeout(() => {
            window.location.reload();
          }, 2000);
        } else {
          showToast(data.error || 'Failed to create booking. Please try again.', 'error');
        }
      } catch (error) {
        console.error('Error creating booking:', error);
        showToast('Network error. Please check your connection and try again.', 'error');
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
      }
    });
    
    // Load notifications
    async function loadNotifications() {
      try {
        const response = await fetch(`${baseUrl}/common/notifications_poll.php`, { credentials: 'same-origin' });
        const data = await parseJsonOrThrow(response);
        
        const notificationsList = document.getElementById('notificationsList');
        
        if (data.success && data.items.length > 0) {
          notificationsList.innerHTML = data.items.map(notification => {
            const date = new Date(notification.created_at).toLocaleString();
            let message = '';
            let badgeClass = 'gray';
            
            switch (notification.type) {
              case 'booking.accepted':
                message = `Your booking request has been accepted!`;
                badgeClass = 'green';
                break;
              case 'booking.declined':
                message = `Your booking request has been declined.`;
                badgeClass = 'gray';
                break;
              case 'booking.request':
                message = `New booking request received.`;
                badgeClass = 'blue';
                break;
              default:
                message = `Notification: ${notification.type}`;
            }
            
            return `
              <div style="padding: 10px; border-bottom: 1px solid #eee; ${notification.is_read ? '' : 'background-color: #f8f9fa;'}">
                <div style="display: flex; justify-content: space-between; align-items: start;">
                  <div style="flex: 1;">
                    <div>${message}</div>
                    ${notification.data && notification.data.pickup_address ? `<div class="muted" style="font-size: 12px;">From: ${notification.data.pickup_address}</div>` : ''}
                    ${notification.data && notification.data.dropoff_address ? `<div class="muted" style="font-size: 12px;">To: ${notification.data.dropoff_address}</div>` : ''}
                  </div>
                  <div style="text-align: right;">
                    <span class="badge ${badgeClass}" style="font-size: 10px;">${notification.type.split('.')[1] || 'info'}</span>
                    <div class="muted" style="font-size: 11px; margin-top: 2px;">${date}</div>
                  </div>
                </div>
              </div>
            `;
          }).join('');
        } else {
          notificationsList.innerHTML = '<p class="muted">No notifications yet.</p>';
        }
      } catch (error) {
        console.error('Error loading notifications:', error);
        document.getElementById('notificationsList').innerHTML = '<p class="muted">Error loading notifications.</p>';
      }
    }
    
    // Poll for notifications every 10 seconds
    async function pollNotifications() {
      try {
        const response = await fetch(`${baseUrl}/common/notifications_poll.php`, { credentials: 'same-origin' });
        const data = await parseJsonOrThrow(response);
        
        if (data.success) {
          const count = data.unread_count;
          const badge = document.getElementById('notificationCount');
          
          if (count > 0) {
            badge.textContent = count > 99 ? '99+' : count;
            badge.style.display = 'flex';
          } else {
            badge.style.display = 'none';
          }
        }
      } catch (error) {
        console.error('Error polling notifications:', error);
      }
    }
    
    // Start polling notifications
    pollNotifications();
    setInterval(pollNotifications, 10000);
    
    // Populate barangay dropdowns and fare preview handlers
    const BARANGAYS = [
      'Poblacion', 'San Roque', 'San Isidro', 'San Jose', 'San Antonio',
      'San Nicolas', 'Santa Cruz', 'Santa Lucia', 'Santa Maria', 'San Juan'
    ];
    function populateBarangays() {
      const pick = document.getElementById('modal_pickup_barangay');
      const dest = document.getElementById('modal_destination_barangay');
      if (!pick || !dest) return;
      pick.innerHTML = '<option value="">-- Select --</option>' + BARANGAYS.map(b => `<option value="${b}">${b}</option>`).join('');
      dest.innerHTML = '<option value="">-- Select --</option>' + BARANGAYS.map(b => `<option value="${b}">${b}</option>`).join('');
    }
    function updateFarePreview(){
      const np = parseInt(document.getElementById('modal_num_passengers')?.value || '1', 10) || 1;
      const pick = document.getElementById('modal_pickup_barangay')?.value || '';
      const dest = document.getElementById('modal_destination_barangay')?.value || '';
      const el = document.getElementById('farePreview');
      // Simple placeholder estimate (base fare + passenger factor); actual fare depends on distance
      const base = 30; // base fare
      const perPassenger = 5; // small addition per passenger beyond 1
      const est = base + Math.max(0, np - 1) * perPassenger;
      if (pick && dest) {
        el.textContent = `Estimated fare (rough): ₱${est.toFixed(2)} — final fare depends on actual route.`;
      } else {
        el.textContent = 'Estimated fare will be shown here once pickup and destination are selected.';
      }
    }
    populateBarangays();
    document.getElementById('modal_num_passengers')?.addEventListener('change', updateFarePreview);
    document.getElementById('modal_pickup_barangay')?.addEventListener('change', updateFarePreview);
    document.getElementById('modal_destination_barangay')?.addEventListener('change', updateFarePreview);
    updateFarePreview();

    // Auto-fill current location on page load if geolocation is available
    if ('geolocation' in navigator) {
      navigator.geolocation.getCurrentPosition(function(pos) {
        currentLocation = { lat: pos.coords.latitude, lng: pos.coords.longitude };
      }, null, {maximumAge: 300000, timeout: 5000}); // 5 minutes cache, 5 second timeout
    }
  });
</script>

<!-- Driver Profile Modal -->
<div id="driverProfileModal" class="modal" style="display:none;position:fixed;z-index:1000;left:0;top:0;width:100%;height:100%;background-color:rgba(0,0,0,.5)">
  <div class="modal-content" style="background:#fff;margin:5% auto;padding:20px;border:1px solid #888;width:90%;max-width:520px;border-radius:8px;position:relative">
    <button id="closeProfileModal" class="modal-close" style="position:absolute;right:12px;top:10px;background:none;border:none;font-size:24px;cursor:pointer">&times;</button>
    <h3>Driver Profile</h3>
    <div style="margin-top:.5rem">
      <div><strong>Name:</strong> <span data-fld="name">—</span></div>
      <div><strong>Age:</strong> <span data-fld="age">—</span></div>
      <div><strong>Address:</strong> <span data-fld="address">—</span></div>
      <div><strong>TODA Member:</strong> <span data-fld="toda">—</span></div>
      <div><strong>Last Location:</strong> <span data-fld="latlng">—</span></div>
      <div class="muted" style="font-size:12px"><strong>Updated:</strong> <span data-fld="updated">—</span></div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
