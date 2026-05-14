<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }

$flight_id = intval($_GET['flight_id'] ?? 0);
$pax       = max(1, intval($_GET['passengers'] ?? 1));
$class     = sanitize($conn, $_GET['class'] ?? 'economy');

if (!$flight_id) { header('Location: search.php'); exit; }

$price_col  = $class === 'business' ? 'f.Flight_PriceBusiness' : 'f.Flight_Price';
$seats_avail= $class === 'business' ? '(f.Flight_SeatsBiz - f.Flight_BookedBiz)' : '(f.Flight_SeatsEco - f.Flight_BookedEco)';

$sql = "SELECT f.*, tp.TProv_Name, tp.TProv_Id,
        $price_col AS display_price,
        $seats_avail AS avail_seats,
        a1.Air_City AS dep_city, a2.Air_City AS arr_city,
        a1.Air_Name AS dep_airport, a2.Air_Name AS arr_airport
        FROM Flight f
        JOIN Travel_Provider tp ON f.TProv_Id = tp.TProv_Id
        JOIN Airport a1 ON f.Flght_DepAir = a1.Air_Code
        JOIN Airport a2 ON f.Flght_ArrAir = a2.Air_Code
        WHERE f.Flght_Id = $flight_id AND f.Flight_Status='active'";
$f = $conn->query($sql)->fetch_assoc();
if (!$f) { header('Location: search.php'); exit; }

$price  = floatval($f['display_price']);
$total  = $price * $pax;
$taxes  = round($total * 0.12);
$grand  = $total + $taxes;
$error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname      = sanitize($conn, $_POST['pass_fname']  ?? '');
    $lname      = sanitize($conn, $_POST['pass_lname']  ?? '');
    $dob        = sanitize($conn, $_POST['pass_dob']    ?? '');
    $passno     = sanitize($conn, $_POST['pass_no']     ?? '');
    $pay_method = sanitize($conn, $_POST['pay_method']  ?? 'Credit Card');

    if (!$fname || !$lname || !$dob || !$passno) {
        $error = 'Please fill in all required passenger details.';
    } else {
        $conn->begin_transaction();
        try {
            $pay_date    = date('Y-m-d');
            $pymt_status = 'Paid';
            $book_status = 'Confirmed';

            $conn->query("INSERT INTO Payment (Pymt_Method, Pymt_Date, Pymt_Status, Pymt_AmountPaid)
              VALUES ('$pay_method','$pay_date','$pymt_status',$grand)");
            $pymt_id = $conn->insert_id;

            $book_ref = 'DW' . strtoupper(substr(uniqid(), -6));
            $user_id  = intval($_SESSION['user_id']);
            $tprov_id = intval($f['TProv_Id']);
            $conn->query("INSERT INTO Booking (User_Id, TProv_Id, Pymt_Id, Book_Date, Book_Status, Book_Total, Book_Ref)
              VALUES ($user_id, $tprov_id, $pymt_id, '$pay_date', '$book_status', $grand, '$book_ref')");
            $book_id = $conn->insert_id;

            $conn->query("INSERT INTO Passenger (Book_Id, Pass_FName, Pass_LName, Pass_Dob, Pass_PassNo)
              VALUES ($book_id, '$fname', '$lname', '$dob', '$passno')");

            if ($class === 'business') {
                $conn->query("UPDATE Flight SET Flight_BookedBiz = Flight_BookedBiz + $pax WHERE Flght_Id = $flight_id");
            } else {
                $conn->query("UPDATE Flight SET Flight_BookedEco = Flight_BookedEco + $pax WHERE Flght_Id = $flight_id");
            }

            $conn->commit();
            header("Location: booking_success.php?ref=$book_ref");
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $error = 'Booking failed. Please try again.';
        }
    }
}

$dep = new DateTime($f['Flght_DepTime']);
$arr = new DateTime($f['Flght_ArrTime']);
$dur_min = ($arr->getTimestamp() - $dep->getTimestamp()) / 60;
$dur = floor($dur_min/60).'h '.($dur_min%60).'m';
$is_overnight = $arr->format('Y-m-d') > $dep->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Book Flight – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
  body { background:#f1f5f9; }
  .book-wrap { max-width:820px; margin:0 auto; padding:32px 20px 60px; }
  .book-title { font-family:'Outfit',sans-serif; font-size:28px; font-weight:900; color:#0f172a; margin-bottom:6px; }
  .book-sub   { font-size:13px; color:#64748b; margin-bottom:28px; }

  /* Steps */
  .steps { display:flex; align-items:center; margin-bottom:28px; }
  .step  { display:flex; align-items:center; gap:8px; font-size:12px; font-weight:700; color:#94a3b8; }
  .step.done   { color:#10b981; }
  .step.active { color:#0ea5e9; }
  .step-num { width:26px; height:26px; border-radius:50%; border:2px solid currentColor; display:flex; align-items:center; justify-content:center; font-size:11px; font-weight:800; flex-shrink:0; }
  .step-line { flex:1; height:2px; background:#e2e8f0; margin:0 8px; }

  /* Cards */
  .bcard { background:#fff; border:1.5px solid #e2e8f0; border-radius:16px; padding:24px; margin-bottom:16px; }
  .bcard-title { font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:#64748b; margin-bottom:18px; display:flex; align-items:center; gap:8px; }
  .bcard-title i { color:#0ea5e9; }

  /* Flight summary */
  .flight-summary { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; }
  .fs-time { font-family:'Outfit',sans-serif; font-size:36px; font-weight:900; color:#0f172a; line-height:1; }
  .fs-code { font-size:14px; font-weight:700; color:#64748b; margin-top:2px; }
  .fs-city { font-size:12px; color:#94a3b8; }
  .fs-mid  { flex:1; display:flex; flex-direction:column; align-items:center; gap:6px; min-width:100px; }
  .fs-dur  { font-size:12px; font-weight:700; color:#64748b; background:#f1f5f9; padding:4px 12px; border-radius:20px; }
  .fs-line { width:100%; display:flex; align-items:center; }
  .fs-lns  { flex:1; height:2px; background:#e2e8f0; }
  .fs-icon { color:#0ea5e9; font-size:14px; margin:0 6px; }
  .fs-dir  { font-size:11px; font-weight:700; color:#10b981; }
  .fs-meta { margin-top:16px; padding-top:14px; border-top:1px solid #f1f5f9; display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
  .fs-pill { padding:4px 12px; border-radius:20px; font-size:11px; font-weight:700; }

  /* Itinerary */
  .itin-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; }
  .itin-date   { font-size:13px; font-weight:700; color:#0ea5e9; }
  .itin-route  { font-size:11px; color:#64748b; margin-top:2px; }

  .itin-timeline { position:relative; padding-left:20px; }
  .itin-dot-wrap { position:absolute; left:0; top:0; bottom:0; display:flex; flex-direction:column; align-items:center; }
  .itin-dot { width:12px; height:12px; border-radius:50%; background:#0ea5e9; border:2px solid #fff; box-shadow:0 0 0 2px #0ea5e9; flex-shrink:0; margin-top:4px; }
  .itin-dot.green { background:#10b981; box-shadow:0 0 0 2px #10b981; }
  .itin-vline { flex:1; width:2px; background:#e2e8f0; margin:4px 0; }

  .itin-stop { margin-bottom:20px; position:relative; }
  .itin-stop-time { font-family:'Outfit',sans-serif; font-size:20px; font-weight:900; color:#0f172a; }
  .itin-stop-date { font-size:11px; font-weight:700; color:#64748b; margin-bottom:4px; }
  .itin-stop-airport { font-size:13px; font-weight:700; color:#0f172a; }
  .itin-stop-name { font-size:11px; color:#64748b; margin-bottom:8px; }

  .itin-flight-info { background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px; margin:8px 0; }
  .itin-airline { font-size:13px; font-weight:700; color:#0f172a; margin-bottom:4px; }
  .itin-flno   { font-size:12px; color:#64748b; margin-bottom:6px; }
  .itin-tags   { display:flex; flex-wrap:wrap; gap:6px; }
  .itin-tag    { padding:3px 10px; border-radius:20px; font-size:10px; font-weight:700; background:#e0f2fe; color:#0369a1; }
  .itin-tag.green { background:#d1fae5; color:#065f46; }
  .itin-tag.orange { background:#fef3c7; color:#92400e; }

  .itin-dur-block { display:flex; align-items:center; gap:8px; margin:6px 0; font-size:12px; color:#64748b; }
  .itin-dur-block i { color:#94a3b8; }

  .itin-amenities { display:flex; gap:12px; margin-top:8px; flex-wrap:wrap; }
  .itin-amenity   { font-size:11px; color:#64748b; display:flex; align-items:center; gap:4px; }

  .overnight-badge { background:#fef3c7; color:#92400e; border:1px solid #fde68a; border-radius:8px; padding:6px 12px; font-size:11px; font-weight:700; display:inline-flex; align-items:center; gap:6px; margin-top:6px; }

  /* Form fields */
  .form-grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px; }
  .form-grid-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:14px; margin-bottom:14px; }
  .form-grid-1 { display:grid; grid-template-columns:1fr; gap:14px; margin-bottom:14px; }
  .fg label { display:block; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:#64748b; margin-bottom:6px; }
  .fg input, .fg select { width:100%; padding:11px 14px; border:1.5px solid #e2e8f0; border-radius:10px; font-size:14px; color:#0f172a; font-family:inherit; outline:none; transition:border .15s; box-sizing:border-box; background:#fff; }
  .fg input:focus, .fg select:focus { border-color:#0ea5e9; box-shadow:0 0 0 3px rgba(14,165,233,.1); }
  .fg .field-hint { font-size:11px; color:#94a3b8; margin-top:4px; }

  /* Payment */
  .pay-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:6px; }
  .pay-opt  { border:1.5px solid #e2e8f0; border-radius:12px; padding:14px 10px; text-align:center; cursor:pointer; transition:all .15s; background:#fff; display:flex; flex-direction:column; align-items:center; gap:6px; }
  .pay-opt:hover  { border-color:#0ea5e9; background:#f0f9ff; }
  .pay-opt.active { border-color:#0ea5e9; background:#e0f2fe; }
  .pay-opt .pay-icon { font-size:22px; }
  .pay-opt .pay-name { font-size:12px; font-weight:700; color:#0f172a; }
  .pay-opt .pay-sub  { font-size:10px; color:#64748b; }

  /* Price */
  .price-row { display:flex; justify-content:space-between; font-size:14px; padding:8px 0; border-bottom:1px solid #f1f5f9; color:#334155; }
  .price-row:last-child { border:none; }
  .price-row.total { font-size:18px; font-weight:800; color:#0f172a; padding-top:12px; }
  .price-row.total span:last-child { color:#0ea5e9; }

  .pay-btn { width:100%; padding:16px; background:linear-gradient(135deg,#0ea5e9,#0284c7); color:#fff; border:none; border-radius:12px; font-size:16px; font-weight:800; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:10px; margin-top:16px; transition:all .2s; font-family:inherit; }
  .pay-btn:hover { background:linear-gradient(135deg,#0284c7,#0369a1); transform:translateY(-1px); box-shadow:0 4px 16px rgba(14,165,233,.3); }

  .alert-error { background:#fef2f2; border:1.5px solid #fecaca; border-radius:10px; padding:12px 16px; font-size:13px; color:#dc2626; margin-bottom:16px; display:flex; align-items:center; gap:8px; }
  .info-badge  { background:#f0f9ff; border:1px solid #bae6fd; border-radius:8px; padding:10px 14px; font-size:12px; color:#0369a1; display:flex; align-items:center; gap:8px; margin-bottom:14px; }

  @media(max-width:600px){
    .form-grid-2,.form-grid-3,.pay-grid{ grid-template-columns:1fr; }
    .flight-summary{ flex-direction:column; text-align:center; }
  }
</style>
</head>
<body>
<nav class="navbar">
  <a href="index.php" class="logo"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links">
    <a href="bookings.php" class="nav-link">My Bookings</a>
    <a href="logout.php" class="btn btn-outline btn-sm">Logout</a>
  </div>
</nav>

<div class="book-wrap">
  <h1 class="book-title">Complete Your Booking</h1>
  <p class="book-sub">Review your flight details and confirm your booking below.</p>

  <!-- Steps -->
  <div class="steps">
    <div class="step done">
      <div class="step-num"><i class="fa-solid fa-check" style="font-size:10px"></i></div>
      <span>Search</span>
    </div>
    <div class="step-line"></div>
    <div class="step active">
      <div class="step-num">2</div>
      <span>Passenger</span>
    </div>
    <div class="step-line"></div>
    <div class="step active">
      <div class="step-num">3</div>
      <span>Payment</span>
    </div>
    <div class="step-line"></div>
    <div class="step">
      <div class="step-num">4</div>
      <span>Confirm</span>
    </div>
  </div>

  <?php if ($error): ?>
  <div class="alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?=$error?></div>
  <?php endif; ?>

  <!-- FLIGHT DETAILS -->
  <div class="bcard">
    <div class="bcard-title"><i class="fa-solid fa-plane"></i> Flight Details</div>
    <div class="flight-summary">
      <div style="text-align:center">
        <div class="fs-time"><?=$dep->format('H:i')?></div>
        <div class="fs-code"><?=$f['Flght_DepAir']?></div>
        <div class="fs-city"><?=htmlspecialchars($f['dep_city'])?></div>
      </div>
      <div class="fs-mid">
        <div class="fs-dur"><?=$dur?></div>
        <div class="fs-line"><div class="fs-lns"></div><span class="fs-icon">✈</span><div class="fs-lns"></div></div>
        <div class="fs-dir">Direct Flight</div>
      </div>
      <div style="text-align:center">
        <div class="fs-time"><?=$arr->format('H:i')?></div>
        <div class="fs-code"><?=$f['Flght_ArrAir']?></div>
        <div class="fs-city"><?=htmlspecialchars($f['arr_city'])?></div>
      </div>
    </div>
    <div class="fs-meta">
      <span style="font-size:13px;color:#64748b"><i class="fa-regular fa-calendar" style="margin-right:4px"></i><?=$dep->format('l, F j, Y')?></span>
      <span style="font-size:13px;color:#64748b"><i class="fa-solid fa-plane-up" style="margin-right:4px"></i><?=htmlspecialchars($f['Flght_No'])?> · <?=htmlspecialchars($f['TProv_Name'])?></span>
      <span class="fs-pill" style="background:<?=$class==='business'?'#dbeafe':'#d1fae5'?>;color:<?=$class==='business'?'#1d4ed8':'#065f46'?>"><?=ucfirst($class)?></span>
      <span class="fs-pill" style="background:#f1f5f9;color:#334155"><i class="fa-solid fa-user" style="margin-right:3px"></i><?=$pax?> Passenger<?=$pax>1?'s':''?></span>
    </div>
  </div>

  <!-- ITINERARY -->
  <div class="bcard">
    <div class="bcard-title"><i class="fa-solid fa-map"></i> Flight Itinerary</div>

    <div class="itin-header">
      <div>
        <div class="itin-date"><?=$dep->format('D, d M Y')?></div>
        <div class="itin-route"><?=htmlspecialchars($f['dep_city'])?> (<?=$f['Flght_DepAir']?>) → <?=htmlspecialchars($f['arr_city'])?> (<?=$f['Flght_ArrAir']?>)</div>
      </div>
      <div style="text-align:right;font-size:12px;color:#64748b">
        <div style="font-weight:700;color:#0f172a"><?=$dur?></div>
        <div>Direct Flight</div>
      </div>
    </div>

    <!-- Timeline -->
    <div style="position:relative;padding-left:30px;">

      <!-- Vertical line -->
      <div style="position:absolute;left:5px;top:16px;bottom:16px;width:2px;background:#e2e8f0;"></div>

      <!-- Departure stop -->
      <div style="position:relative;margin-bottom:0;">
        <div style="position:absolute;left:-30px;top:4px;width:12px;height:12px;border-radius:50%;background:#0ea5e9;border:2px solid #fff;box-shadow:0 0 0 2px #0ea5e9;"></div>
        <div style="font-size:11px;font-weight:700;color:#0ea5e9;margin-bottom:2px;"><?=$dep->format('D, d M Y')?></div>
        <div style="display:flex;align-items:baseline;gap:10px;margin-bottom:2px;">
          <span style="font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;color:#0f172a;"><?=$dep->format('H:i')?></span>
          <span style="font-size:13px;font-weight:700;color:#0f172a;"><?=$f['Flght_DepAir']?></span>
        </div>
        <div style="font-size:13px;font-weight:600;color:#0f172a;"><?=htmlspecialchars($f['dep_airport'] ?? $f['dep_city'].' International Airport')?></div>
        <div style="font-size:11px;color:#64748b;margin-bottom:14px;"><?=htmlspecialchars($f['dep_city'])?></div>

        <!-- Flight info block -->
        <div style="background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin:4px 0 14px;">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:8px;">
            <div>
              <div style="font-size:13px;font-weight:800;color:#0f172a;margin-bottom:2px;"><?=htmlspecialchars($f['TProv_Name'])?></div>
              <div style="font-size:12px;color:#64748b;margin-bottom:8px;"><?=htmlspecialchars($f['Flght_No'])?></div>
              <div style="display:flex;flex-wrap:wrap;gap:6px;">
                <span style="padding:3px 10px;border-radius:20px;font-size:10px;font-weight:700;background:<?=$class==='business'?'#dbeafe':'#d1fae5'?>;color:<?=$class==='business'?'#1d4ed8':'#065f46'?>;"><?=ucfirst($class)?></span>
                <span style="padding:3px 10px;border-radius:20px;font-size:10px;font-weight:700;background:#e0f2fe;color:#0369a1;">Direct</span>
                <?php if($is_overnight): ?>
                <span style="padding:3px 10px;border-radius:20px;font-size:10px;font-weight:700;background:#fef3c7;color:#92400e;">🌙 Overnight Flight</span>
                <?php endif; ?>
              </div>
            </div>
            <div style="text-align:right;">
              <div style="font-size:12px;font-weight:700;color:#0f172a;"><?=$dur?></div>
              <div style="font-size:11px;color:#64748b;">Flight duration</div>
            </div>
          </div>

          <!-- Amenities -->
          <div style="border-top:1px solid #e2e8f0;margin-top:12px;padding-top:10px;display:flex;flex-wrap:wrap;gap:14px;">
            <span style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:5px;">
              <i class="fa-solid fa-suitcase-rolling" style="color:#0ea5e9;"></i>
              Checked Baggage: 1 × 23 kg
            </span>
            <span style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:5px;">
              <i class="fa-solid fa-bag-shopping" style="color:#0ea5e9;"></i>
              Cabin Baggage: 1 × 7 kg
            </span>
            <span style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:5px;">
              <i class="fa-solid fa-wifi" style="color:#0ea5e9;"></i>
              Wi-Fi available
            </span>
            <span style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:5px;">
              <i class="fa-solid fa-utensils" style="color:#0ea5e9;"></i>
              Meal included
            </span>
          </div>

          <!-- Fees -->
          <div style="border-top:1px solid #e2e8f0;margin-top:10px;padding-top:10px;display:flex;flex-wrap:wrap;gap:16px;">
            <span style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:5px;">
              <i class="fa-solid fa-rotate" style="color:#f59e0b;"></i>
              Change fee ₱<?=number_format($price * 0.2, 0)?>+
            </span>
            <span style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:5px;">
              <i class="fa-solid fa-xmark-circle" style="color:#ef4444;"></i>
              Cancellation fee ₱<?=number_format($price * 0.25, 0)?>+
            </span>
          </div>
        </div>
      </div>

      <!-- Arrival stop -->
      <div style="position:relative;">
        <div style="position:absolute;left:-30px;top:4px;width:12px;height:12px;border-radius:50%;background:#10b981;border:2px solid #fff;box-shadow:0 0 0 2px #10b981;"></div>
        <?php if($is_overnight): ?>
        <div style="font-size:11px;font-weight:700;color:#f59e0b;margin-bottom:2px;">
          <i class="fa-solid fa-moon"></i> <?=$arr->format('D, d M Y')?> <span style="font-size:10px;background:#fef3c7;padding:2px 6px;border-radius:6px;">+1</span>
        </div>
        <?php else: ?>
        <div style="font-size:11px;font-weight:700;color:#10b981;margin-bottom:2px;"><?=$arr->format('D, d M Y')?></div>
        <?php endif; ?>
        <div style="display:flex;align-items:baseline;gap:10px;margin-bottom:2px;">
          <span style="font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;color:#0f172a;"><?=$arr->format('H:i')?></span>
          <span style="font-size:13px;font-weight:700;color:#0f172a;"><?=$f['Flght_ArrAir']?></span>
        </div>
        <div style="font-size:13px;font-weight:600;color:#0f172a;"><?=htmlspecialchars($f['arr_airport'] ?? $f['arr_city'].' International Airport')?></div>
        <div style="font-size:11px;color:#64748b;"><?=htmlspecialchars($f['arr_city'])?></div>
      </div>

    </div>
  </div>

  <form method="POST" onsubmit="return validateForm()">

    <!-- PASSENGER DETAILS -->
    <div class="bcard">
      <div class="bcard-title"><i class="fa-solid fa-user-circle"></i> Passenger Details</div>
      <div class="info-badge">
        <i class="fa-solid fa-circle-info"></i>
        Please enter details exactly as they appear on your passport or government ID.
      </div>
      <div class="form-grid-2">
        <div class="fg">
          <label>First Name <span style="color:#ef4444">*</span></label>
          <input type="text" name="pass_fname" placeholder="e.g. Juan" required value="<?=htmlspecialchars($_POST['pass_fname']??'')?>">
        </div>
        <div class="fg">
          <label>Last Name <span style="color:#ef4444">*</span></label>
          <input type="text" name="pass_lname" placeholder="e.g. Dela Cruz" required value="<?=htmlspecialchars($_POST['pass_lname']??'')?>">
        </div>
      </div>
      <div class="form-grid-3">
        <div class="fg">
          <label>Date of Birth <span style="color:#ef4444">*</span></label>
          <input type="date" name="pass_dob" id="dob-input" min="1900-01-01" max="2099-12-31" required
            value="<?=htmlspecialchars($_POST['pass_dob']??'')?>" onchange="calcAge()">
          <div class="field-hint">Format: MM/DD/YYYY</div>
        </div>
        <div class="fg">
          <label>Age</label>
          <input type="number" name="pass_age" id="age-input" placeholder="Auto-calculated" readonly
            value="<?=htmlspecialchars($_POST['pass_age']??'')?>" style="background:#f8fafc;cursor:not-allowed;">
          <div class="field-hint">Auto-filled from DOB</div>
        </div>
        <div class="fg">
          <label>Gender</label>
          <select name="pass_gender">
            <option value="">Select gender</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
            <option value="Other">Other</option>
            <option value="Prefer not to say">Prefer not to say</option>
          </select>
        </div>
      </div>
      <div class="form-grid-2">
        <div class="fg">
          <label>Passport / ID Number <span style="color:#ef4444">*</span></label>
          <input type="text" name="pass_no" placeholder="e.g. A12345678" required value="<?=htmlspecialchars($_POST['pass_no']??'')?>">
          <div class="field-hint">Passport, PhilSys, or any valid government ID</div>
        </div>
        <div class="fg">
          <label>Nationality</label>
          <select name="pass_nationality">
            <option value="Filipino" selected>Filipino</option>
            <option value="American">American</option>
            <option value="British">British</option>
            <option value="Chinese">Chinese</option>
            <option value="Japanese">Japanese</option>
            <option value="Korean">Korean</option>
            <option value="Singaporean">Singaporean</option>
            <option value="Other">Other</option>
          </select>
        </div>
      </div>
      <div class="form-grid-2">
        <div class="fg">
          <label>Email Address</label>
          <input type="email" name="pass_email" placeholder="e.g. juan@email.com" value="<?=htmlspecialchars($_POST['pass_email']??'')?>">
          <div class="field-hint">Booking confirmation will be sent here</div>
        </div>
        <div class="fg">
          <label>Contact Number</label>
          <input type="tel" name="pass_contact" placeholder="e.g. 09123456789" value="<?=htmlspecialchars($_POST['pass_contact']??'')?>">
        </div>
      </div>
    </div>

    <!-- PAYMENT METHOD -->
    <div class="bcard">
      <div class="bcard-title"><i class="fa-solid fa-credit-card"></i> Payment Method</div>
      <div class="pay-grid">
        <div class="pay-opt active" onclick="selectPay(this,'Credit Card')">
          <input type="radio" name="pay_method" value="Credit Card" checked style="display:none">
          <span class="pay-icon">💳</span>
          <span class="pay-name">Credit Card</span>
          <span class="pay-sub">Visa / Mastercard</span>
        </div>
        <div class="pay-opt" onclick="selectPay(this,'Debit Card')">
          <input type="radio" name="pay_method" value="Debit Card" style="display:none">
          <span class="pay-icon">🏦</span>
          <span class="pay-name">Debit Card</span>
          <span class="pay-sub">Bank account</span>
        </div>
        <div class="pay-opt" onclick="selectPay(this,'GCash')">
          <input type="radio" name="pay_method" value="GCash" style="display:none">
          <span class="pay-icon">📱</span>
          <span class="pay-name">GCash</span>
          <span class="pay-sub">e-Wallet</span>
        </div>
        <div class="pay-opt" onclick="selectPay(this,'Maya')">
          <input type="radio" name="pay_method" value="Maya" style="display:none">
          <span class="pay-icon">💚</span>
          <span class="pay-name">Maya</span>
          <span class="pay-sub">e-Wallet</span>
        </div>
        <div class="pay-opt" onclick="selectPay(this,'PayPal')">
          <input type="radio" name="pay_method" value="PayPal" style="display:none">
          <span class="pay-icon">🌐</span>
          <span class="pay-name">PayPal</span>
          <span class="pay-sub">Online payment</span>
        </div>
        <div class="pay-opt" onclick="selectPay(this,'Bank Transfer')">
          <input type="radio" name="pay_method" value="Bank Transfer" style="display:none">
          <span class="pay-icon">🏧</span>
          <span class="pay-name">Bank Transfer</span>
          <span class="pay-sub">Online banking</span>
        </div>
      </div>
      <div style="font-size:11px;color:#64748b;display:flex;align-items:center;gap:6px;margin-top:10px;">
        <i class="fa-solid fa-shield-halved" style="color:#10b981"></i>
        All transactions are SSL encrypted and secure.
      </div>
    </div>

    <!-- PRICE SUMMARY -->
    <div class="bcard">
      <div class="bcard-title"><i class="fa-solid fa-receipt"></i> Price Summary</div>
      <div class="price-row"><span><?=$pax?> pax × ₱<?=number_format($price)?></span><span>₱<?=number_format($total)?></span></div>
      <div class="price-row"><span>Taxes & Fees (12%)</span><span>₱<?=number_format($taxes)?></span></div>
      <div class="price-row"><span>Service Fee</span><span style="color:#10b981">FREE</span></div>
      <div class="price-row total"><span>Total Amount</span><span>₱<?=number_format($grand)?></span></div>

      <button type="submit" class="pay-btn">
        <i class="fa-solid fa-lock"></i> Confirm & Pay ₱<?=number_format($grand)?>
      </button>

      <div style="display:flex;justify-content:center;gap:20px;margin-top:14px;flex-wrap:wrap">
        <span style="font-size:11px;color:#94a3b8"><i class="fa-solid fa-rotate-left" style="margin-right:4px"></i>Free cancellation within 24h</span>
        <span style="font-size:11px;color:#94a3b8"><i class="fa-solid fa-shield-halved" style="margin-right:4px;color:#10b981"></i>Secure payment</span>
        <span style="font-size:11px;color:#94a3b8"><i class="fa-solid fa-headset" style="margin-right:4px"></i>24/7 Support</span>
      </div>
    </div>
  </form>
</div>

<script>
function calcAge() {
  const dob = document.getElementById('dob-input').value;
  if (!dob) return;
  const today = new Date();
  const birth = new Date(dob);
  let age = today.getFullYear() - birth.getFullYear();
  const m = today.getMonth() - birth.getMonth();
  if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age--;
  document.getElementById('age-input').value = age >= 0 ? age : '';
}

function selectPay(el, method) {
  document.querySelectorAll('.pay-opt').forEach(o => o.classList.remove('active'));
  el.classList.add('active');
  el.querySelector('input[type=radio]').checked = true;
}

function validateForm() {
  const dob = document.getElementById('dob-input').value;
  if (!dob) { alert('Please enter date of birth.'); return false; }
  const age = parseInt(document.getElementById('age-input').value);
  if (isNaN(age) || age < 0 || age > 120) { alert('Please enter a valid date of birth.'); return false; }
  return true;
}
</script>
</body>
</html>