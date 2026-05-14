<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = intval($_SESSION['user_id']);

// Cancel booking
if (isset($_POST['cancel_id'])) {
    $bid = intval($_POST['cancel_id']);
    $conn->query("UPDATE Booking SET Book_Status='Cancelled' WHERE Book_Id=$bid AND User_Id=$uid");
}

$sql = "SELECT b.*, p.Pymt_Method, p.Pymt_AmountPaid, p.Pymt_Status,
        f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir, f.Flght_DepTime, f.Flght_ArrTime,
        a1.Air_City AS dep_city, a2.Air_City AS arr_city,
        tp.TProv_Name,
        pas.Pass_FName, pas.Pass_LName, pas.Pass_PassNo
        FROM Booking b
        JOIN Payment p ON b.Pymt_Id = p.Pymt_Id
        JOIN Flight f ON b.TProv_Id = f.TProv_Id
        JOIN Travel_Provider tp ON b.TProv_Id = tp.TProv_Id
        JOIN Airport a1 ON f.Flght_DepAir = a1.Air_Code
        JOIN Airport a2 ON f.Flght_ArrAir = a2.Air_Code
        LEFT JOIN Passenger pas ON pas.Book_Id = b.Book_Id
        WHERE b.User_Id = $uid
        GROUP BY b.Book_Id
        ORDER BY b.Book_Date DESC";
$result = $conn->query($sql);
$bookings = [];
if ($result) while ($r = $result->fetch_assoc()) $bookings[] = $r;
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>My Bookings – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head><body>
<nav class="navbar">
  <a href="index.php" class="logo"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Home</a>
    <a href="search.php" class="nav-link">Flights</a>
    <a href="bookings.php" class="nav-link active">My Bookings</a>
    <span style="padding:8px 14px;font-size:14px;color:#0ea5e9;font-weight:600;"><i class="fa-solid fa-circle-user"></i> <?= htmlspecialchars($_SESSION['user_fname']) ?></span>
    <a href="logout.php" class="btn btn-outline btn-sm">Logout</a>
  </div>
</nav>
<div class="container section">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px">
    <div>
      <h1 style="font-family:'Outfit',sans-serif;font-size:26px;font-weight:800">My Bookings</h1>
      <p class="text-muted text-sm"><?= count($bookings) ?> booking<?= count($bookings)!=1?'s':'' ?></p>
    </div>
    <a href="index.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Book New Flight</a>
  </div>

  <?php if (empty($bookings)): ?>
  <div class="empty">
    <div class="empty-icon">📋</div>
    <h3>No bookings yet</h3>
    <p>Search and book your first flight!</p>
    <a href="index.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Book New Flight</a>  </div>
  <?php else: ?>
  <?php foreach ($bookings as $b):
    $smap = ['Confirmed'=>'s-confirmed','Cancelled'=>'s-cancelled','Pending'=>'s-pending'];
    $scls = $smap[$b['Book_Status']] ?? 's-pending';
    $dep  = new DateTime($b['Flght_DepTime']);
    $arr  = new DateTime($b['Flght_ArrTime']);
    $dur  = floor(($arr->getTimestamp()-$dep->getTimestamp())/3600).'h '.round((($arr->getTimestamp()-$dep->getTimestamp())%3600)/60).'m';
    $can_cancel = $b['Book_Status']==='Confirmed' && $dep > new DateTime();
  ?>
  <div class="booking-card">
    <div class="booking-header">
      <div class="booking-ref">Booking Ref: <strong><?= htmlspecialchars($b['Book_Ref'] ?? '#'.$b['Book_Id']) ?></strong>
        <span class="text-muted text-sm" style="margin-left:8px"><?= $b['Book_Date'] ?></span>
      </div>
      <div style="display:flex;gap:8px;align-items:center">
        <span class="status-pill <?= $scls ?>"><?= $b['Book_Status'] ?></span>
        <?php if ($can_cancel): ?>
        <form method="POST" onsubmit="return confirm('Cancel this booking?')">
          <input type="hidden" name="cancel_id" value="<?= $b['Book_Id'] ?>">
          <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:1fr auto;gap:16px;align-items:center">
      <div class="route-wrap">
        <div style="text-align:center">
          <div class="time-xl"><?= $dep->format('H:i') ?></div>
          <div class="apt-code"><?= $b['Flght_DepAir'] ?></div>
          <div class="apt-city"><?= htmlspecialchars($b['dep_city']) ?></div>
        </div>
        <div class="route-mid">
          <div class="dur-badge"><?= $dur ?></div>
          <div class="route-line"></div>
        </div>
        <div style="text-align:center">
          <div class="time-xl"><?= $arr->format('H:i') ?></div>
          <div class="apt-code"><?= $b['Flght_ArrAir'] ?></div>
          <div class="apt-city"><?= htmlspecialchars($b['arr_city']) ?></div>
        </div>
      </div>
      <div style="text-align:right">
        <div style="font-family:'Outfit',sans-serif;font-size:26px;font-weight:900;color:var(--primary)">₱<?= number_format($b['Pymt_AmountPaid']) ?></div>
        <div class="text-muted text-sm"><?= $b['Pymt_Method'] ?> · <?= $b['Pymt_Status'] ?></div>
        <div class="text-sm" style="margin-top:4px"><?= $b['Flght_No'] ?> · <?= htmlspecialchars($b['TProv_Name']) ?></div>
      </div>
    </div>
    <?php if ($b['Pass_FName']): ?>
    <div style="border-top:1px solid var(--border);margin-top:14px;padding-top:12px;font-size:13px;color:var(--muted)">
      <i class="fa-solid fa-user"></i> <?= htmlspecialchars($b['Pass_FName'].' '.$b['Pass_LName']) ?>
      &nbsp;·&nbsp; Passport: <?= htmlspecialchars($b['Pass_PassNo']) ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>
</body></html>
