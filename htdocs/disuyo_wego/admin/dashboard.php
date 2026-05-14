<?php
session_start();
require_once '../includes/db.php';
require_once 'includes/sidebar.php';

$total_flights   = $conn->query("SELECT COUNT(*) c FROM Flight")->fetch_assoc()['c'];
$total_bookings  = $conn->query("SELECT COUNT(*) c FROM Booking")->fetch_assoc()['c'];
$total_users     = $conn->query("SELECT COUNT(*) c FROM User")->fetch_assoc()['c'];
$total_revenue   = $conn->query("SELECT COALESCE(SUM(Pymt_AmountPaid),0) c FROM Payment WHERE Pymt_Status='Paid'")->fetch_assoc()['c'];
$confirmed       = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$cancelled       = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];

$recent = $conn->query("SELECT b.*, u.User_FName, u.User_LName, p.Pymt_Method, p.Pymt_AmountPaid,
                         f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir
                         FROM Booking b
                         JOIN User u ON b.User_Id=u.User_Id
                         JOIN Payment p ON b.Pymt_Id=p.Pymt_Id
                         JOIN Flight f ON b.TProv_Id=f.TProv_Id
                         GROUP BY b.Book_Id
                         ORDER BY b.Book_Date DESC LIMIT 8");
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Dashboard – Admin</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body>
<?php // sidebar already included above ?>
<div class="main-content">
  <div class="page-header">
    <h1>Dashboard</h1>
    <span style="font-size:13px;color:var(--muted)">Welcome, <?= htmlspecialchars($_SESSION['admin_user']) ?></span>
  </div>

  <div class="stats-grid">
    <div class="stat-card"><div class="stat-label">Total Flights</div><div class="stat-val"><?= $total_flights ?></div><div class="stat-sub">Active routes</div></div>
    <div class="stat-card"><div class="stat-label">Total Bookings</div><div class="stat-val"><?= $total_bookings ?></div><div class="stat-sub"><?= $confirmed ?> confirmed · <?= $cancelled ?> cancelled</div></div>
    <div class="stat-card"><div class="stat-label">Registered Users</div><div class="stat-val"><?= $total_users ?></div><div class="stat-sub">Active travelers</div></div>
    <div class="stat-card"><div class="stat-label">Total Revenue</div><div class="stat-val" style="color:var(--primary)">₱<?= number_format($total_revenue) ?></div><div class="stat-sub">Paid payments</div></div>
  </div>

  <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius-lg);overflow:hidden">
    <div style="padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">
      <h3 style="font-size:16px;font-weight:700">Recent Bookings</h3>
      <a href="bookings.php" class="btn btn-outline btn-sm">View All</a>
    </div>
    <table class="data-table">
      <thead><tr><th>Ref</th><th>Passenger</th><th>Flight</th><th>Route</th><th>Amount</th><th>Payment</th><th>Status</th></tr></thead>
      <tbody>
        <?php while ($r = $recent->fetch_assoc()):
          $smap = ['Confirmed'=>'s-confirmed','Cancelled'=>'s-cancelled','Pending'=>'s-pending'];
        ?>
        <tr>
          <td style="color:var(--primary);font-weight:700"><?= htmlspecialchars($r['Book_Ref']??'#'.$r['Book_Id']) ?></td>
          <td><?= htmlspecialchars($r['User_FName'].' '.$r['User_LName']) ?></td>
          <td><?= htmlspecialchars($r['Flght_No']) ?></td>
          <td><?= $r['Flght_DepAir'] ?> → <?= $r['Flght_ArrAir'] ?></td>
          <td style="font-weight:700">₱<?= number_format($r['Pymt_AmountPaid']) ?></td>
          <td><?= $r['Pymt_Method'] ?></td>
          <td><span class="status-pill <?= $smap[$r['Book_Status']]??'s-pending' ?>"><?= $r['Book_Status'] ?></span></td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
</body></html>
