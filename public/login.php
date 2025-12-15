<?php
require_once __DIR__ . '/../includes/auth.php';
$pdo = require __DIR__ . '/../includes/db.php';

// Prevent authenticated users
redirect_if_authenticated();

$config = require __DIR__ . '/../includes/config.php';
$base = rtrim($config['base_url'], '/');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = sanitize_string($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!valid_email($email)) $errors['email'] = 'Enter a valid email';
    if ($password === '') $errors['password'] = 'Enter your password';

    $rateKey = 'login_' . ($_SERVER['REMOTE_ADDR'] ?? 'ip') . '_' . session_id();
    $rl = $config['rate_limit']['login'];

    if (!$errors) {
        if (is_rate_limited($rateKey, $rl['max_attempts'], $rl['window_seconds'])) {
            $errors['general'] = 'Too many failed attempts. Try again later.';
        } else {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if (!$user || !password_verify($password, $user['password_hash'])) {
                add_rate_attempt($rateKey);
                $errors['general'] = 'Invalid credentials';
            } else if ((int)$user['is_active'] !== 1) {
                $errors['general'] = 'Account is deactivated';
            } else {
                clear_rate_attempts($rateKey);
                // Normalize role and handle redirects with driver approval gating
                $role = strtolower(trim((string)$user['role']));

                if ($role === 'driver') {
                    $approval = (int)($user['is_approved'] ?? 0);
                    if ($approval !== 1) {
                        // Do not log in drivers that are pending or rejected
                        if ($approval === 2) {
                            $errors['general'] = 'Your registration was rejected. Please contact admin.';
                        } else {
                            $errors['general'] = 'Your account is still pending admin approval.';
                        }
                    } else {
                        // Approved driver can log in, optionally force password reset
                        login_user($user);
                        if ((int)$user['must_reset_password'] === 1) {
                            redirect($config['base_url'] . '/driver/reset_password.php');
                        } else {
                            redirect($config['base_url'] . '/driver/dashboard.php');
                        }
                    }
                } else {
                    switch ($role) {
                        case 'admin':
                            login_user($user);
                            redirect($config['base_url'] . '/admin/dashboard.php');
                            break;
                        case 'passenger':
                            login_user($user);
                            redirect($config['base_url'] . '/passenger/dashboard.php');
                            break;
                        default:
                            // Unexpected role; do not keep session
                            $errors['general'] = 'Unexpected role encountered for this account. Please contact support.';
                            break;
                    }
                }
            }
        }
    }
}


?><!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Tricycle Booking System | Login</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>

<style>
:root{
    --primary:#2563eb;
    --primary-dark:#1e40af;
    --success:#16a34a;
    --danger:#ef4444;
    --muted:#64748b;
    --border:#e5e7eb;
}

*{margin:0;padding:0;box-sizing:border-box}

body{
    font-family:Inter,'Segoe UI',sans-serif;
    background:linear-gradient(135deg,#dbeafe,#eff6ff);
    min-height:100vh;
    display:flex;
    justify-content:center;
    align-items:center;
    padding:20px;
}

/* CARD */
.card{
    background:#fff;
    width:100%;
    max-width:420px;
    border-radius:18px;
    padding:36px 30px;
    box-shadow:0 25px 50px rgba(0,0,0,.12);
}

h1{text-align:center;color:#1e40af;font-size:26px}
p{text-align:center;color:var(--muted);font-size:14px;margin:8px 0 24px}

/* FORM */
.form-group{margin-bottom:18px}
label{font-size:13px;font-weight:600}

.input-wrap{position:relative}
.input-wrap i{
    position:absolute;
    top:50%;
    left:14px;
    transform:translateY(-50%);
    color:#94a3b8;
}
.input-wrap .toggle{
    right:14px;
    left:auto;
    cursor:pointer;
}

input{
    width:100%;
    padding:14px 44px;
    border-radius:12px;
    border:1px solid var(--border);
    background:#f8fafc;
    transition:.25s;
}

input:focus{
    outline:none;
    border-color:var(--primary);
    box-shadow:0 0 0 4px rgba(37,99,235,.12);
}

.forgot{
    text-align:right;
    font-size:13px;
    margin-top:6px;
}
.forgot a{
    color:var(--primary);
    text-decoration:none;
}
.forgot a:hover{text-decoration:underline}

/* BUTTONS */
.btn{
    width:100%;
    padding:14px;
    border:none;
    border-radius:14px;
    font-weight:700;
    background:var(--primary);
    color:#fff;
    cursor:pointer;
    display:flex;
    justify-content:center;
    align-items:center;
    gap:8px;
    transition:.25s;
}

.btn:hover{
    background:var(--primary-dark);
    transform:translateY(-1px);
}

.btn:active{
    transform:translateY(0);
}

.btn.secondary{
    background:#f1f5f9;
    color:#0f172a;
    border:1px solid var(--border);
}

.btn.secondary:hover{
    background:#e5e7eb;
}

.btn + .btn{margin-top:14px}

/* MODALS */
.modal{
    position:fixed;
    inset:0;
    background:rgba(15,23,42,.55);
    display:none;
    justify-content:center;
    align-items:center;
    z-index:999;
}

.modal.active{display:flex}

.modal-box{
    position:relative;
    background:#fff;
    width:100%;
    max-width:360px;
    border-radius:16px;
    padding:26px;
    animation:fade .25s ease;
}

@keyframes fade{
    from{opacity:0;transform:scale(.95)}
    to{opacity:1;transform:none}
}

.modal-box h2{
    text-align:center;
    margin-bottom:16px;
}

/* CLOSE (X) */
.modal-close{
    position:absolute;
    top:12px;
    right:14px;
    font-size:22px;
    border:none;
    background:none;
    cursor:pointer;
    color:#64748b;
    transition:.2s;
}
.modal-close:hover{
    color:#0f172a;
    transform:scale(1.1);
}

/* OTP */
.otp-step{display:none}
.otp-step.active{display:block}

.otp-inputs{
    display:flex;
    gap:10px;
    justify-content:center;
    margin:16px 0;
}

.otp-inputs input{
    width:42px;
    padding:12px;
    text-align:center;
    font-size:18px;
}
</style>
</head>

<body>

<div class="card">
    <h1>Tricycle Booking System</h1>
    <p>Mag-login sa iyong account</p>

    <form method="post" action="" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
            <label>Email</label>
            <div class="input-wrap">
                <i class="fa-solid fa-envelope"></i>
                <input type="email" name="email" required autocomplete="username">
            </div>
        </div>

        <div class="form-group">
            <label>Password</label>
            <div class="input-wrap">
                <i class="fa-solid fa-lock"></i>
                <input type="password" id="password" name="password" required autocomplete="current-password">
                <i class="fa-solid fa-eye toggle" id="togglePassword"></i>
            </div>
            <div class="forgot">
                <a href="#" id="forgotBtn">🔐 Forgot password?</a>
            </div>
        </div>

        <button class="btn" type="submit">Mag-login</button>
    </form>

    <p class="muted">Wala ka pang account?</p>
    <button class="btn secondary" id="registerBtn">
        <i class="fa-solid fa-user-plus"></i> Magrehistro
    </button>
</div>

<!-- REGISTER MODAL -->
<div class="modal" id="registerModal">
    <div class="modal-box">
        <button class="modal-close">&times;</button>
        <h2>Piliin ang Account</h2>

        <button class="btn" onclick="window.location.href='passenger_register.php'">🚕 Pasahero</button>
        <button class="btn" onclick="window.location.href='driver_register.php'" style="background:#16a34a">🛵 Driver</button>
    </div>
</div>

<!-- OTP MODAL -->
<div class="modal" id="otpModal">
    <div class="modal-box">
        <button class="modal-close">&times;</button>
        <h2>Forgot Password</h2>

        <!-- STEP 1 -->
        <div class="otp-step active" id="stepEmail">
            <input type="email" placeholder="Ilagay ang email" style="margin-bottom:12px">
            <button class="btn" id="sendOtp">📲 Send OTP</button>
        </div>

        <!-- STEP 2 -->
        <div class="otp-step" id="stepOtp">
            <p style="text-align:center;font-size:13px;color:var(--muted)">
                Ilagay ang OTP na sinend sa email
            </p>

            <div class="otp-inputs">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
            </div>

            <button class="btn" style="background:var(--success)">
                Verify OTP
            </button>
        </div>
    </div>
</div>

<script>
/* PASSWORD TOGGLE */
togglePassword.onclick = () => {
    password.type = password.type === 'password' ? 'text' : 'password';
    togglePassword.classList.toggle('fa-eye');
    togglePassword.classList.toggle('fa-eye-slash');
};

/* OPEN MODALS */
registerBtn.onclick = () =>
    registerModal.classList.add('active');

forgotBtn.onclick = e => {
    e.preventDefault();
    otpModal.classList.add('active');
};

/* CLOSE MODALS */
document.querySelectorAll('.modal-close').forEach(btn=>{
    btn.onclick = () => btn.closest('.modal').classList.remove('active');
});

/* OTP FLOW */
sendOtp.onclick = () => {
    stepEmail.classList.remove('active');
    stepOtp.classList.add('active');
};
</script>

</body>
</html>
