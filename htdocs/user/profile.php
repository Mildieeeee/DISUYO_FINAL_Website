<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = intval($_SESSION['user_id']);
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname   = sanitize($conn, $_POST['fname'] ?? '');
    $lname   = sanitize($conn, $_POST['lname'] ?? '');
    $phone   = sanitize($conn, $_POST['phone'] ?? '');
    $country = sanitize($conn, $_POST['country'] ?? '');
    $newpass = $_POST['newpass'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if (!$fname || !$lname || !$phone) {
        $error = 'Please fill in all required fields.';
    } elseif ($newpass && $newpass !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif ($newpass && strlen($newpass) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        if ($newpass) {
            $hash = password_hash($newpass, PASSWORD_BCRYPT);
            $conn->query("UPDATE User SET User_FName='$fname',User_LName='$lname',User_Phone='$phone',User_Country='$country',User_Pass='$hash' WHERE User_Id=$uid");
        } else {
            $conn->query("UPDATE User SET User_FName='$fname',User_LName='$lname',User_Phone='$phone',User_Country='$country' WHERE User_Id=$uid");
        }
        $_SESSION['user_fname'] = $fname;
        $msg = 'Profile updated successfully!';
    }
}

$user = $conn->query("SELECT * FROM User WHERE User_Id=$uid")->fetch_assoc();
$countries = ['Philippines','Singapore','Japan','Thailand','Malaysia','UAE','Australia','USA','UK','South Korea','Vietnam','Indonesia','Taiwan','Qatar','India','China','Germany','France','Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<nav class="navbar">
  <a href="index.php" class="logo"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Home</a>
    <a href="search.php" class="nav-link">Flights</a>
    <a href="bookings.php" class="nav-link">My Bookings</a>
    <a href="profile.php" class="nav-link active">Profile</a>
    <a href="logout.php" class="btn btn-outline btn-sm">Logout</a>
  </div>
</nav>
<div class="container section">
  <div style="max-width:560px;margin:0 auto">
    <h1 style="font-family:'Outfit',sans-serif;font-size:26px;font-weight:800;margin-bottom:6px">My Profile</h1>
    <p style="color:var(--muted);margin-bottom:24px">Update your personal information</p>

    <?php if($msg): ?><div class="alert alert-success"><i class="fa-solid fa-check-circle"></i> <?=$msg?></div><?php endif; ?>
    <?php if($error): ?><div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?=$error?></div><?php endif; ?>

    <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius-lg);padding:28px">
      <!-- AVATAR -->
      <div style="display:flex;align-items:center;gap:16px;margin-bottom:24px;padding-bottom:20px;border-bottom:1px solid var(--border)">
        <div style="width:64px;height:64px;border-radius:50%;background:var(--primary-light);display:flex;align-items:center;justify-content:center;font-family:'Outfit',sans-serif;font-size:24px;font-weight:800;color:var(--primary)">
          <?= strtoupper(substr($user['User_FName'],0,1).substr($user['User_LName'],0,1)) ?>
        </div>
        <div>
          <div style="font-weight:700;font-size:18px"><?= htmlspecialchars($user['User_FName'].' '.$user['User_LName']) ?></div>
          <div style="color:var(--muted);font-size:14px"><?= htmlspecialchars($user['User_Email']) ?></div>
          <div style="color:var(--muted);font-size:12px">Member since <?= date('F Y', strtotime($user['User_CreDate'])) ?></div>
        </div>
      </div>

      <form method="POST">
        <h4 style="font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin-bottom:16px">Personal Information</h4>
        <div class="form-row">
          <div class="form-group">
            <label>First Name *</label>
            <input type="text" name="fname" value="<?= htmlspecialchars($user['User_FName']) ?>" required>
          </div>
          <div class="form-group">
            <label>Last Name *</label>
            <input type="text" name="lname" value="<?= htmlspecialchars($user['User_LName']) ?>" required>
          </div>
        </div>
        <div class="form-group">
          <label>Email (cannot be changed)</label>
          <input type="email" value="<?= htmlspecialchars($user['User_Email']) ?>" disabled style="opacity:.6;cursor:not-allowed">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Phone *</label>
            <input type="text" name="phone" value="<?= htmlspecialchars($user['User_Phone']) ?>" required>
          </div>
          <div class="form-group">
            <label>Country</label>
            <select name="country">
              <?php foreach($countries as $c): ?>
              <option <?= $user['User_Country']===$c?'selected':'' ?>><?=$c?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <h4 style="font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin:20px 0 16px">Change Password <span style="font-weight:400;text-transform:none;font-size:12px">(leave blank to keep current)</span></h4>
        <div class="form-row">
          <div class="form-group">
            <label>New Password</label>
            <input type="password" name="newpass" placeholder="Min 6 characters">
          </div>
          <div class="form-group">
            <label>Confirm Password</label>
            <input type="password" name="confirm" placeholder="Repeat password">
          </div>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:13px;font-size:15px;margin-top:8px">
          <i class="fa-solid fa-save"></i> Save Changes
        </button>
      </form>
    </div>

    <!-- QUICK STATS -->
    <?php
    $stats = $conn->query("SELECT COUNT(*) as total, SUM(Book_Total) as spent FROM Booking WHERE User_Id=$uid AND Book_Status='Confirmed'")->fetch_assoc();
    $cancelled = $conn->query("SELECT COUNT(*) as c FROM Booking WHERE User_Id=$uid AND Book_Status='Cancelled'")->fetch_assoc()['c'];
    ?>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-top:20px">
      <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius);padding:16px;text-align:center">
        <div style="font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;color:var(--primary)"><?= $stats['total'] ?? 0 ?></div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px">Confirmed Bookings</div>
      </div>
      <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius);padding:16px;text-align:center">
        <div style="font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;color:var(--success)">₱<?= number_format($stats['spent'] ?? 0) ?></div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px">Total Spent</div>
      </div>
      <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius);padding:16px;text-align:center">
        <div style="font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;color:var(--danger)"><?= $cancelled ?></div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px">Cancelled</div>
      </div>
    </div>
  </div>
</div>
<footer class="footer"><div class="footer-bottom">© 2025 DWego by Disuyo. All rights reserved.</div></footer>
</body>
</html>
