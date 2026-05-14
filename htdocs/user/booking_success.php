<?php
// booking_success.php
session_start();
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$ref = htmlspecialchars($_GET['ref'] ?? '');
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Booking Confirmed – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body>
<nav class="navbar">
  <a href="index.php" class="logo"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links"><a href="bookings.php" class="btn btn-primary btn-sm">My Bookings</a></div>
</nav>
<div class="container section">
  <div style="max-width:480px;margin:0 auto;background:#fff;border-radius:var(--radius-lg);border:1.5px solid var(--border);padding:40px;text-align:center">
    <div style="font-size:72px;margin-bottom:16px">✅</div>
    <h2 style="font-family:'Outfit',sans-serif;font-size:26px;font-weight:800;margin-bottom:8px">Booking Confirmed!</h2>
    <p style="color:var(--muted);margin-bottom:20px">Your flight has been booked successfully. Check your bookings for full details.</p>
    <div class="success-ref"><?= $ref ?></div>
    <div style="display:flex;gap:10px;justify-content:center;margin-top:24px">
      <a href="bookings.php" class="btn btn-primary">View My Bookings</a>
      <a href="search.php" class="btn btn-outline">Book Another</a>
    </div>
  </div>
</div>
</body></html>
