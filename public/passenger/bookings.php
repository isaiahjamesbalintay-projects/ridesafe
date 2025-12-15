<?php
require_once __DIR__ . '/../../includes/auth.php';
require_role(['passenger']);
$pdo = require __DIR__ . '/../../includes/db.php';
$config = require __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/header.php';

$user = current_user();
$uid = (int)$user['id'];
$csrf = csrf_token();

// Pagination
$perPage = 10; // minimum 5; 10 is fine
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

// Tabs: pending | completed | canceled (default: completed)
$tab = strtolower(trim((string)($_GET['tab'] ?? 'completed')));
$validTabs = ['pending','completed','canceled'];
if (!in_array($tab, $validTabs, true)) { $tab = 'completed'; }

$statusWhere = '';
$statusParams = [];
if ($tab === 'pending') { $statusWhere = "AND b.status = 'pending'"; }
elseif ($tab === 'completed') { $statusWhere = "AND b.status = 'completed'"; }
elseif ($tab === 'canceled') { $statusWhere = "AND b.status = 'canceled'"; }

// Count total for the tab
$sqlCount = "SELECT COUNT(*) FROM bookings b WHERE b.passenger_id = ? $statusWhere";
$stmt = $pdo->prepare($sqlCount);
$stmt->execute([$uid]);
$total = (int)$stmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

// Fetch page ordered latest first (include pickup/dropoff + coords)
$sql = "SELECT b.id, b.status, b.created_at, b.updated_at,
               b.pickup_barangay, b.destination_barangay,
               b.pickup_lat, b.pickup_lng, b.dropoff_lat, b.dropoff_lng,
               d.first_name AS driver_first, d.last_name AS driver_last
        FROM bookings b
        INNER JOIN users d ON d.id = b.driver_id
        WHERE b.passenger_id = ? $statusWhere
        ORDER BY b.created_at DESC
        LIMIT ? OFFSET ?";
$stmt = $pdo->prepare($sql);
$stmt->bindValue(1, $uid, PDO::PARAM_INT);
$stmt->bindValue(2, $perPage, PDO::PARAM_INT);
$stmt->bindValue(3, $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

// Ratings are now fetched via the API on the client-side to prevent JSON-breaking output.
$ratingsByBooking = []; // This is no longer used but kept to avoid breaking other parts of the template if referenced.

$baseUrl = $config['base_url'];
?>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
    <h2>My Bookings</h2>
  </div>
  <div style="margin-bottom:.5rem; display:flex; gap:.5rem; flex-wrap:wrap">
    <?php
      $tabs = [
        'pending' => 'Pending',
        'completed' => 'Completed',
        'canceled' => 'Cancelled'
      ];
      foreach ($tabs as $key => $label) {
        $q = $_GET; $q['tab'] = $key; unset($q['page']);
        $href = $baseUrl . '/passenger/bookings.php?' . http_build_query($q);
        $cls = 'btn' . ($tab === $key ? '' : ' secondary');
        echo '<a class="' . e($cls) . '" href="' . e($href) . '">' . e($label) . '</a>';
      }
    ?>
  </div>
  <?php if (!$rows): ?>
    <p class="muted">No past bookings found.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Driver</th>
          <th>Pickup</th>
          <th>Dropoff</th>
          <th>Fare</th>
          <th>Distance</th>
          <th>Status</th>
          <th>Created</th>
          <th>Rate</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $b): ?>
        <?php
          $distanceKm = null; $dist = '—'; $fare = '—';
          if ($b['pickup_lat'] !== null && $b['pickup_lng'] !== null && $b['dropoff_lat'] !== null && $b['dropoff_lng'] !== null) {
            $R = 6371; // km
            $dLat = deg2rad((float)$b['dropoff_lat'] - (float)$b['pickup_lat']);
            $dLon = deg2rad((float)$b['dropoff_lng'] - (float)$b['pickup_lng']);
            $a = sin($dLat/2) * sin($dLat/2) + cos(deg2rad((float)$b['pickup_lat'])) * cos(deg2rad((float)$b['dropoff_lat'])) * sin($dLon/2) * sin($dLon/2);
            $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
            $distanceKm = $R * $c;
            $dist = number_format($distanceKm, 2) . ' km';
            $fareVal = 30 + (10 * $distanceKm);
            $fare = '₱' . number_format($fareVal, 2);
          }
          $driverName = trim(($b['driver_first'] ?? '') . ' ' . ($b['driver_last'] ?? ''));
        ?>
        <tr>
          <td>#<?= (int)$b['id'] ?></td>
          <td><?= e($driverName) ?></td>
          <td><?= e($b['pickup_barangay'] ?? '') ?></td>
          <td><?= e($b['destination_barangay'] ?? '') ?></td>
          <td><?= e($fare) ?></td>
          <td><?= e($dist) ?></td>
          <td>
            <?php $status = $b['status']; ?>
            <?php if ($status === 'pending'): ?><span class="badge">Pending</span>
            <?php elseif ($status === 'accepted'): ?><span class="badge green">Accepted</span>
            <?php elseif ($status === 'canceled'): ?><span class="badge gray">Cancelled</span>
            <?php elseif ($status === 'completed'): ?><span class="badge green">Completed</span>
            <?php else: ?><?= e($status) ?><?php endif; ?>
          </td>
          <td><?= e($b['created_at']) ?></td>
          <td>
            <?php if ($b['status'] === 'completed'): ?>
              <div class="rating-cell" data-booking-id="<?= (int)$b['id'] ?>">
                <span class="muted" style="font-size:11px">Loading...</span>
              </div>
            <?php else: ?>
              —
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <div class="grid cols-2">
      <div class="muted">Page <?= (int)$page ?> of <?= (int)$totalPages ?> (<?= (int)$total ?> records)</div>
      <div style="text-align:right">
        <?php
          $q = $_GET;
          if ($page > 1) {
            $q['page'] = $page - 1;
            echo '<a class="btn secondary" href="' . e($baseUrl . '/passenger/bookings.php?' . http_build_query($q)) . '">Previous</a> ';
          }
          if ($page < $totalPages) {
            $q['page'] = $page + 1;
            echo '<a class="btn" href="' . e($baseUrl . '/passenger/bookings.php?' . http_build_query($q)) . '">Next</a>';
          }
        ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<!-- Rating Modal -->
<div id="ratingModal" class="modal" style="display:none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
  <div class="modal-content" style="background-color: #fefefe; margin: 5% auto; padding: 20px; border: 1px solid #888; width: 90%; max-width: 480px; border-radius: 8px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
      <h3 style="margin:0">Rate Driver</h3>
      <button type="button" id="rateClose" class="text-2xl" style="background:none;border:none;cursor:pointer">&times;</button>
    </div>
    <form id="rateForm" class="grid" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <input type="hidden" name="booking_id" id="rate_booking_id">
      <div>
        <label>Rating *</label>
        <div id="rateStars" class="stars" role="radiogroup" aria-label="Rating">
          <button type="button" data-val="1" aria-label="1 star">☆</button>
          <button type="button" data-val="2" aria-label="2 stars">☆</button>
          <button type="button" data-val="3" aria-label="3 stars">☆</button>
          <button type="button" data-val="4" aria-label="4 stars">☆</button>
          <button type="button" data-val="5" aria-label="5 stars">☆</button>
        </div>
        <input type="hidden" name="rating" id="rate_value" required>
      </div>
      <div>
        <label>Comment (optional)</label>
        <textarea name="comment" id="rate_comment" rows="3" maxlength="2000" placeholder="Share something about your ride"></textarea>
      </div>
      <div>
        <button class="btn" type="submit">Submit Rating</button>
      </div>
      <div class="muted" id="rateInfo"></div>
    </form>
  </div>
</div>

<script>
  // --- Start of new rating script ---
  (function() {
    const baseUrl = <?= json_encode($baseUrl) ?>;
    const csrfToken = <?= json_encode($csrf) ?>;

    // --- Helper functions ---
    function openRateModal(bookingId) {
      const modal = document.getElementById('ratingModal');
      document.getElementById('rate_booking_id').value = bookingId;
      document.getElementById('rate_value').value = '';
      document.getElementById('rate_comment').value = '';
      document.getElementById('rateInfo').textContent = '';
      setStars(0); // Reset stars
      modal.style.display = 'block';
    }

    function closeRateModal() {
      document.getElementById('ratingModal').style.display = 'none';
    }

    function setStars(n) {
      const buttons = document.querySelectorAll('#rateStars button');
      buttons.forEach((btn, idx) => {
        btn.textContent = idx < n ? '★' : '☆';
      });
    }
    
    function escapeHtml(s) {
      return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;',' > ':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    // --- API call functions ---
    async function fetchRating(bookingId) {
      const res = await fetch(`${baseUrl}/api/passenger/ratings.php?booking_id=${encodeURIComponent(bookingId)}`, {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
      });

      if (res.status === 404) return null; // No rating found, which is a valid state

      const ct = (res.headers.get('content-type') || '').toLowerCase();
      if (!ct.includes('application/json')) {
        const raw = await res.text();
        console.error('[Rating] Non-JSON response on fetch:', raw);
        throw new Error('Server did not return JSON.');
      }

      const j = await res.json();
      if (!res.ok || !j.ok) {
        console.error('[Rating] API error on fetch:', j);
        throw new Error(j.message || 'Failed to fetch rating.');
      }
      return j.data;
    }

    async function submitRating(bookingId, rating, comment) {
      const res = await fetch(`${baseUrl}/api/passenger/ratings.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify({
          csrf_token: csrfToken,
          booking_id: bookingId,
          rating: rating,
          comment: comment
        })
      });

      const ct = (res.headers.get('content-type') || '').toLowerCase();
      if (!ct.includes('application/json')) {
        const raw = await res.text();
        console.error('[Rating] Non-JSON response on submit:', raw);
        throw new Error('Server did not return JSON.');
      }

      const j = await res.json();
      if (!res.ok || !j.ok) {
        console.error('[Rating] API error on submit:', j);
        throw new Error(j.message || 'Failed to submit rating.');
      }
      return j;
    }

    // --- Main logic ---
    async function initializeRatingCell(cell) {
      const bookingId = cell.dataset.bookingId;
      if (!bookingId) return;

      try {
        const rating = await fetchRating(bookingId);
        if (rating) {
          // Already rated: display stars and comment
          const starsFilled = '★'.repeat(Math.min(5, Math.max(0, rating.rating || 0)));
          const starsEmpty = '☆'.repeat(5 - starsFilled.length);
          let html = `<span class="badge" title="Your rating">${starsFilled}${starsEmpty}</span>`;
          if (rating.comment) {
            html += `<br><span class="muted" style="font-size:11px">“${escapeHtml(rating.comment)}”</span>`;
          }
          cell.innerHTML = html;
        } else {
          // Not rated yet: display button
          cell.innerHTML = `<button class="btn" type="button" data-rate="${bookingId}">Rate Driver</button>`;
        }
      } catch (e) {
        cell.innerHTML = `<span class="muted error" style="font-size:11px">${e.message}</span>`;
      }
    }

    document.addEventListener('DOMContentLoaded', function() {
      // Initialize all rating cells on page load
      document.querySelectorAll('.rating-cell').forEach(initializeRatingCell);

      // Event delegation for "Rate Driver" buttons
      document.querySelector('.table tbody').addEventListener('click', function(e) {
        const btn = e.target.closest('button[data-rate]');
        if (btn) {
          openRateModal(btn.dataset.rate);
        }
      });

      // Modal close events
      document.getElementById('rateClose').addEventListener('click', closeRateModal);
      window.addEventListener('click', function(e) {
        if (e.target === document.getElementById('ratingModal')) {
          closeRateModal();
        }
      });

      // Star rating click handler
      document.querySelectorAll('#rateStars button').forEach(btn => {
        btn.addEventListener('click', function() {
          const n = parseInt(this.dataset.val, 10);
          document.getElementById('rate_value').value = String(n);
          setStars(n);
        });
      });

      // Form submission handler
      document.getElementById('rateForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        const form = e.target;
        const infoEl = document.getElementById('rateInfo');
        const submitBtn = form.querySelector('button[type="submit"]');
        
        const rating = parseInt(document.getElementById('rate_value').value || '0', 10);
        if (!rating || rating < 1 || rating > 5) {
          infoEl.textContent = 'Please select a rating from 1 to 5 stars.';
          infoEl.className = 'muted error';
          return;
        }

        const bookingId = document.getElementById('rate_booking_id').value;
        const comment = document.getElementById('rate_comment').value;
        
        submitBtn.disabled = true;
        infoEl.textContent = 'Submitting...';
        infoEl.className = 'muted';

        try {
          await submitRating(bookingId, rating, comment);
          alert('Thanks for your rating!');
          window.location.reload(); // Reload to show the new rating
        } catch (err) {
          infoEl.textContent = err.message || 'Failed to submit rating. Please try again.';
          infoEl.className = 'muted error';
        } finally {
          submitBtn.disabled = false;
        }
      });
    });
  })();
  // --- End of new rating script ---
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
