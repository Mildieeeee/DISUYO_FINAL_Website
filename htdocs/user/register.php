<?php
session_start();
require_once '../includes/db.php';
if (isset($_SESSION['user_id']) || isset($_SESSION['admin_id'])) { header('Location: index.php'); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname   = sanitize($conn, $_POST['fname']   ?? '');
    $lname   = sanitize($conn, $_POST['lname']   ?? '');
    $email   = sanitize($conn, $_POST['email']   ?? '');
    $phone   = sanitize($conn, $_POST['phone']   ?? '');
    $country = sanitize($conn, $_POST['country'] ?? 'Philippines');
    $pass    = $_POST['pass']  ?? '';
    $pass2   = $_POST['pass2'] ?? '';

    if (!$fname || !$lname || !$email || !$pass) {
        $error = 'Please fill in all required fields.';
    } elseif ($pass !== $pass2) {
        $error = 'Passwords do not match.';
    } elseif (strlen($pass) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        $chk = $conn->query("SELECT User_Id FROM User WHERE User_Email='$email' LIMIT 1");
        if ($chk->num_rows > 0) {
            $error = 'Email already registered.';
        } else {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $date = date('Y-m-d');
            $conn->query("INSERT INTO User (User_FName,User_LName,User_Email,User_Pass,User_Phone,User_Country,User_CreDate)
                          VALUES ('$fname','$lname','$email','$hash','$phone','$country','$date')");
            $uid = $conn->insert_id;
            $_SESSION['user_id']    = $uid;
            $_SESSION['user_fname'] = $fname;
            $_SESSION['user_email'] = $email;
            $_SESSION['is_admin']   = false;
            $_SESSION['role']       = 'user';
            header('Location: index.php'); exit;
        }
    }
}

$countries = ['Philippines','Singapore','Japan','Thailand','Malaysia','UAE','Australia','USA','UK','South Korea','Vietnam','Indonesia','Taiwan','Qatar','India','China','Germany','France','Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign Up – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<nav class="navbar">
  <a href="index.php" class="logo"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links"><a href="login.php" class="btn btn-outline btn-sm">Login</a></div>
</nav>

<div class="container" style="padding:40px 24px">
  <div class="form-card" style="max-width:520px">
    <div style="text-align:center;font-size:36px;margin-bottom:8px">🌏</div>
    <h2 style="text-align:center;margin-bottom:4px">Create Account</h2>
    <p style="text-align:center;margin-bottom:24px;color:var(--muted)">Join DWego today and start booking flights</p>

    <?php if($error): ?><div class="alert alert-danger"><?=$error?></div><?php endif; ?>

    <form method="POST">
      <div class="form-row">
        <div class="form-group">
          <label>First Name *</label>
          <input type="text" name="fname" placeholder="Juan" value="<?=htmlspecialchars($_POST['fname']??'')?>" required>
        </div>
        <div class="form-group">
          <label>Last Name *</label>
          <input type="text" name="lname" placeholder="Dela Cruz" value="<?=htmlspecialchars($_POST['lname']??'')?>" required>
        </div>
      </div>
      <div class="form-group">
        <label>Email Address *</label>
        <input type="email" name="email" placeholder="you@email.com" value="<?=htmlspecialchars($_POST['email']??'')?>" required>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Phone</label>
          <input type="text" name="phone" placeholder="09171234567" value="<?=htmlspecialchars($_POST['phone']??'')?>">
        </div>
        <div class="form-group">
          <label>Country</label>
          <select name="country">
            <?php foreach($countries as $c): ?>
            <option <?=($c===($_POST['country']??'Philippines'))?'selected':''?>><?=$c?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Password *</label>
          <input type="password" name="pass" placeholder="Min 6 characters" required>
        </div>
        <div class="form-group">
          <label>Confirm Password *</label>
          <input type="password" name="pass2" placeholder="Repeat" required>
        </div>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:13px;font-size:15px;margin-top:8px">
        <i class="fa-solid fa-user-plus"></i> Create Account
      </button>
    </form>

    <p style="text-align:center;margin-top:16px;font-size:14px;color:var(--muted)">
      Already have an account? <a href="login.php" style="color:var(--primary);font-weight:600">Sign In</a>
    </p>
  </div>
</div>
</body>
</html>