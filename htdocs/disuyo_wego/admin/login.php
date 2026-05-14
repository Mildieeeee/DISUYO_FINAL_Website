<?php
session_start();
require_once '../includes/db.php';
if (isset($_SESSION['admin_id'])) { header('Location: dashboard.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = sanitize($conn, $_POST['username'] ?? '');
    $pass = $_POST['pass'] ?? '';
    $r = $conn->query("SELECT * FROM Admin WHERE Admin_User='$user' LIMIT 1");
    if ($r && $r->num_rows) {
        $a = $r->fetch_assoc();
        if (password_verify($pass, $a['Admin_Pass'])) {
            $_SESSION['admin_id']   = $a['Admin_Id'];
            $_SESSION['admin_user'] = $a['Admin_User'];
            header('Location: dashboard.php'); exit;
        }
    }
    $error = 'Invalid username or password.';
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Admin Login – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body style="background:var(--dark)">
<div class="container">
  <div class="form-card" style="margin-top:80px">
    <div style="text-align:center;margin-bottom:8px">
      <div style="font-family:'Outfit',sans-serif;font-size:28px;font-weight:900">
        <span style="color:var(--primary)">D</span>Wego <span style="font-size:14px;color:var(--muted);font-weight:600">Admin</span>
      </div>
    </div>
    <h2 style="text-align:center">Admin Panel</h2>
    <p style="text-align:center">Sign in to manage the platform</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>
    <form method="POST">
      <div class="form-group"><label>Username</label><input type="text" name="username" placeholder="admin" required></div>
      <div class="form-group"><label>Password</label><input type="password" name="pass" placeholder="••••••••" required></div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:13px">Login to Admin Panel</button>
    </form>
    <p style="text-align:center;margin-top:14px;font-size:12px;color:var(--muted)">Default: admin / password</p>
    <p style="text-align:center;margin-top:8px"><a href="../user/index.php" style="color:var(--primary);font-size:13px">← Back to Site</a></p>
  </div>
</div>
</body></html>
