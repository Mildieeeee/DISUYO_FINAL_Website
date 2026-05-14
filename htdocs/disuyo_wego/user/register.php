<?php
session_start();
require_once '../includes/db.php';
if (isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }

$error = ''; $success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname   = sanitize($conn, trim($_POST['fname']   ?? ''));
    $lname   = sanitize($conn, trim($_POST['lname']   ?? ''));
    $email   = sanitize($conn, trim($_POST['email']   ?? ''));
    $phone   = sanitize($conn, trim($_POST['phone']   ?? ''));
    $country = sanitize($conn, trim($_POST['country'] ?? 'Philippines'));
    $pass    = $_POST['pass']    ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if (!$fname || !$lname || !$email || !$pass) {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($pass) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($pass !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $dup = $conn->query("SELECT User_Id FROM User WHERE User_Email='$email'")->fetch_assoc();
        if ($dup) {
            $error = 'An account with that email already exists. <a href="login.php" style="color:#e11d48;font-weight:700">Sign in instead →</a>';
        } else {
            $hash = password_hash($pass, PASSWORD_BCRYPT);

            // ── Detect which optional columns exist ──────────────────
            $cols_res  = $conn->query("SHOW COLUMNS FROM User");
            $col_names = [];
            if ($cols_res) while ($c = $cols_res->fetch_assoc()) $col_names[] = $c['Field'];

            // Add missing optional columns automatically
            if (!in_array('User_Phone',   $col_names)) $conn->query("ALTER TABLE User ADD COLUMN User_Phone   VARCHAR(30)  DEFAULT NULL");
            if (!in_array('User_Country', $col_names)) $conn->query("ALTER TABLE User ADD COLUMN User_Country VARCHAR(100) DEFAULT NULL");
            if (!in_array('User_Status',  $col_names)) $conn->query("ALTER TABLE User ADD COLUMN User_Status  VARCHAR(20)  DEFAULT 'active'");
            if (!in_array('User_CreDate', $col_names)) $conn->query("ALTER TABLE User ADD COLUMN User_CreDate DATE         DEFAULT NULL");

            // Safe INSERT using only guaranteed base columns + detected ones
            $insert_cols = "User_FName, User_LName, User_Email, User_Pass";
            $insert_vals = "'$fname','$lname','$email','$hash'";

            if (in_array('User_Phone',   $col_names) || true) { $insert_cols .= ", User_Phone";   $insert_vals .= ",'$phone'"; }
            if (in_array('User_Country', $col_names) || true) { $insert_cols .= ", User_Country"; $insert_vals .= ",'$country'"; }
            if (in_array('User_Status',  $col_names) || true) { $insert_cols .= ", User_Status";  $insert_vals .= ",'active'"; }
            if (in_array('User_CreDate', $col_names) || true) { $insert_cols .= ", User_CreDate"; $insert_vals .= ",'" . date('Y-m-d') . "'"; }

            $result = $conn->query("INSERT INTO User ($insert_cols) VALUES ($insert_vals)");
            if ($result) {
                $success = true;
            } else {
                $error = 'Registration failed: ' . $conn->error;
            }
        }
    }
}

$countries = ['Philippines','Singapore','Japan','Thailand','Malaysia','Indonesia','Vietnam','South Korea','Taiwan','Hong Kong','China','India','UAE','Qatar','Australia','USA','Canada','UK','Germany','France','Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create Account – Wego</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Outfit',sans-serif;min-height:100vh;display:flex;flex-direction:column;
  background:linear-gradient(135deg,rgba(15,5,10,.65),rgba(80,10,30,.55)),
  url('https://images.unsplash.com/photo-1436491865332-7a61a109cc05?w=1600&q=80') center/cover no-repeat fixed;
  color:#0f172a}

/* ── PETALS ── */
.petal{position:fixed;pointer-events:none;width:11px;height:11px;
  background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);
  border-radius:50% 0 50% 0;opacity:.55;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.7}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

/* ── NAVBAR ── */
.navbar{background:rgba(26,2,8,.8);backdrop-filter:blur(12px);padding:0 32px;height:60px;
  display:flex;align-items:center;justify-content:space-between;
  border-bottom:1px solid rgba(225,29,72,.2);position:relative;z-index:10}
.logo{font-size:22px;font-weight:900;text-decoration:none}
.logo .pk{color:#fda4af}.logo .wh{color:#fff}.logo .dot{color:#fda4af;font-size:26px}
.nav-links{display:flex;align-items:center;gap:8px}
.nav-link{color:rgba(255,255,255,.7);text-decoration:none;font-size:14px;font-weight:600;padding:8px 14px;border-radius:8px;transition:all .15s}
.nav-link:hover{color:#fff;background:rgba(255,255,255,.08)}
.btn-login{background:transparent;color:rgba(255,255,255,.8);border:1.5px solid rgba(255,255,255,.25);border-radius:8px;padding:8px 18px;font-size:14px;font-weight:700;cursor:pointer;text-decoration:none;transition:all .15s}
.btn-login:hover{border-color:#fda4af;color:#fda4af}

/* ── PAGE ── */
.page{flex:1;display:flex;align-items:center;justify-content:center;padding:32px 24px;position:relative;z-index:1}

/* ── CARD ── */
.card{background:rgba(255,255,255,.97);border-radius:24px;width:100%;max-width:520px;
  padding:36px 36px 32px;box-shadow:0 24px 80px rgba(0,0,0,.3),0 4px 20px rgba(225,29,72,.15);
  border:1px solid rgba(255,255,255,.8)}

/* Icon */
.card-icon{width:60px;height:60px;border-radius:16px;background:linear-gradient(135deg,#e11d48,#9f1239);
  display:flex;align-items:center;justify-content:center;font-size:24px;color:#fff;
  margin-bottom:18px;box-shadow:0 6px 18px rgba(225,29,72,.35)}
.card-title{font-size:22px;font-weight:900;color:#1a0208;margin-bottom:4px}
.card-sub{font-size:13px;color:#64748b;margin-bottom:24px}

/* Steps indicator */
.steps{display:flex;align-items:center;gap:0;margin-bottom:24px;padding-bottom:20px;border-bottom:1px solid #fce7f3}
.step{display:flex;align-items:center;gap:6px;font-size:12px;font-weight:700}
.step-num{width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;flex-shrink:0}
.step.done .step-num{background:#e11d48;color:#fff}
.step.todo .step-num{background:#fce7f3;color:#be185d}
.step.done .step-label{color:#e11d48}
.step.todo .step-label{color:#94a3b8}
.step-line{flex:1;height:1px;background:#fce7f3;margin:0 8px}

/* Section label */
.sec-label{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;
  color:#e11d48;margin-bottom:10px;margin-top:16px}
.sec-label:first-of-type{margin-top:0}

/* Form grid */
.fgrid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px}
.fgrid.full{grid-template-columns:1fr}
.fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fg .req{color:#e11d48}
.inp-wrap{position:relative}
.inp-wrap i.ico{position:absolute;left:13px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:13px;pointer-events:none}
.fg input,.fg select{width:100%;padding:11px 14px 11px 38px;border:1.5px solid #fecdd3;border-radius:10px;font-size:14px;font-family:inherit;color:#0f172a;outline:none;transition:all .15s;box-sizing:border-box;background:#fff}
.fg input:focus,.fg select:focus{border-color:#e11d48;box-shadow:0 0 0 3px rgba(225,29,72,.1);background:#fff}
.fg select{appearance:none;-webkit-appearance:none}

/* Password strength */
.pw-bar{height:4px;border-radius:4px;background:#fce7f3;margin-top:6px;overflow:hidden}
.pw-fill{height:100%;border-radius:4px;transition:width .3s,background .3s;width:0}
.pw-lbl{font-size:11px;margin-top:3px;font-weight:600}
.pw-match{font-size:11px;margin-top:4px;font-weight:600;display:none}

/* Alert */
.alert{border-radius:10px;padding:12px 16px;font-size:13px;margin-bottom:16px;display:flex;align-items:flex-start;gap:10px;line-height:1.5}
.alert-err{background:#fff5f7;border:1.5px solid #fecdd3;color:#be123c}
.alert-ok{background:#f0fdf4;border:1.5px solid #bbf7d0;color:#15803d;flex-direction:column;align-items:flex-start}

/* Submit */
.btn-submit{width:100%;padding:14px;border:none;border-radius:12px;
  background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;
  font-size:15px;font-weight:700;cursor:pointer;display:flex;align-items:center;
  justify-content:center;gap:8px;font-family:inherit;transition:all .2s;
  box-shadow:0 4px 16px rgba(225,29,72,.3);margin-top:20px}
.btn-submit:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(225,29,72,.4)}
.btn-submit:disabled{opacity:.6;cursor:not-allowed;transform:none}

.login-link{text-align:center;font-size:13px;color:#64748b;margin-top:16px}
.login-link a{color:#e11d48;font-weight:700;text-decoration:none}
.login-link a:hover{text-decoration:underline}

.terms{font-size:11px;color:#94a3b8;text-align:center;margin-top:12px;line-height:1.6}

/* Success state */
.success-state{text-align:center;padding:20px 0}
.success-icon{font-size:64px;margin-bottom:16px}
.success-title{font-size:22px;font-weight:900;color:#1a0208;margin-bottom:8px}
.success-sub{font-size:14px;color:#64748b;line-height:1.7;margin-bottom:24px}
.btn-go{display:inline-flex;align-items:center;gap:8px;background:linear-gradient(135deg,#e11d48,#be123c);
  color:#fff;border:none;border-radius:12px;padding:13px 32px;font-size:15px;font-weight:700;
  cursor:pointer;text-decoration:none;transition:all .2s;box-shadow:0 4px 14px rgba(225,29,72,.3);font-family:inherit}
.btn-go:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(225,29,72,.4)}
</style>
</head>
<body>

<!-- Petals -->
<div class="petal" style="left:5%;animation-duration:9s"></div>
<div class="petal" style="left:18%;animation-duration:11s;animation-delay:2s;width:8px;height:8px"></div>
<div class="petal" style="left:35%;animation-duration:8s;animation-delay:1s;width:12px;height:12px"></div>
<div class="petal" style="left:60%;animation-duration:13s;animation-delay:.5s"></div>
<div class="petal" style="left:80%;animation-duration:10s;animation-delay:3s"></div>
<div class="petal" style="left:93%;animation-duration:8.5s;animation-delay:1.5s;width:9px;height:9px"></div>

<!-- Navbar -->
<nav class="navbar">
  <a href="index.php" class="logo"><span class="pk">W</span><span class="wh">ego</span><span class="dot">.</span></a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Home</a>
    <a href="search.php" class="nav-link">Flights</a>
    <a href="login.php" class="btn-login">Sign In</a>
  </div>
</nav>

<div class="page">
  <div class="card">

    <?php if ($success): ?>
    <!-- ── SUCCESS STATE ── -->
    <div class="success-state">
      <div class="success-icon">🌸</div>
      <div class="success-title">Welcome to Wego!</div>
      <div class="success-sub">
        Your account has been created successfully.<br>
        You can now search and book flights across the Philippines and beyond.
      </div>
      <a href="login.php" class="btn-go">
        <i class="fa-solid fa-right-to-bracket"></i> Sign In to Your Account
      </a>
      <div style="margin-top:14px">
        <a href="index.php" style="font-size:13px;color:#94a3b8;text-decoration:none">← Back to Home</a>
      </div>
    </div>

    <?php else: ?>
    <!-- ── REGISTER FORM ── -->
    <div class="card-icon">🌸</div>
    <div class="card-title">Create Your Account</div>
    <div class="card-sub">Join Wego and start booking flights today</div>

    <!-- Steps -->
    <div class="steps">
      <div class="step done"><div class="step-num">1</div><span class="step-label">Your Info</span></div>
      <div class="step-line"></div>
      <div class="step todo"><div class="step-num">2</div><span class="step-label">Login Details</span></div>
      <div class="step-line"></div>
      <div class="step todo"><div class="step-num">3</div><span class="step-label">Search & Book</span></div>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-err"><i class="fa-solid fa-circle-exclamation" style="flex-shrink:0"></i><span><?=$error?></span></div>
    <?php endif; ?>

    <form method="POST" onsubmit="return validateForm()">
      <!-- Personal Info -->
      <div class="sec-label"><i class="fa-solid fa-user" style="margin-right:4px"></i> Personal Information</div>
      <div class="fgrid">
        <div class="fg">
          <label>First Name <span class="req">*</span></label>
          <div class="inp-wrap">
            <i class="fa-solid fa-user ico"></i>
            <input type="text" name="fname" placeholder="Juan" required
              value="<?=htmlspecialchars($_POST['fname']??'')?>">
          </div>
        </div>
        <div class="fg">
          <label>Last Name <span class="req">*</span></label>
          <div class="inp-wrap">
            <i class="fa-solid fa-user ico"></i>
            <input type="text" name="lname" placeholder="Dela Cruz" required
              value="<?=htmlspecialchars($_POST['lname']??'')?>">
          </div>
        </div>
        <div class="fg">
          <label>Phone Number</label>
          <div class="inp-wrap">
            <i class="fa-solid fa-phone ico"></i>
            <input type="text" name="phone" placeholder="+63 917 123 4567"
              value="<?=htmlspecialchars($_POST['phone']??'')?>">
          </div>
        </div>
        <div class="fg">
          <label>Country</label>
          <div class="inp-wrap">
            <i class="fa-solid fa-globe ico"></i>
            <select name="country">
              <?php foreach ($countries as $c): ?>
              <option value="<?=$c?>" <?=($_POST['country']??'Philippines')===$c?'selected':''?>><?=$c?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <!-- Login Details -->
      <div class="sec-label"><i class="fa-solid fa-lock" style="margin-right:4px"></i> Login Credentials</div>
      <div class="fgrid full">
        <div class="fg">
          <label>Email Address <span class="req">*</span></label>
          <div class="inp-wrap">
            <i class="fa-solid fa-envelope ico"></i>
            <input type="email" name="email" placeholder="juan@email.com" required
              value="<?=htmlspecialchars($_POST['email']??'')?>">
          </div>
        </div>
      </div>
      <div class="fgrid">
        <div class="fg">
          <label>Password <span class="req">*</span></label>
          <div class="inp-wrap">
            <i class="fa-solid fa-lock ico"></i>
            <input type="password" name="pass" id="pw" placeholder="Min 6 characters" required
              oninput="checkStrength(this.value)">
          </div>
          <div class="pw-bar"><div class="pw-fill" id="pw-fill"></div></div>
          <div class="pw-lbl" id="pw-lbl"></div>
        </div>
        <div class="fg">
          <label>Confirm Password <span class="req">*</span></label>
          <div class="inp-wrap">
            <i class="fa-solid fa-lock ico"></i>
            <input type="password" name="confirm" id="pw2" placeholder="Repeat password" required
              oninput="checkMatch()">
          </div>
          <div class="pw-match" id="pw-match"></div>
        </div>
      </div>

      <button type="submit" class="btn-submit" id="submit-btn">
        <i class="fa-solid fa-user-plus"></i> Create My Account
      </button>
    </form>

    <div class="login-link">Already have an account? <a href="login.php">Sign in here</a></div>
    <div class="terms">By creating an account you agree to Wego's Terms of Service and Privacy Policy.</div>
    <?php endif; ?>

  </div>
</div>

<script>
function checkStrength(val) {
  let s = 0;
  if (val.length >= 6)  s++;
  if (val.length >= 10) s++;
  if (/[A-Z]/.test(val) && /[0-9]/.test(val)) s++;
  if (/[^A-Za-z0-9]/.test(val)) s++;
  const ls = [
    {w:'0%',  c:'transparent', t:''},
    {w:'25%', c:'#ef4444',     t:'Weak'},
    {w:'50%', c:'#f59e0b',     t:'Fair'},
    {w:'75%', c:'#0ea5e9',     t:'Good'},
    {w:'100%',c:'#10b981',     t:'Strong'},
  ];
  const l = ls[Math.min(s, 4)];
  const fill = document.getElementById('pw-fill');
  const lbl  = document.getElementById('pw-lbl');
  fill.style.width      = l.w;
  fill.style.background = l.c;
  lbl.textContent       = l.t;
  lbl.style.color       = l.c;
  checkMatch();
}

function checkMatch() {
  const pw   = document.getElementById('pw').value;
  const pw2  = document.getElementById('pw2').value;
  const el   = document.getElementById('pw-match');
  if (!pw2) { el.style.display = 'none'; return; }
  el.style.display = 'block';
  if (pw === pw2) {
    el.textContent  = '✅ Passwords match';
    el.style.color  = '#10b981';
  } else {
    el.textContent  = '❌ Passwords do not match';
    el.style.color  = '#ef4444';
  }
}

function validateForm() {
  const pw  = document.getElementById('pw').value;
  const pw2 = document.getElementById('pw2').value;
  if (pw !== pw2) {
    alert('Passwords do not match. Please check and try again.');
    return false;
  }
  if (pw.length < 6) {
    alert('Password must be at least 6 characters.');
    return false;
  }
  const btn = document.getElementById('submit-btn');
  btn.disabled    = true;
  btn.innerHTML   = '<i class="fa-solid fa-spinner fa-spin"></i> Creating account...';
  return true;
}
</script>
</body>
</html>