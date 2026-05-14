<?php
session_start();
require_once '../includes/db.php';
if (isset($_SESSION['provider_id'])) { header('Location: provider_view.php'); exit; }

$error = ''; $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = sanitize($conn, $_POST['name']    ?? '');
    $email   = sanitize($conn, $_POST['email']   ?? '');
    $phone   = sanitize($conn, $_POST['phone']   ?? '');
    $country = sanitize($conn, $_POST['country'] ?? 'Philippines');
    $type    = 'Airline'; // always Airline
    $pass    = $_POST['pass']  ?? '';
    $pass2   = $_POST['pass2'] ?? '';

    if (!$name || !$email || !$pass) {
        $error = 'Please fill in all required fields.';
    } elseif ($pass !== $pass2) {
        $error = 'Passwords do not match.';
    } elseif (strlen($pass) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        $chk = $conn->query("SELECT TProv_Id FROM travel_provider WHERE TProv_Email='$email' LIMIT 1");
        if ($chk && $chk->num_rows > 0) {
            $error = 'Email already registered.';
        } else {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $conn->query("INSERT INTO travel_provider (TProv_Name, TProv_Email, TProv_Pass, TProv_Phone, TProv_Country, TProv_Type, TProv_Status)
                          VALUES ('$name','$email','$hash','$phone','$country','$type','pending')");
            $success = "Registration submitted! Your account is pending Super Admin approval.";
        }
    }
}

$countries = ['Philippines','Singapore','Japan','Thailand','Malaysia','UAE','Australia','USA','UK','South Korea','Vietnam','Indonesia','Taiwan','Qatar','India','China','Germany','France','Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Provider Sign Up – Wego</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Outfit',sans-serif;min-height:100vh;display:flex;
  background:linear-gradient(135deg,rgba(15,5,10,.6),rgba(80,10,30,.5)),
  url('https://images.unsplash.com/photo-1522383225653-ed111181a951?w=1600&q=85') center/cover no-repeat fixed;
}
.petal{position:fixed;pointer-events:none;width:12px;height:12px;
  background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);
  border-radius:50% 0 50% 0;opacity:.7;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.8}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

.page{display:flex;min-height:100vh;width:100%;position:relative;z-index:1}

/* Left panel */
.left-panel{width:420px;flex-shrink:0;background:linear-gradient(160deg,#1a0208 0%,#3d0818 50%,#1a0208 100%);
  display:flex;flex-direction:column;justify-content:space-between;padding:40px 40px 36px;position:relative;overflow:hidden}
.left-panel::before{content:'';position:absolute;top:-80px;right:-80px;width:300px;height:300px;border-radius:50%;background:rgba(225,29,72,.12)}
.left-panel::after{content:'';position:absolute;bottom:-60px;left:-40px;width:250px;height:250px;border-radius:50%;background:rgba(225,29,72,.08)}
.lp-logo{font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;position:relative;z-index:1}
.lp-logo .w-pink{color:#fda4af}.lp-logo .w-dark{color:#fff}.lp-logo .w-dot{color:#fda4af;font-size:34px}
.lp-tagline{font-size:24px;font-weight:800;color:#fff;line-height:1.3;margin-bottom:10px;position:relative;z-index:1}
.lp-sub{font-size:14px;color:rgba(255,255,255,.55);line-height:1.7;position:relative;z-index:1}
.lp-features{position:relative;z-index:1;margin-top:32px}
.lp-feature{display:flex;align-items:flex-start;gap:14px;margin-bottom:20px}
.lp-feat-icon{width:42px;height:42px;border-radius:12px;background:rgba(225,29,72,.2);border:1px solid rgba(225,29,72,.3);display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
.lp-feat-title{font-size:14px;font-weight:700;color:#fff;margin-bottom:3px}
.lp-feat-desc{font-size:12px;color:rgba(255,255,255,.45);line-height:1.5}
.lp-back{position:relative;z-index:1}
.lp-back a{color:rgba(255,255,255,.5);font-size:13px;text-decoration:none;display:flex;align-items:center;gap:6px;transition:color .15s}
.lp-back a:hover{color:#fda4af}

/* Right panel */
.right-panel{flex:1;display:flex;align-items:center;justify-content:center;padding:40px 32px}
.form-card{background:rgba(255,255,255,.97);border-radius:20px;padding:36px 36px 32px;width:100%;max-width:520px;box-shadow:0 24px 80px rgba(0,0,0,.3);border:1px solid rgba(255,255,255,.8)}

/* Tabs */
.tab-switcher{display:flex;background:#f8fafc;border-radius:10px;padding:4px;margin-bottom:28px;gap:4px}
.tab-btn{flex:1;padding:9px;border-radius:8px;text-align:center;font-size:13px;font-weight:700;cursor:pointer;border:none;background:transparent;color:#64748b;transition:all .2s;font-family:inherit}
.tab-btn.active{background:#fff;color:#e11d48;box-shadow:0 2px 8px rgba(225,29,72,.12)}
.tab-btn a{color:inherit;text-decoration:none}

.form-title{font-size:22px;font-weight:900;color:#1a0a0e;margin-bottom:4px}
.form-sub{font-size:13px;color:#64748b;margin-bottom:24px}

.alert{border-radius:10px;padding:12px 16px;font-size:13px;margin-bottom:18px;display:flex;align-items:flex-start;gap:10px;line-height:1.5}
.alert-error{background:#fff5f7;border:1.5px solid #fecdd3;color:#be123c}
.alert i{flex-shrink:0;margin-top:1px}

.pending-banner{background:linear-gradient(135deg,#fff7ed,#fef3c7);border:1.5px solid #fcd34d;border-radius:14px;padding:20px;text-align:center;margin-bottom:20px}
.pending-icon{font-size:40px;margin-bottom:10px}
.pending-title{font-size:18px;font-weight:800;color:#92400e;margin-bottom:6px}
.pending-msg{font-size:13px;color:#78350f;line-height:1.6}

.section-label{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:10px;margin-top:16px}
.section-label:first-of-type{margin-top:0}

.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px}
.form-grid.full{grid-template-columns:1fr}
.fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fg input,.fg select{width:100%;padding:11px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;font-family:inherit;color:#1a0a0e;outline:none;transition:border .15s;box-sizing:border-box;background:#fff}
.fg input:focus,.fg select:focus{border-color:#e11d48;box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.fg input[readonly]{background:#fdf2f8;color:#be185d;font-weight:700;cursor:not-allowed;border-color:#fecdd3}

.strength-bar{height:4px;border-radius:2px;background:#e2e8f0;margin-top:5px;overflow:hidden}
.strength-fill{height:100%;border-radius:2px;transition:all .3s;width:0}
.strength-label{font-size:11px;margin-top:3px;font-weight:600}

.btn-submit{width:100%;padding:14px;border:none;border-radius:12px;background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;font-size:15px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;font-family:inherit;transition:all .2s;box-shadow:0 4px 16px rgba(225,29,72,.3);margin-top:20px}
.btn-submit:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(225,29,72,.4)}
.login-link{text-align:center;font-size:13px;color:#64748b;margin-top:16px}
.login-link a{color:#e11d48;font-weight:700;text-decoration:none}
.login-link a:hover{text-decoration:underline}
.notice{background:#fff5f7;border:1px solid #fecdd3;border-radius:10px;padding:12px 14px;font-size:12px;color:#9f1239;display:flex;align-items:flex-start;gap:8px;margin-top:16px;line-height:1.5}
.notice i{flex-shrink:0;margin-top:1px}
</style>
</head>
<body>

<div class="petal" style="left:5%;animation-duration:8s"></div>
<div class="petal" style="left:18%;animation-duration:10s;animation-delay:1s;width:9px;height:9px"></div>
<div class="petal" style="left:35%;animation-duration:7s;animation-delay:2s"></div>
<div class="petal" style="left:55%;animation-duration:11s;animation-delay:.5s;width:11px;height:11px"></div>
<div class="petal" style="left:72%;animation-duration:9s;animation-delay:3s;width:8px;height:8px"></div>
<div class="petal" style="left:88%;animation-duration:8s;animation-delay:1.5s"></div>

<div class="page">
  <!-- LEFT PANEL -->
  <div class="left-panel">
    <div>
      <div class="lp-logo" style="margin-bottom:36px">
        <span class="w-pink">W</span><span class="w-dark">ego</span><span class="w-dot">.</span>
      </div>
      <div class="lp-tagline">Grow your airline<br>with Wego.</div>
      <div class="lp-sub">Join the Philippines #1 flight booking platform. Reach millions of travelers and manage your operations in one place.</div>
      <div class="lp-features">
        <div class="lp-feature"><div class="lp-feat-icon">✈️</div><div><div class="lp-feat-title">Manage Your Flights</div><div class="lp-feat-desc">Add, edit and schedule flights with real-time seat management.</div></div></div>
        <div class="lp-feature"><div class="lp-feat-icon">📋</div><div><div class="lp-feat-title">Track Bookings</div><div class="lp-feat-desc">View all customer bookings and manage reservations instantly.</div></div></div>
        <div class="lp-feature"><div class="lp-feat-icon">💰</div><div><div class="lp-feat-title">Revenue Analytics</div><div class="lp-feat-desc">Monitor revenue, trends and performance through your dashboard.</div></div></div>
        <div class="lp-feature"><div class="lp-feat-icon">🏷️</div><div><div class="lp-feat-title">Dynamic Pricing</div><div class="lp-feat-desc">Set and update Economy and Business class prices anytime.</div></div></div>
      </div>
    </div>
    <div class="lp-back"><a href="index.php"><i class="fa-solid fa-arrow-left"></i> Back to Wego</a></div>
  </div>

  <!-- RIGHT PANEL -->
  <div class="right-panel">
    <div class="form-card">

      <div class="tab-switcher">
        <button class="tab-btn"><a href="login.php">Traveller Login</a></button>
        <button class="tab-btn active">Travel Provider</button>
      </div>

      <?php if($success): ?>
      <div class="pending-banner">
        <div class="pending-icon">⏳</div>
        <div class="pending-title">Registration Submitted!</div>
        <div class="pending-msg">Your application is now <strong>pending Super Admin approval</strong>.<br><br>Once approved, you'll receive your login credentials and can access the Provider Portal.</div>
      </div>
      <div class="notice"><i class="fa-solid fa-circle-info"></i><span>Please allow 1-2 business days for review. Contact <strong>support@wego.com</strong> if you need urgent assistance.</span></div>
      <div class="login-link" style="margin-top:20px">Already approved? <a href="login.php">Sign in here</a></div>

      <?php else: ?>
      <div class="form-title">Provider Registration</div>
      <div class="form-sub">Create your airline account</div>

      <?php if($error): ?>
      <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?=htmlspecialchars($error)?></div>
      <?php endif; ?>

      <form method="POST">
        <!-- Hidden type — always Airline -->
        <input type="hidden" name="type" value="Airline">

        <div class="section-label">Company Information</div>
        <div class="form-grid">
          <div class="fg">
            <label><i class="fa-solid fa-building"></i> Company Name *</label>
            <input type="text" name="name" placeholder="e.g. Philippine Airlines" required value="<?=htmlspecialchars($_POST['name']??'')?>">
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-plane"></i> Provider Type</label>
            <input type="text" value="Airline" readonly>
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-globe"></i> Country</label>
            <select name="country">
              <?php foreach($countries as $c): ?>
              <option value="<?=$c?>" <?=($_POST['country']??'')===$c||(!isset($_POST['country'])&&$c==='Philippines')?'selected':''?>><?=$c?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-phone"></i> Business Phone</label>
            <input type="text" name="phone" placeholder="+63 2 8888 1111" value="<?=htmlspecialchars($_POST['phone']??'')?>">
          </div>
        </div>

        <div class="section-label">Login Credentials</div>
        <div class="form-grid full">
          <div class="fg">
            <label><i class="fa-solid fa-envelope"></i> Business Email *</label>
            <input type="email" name="email" placeholder="airline@company.com" required value="<?=htmlspecialchars($_POST['email']??'')?>">
          </div>
        </div>
        <div class="form-grid">
          <div class="fg">
            <label><i class="fa-solid fa-lock"></i> Password *</label>
            <input type="password" name="pass" id="reg-pass" placeholder="Min 6 characters" required oninput="checkStrength(this)">
            <div class="strength-bar"><div class="strength-fill" id="strength-fill"></div></div>
            <div class="strength-label" id="strength-label"></div>
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-lock"></i> Confirm Password *</label>
            <input type="password" name="pass2" placeholder="Repeat password" required oninput="checkMatch(this)">
          </div>
        </div>

        <div class="notice"><i class="fa-solid fa-clock"></i><span>Your account will be <strong>pending review</strong> after registration. The Super Admin will approve your application before you can log in.</span></div>

        <button type="submit" class="btn-submit"><i class="fa-solid fa-paper-plane"></i> Submit Application</button>
      </form>
      <div class="login-link">Already have an account? <a href="login.php">Sign in</a></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
function checkStrength(inp) {
  const val = inp.value; let score = 0;
  if (val.length >= 6)  score++;
  if (val.length >= 10) score++;
  if (/[A-Z]/.test(val) && /[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;
  const levels = [{w:'0%',c:'transparent',t:''},{w:'25%',c:'#ef4444',t:'Weak'},{w:'50%',c:'#f59e0b',t:'Fair'},{w:'75%',c:'#0ea5e9',t:'Good'},{w:'100%',c:'#10b981',t:'Strong'}];
  const l = levels[Math.min(score,4)];
  document.getElementById('strength-fill').style.width = l.w;
  document.getElementById('strength-fill').style.background = l.c;
  document.getElementById('strength-label').textContent = l.t;
  document.getElementById('strength-label').style.color = l.c;
}
function checkMatch(inp) {
  inp.style.borderColor = inp.value === document.getElementById('reg-pass').value ? '#10b981' : '#ef4444';
}
</script>
</body>
</html>