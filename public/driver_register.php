<?php
require_once __DIR__ . '/../includes/auth.php';
$config = require __DIR__ . '/../includes/config.php';
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rehistro ng Driver</title>

<!-- FONT AWESOME -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"/>

<style>
:root{
    --primary:#2563eb;
    --primary-dark:#1e40af;
    --success:#16a34a;
    --danger:#dc2626;
    --muted:#64748b;
    --border:#e5e7eb;
    --bg:linear-gradient(135deg,#dbeafe,#eff6ff);
}

*{margin:0;padding:0;box-sizing:border-box}

body{
    font-family:Inter,'Segoe UI',system-ui,sans-serif;
    background:var(--bg);
    min-height:100vh;
    display:flex;
    justify-content:center;
    align-items:center;
    padding:20px;
}

/* CARD */
.card{
    width:100%;
    max-width:780px;
    background:rgba(255,255,255,.95);
    backdrop-filter:blur(12px);
    border-radius:22px;
    box-shadow:0 30px 60px rgba(0,0,0,.12);
    padding:36px 34px;
}

h1{
    text-align:center;
    font-size:28px;
    color:var(--primary-dark);
}

.desc{
    text-align:center;
    font-size:14px;
    color:var(--muted);
    margin:10px 0 30px;
}

/* FORM GRID */
form{
    display:grid;
    grid-template-columns:repeat(12,1fr);
    gap:18px;
}

.col-12{grid-column:span 12}
.col-6{grid-column:span 6}
.col-4{grid-column:span 4}
.col-3{grid-column:span 3}
.col-2{grid-column:span 2}
.col-8{grid-column:span 8}

@media(max-width:768px){
    .col-6,.col-4,.col-3,.col-2,.col-8{grid-column:span 12}
}

/* LABEL */
label{
    font-size:13px;
    font-weight:600;
    margin-bottom:6px;
    display:block;
}

/* INPUT WITH ICON */
.input-wrap{
    position:relative;
}

.input-wrap i{
    position:absolute;
    top:50%;
    left:14px;
    transform:translateY(-50%);
    color:#94a3b8;
}

.input-wrap .toggle{
    left:auto;
    right:14px;
    cursor:pointer;
}

input,select{
    width:100%;
    padding:14px 44px;
    border-radius:14px;
    border:1px solid var(--border);
    background:#f8fafc;
    font-size:14px;
    transition:.25s;
}

input:focus,select:focus{
    outline:none;
    border-color:var(--primary);
    box-shadow:0 0 0 4px rgba(37,99,235,.12);
}

/* ⭐ AGE FIX */
.age-input{
    padding-left:14px !important;
    text-align:center;
    font-weight:800;
    background:#eef2ff;
    color:#1e40af;
}

/* INLINE PHONE */
.row-inline{
    display:flex;
    gap:10px;
}

.prefix{
    background:#f1f5f9;
    border:1px solid var(--border);
    border-radius:14px;
    padding:14px 12px;
    font-size:14px;
}

/* FILE UPLOAD */
.file-box{
    border:2px dashed var(--border);
    border-radius:16px;
    padding:20px;
    background:#f8fafc;
    text-align:center;
}

.file-box input{
    padding:0;
    border:none;
    background:none;
}

/* TEXT */
.note{
    font-size:13px;
    color:var(--muted);
    margin-top:6px;
}

/* BUTTON */
.btn{
    width:100%;
    padding:16px;
    border:none;
    border-radius:18px;
    font-size:16px;
    font-weight:800;
    background:var(--primary);
    color:#fff;
    cursor:pointer;
}

.btn:hover{background:var(--primary-dark)}

.footer{
    text-align:center;
    font-size:13px;
    margin-top:14px;
}
.footer a{
    color:var(--primary);
    font-weight:600;
    text-decoration:none;
}
</style>
</head>

<body>

<div class="card">
<h1>🛵 Rehistro ng Driver</h1>
<p class="desc">Punan ang lahat ng detalye nang tama.</p>

 <form method="post" action="driver_register_process.php" enctype="multipart/form-data" id="driverForm" novalidate>
<?= csrf_field() ?>

<!-- NAME -->
<div class="col-4">
<label>Apelyido</label>
<div class="input-wrap"><i class="fa-solid fa-user"></i><input name="last_name" required></div>
</div>

<div class="col-4">
<label>Unang Pangalan</label>
<div class="input-wrap"><i class="fa-solid fa-user"></i><input name="first_name" required></div>
</div>

<div class="col-4">
<label>Gitnang Pangalan</label>
<div class="input-wrap"><i class="fa-solid fa-user"></i><input name="middle_name" required></div>
</div>

<!-- BIRTHDAY & AGE -->
<div class="col-4">
<label>Birthday</label>
<div class="input-wrap">
<i class="fa-solid fa-cake-candles"></i>
<input type="date" id="birthday" name="birthday" required>
</div>
</div>

<div class="col-2">
<label>Edad</label>
<input type="text" id="age" class="age-input" readonly placeholder="--">
</div>

<div class="col-6">
<label>Kasarian</label>
<div class="input-wrap">
<i class="fa-solid fa-venus-mars"></i>
<select name="gender" required>
<option value="">Pumili</option>
<option>Lalaki</option>
<option>Babae</option>
<option>Ayaw Ibigay</option>
</select>
</div>
</div>

<!-- ADDRESS -->
<div class="col-12">
<label>Barangay</label>
<div class="input-wrap">
<i class="fa-solid fa-location-dot"></i>
<select name="address" required>
<option value="">Pumili ng Barangay</option>
<?php for($i=1;$i<=10;$i++): ?>
<option>Barangay <?= $i ?></option>
<?php endfor; ?>
</select>
</div>
</div>

<!-- CONTACT -->
<div class="col-6">
<label>Email</label>
<div class="input-wrap">
<i class="fa-solid fa-envelope"></i>
<input type="email" name="email" required>
</div>
</div>

<div class="col-6">
<label>Numero ng Telepono</label>
<div class="row-inline">
<div class="prefix">+63</div>
<div class="input-wrap" style="flex:1">
<i class="fa-solid fa-phone"></i>
<input type="tel" id="phone" name="phone" maxlength="10" placeholder="9123456789" required>
</div>
</div>
</div>

<!-- DRIVER INFO -->
<div class="col-6">
<label>Plate Number</label>
<div class="input-wrap">
<i class="fa-solid fa-id-card"></i>
<input name="plate_number" required>
</div>
</div>

<div class="col-6">
<label>Station</label>
<div class="input-wrap">
<i class="fa-solid fa-building"></i>
<select name="station" required>
<option value="">Pumili</option>
<?php for($i=1;$i<=10;$i++): ?>
<option value="<?= $i ?>">Station <?= $i ?></option>
<?php endfor; ?>
</select>
</div>
</div>

<!-- FILES -->
<div class="col-6">
<label>TODA Certificate</label>
<div class="file-box">
<input type="file" name="toda_certificate" accept="image/jpeg,image/png,application/pdf" required>
</div>
</div>

<div class="col-6">
<label>Larawan</label>
<div class="file-box">
<input type="file" name="profile_picture" accept="image/jpeg,image/png" required>
</div>
</div>

<!-- PASSWORD -->
<div class="col-6">
<label>Password</label>
<div class="input-wrap">
<i class="fa-solid fa-lock"></i>
<input type="password" id="password" name="password" required>
</div>
</div>

<div class="col-6">
<label>Kumpirmahin ang Password</label>
<div class="input-wrap">
<i class="fa-solid fa-lock"></i>
<input type="password" id="confirm_password" name="confirm_password" required>
</div>
</div>

<!-- SUBMIT -->
<div class="col-12">
<button class="btn">Isumite ang Rehistro</button>
<p class="note">Sa pagpasa, sumasang-ayon ka sa aming tuntunin.</p>
</div>

<div class="col-12 footer">
May account na? <a href="login.php">Mag-login dito</a>
</div>

</form>
</div>

<script>
// ✅ AGE AUTO COMPUTE (FIXED)
const bday = document.getElementById('birthday');
const age = document.getElementById('age');

bday.addEventListener('input', () => {
    if (!bday.value) {
        age.value = '';
        return;
    }

    const dob = new Date(bday.value);
    const today = new Date();

    let years = today.getFullYear() - dob.getFullYear();
    const m = today.getMonth() - dob.getMonth();

    if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) {
        years--;
    }

    age.value = years >= 0 ? years : '';
});

// Phone digits only
document.getElementById('phone').addEventListener('input', e => {
    e.target.value = e.target.value.replace(/\D/g,'').slice(0,10);
});

// Password match
document.getElementById('driverForm').addEventListener('submit', e => {
    if (password.value !== confirm_password.value) {
        e.preventDefault();
        alert('Hindi tugma ang password.');
    }
});
</script>

</body>
</html>
