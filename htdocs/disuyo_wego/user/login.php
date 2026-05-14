<?php
session_start();
require_once '../includes/db.php';
if (isset($_SESSION['admin_id']))    { header('Location: admin_view.php');    exit; }
if (isset($_SESSION['provider_id'])) { header('Location: provider_view.php'); exit; }
if (isset($_SESSION['user_id']))     { header('Location: index.php');          exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['pass']  ?? '';
    $role  = $_POST['role']  ?? 'user'; // 'admin' | 'provider' | 'user'

    // ── SUPER ADMIN ──────────────────────────────────────────────
    if ($role === 'admin') {
        $stmt = $conn->prepare("SELECT * FROM Admin WHERE Admin_User = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && $r->num_rows) {
            $a = $r->fetch_assoc();
            if (password_verify($pass, $a['Admin_Pass'])) {
                $_SESSION['admin_id']   = $a['Admin_Id'];
                $_SESSION['admin_user'] = $a['Admin_User'];
                $_SESSION['is_admin']   = true;
                $_SESSION['role']       = 'admin';
                header('Location: admin_view.php'); exit;
            }
        }
        $stmt->close();
        $error = 'Invalid Super Admin credentials.';

    // ── TRAVEL PROVIDER ──────────────────────────────────────────
    } elseif ($role === 'provider') {
        $stmt = $conn->prepare("SELECT * FROM travel_provider WHERE TProv_Email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && $r->num_rows) {
            $p = $r->fetch_assoc();
            $stored_pass = $p['TProv_Pass'] ?? '';
            if (!$stored_pass) {
                $error = 'Provider account has no password set. Contact the Super Admin.';
            } elseif (!password_verify($pass, $stored_pass)) {
                $error = 'Incorrect password for this provider account.';
            } elseif ($p['TProv_Status'] === 'inactive') {
                $error = 'Your provider account is <strong>suspended</strong>. Contact the Super Admin.';
            } elseif ($p['TProv_Status'] === 'pending') {
                $error = 'Your provider account is <strong>pending approval</strong>. Contact the Super Admin.';
            } else {
                // Auto-fix blank status
                if (empty($p['TProv_Status'])) {
                    $conn->query("UPDATE travel_provider SET TProv_Status='active' WHERE TProv_Id=".$p['TProv_Id']);
                }
                $_SESSION['provider_id']    = $p['TProv_Id'];
                $_SESSION['provider_name']  = $p['TProv_Name'];
                $_SESSION['provider_email'] = $p['TProv_Email'];
                $_SESSION['is_provider']    = true;
                $_SESSION['role']           = 'provider';
                header('Location: provider_view.php'); exit;
            }
        } else {
            $error = 'No provider account found with that email.';
        }
        if ($r) $stmt->close();

    // ── REGULAR USER ─────────────────────────────────────────────
    } else {
        $stmt = $conn->prepare("SELECT * FROM User WHERE User_Email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r && $r->num_rows) {
            $u = $r->fetch_assoc();
            if (password_verify($pass, $u['User_Pass'])) {
                $_SESSION['user_id']    = $u['User_Id'];
                $_SESSION['user_fname'] = $u['User_FName'];
                $_SESSION['user_email'] = $u['User_Email'];
                $_SESSION['is_admin']   = false;
                $_SESSION['role']       = 'user';
                header('Location: index.php'); exit;
            }
        }
        $stmt->close();
        $error = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login – Wego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
*{ box-sizing:border-box; margin:0; padding:0; }
body {
  font-family:'Outfit',sans-serif;
  min-height:100vh;
  background:
    linear-gradient(135deg, rgba(15,5,10,.6) 0%, rgba(80,10,30,.5) 40%, rgba(120,20,50,.35) 70%, rgba(15,5,10,.25) 100%),
    url('https://images.unsplash.com/photo-1522383225653-ed111181a951?w=1600&q=85') center/cover no-repeat fixed;
  display:flex; flex-direction:column;
}

.petal {
  position:fixed; pointer-events:none;
  width:12px; height:12px;
  background:radial-gradient(circle, #fda4af 0%, #fb7185 60%, transparent 100%);
  border-radius:50% 0 50% 0;
  opacity:.7; z-index:0;
  animation:fall linear infinite;
}
@keyframes fall {
  0%   { transform:translateY(-40px) rotate(0deg);   opacity:.8; }
  100% { transform:translateY(110vh) rotate(360deg); opacity:0; }
}

.wego-logo { display:inline-flex;align-items:center;text-decoration:none;font-family:'Outfit',sans-serif;font-size:26px;font-weight:900;letter-spacing:-.5px;line-height:1; }
.wego-logo .w-pink { color:#fda4af; }
.wego-logo .w-dark { color:#fff; }
.wego-logo .w-dot  { color:#fda4af;font-size:32px;line-height:.9; }

.navbar {
  position:relative; z-index:10;
  padding:0 32px; height:68px;
  display:flex; align-items:center; justify-content:space-between;
  background:rgba(26,2,8,.3);
  backdrop-filter:blur(8px);
  border-bottom:1px solid rgba(253,164,175,.15);
}
.btn-signup {
  padding:9px 22px;border-radius:9px;font-size:14px;font-weight:700;
  text-decoration:none;background:#e11d48;color:#fff;border:none;
  display:inline-flex;align-items:center;gap:6px;
  box-shadow:0 4px 14px rgba(225,29,72,.35);transition:all .15s;
}
.btn-signup:hover { background:#be123c;transform:translateY(-1px); }

.page-body {
  flex:1; display:flex;
  align-items:center; justify-content:center;
  padding:32px 24px;
  position:relative; z-index:1;
}

.login-card {
  background:rgba(255,255,255,.97);
  backdrop-filter:blur(20px);
  border-radius:24px;
  width:100%; max-width:440px;
  padding:36px 36px 32px;
  box-shadow:0 24px 80px rgba(0,0,0,.3), 0 4px 20px rgba(225,29,72,.15);
  border:1px solid rgba(255,255,255,.8);
  position:relative; overflow:hidden;
}
.login-card::before {
  content:'';position:absolute;top:-60px;right:-60px;
  width:180px;height:180px;border-radius:50%;
  background:radial-gradient(circle, rgba(225,29,72,.08), transparent 70%);
}

.card-icon {
  width:64px;height:64px;border-radius:18px;
  background:linear-gradient(135deg,#e11d48,#9f1239);
  display:flex;align-items:center;justify-content:center;
  font-size:26px;margin:0 auto 16px;
  box-shadow:0 8px 24px rgba(225,29,72,.3);
}
.card-title { font-size:24px;font-weight:900;color:#1a0a0e;text-align:center;margin-bottom:4px; }
.card-sub   { font-size:13px;color:#64748b;text-align:center;margin-bottom:24px; }

/* Role tabs */
.role-tabs { display:flex;background:#f8fafc;border-radius:12px;padding:4px;margin-bottom:24px;gap:4px; }
.role-tab {
  flex:1;padding:9px 6px;border-radius:9px;text-align:center;
  font-size:12px;font-weight:700;cursor:pointer;border:none;
  background:transparent;color:#64748b;transition:all .2s;
  font-family:'Outfit',sans-serif;display:flex;align-items:center;justify-content:center;gap:5px;
}
.role-tab.active { background:#fff;color:#e11d48;box-shadow:0 2px 8px rgba(225,29,72,.12); }

/* Role info banner */
.role-banner {
  display:none;background:#fff5f7;border:1.5px solid #fecdd3;
  border-radius:10px;padding:11px 14px;margin-bottom:16px;
  font-size:12px;color:#9f1239;
  align-items:center;gap:8px;line-height:1.5;
}
.role-banner.show { display:flex; }
.role-banner a { color:#e11d48;font-weight:700;text-decoration:none;margin-left:auto;white-space:nowrap; }
.role-banner a:hover { text-decoration:underline; }

.alert-e {
  background:#fff5f7;border:1.5px solid #fecdd3;border-radius:10px;
  padding:12px 14px;font-size:13px;color:#be123c;
  display:flex;align-items:center;gap:8px;margin-bottom:16px;
}

.fg { margin-bottom:16px; }
.fg label {
  display:flex;align-items:center;gap:5px;
  font-size:11px;font-weight:700;
  text-transform:uppercase;letter-spacing:.06em;
  color:#64748b;margin-bottom:6px;
}
.inp-wrap { position:relative; }
.inp-wrap i { position:absolute;left:13px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:13px;pointer-events:none; }
.inp-wrap input { padding-left:38px !important; }
.fg input {
  width:100%;padding:12px 14px;
  border:1.5px solid #e2e8f0;border-radius:10px;
  font-size:14px;font-family:'Outfit',sans-serif;
  color:#1a0a0e;outline:none;
  transition:all .15s;box-sizing:border-box;background:#fff;
}
.fg input:focus { border-color:#e11d48;box-shadow:0 0 0 3px rgba(225,29,72,.1); }

.btn-signin {
  width:100%;
  background:linear-gradient(135deg,#e11d48,#be123c);
  color:#fff;border:none;border-radius:12px;
  padding:14px;font-size:15px;font-weight:700;
  cursor:pointer;display:flex;align-items:center;
  justify-content:center;gap:10px;
  transition:all .2s;font-family:'Outfit',sans-serif;
  box-shadow:0 4px 16px rgba(225,29,72,.3);
}
.btn-signin:hover { background:linear-gradient(135deg,#be123c,#9f1239);transform:translateY(-1px);box-shadow:0 6px 20px rgba(225,29,72,.4); }

.divider { display:flex;align-items:center;gap:12px;margin:16px 0;color:#cbd5e1;font-size:12px; }
.divider::before,.divider::after { content:'';flex:1;height:1px;background:#fce7f3; }

.signup-link { text-align:center;font-size:14px;color:#64748b; }
.signup-link a { color:#e11d48;font-weight:700;text-decoration:none; }
.signup-link a:hover { text-decoration:underline; }

.hint-box {
  background:#fff5f7;border:1px solid #fecdd3;
  border-radius:10px;padding:12px 14px;
  font-size:12px;color:#64748b;margin-top:16px;
}
.hint-box div { margin-bottom:4px; }
.hint-box div:last-child { margin-bottom:0; }

.sakura-deco {
  position:absolute;bottom:-20px;left:-20px;
  font-size:80px;opacity:.06;
  pointer-events:none;transform:rotate(-15deg);
}

/* Active role indicator strip */
.role-indicator {
  height:3px;border-radius:20px;margin-bottom:18px;
  transition:background .3s;
  background:#e11d48;
}
</style>
</head>
<body>

<!-- Petals -->
<div class="petal" style="left:5%;animation-duration:8s;animation-delay:0s"></div>
<div class="petal" style="left:15%;animation-duration:10s;animation-delay:1s;width:9px;height:9px"></div>
<div class="petal" style="left:28%;animation-duration:7s;animation-delay:2s;width:11px;height:11px"></div>
<div class="petal" style="left:42%;animation-duration:11s;animation-delay:.5s"></div>
<div class="petal" style="left:58%;animation-duration:9s;animation-delay:3s;width:8px;height:8px"></div>
<div class="petal" style="left:70%;animation-duration:8s;animation-delay:1.5s;width:13px;height:13px"></div>
<div class="petal" style="left:82%;animation-duration:12s;animation-delay:4s"></div>
<div class="petal" style="left:92%;animation-duration:7s;animation-delay:2.5s;width:10px;height:10px"></div>

<!-- NAVBAR -->
<nav class="navbar">
  <a href="index.php" class="wego-logo">
    <span class="w-pink">W</span><span class="w-dark">ego</span><span class="w-dot">.</span>
  </a>
  <div style="display:flex;align-items:center;gap:8px">
    <a href="index.php" style="color:rgba(255,255,255,.7);text-decoration:none;font-size:14px;font-weight:600;padding:8px 14px;border-radius:8px;transition:all .15s" onmouseover="this.style.color='#fff'" onmouseout="this.style.color='rgba(255,255,255,.7)'">
      <i class="fa-solid fa-house" style="margin-right:5px"></i>Home
    </a>
    <a href="register.php" class="btn-signup">
      <i class="fa-solid fa-user-plus"></i> Sign Up
    </a>
  </div>
</nav>

<!-- MAIN -->
<div class="page-body">
  <div class="login-card">
    <div class="sakura-deco">🌸</div>

    <div class="card-icon">✈️</div>
    <div class="card-title">Welcome back</div>
    <div class="card-sub">Sign in to your Wego account</div>

    <!-- Role tabs — purely cosmetic switching -->
    <div class="role-tabs">
      <button type="button" class="role-tab active" id="tab-user" onclick="switchRole('user')">
        <i class="fa-solid fa-user"></i> User
      </button>
      <button type="button" class="role-tab" id="tab-provider" onclick="switchRole('provider')">
        <i class="fa-solid fa-plane"></i> Provider Admin
      </button>
      <button type="button" class="role-tab" id="tab-admin" onclick="switchRole('admin')">
        <i class="fa-solid fa-shield-halved"></i> Super Admin
      </button>
    </div>

    <!-- Role context banners -->
    <div class="role-banner" id="banner-provider">
      <i class="fa-solid fa-circle-info" style="flex-shrink:0"></i>
      <span>Credentials are assigned by the Super Admin.</span>
      <a href="register_provider.php">Apply as provider →</a>
    </div>
    <div class="role-banner" id="banner-admin">
      <i class="fa-solid fa-shield-halved" style="flex-shrink:0"></i>
      <span>Super Admin access only. Use your admin username, not email.</span>
    </div>

    <?php if($error): ?>
    <div class="alert-e"><i class="fa-solid fa-circle-exclamation"></i> <?=$error?></div>
    <?php endif; ?>

    <!-- THE KEY FIX: hidden role field submitted with the form -->
    <form method="POST">
      <input type="hidden" name="role" id="role-input" value="user">

      <div class="fg">
        <label>
          <i class="fa-solid fa-envelope" id="email-icon"></i>
          <span id="email-label-text">Email Address</span>
        </label>
        <div class="inp-wrap">
          <i class="fa-solid fa-envelope" id="email-field-icon"></i>
          <input type="text" name="email" id="email-input"
            placeholder="you@email.com" required autocomplete="off"
            value="<?=htmlspecialchars($_POST['email']??'')?>">
        </div>
      </div>

      <div class="fg">
        <label><i class="fa-solid fa-lock"></i> Password</label>
        <div class="inp-wrap">
          <i class="fa-solid fa-lock"></i>
          <input type="password" name="pass" placeholder="••••••••" required>
        </div>
      </div>

      <button type="submit" class="btn-signin">
        <i class="fa-solid fa-right-to-bracket"></i>
        <span id="signin-label">Sign In</span>
      </button>
    </form>

    <div class="divider">or</div>

    <div class="signup-link">
      Don't have an account? <a href="register.php">Sign Up free</a>
    </div>

    <div class="hint-box">
      <div>👤 <strong>User:</strong> user@disuyo-wego.com / password</div>
      <div>✈️ <strong>Provider Admin:</strong> philAirlines@gmail.com / password</div>
      <div>🔐 <strong>Super Admin:</strong> admin / password</div>
    </div>
  </div>
</div>

<script>
// Restore tab if there was a POST error
<?php if($_SERVER['REQUEST_METHOD']==='POST'): ?>
switchRole('<?=htmlspecialchars($_POST['role']??'user')?>');
<?php endif; ?>

function switchRole(role) {
  // Update tabs
  ['user','provider','admin'].forEach(r => {
    document.getElementById('tab-'+r).classList.toggle('active', r===role);
  });

  // Banners
  document.getElementById('banner-provider').classList.toggle('show', role==='provider');
  document.getElementById('banner-admin').classList.toggle('show', role==='admin');

  // THE KEY: set the hidden role field so PHP knows which table to check
  document.getElementById('role-input').value = role;

  const label     = document.getElementById('email-label-text');
  const input     = document.getElementById('email-input');
  const icon      = document.getElementById('email-field-icon');
  const btnLabel  = document.getElementById('signin-label');

  if (role === 'admin') {
    label.textContent   = 'Super Admin Username';
    input.placeholder   = 'Enter admin username';
    input.type          = 'text';
    icon.className      = 'fa-solid fa-shield-halved';
    btnLabel.textContent= 'Sign In as Super Admin';
  } else if (role === 'provider') {
    label.textContent   = 'Provider Admin Email';
    input.placeholder   = 'provider@airline.com';
    input.type          = 'email';
    icon.className      = 'fa-solid fa-plane';
    btnLabel.textContent= 'Sign In as Provider';
  } else {
    label.textContent   = 'Email Address';
    input.placeholder   = 'you@email.com';
    input.type          = 'email';
    icon.className      = 'fa-solid fa-envelope';
    btnLabel.textContent= 'Sign In';
  }
}
</script>
</body>
</html>