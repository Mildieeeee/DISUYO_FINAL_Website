<?php
session_start();
require_once '../includes/db.php';
if (isset($_SESSION['user_id']) || isset($_SESSION['admin_id']) || isset($_SESSION['provider_id'])) {
    header('Location: index.php'); exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['pass'] ?? '';

    // 1. Check Admin (prepared statement)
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

    // 2. Check Travel Provider (prepared statement)
    $stmt = $conn->prepare("SELECT * FROM travel_provider WHERE TProv_Email = ? AND TProv_Status = 'active' LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $r = $stmt->get_result();
    if ($r && $r->num_rows) {
        $p = $r->fetch_assoc();
        if (password_verify($pass, $p['TProv_Pass'])) {
            $_SESSION['provider_id']    = $p['TProv_Id'];
            $_SESSION['provider_name']  = $p['TProv_Name'];
            $_SESSION['provider_email'] = $p['TProv_Email'];
            $_SESSION['is_provider']    = true;
            $_SESSION['role']           = 'provider';
            header('Location: provider_view.php'); exit;
        }
    }
    $stmt->close();

    // 3. Check Regular User (prepared statement)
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

    $error = 'Invalid email/username or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
.role-tabs{display:flex;background:#f1f5f9;border-radius:12px;padding:4px;margin-bottom:24px;gap:4px}
.role-tab{flex:1;padding:10px;border-radius:9px;text-align:center;font-size:13px;font-weight:600;cursor:pointer;border:none;background:transparent;color:var(--muted);transition:all .2s}
.role-tab.active{background:#fff;color:var(--primary);box-shadow:0 2px 8px rgba(0,0,0,.08)}
</style>
</head>
<body>
<nav class="navbar">
  <a href="index.php" class="logo"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links"><a href="register.php" class="btn btn-primary btn-sm">Sign Up</a></div>
</nav>
<div class="container">
  <div class="form-card">
    <div style="text-align:center;margin-bottom:8px;font-size:40px">✈️</div>
    <h2 style="text-align:center">Welcome back</h2>
    <p style="text-align:center;margin-bottom:20px">Sign in to your DWego account</p>

    <!-- ROLE TABS -->
    <div class="role-tabs">
      <button type="button" class="role-tab active" onclick="switchRole('user',this)">
        <i class="fa-solid fa-user"></i> User
      </button>
      <button type="button" class="role-tab" onclick="switchRole('provider',this)">
        <i class="fa-solid fa-plane"></i> Travel Provider
      </button>
      <button type="button" class="role-tab" onclick="switchRole('admin',this)">
        <i class="fa-solid fa-shield-halved"></i> Admin
      </button>
    </div>

    <?php if($error): ?><div class="alert alert-danger"><?=htmlspecialchars($error)?></div><?php endif; ?>

    <form method="POST">
      <div class="form-group">
        <label id="email-label">Email Address</label>
        <input type="text" name="email" id="email-input" placeholder="Email or admin username" required autocomplete="off">
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" name="pass" placeholder="••••••••" required>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:13px;font-size:15px">
        <i class="fa-solid fa-right-to-bracket"></i> Sign In
      </button>
    </form>

    <p style="text-align:center;margin-top:16px;font-size:14px;color:var(--muted)">
      Don't have an account? <a href="register.php" style="color:var(--primary);font-weight:600">Sign Up</a>
    </p>

    <div style="font-size:12px;color:var(--muted)">
      <div style="margin-bottom:4px">👤 <strong>User:</strong> user@disuyo-wego.com / password</div>
      <div style="margin-bottom:4px">✈️ <strong>Provider:</strong> philAirlines@gmail.com / password</div>
      <div>🔐 <strong>Admin:</strong> admin / password</div>
    </div>

  </div>
</div>

<script>
function switchRole(role, btn) {
  document.querySelectorAll('.role-tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');
  const el = document.getElementById('email-label');
  const inp = document.getElementById('email-input');
  if (role === 'admin') {
    el.textContent = 'Admin Username';
    inp.placeholder = 'Enter admin username';
    inp.type = 'text';
  } else if (role === 'provider') {
    el.textContent = 'Provider Email';
    inp.placeholder = 'provider@email.com';
    inp.type = 'email';
  } else {
    el.textContent = 'Email Address';
    inp.placeholder = 'you@email.com';
    inp.type = 'email';
  }
}
</script>
</body>
</html>