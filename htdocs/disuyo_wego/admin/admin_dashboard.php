<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['admin_id'])) { header('Location: login.php'); exit; }

$total_flights   = $conn->query("SELECT COUNT(*) c FROM Flight WHERE Flight_Status='active'")->fetch_assoc()['c'];
$total_bookings  = $conn->query("SELECT COUNT(*) c FROM Booking")->fetch_assoc()['c'];
$total_users     = $conn->query("SELECT COUNT(*) c FROM User")->fetch_assoc()['c'];
$total_revenue   = $conn->query("SELECT COALESCE(SUM(Pymt_AmountPaid),0) c FROM Payment WHERE Pymt_Status='Paid'")->fetch_assoc()['c'];
$confirmed       = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$cancelled       = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];
$pending         = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Pending'")->fetch_assoc()['c'];
$total_providers = $conn->query("SELECT COUNT(*) c FROM Travel_Provider WHERE TProv_Status='active'")->fetch_assoc()['c'];
$today_bookings  = $conn->query("SELECT COUNT(*) c FROM Booking WHERE DATE(Book_Date)=CURDATE()")->fetch_assoc()['c'];
$today_revenue   = $conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE DATE(b.Book_Date)=CURDATE() AND p.Pymt_Status='Paid'")->fetch_assoc()['c'];

$recent = $conn->query("SELECT b.*, u.User_FName, u.User_LName, p.Pymt_Method, p.Pymt_AmountPaid,
                         f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir, tp.TProv_Name
                         FROM Booking b
                         JOIN User u ON b.User_Id=u.User_Id
                         JOIN Payment p ON b.Pymt_Id=p.Pymt_Id
                         JOIN Travel_Provider tp ON b.TProv_Id=tp.TProv_Id
                         JOIN Flight f ON f.TProv_Id=b.TProv_Id
                         GROUP BY b.Book_Id
                         ORDER BY b.Book_Date DESC LIMIT 8");

$top_routes = $conn->query("SELECT f.Flght_DepAir, f.Flght_ArrAir, COUNT(b.Book_Id) as cnt
                             FROM Booking b JOIN Flight f ON f.TProv_Id=b.TProv_Id
                             GROUP BY f.Flght_DepAir, f.Flght_ArrAir
                             ORDER BY cnt DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard – Admin DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<?php require_once 'includes/sidebar.php'; ?>
<div class="main-content">
  <div class="page-header">
    <div>
      <h1>Dashboard</h1>
      <p style="color:var(--muted);font-size:13px">Welcome back, <strong><?=htmlspecialchars($_SESSION['admin_user'])?></strong> · <?=date('l, F j, Y')?></p>
    </div>
    <a href="bookings.php" class="btn btn-primary"><i class="fa-solid fa-list"></i> View All Bookings</a>
  </div>

  <!-- TODAY BANNER -->
  <?php if($today_bookings > 0): ?>
  <div style="background:linear-gradient(135deg,#0ea5e9,#0284c7);border-radius:var(--radius-lg);padding:20px 24px;margin-bottom:24px;display:flex;justify-content:space-between;align-items:center;color:#fff">
    <div>
      <div style="font-size:13px;opacity:.85;margin-bottom:4px">Today's Activity</div>
      <div style="font-family:'Outfit',sans-serif;font-size:22px;font-weight:800"><?=$today_bookings?> new booking<?=$today_bookings!=1?'s':''?> · ₱<?=number_format($today_revenue)?> revenue</div>
    </div>
    <div style="font-size:36px">🎉</div>
  </div>
  <?php endif; ?>

  <!-- MAIN STATS -->
  <div class="stats-grid" style="margin-bottom:20px">
    <div class="stat-card">
      <div class="stat-label">✈️ Active Flights</div>
      <div class="stat-val"><?=$total_flights?></div>
      <div class="stat-sub"><?=$total_providers?> active airlines</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">📋 Total Bookings</div>
      <div class="stat-val"><?=$total_bookings?></div>
      <div class="stat-sub"><?=$confirmed?> confirmed · <?=$pending?> pending · <?=$cancelled?> cancelled</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">👥 Registered Users</div>
      <div class="stat-val"><?=$total_users?></div>
      <div class="stat-sub">Active travelers</div>
    </div>
    <div class="stat-card">
      <div class="stat-label">💰 Total Revenue</div>
      <div class="stat-val" style="color:var(--primary)">₱<?=number_format($total_revenue)?></div>
      <div class="stat-sub">From confirmed payments</div>
    </div>
  </div>

  <!-- BOOKING STATUS BREAKDOWN -->
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px">

    <!-- RECENT BOOKINGS -->
    <div class="table-wrap" style="grid-column:1/-1">
      <div style="padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
        <h3 style="font-size:16px;font-weight:700">Recent Bookings</h3>
        <a href="bookings.php" class="btn btn-outline btn-sm">View All & Manage</a>
      </div>
      <table class="data-table">
        <thead><tr><th>Ref</th><th>User</th><th>Flight</th><th>Route</th><th>Airline</th><th>Amount</th><th>Payment</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          <?php while($r=$recent->fetch_assoc()):
            $smap=['Confirmed'=>'s-confirmed','Cancelled'=>'s-cancelled','Pending'=>'s-pending'];
          ?>
          <tr>
            <td style="color:var(--primary);font-weight:700"><?=htmlspecialchars($r['Book_Ref']??'#'.$r['Book_Id'])?></td>
            <td><?=htmlspecialchars($r['User_FName'].' '.$r['User_LName'])?></td>
            <td><?=htmlspecialchars($r['Flght_No'])?></td>
            <td><?=$r['Flght_DepAir']?> → <?=$r['Flght_ArrAir']?></td>
            <td style="font-size:12px"><?=htmlspecialchars($r['TProv_Name'])?></td>
            <td style="font-weight:700">₱<?=number_format($r['Pymt_AmountPaid'])?></td>
            <td><?=$r['Pymt_Method']?></td>
            <td><span class="status-pill <?=$smap[$r['Book_Status']]??'s-pending'?>"><?=$r['Book_Status']?></span></td>
            <td><a href="bookings.php" class="btn btn-outline btn-sm">Manage</a></td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- QUICK ACTIONS -->
  <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius-lg);padding:20px 24px">
    <h3 style="font-size:16px;font-weight:700;margin-bottom:16px">Quick Actions</h3>
    <div style="display:flex;gap:12px;flex-wrap:wrap">
      <a href="flights.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Flight</a>
      <a href="providers.php" class="btn btn-outline"><i class="fa-solid fa-building"></i> Add Provider</a>
      <a href="airports.php" class="btn btn-outline"><i class="fa-solid fa-map-marker-alt"></i> Add Airport</a>
      <a href="bookings.php?status=Pending" class="btn btn-outline" style="color:var(--accent-dark);border-color:var(--accent)"><i class="fa-solid fa-clock"></i> Pending Bookings (<?=$pending?>)</a>
      <a href="users.php" class="btn btn-outline"><i class="fa-solid fa-users"></i> Manage Users</a>
    </div>
  </div>
</div>
</body>
</html>
