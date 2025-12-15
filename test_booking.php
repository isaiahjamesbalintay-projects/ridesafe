<?php
// Test page for booking system
session_start();
$pdo = require __DIR__ . '/includes/db.php';
$config = require __DIR__ . '/includes/config.php';

// Generate CSRF token for testing
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

// Handle test actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create_driver_profile':
            $driverId = (int)$_POST['driver_id'];
            try {
                $stmt = $pdo->prepare("INSERT INTO driver_profiles (user_id, address, is_available) VALUES (?, 'Test Address', 1) ON DUPLICATE KEY UPDATE is_available = 1");
                $stmt->execute([$driverId]);
                $message = "Driver profile created/updated and set as available.";
                $messageType = 'success';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'set_driver_location':
            $driverId = (int)$_POST['driver_id'];
            $lat = (float)$_POST['lat'];
            $lng = (float)$_POST['lng'];
            try {
                $stmt = $pdo->prepare("INSERT INTO user_locations (user_id, lat, lng, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE lat = VALUES(lat), lng = VALUES(lng), updated_at = VALUES(updated_at)");
                $stmt->execute([$driverId, $lat, $lng]);
                $message = "Driver location updated.";
                $messageType = 'success';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'set_passenger_location':
            $passengerId = (int)$_POST['passenger_id'];
            $lat = (float)$_POST['lat'];
            $lng = (float)$_POST['lng'];
            try {
                $stmt = $pdo->prepare("INSERT INTO user_locations (user_id, lat, lng, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE lat = VALUES(lat), lng = VALUES(lng), updated_at = VALUES(updated_at)");
                $stmt->execute([$passengerId, $lat, $lng]);
                $message = "Passenger location updated.";
                $messageType = 'success';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
            break;
            
        case 'test_booking':
            $passengerId = (int)$_POST['passenger_id'];
            $passengerLat = (float)$_POST['passenger_lat'];
            $passengerLng = (float)$_POST['passenger_lng'];
            $maxDistance = (float)$_POST['max_distance'];
            
            // Test the Haversine query
            $sql = "SELECT u.id,
                           CONCAT(u.first_name, ' ', u.last_name) as name,
                           ul.lat,
                           ul.lng,
                           (6371 * acos(
                               LEAST(1.0,
                                   cos(radians(?)) * cos(radians(ul.lat)) * cos(radians(ul.lng) - radians(?)) + 
                                   sin(radians(?)) * sin(radians(ul.lat))
                               )
                           )) AS distance_km
                    FROM users u
                    INNER JOIN driver_profiles dp ON dp.user_id = u.id
                    INNER JOIN user_locations ul ON ul.user_id = u.id
                    WHERE u.role = 'driver' 
                      AND u.is_active = 1 
                      AND dp.is_available = 1
                      AND ul.lat IS NOT NULL 
                      AND ul.lng IS NOT NULL
                    HAVING distance_km <= ?
                    ORDER BY distance_km ASC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$passengerLat, $passengerLng, $passengerLat, $maxDistance]);
            $drivers = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (empty($drivers)) {
                $message = "No drivers found within {$maxDistance}km";
                $messageType = 'warning';
            } else {
                $message = "Found " . count($drivers) . " driver(s):<br>";
                foreach ($drivers as $d) {
                    $message .= "- {$d['name']} at " . round($d['distance_km'], 2) . "km<br>";
                }
                $messageType = 'success';
            }
            break;
    }
}

// Get current data
$drivers = $pdo->query("
    SELECT u.*, dp.is_available, ul.lat, ul.lng 
    FROM users u 
    LEFT JOIN driver_profiles dp ON u.id = dp.user_id 
    LEFT JOIN user_locations ul ON u.id = ul.user_id 
    WHERE u.role = 'driver'
")->fetchAll(PDO::FETCH_ASSOC);

$passengers = $pdo->query("
    SELECT u.*, ul.lat, ul.lng 
    FROM users u 
    LEFT JOIN user_locations ul ON u.id = ul.user_id 
    WHERE u.role = 'passenger'
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking System Test</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1, h2 {
            color: #333;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #f0f0f0;
            font-weight: bold;
        }
        .status-active { color: green; }
        .status-inactive { color: red; }
        .status-null { color: orange; }
        form {
            margin-top: 15px;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 5px;
        }
        input, select, button {
            padding: 8px;
            margin: 5px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        button {
            background: #007bff;
            color: white;
            cursor: pointer;
        }
        button:hover {
            background: #0056b3;
        }
        .message {
            padding: 10px;
            margin: 10px 0;
            border-radius: 5px;
        }
        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .message.warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        @media (max-width: 768px) {
            .grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <h1>🚗 Booking System Test & Debug</h1>
    
    <?php if ($message): ?>
        <div class="message <?= $messageType ?>"><?= $message ?></div>
    <?php endif; ?>
    
    <div class="container">
        <h2>Current System Status</h2>
        
        <div class="grid">
            <div>
                <h3>Drivers</h3>
                <table>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Active</th>
                        <th>Available</th>
                        <th>Location</th>
                    </tr>
                    <?php foreach ($drivers as $driver): ?>
                    <tr>
                        <td><?= $driver['id'] ?></td>
                        <td><?= htmlspecialchars($driver['first_name'] . ' ' . $driver['last_name']) ?></td>
                        <td class="<?= $driver['is_active'] ? 'status-active' : 'status-inactive' ?>">
                            <?= $driver['is_active'] ? '✓' : '✗' ?>
                        </td>
                        <td class="<?= $driver['is_available'] === null ? 'status-null' : ($driver['is_available'] ? 'status-active' : 'status-inactive') ?>">
                            <?= $driver['is_available'] === null ? 'No Profile' : ($driver['is_available'] ? '✓' : '✗') ?>
                        </td>
                        <td class="<?= $driver['lat'] === null ? 'status-null' : 'status-active' ?>">
                            <?= $driver['lat'] !== null ? number_format($driver['lat'], 4) . ', ' . number_format($driver['lng'], 4) : 'Not Set' ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            
            <div>
                <h3>Passengers</h3>
                <table>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Active</th>
                        <th>Location</th>
                    </tr>
                    <?php foreach ($passengers as $passenger): ?>
                    <tr>
                        <td><?= $passenger['id'] ?></td>
                        <td><?= htmlspecialchars($passenger['first_name'] . ' ' . $passenger['last_name']) ?></td>
                        <td class="<?= $passenger['is_active'] ? 'status-active' : 'status-inactive' ?>">
                            <?= $passenger['is_active'] ? '✓' : '✗' ?>
                        </td>
                        <td class="<?= $passenger['lat'] === null ? 'status-null' : 'status-active' ?>">
                            <?= $passenger['lat'] !== null ? number_format($passenger['lat'], 4) . ', ' . number_format($passenger['lng'], 4) : 'Not Set' ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
    </div>
    
    <div class="container">
        <h2>Test Actions</h2>
        
        <div class="grid">
            <div>
                <h3>1. Create/Update Driver Profile</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="create_driver_profile">
                    <select name="driver_id" required>
                        <option value="">Select Driver</option>
                        <?php foreach ($drivers as $driver): ?>
                        <option value="<?= $driver['id'] ?>"><?= htmlspecialchars($driver['first_name'] . ' ' . $driver['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Create/Update Profile</button>
                </form>
            </div>
            
            <div>
                <h3>2. Set Driver Location</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="set_driver_location">
                    <select name="driver_id" required>
                        <option value="">Select Driver</option>
                        <?php foreach ($drivers as $driver): ?>
                        <option value="<?= $driver['id'] ?>"><?= htmlspecialchars($driver['first_name'] . ' ' . $driver['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="lat" step="0.0001" placeholder="Latitude" value="15.4805" required>
                    <input type="number" name="lng" step="0.0001" placeholder="Longitude" value="120.6002" required>
                    <button type="submit">Set Location</button>
                </form>
            </div>
            
            <div>
                <h3>3. Set Passenger Location</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="set_passenger_location">
                    <select name="passenger_id" required>
                        <option value="">Select Passenger</option>
                        <?php foreach ($passengers as $passenger): ?>
                        <option value="<?= $passenger['id'] ?>"><?= htmlspecialchars($passenger['first_name'] . ' ' . $passenger['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="lat" step="0.0001" placeholder="Latitude" value="15.4805" required>
                    <input type="number" name="lng" step="0.0001" placeholder="Longitude" value="120.6002" required>
                    <button type="submit">Set Location</button>
                </form>
            </div>
            
            <div>
                <h3>4. Test Booking Query</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="test_booking">
                    <select name="passenger_id" required>
                        <option value="">Select Passenger</option>
                        <?php foreach ($passengers as $passenger): ?>
                        <option value="<?= $passenger['id'] ?>"><?= htmlspecialchars($passenger['first_name'] . ' ' . $passenger['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="passenger_lat" step="0.0001" placeholder="Test Latitude" value="15.4805" required>
                    <input type="number" name="passenger_lng" step="0.0001" placeholder="Test Longitude" value="120.6002" required>
                    <input type="number" name="max_distance" step="0.1" placeholder="Max Distance (km)" value="10" required>
                    <button type="submit">Test Query</button>
                </form>
            </div>
        </div>
    </div>
    
    <div class="container">
        <h2>Quick Actions</h2>
        <p>
            <a href="/online_tbs_bot/fix_drivers.php" target="_blank">
                <button style="background: #28a745;">Run Fix Drivers Script</button>
            </a>
            <a href="/online_tbs_bot/debug_drivers.php" target="_blank">
                <button style="background: #ffc107; color: #333;">Run Debug Script</button>
            </a>
            <a href="/online_tbs_bot/" target="_blank">
                <button style="background: #6c757d;">Back to Home</button>
            </a>
        </p>
    </div>
    
    <div class="container">
        <h2>Test Coordinates (Philippines)</h2>
        <p>Here are some sample coordinates you can use for testing:</p>
        <ul>
            <li><strong>Base Location:</strong> 15.4805, 120.6002 (Dagupan City area)</li>
            <li><strong>Nearby 1:</strong> 15.4825, 120.6012 (~0.3 km away)</li>
            <li><strong>Nearby 2:</strong> 15.4785, 120.5992 (~0.3 km away)</li>
            <li><strong>Medium 1:</strong> 15.4850, 120.6050 (~0.7 km away)</li>
            <li><strong>Medium 2:</strong> 15.4750, 120.5950 (~0.8 km away)</li>
            <li><strong>Far:</strong> 15.5000, 120.6200 (~3 km away)</li>
        </ul>
    </div>
</body>
</html>