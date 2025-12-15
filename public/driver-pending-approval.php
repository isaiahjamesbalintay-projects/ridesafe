<?php
require_once __DIR__ . '/../includes/auth.php';
$config = require __DIR__ . '/../includes/config.php';
$base = rtrim($config['base_url'], '/');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Driver Pending Approval</title>
<style>
:root {
  --bg: #f8fafc;
  --card: #ffffff;
  --primary: #2563eb;
  --muted: #6b7280;
}
* { box-sizing: border-box; }
body { margin:0; font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; background: var(--bg); min-height: 100vh; display: grid; place-items: center; padding: 24px; }
.card { background: var(--card); max-width: 640px; width: 100%; border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,0.08); padding: 28px; text-align: center; }
.h1 { font-size: 22px; margin: 0 0 8px; color: #0f172a; }
.p { color: var(--muted); margin: 6px 0; }
.btn { display:inline-block; margin-top:16px; background: var(--primary); color:#fff; text-decoration:none; padding: 12px 18px; border-radius: 10px; font-weight: 600; }
</style>
</head>
<body>
  <div class="card">
    <h1 class="h1">Your driver account has been created.</h1>
    <p class="p">Please wait for admin approval before you can log in.</p>
    <p class="p">An administrator will review your details (TODA certificate and profile) shortly. You'll be able to access the driver dashboard once approved.</p>
    <a class="btn" href="<?= $base ?>/login.php">Back to Login</a>
  </div>
</body>
</html>
