<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = intval($_SESSION['user_id']);
$msg = ''; $msg_type = 'success';

// ── CANCEL ────────────────────────────────────────────────────
if (isset($_POST['cancel_id'])) {
    $bid = intval($_POST['cancel_id']);
    $chk = $conn->query("SELECT Book_Id,Book_Status FROM Booking WHERE Book_Id=$bid AND User_Id=$uid")->fetch_assoc();
    if ($chk && in_array($chk['Book_Status'],['Pending','Confirmed'])) {
        $conn->query("UPDATE Booking SET Book_Status='Cancelled' WHERE Book_Id=$bid AND User_Id=$uid");
        $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Refunded' WHERE b.Book_Id=$bid");
        $msg = "Booking cancelled. Your payment will be refunded."; $msg_type = 'danger';
    }
}

// ── DELETE BOOKING ────────────────────────────────────────────
if (isset($_POST['delete_id'])) {
    $bid = intval($_POST['delete_id']);
    $chk = $conn->query("SELECT b.Book_Id, b.Pymt_Id FROM Booking b WHERE b.Book_Id=$bid AND b.User_Id=$uid")->fetch_assoc();
    if ($chk) {
        $pymt_id = intval($chk['Pymt_Id']);
        // Delete in order: Passenger → Booking → Payment
        $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
        $conn->query("DELETE FROM Booking WHERE Book_Id=$bid AND User_Id=$uid");
        $conn->query("DELETE FROM Payment WHERE Pymt_Id=$pymt_id");
        $msg = "Booking deleted permanently."; $msg_type = 'danger';
    }
}

// ── EDIT PASSENGER ────────────────────────────────────────────
if (isset($_POST['edit_book_id'])) {
    $bid   = intval($_POST['edit_book_id']);
    $fname = sanitize($conn, trim($_POST['pass_fname']  ?? ''));
    $lname = sanitize($conn, trim($_POST['pass_lname']  ?? ''));
    $passno= sanitize($conn, trim($_POST['pass_passno'] ?? ''));
    $chk   = $conn->query("SELECT Book_Id FROM Booking WHERE Book_Id=$bid AND User_Id=$uid")->fetch_assoc();
    if ($chk && $fname && $lname && $passno) {
        $pax = $conn->query("SELECT Pass_Id FROM Passenger WHERE Book_Id=$bid")->fetch_assoc();
        if ($pax) $conn->query("UPDATE Passenger SET Pass_FName='$fname',Pass_LName='$lname',Pass_PassNo='$passno' WHERE Book_Id=$bid");
        else       $conn->query("INSERT INTO Passenger(Book_Id,Pass_FName,Pass_LName,Pass_PassNo) VALUES($bid,'$fname','$lname','$passno')");
        $msg = "Passenger details updated.";
    }
}

// ── FETCH BOOKINGS — newest first ─────────────────────────────
// ORDER BY Book_Id DESC ensures correct order when multiple bookings share the same date
$sql = "SELECT b.*, p.Pymt_Method, p.Pymt_AmountPaid, p.Pymt_Status,
        f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir, f.Flght_DepTime, f.Flght_ArrTime,
        a1.Air_City AS dep_city, a2.Air_City AS arr_city,
        tp.TProv_Name, pas.Pass_FName, pas.Pass_LName, pas.Pass_PassNo
        FROM Booking b
        JOIN Payment p  ON b.Pymt_Id   = p.Pymt_Id
        JOIN Flight f   ON b.TProv_Id  = f.TProv_Id
        JOIN travel_provider tp ON b.TProv_Id = tp.TProv_Id
        JOIN airport a1 ON f.Flght_DepAir = a1.Air_Code
        JOIN airport a2 ON f.Flght_ArrAir = a2.Air_Code
        LEFT JOIN Passenger pas ON pas.Book_Id = b.Book_Id
        WHERE b.User_Id=$uid
        GROUP BY b.Book_Id
        ORDER BY b.Book_Id DESC";
$bookings = [];
$res = $conn->query($sql);
if ($res) while ($r = $res->fetch_assoc()) $bookings[] = $r;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>My Bookings – Wego</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
/* ════════════════════════════════════════
   SAKURA BASE
════════════════════════════════════════ */
:root{
  --sk:#e11d48; --sk-dark:#be123c; --sk-deeper:#9f1239;
  --sk-light:#fce7f3; --sk-lighter:#fdf2f8;
  --sk-pink:#fda4af; --sk-pink2:#fecdd3;
  --dark:#1a0208; --dark2:#3d0818;
}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--sk-lighter);font-family:'Outfit',sans-serif;color:#0f172a;min-height:100vh}

/* ── PETALS ── */
.petal{position:fixed;pointer-events:none;width:10px;height:10px;
  background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);
  border-radius:50% 0 50% 0;opacity:.45;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.6}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

/* ── NAVBAR ── */
.navbar{background:rgba(26,2,8,.88);backdrop-filter:blur(12px);padding:0 32px;height:60px;
  display:flex;align-items:center;justify-content:space-between;
  border-bottom:1px solid rgba(225,29,72,.2);position:sticky;top:0;z-index:100}
.wego-logo{font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;text-decoration:none;display:flex;align-items:center}
.wego-logo .pk{color:#fda4af}.wego-logo .wh{color:#fff}.wego-logo .dot{color:#fda4af;font-size:26px}
.nav-links{display:flex;align-items:center;gap:8px}
.nav-link{color:rgba(255,255,255,.7);text-decoration:none;font-size:14px;font-weight:600;padding:8px 14px;border-radius:8px;transition:all .15s}
.nav-link:hover{color:#fff;background:rgba(255,255,255,.08)}
.nav-link.active{color:#fda4af}
.user-chip{display:flex;align-items:center;gap:6px;background:rgba(253,164,175,.15);border:1px solid rgba(253,164,175,.3);padding:6px 14px;border-radius:20px;color:#fda4af;font-size:13px;font-weight:700}
.btn-logout{background:transparent;color:rgba(255,255,255,.6);border:1.5px solid rgba(255,255,255,.2);border-radius:8px;padding:7px 16px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;text-decoration:none;transition:all .15s}
.btn-logout:hover{border-color:#fda4af;color:#fda4af}

/* ── PAGE ── */
.page{max-width:860px;margin:0 auto;padding:36px 24px 60px;position:relative;z-index:1}

/* ── PAGE HEADER ── */
.page-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:28px}
.page-title{font-size:28px;font-weight:900;color:var(--dark);letter-spacing:-.3px}
.page-sub{font-size:14px;color:#64748b;margin-top:4px;font-weight:500}
.btn-book{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:12px;
  padding:11px 24px;font-size:14px;font-weight:700;cursor:pointer;display:flex;align-items:center;
  gap:8px;text-decoration:none;transition:all .15s;box-shadow:0 4px 14px rgba(225,29,72,.3);font-family:inherit}
.btn-book:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(225,29,72,.4)}

/* ── BOOKING CARD ── */
.bcard{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:18px;margin-bottom:14px;
  overflow:hidden;cursor:pointer;transition:all .2s;position:relative}
.bcard:hover{border-color:var(--sk);box-shadow:0 6px 28px rgba(225,29,72,.13);transform:translateY(-2px)}
.bcard.st-confirmed{border-left:4px solid #10b981}
.bcard.st-pending{border-left:4px solid #f59e0b}
.bcard.st-cancelled{border-left:4px solid #ef4444;opacity:.85}

/* Card header */
.bc-head{display:flex;justify-content:space-between;align-items:center;padding:14px 20px 10px;border-bottom:1px solid #fce7f3}
.bc-ref{font-size:13px;color:#64748b;font-weight:500}
.bc-ref strong{color:var(--sk);font-weight:800;font-size:14px}
.bc-date{font-size:12px;color:#94a3b8;margin-left:8px}
.bc-right{display:flex;align-items:center;gap:10px}
.bc-chevron{color:#94a3b8;font-size:12px}

/* Status pills */
.spill{padding:4px 12px;border-radius:20px;font-size:11px;font-weight:700}
.sp-conf{background:#d1fae5;color:#065f46}
.sp-pend{background:#fef3c7;color:#92400e}
.sp-canc{background:#fee2e2;color:#991b1b}

/* Card body */
.bc-body{display:grid;grid-template-columns:1fr auto;gap:20px;align-items:center;padding:16px 20px}

/* Route section */
.route-wrap{display:flex;align-items:center;gap:14px}
.tm-xl{font-family:'Outfit',sans-serif;font-size:32px;font-weight:900;color:#0f172a;line-height:1}
.apt-code{font-size:14px;font-weight:700;color:#64748b;margin-top:2px}
.apt-city{font-size:11px;color:#94a3b8;margin-top:1px}
.route-mid{flex:1;min-width:100px;display:flex;flex-direction:column;align-items:center;gap:5px}
.dur-badge{font-size:11px;font-weight:700;color:var(--sk);background:var(--sk-light);padding:3px 12px;border-radius:20px}
.route-line{width:100%;display:flex;align-items:center}
.rl-seg{flex:1;height:2px;background:var(--sk-pink2);border-radius:1px}
.rl-plane{color:var(--sk);font-size:14px;margin:0 6px}

/* Price section */
.price-wrap{text-align:right;flex-shrink:0}
.price-main{font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;color:var(--sk);line-height:1}
.price-sub{font-size:12px;color:#64748b;margin-top:3px;font-weight:500}
.flight-info{font-size:12px;color:#94a3b8;margin-top:3px}

/* Passenger row */
.bc-pax{padding:10px 20px;border-top:1px solid #fce7f3;font-size:13px;color:#64748b;display:flex;align-items:center;gap:6px;background:linear-gradient(135deg,#fff5f7,#fdf2f8)}
.bc-pax i{color:var(--sk);font-size:12px}

/* ── NEWEST BADGE ── */
.newest-badge{position:absolute;top:14px;right:56px;font-size:9px;font-weight:800;
  background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;
  padding:2px 8px;border-radius:20px;text-transform:uppercase;letter-spacing:.06em}

/* ── EMPTY STATE ── */
.empty-state{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:18px;text-align:center;padding:64px 24px}

/* ── TOAST ── */
.toast{position:fixed;bottom:24px;right:24px;background:var(--dark);color:#fff;padding:14px 20px;
  border-radius:12px;font-size:14px;font-weight:600;z-index:999;
  display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);
  transform:translateY(80px);opacity:0;transition:all .3s;max-width:380px}
.toast.show{transform:translateY(0);opacity:1}
.toast-success{border-left:4px solid #10b981}
.toast-danger{border-left:4px solid #ef4444}

/* ════════════════════════════════════════
   MODALS
════════════════════════════════════════ */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(26,2,8,.6);z-index:300;
  align-items:center;justify-content:center;backdrop-filter:blur(6px);padding:20px}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:20px;width:500px;max-height:92vh;
  overflow-y:auto;box-shadow:0 24px 64px rgba(0,0,0,.3);
  animation:slideUp .25s cubic-bezier(.175,.885,.32,1.275)}
@keyframes slideUp{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}

/* Detail modal hero */
.dm-hero{background:linear-gradient(135deg,var(--dark2),var(--dark));
  padding:26px 28px 22px;border-radius:20px 20px 0 0;position:relative}
.dm-close{position:absolute;top:16px;right:16px;background:rgba(255,255,255,.15);
  border:none;width:32px;height:32px;border-radius:50%;cursor:pointer;
  font-size:15px;color:#fff;display:flex;align-items:center;justify-content:center;transition:background .15s}
.dm-close:hover{background:rgba(225,29,72,.4)}
.dm-ref-label{font-size:10px;font-weight:700;color:rgba(253,164,175,.7);text-transform:uppercase;letter-spacing:.1em;margin-bottom:4px}
.dm-ref-code{font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;color:#fff;margin-bottom:18px}
.dm-strip{display:flex;align-items:center;gap:0}
.dm-point{text-align:center}
.dm-time{font-family:'Outfit',sans-serif;font-size:30px;font-weight:900;color:#fff;line-height:1}
.dm-code{font-size:13px;font-weight:700;color:rgba(255,255,255,.8);margin-top:2px}
.dm-city{font-size:11px;color:rgba(255,255,255,.5)}
.dm-mid{flex:1;display:flex;flex-direction:column;align-items:center;gap:5px;padding:0 14px}
.dm-dur{font-size:11px;font-weight:700;color:var(--sk-pink);background:rgba(225,29,72,.2);padding:3px 12px;border-radius:20px}
.dm-line{width:100%;display:flex;align-items:center}
.dm-seg{flex:1;height:1.5px;background:rgba(255,255,255,.2)}
.dm-plane{font-size:14px;color:var(--sk-pink);margin:0 8px}
.dm-direct{font-size:10px;font-weight:700;color:#86efac}

/* Info grid */
.dm-grid{display:grid;grid-template-columns:1fr 1fr}
.dm-cell{padding:15px 22px;border-right:1px solid #fce7f3;border-bottom:1px solid #fce7f3}
.dm-cell:nth-child(2n){border-right:none}
.dm-cell-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:5px}
.dm-cell-val{font-size:14px;font-weight:700;color:#0f172a}
.dm-cell-sub{font-size:11px;color:#64748b;margin-top:2px}

/* Status pills in modal */
.pill-conf{background:#d1fae5;color:#065f46;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}
.pill-pend{background:#fef3c7;color:#92400e;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}
.pill-canc{background:#fee2e2;color:#991b1b;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}
.pill-pay{background:var(--sk-light);color:var(--sk-deeper);padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}

/* Modal actions */
.dm-actions{padding:18px 22px;display:flex;gap:10px;background:linear-gradient(135deg,#fff5f7,#fce7f3);border-radius:0 0 20px 20px}
.dm-btn{flex:1;border:none;border-radius:10px;padding:11px;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px;transition:all .15s;font-family:inherit}
.dm-btn-edit{background:#e0f2fe;color:#0369a1}
.dm-btn-edit:hover{background:#0ea5e9;color:#fff}
.dm-btn-cancel{background:#fee2e2;color:#991b1b}
.dm-btn-cancel:hover{background:#ef4444;color:#fff}
.dm-btn-delete{background:#1a0208;color:#fda4af;border:1.5px solid #3d0818}
.dm-btn-delete:hover{background:#ef4444;color:#fff;border-color:#ef4444}
.btn-delete-confirm{flex:1;background:#1a0208;color:#fda4af;border:1.5px solid #3d0818;border-radius:10px;padding:12px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s}
.btn-delete-confirm:hover{background:#ef4444;color:#fff;border-color:#ef4444}
.dm-btn-close{background:#fff;color:#64748b;border:1.5px solid var(--sk-pink2)}
.dm-btn-close:hover{border-color:var(--sk);color:var(--sk)}

/* Small modals */
.sm-box{background:#fff;border-radius:18px;padding:28px;width:420px;box-shadow:0 20px 60px rgba(0,0,0,.25)}
.sm-title{font-family:'Outfit',sans-serif;font-size:18px;font-weight:800;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;color:var(--dark)}
.sm-close{background:#fce7f3;border:none;width:30px;height:30px;border-radius:50%;cursor:pointer;font-size:14px;color:var(--sk)}
.form-field{margin-bottom:14px}
.form-field label{display:block;font-size:11px;font-weight:700;color:#64748b;margin-bottom:5px;text-transform:uppercase;letter-spacing:.06em}
.form-field input{width:100%;border:1.5px solid var(--sk-pink2);border-radius:10px;padding:11px 14px;font-size:14px;font-family:inherit;outline:none;transition:border .15s;box-sizing:border-box}
.form-field input:focus{border-color:var(--sk);box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.btn-save{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:12px;font-size:14px;font-weight:700;cursor:pointer;width:100%;margin-top:6px;font-family:inherit;box-shadow:0 3px 12px rgba(225,29,72,.25)}
.btn-save:hover{transform:translateY(-1px)}
</style>
</head>
<body>

<!-- Sakura petals -->
<div class="petal" style="left:4%;animation-duration:9s"></div>
<div class="petal" style="left:14%;animation-duration:11s;animation-delay:1.5s;width:8px;height:8px"></div>
<div class="petal" style="left:30%;animation-duration:8s;animation-delay:3s;width:12px;height:12px"></div>
<div class="petal" style="left:55%;animation-duration:12s;animation-delay:.8s"></div>
<div class="petal" style="left:72%;animation-duration:10s;animation-delay:2s;width:9px;height:9px"></div>
<div class="petal" style="left:88%;animation-duration:8.5s;animation-delay:4s"></div>
<div class="petal" style="left:95%;animation-duration:11s;animation-delay:1s;width:11px;height:11px"></div>

<!-- ── NAVBAR ── -->
<nav class="navbar">
  <a href="index.php" class="wego-logo">
    <span class="pk">W</span><span class="wh">ego</span><span class="dot">.</span>
  </a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Home</a>
    <a href="bookings.php" class="nav-link active">My Bookings</a>
    <a href="profile.php" class="nav-link">Profile</a>
    <div class="user-chip"><i class="fa-solid fa-circle-user"></i> <?=htmlspecialchars($_SESSION['user_fname'])?></div>
    <a href="logout.php" class="btn-logout">Logout</a>
  </div>
</nav>

<!-- TOAST -->
<?php if ($msg): ?>
<div id="toast-el" class="toast toast-<?=$msg_type?> show">
  <i class="fa-solid fa-<?=$msg_type==='success'?'circle-check':'triangle-exclamation'?>"></i>
  <?=htmlspecialchars($msg)?>
</div>
<script>setTimeout(()=>document.getElementById('toast-el')?.classList.remove('show'),3500)</script>
<?php endif; ?>

<!-- ── PAGE ── -->
<div class="page">

  <!-- Header -->
  <div class="page-header">
    <div>
      <div class="page-title">🌸 My Bookings</div>
      <div class="page-sub"><?=count($bookings)?> booking<?=count($bookings)!=1?'s':''?> · newest first</div>
    </div>
    <a href="index.php" class="btn-book"><i class="fa-solid fa-plus"></i> Book New Flight</a>
  </div>

  <?php if (empty($bookings)): ?>
  <!-- Empty state -->
  <div class="empty-state">
    <div style="font-size:64px;margin-bottom:16px">🌸</div>
    <h3 style="font-size:20px;font-weight:800;color:var(--dark);margin-bottom:8px">No bookings yet</h3>
    <p style="color:#64748b;margin-bottom:24px">Search and book your first flight!</p>
    <a href="index.php" class="btn-book" style="display:inline-flex">
      <i class="fa-solid fa-magnifying-glass"></i> Search Flights
    </a>
  </div>

  <?php else:
  foreach ($bookings as $idx => $b):
    $scls = ['Confirmed'=>'st-confirmed','Cancelled'=>'st-cancelled','Pending'=>'st-pending'][$b['Book_Status']] ?? 'st-pending';
    $spill= ['Confirmed'=>'sp-conf','Cancelled'=>'sp-canc','Pending'=>'sp-pend'][$b['Book_Status']] ?? 'sp-pend';
    $dep  = new DateTime($b['Flght_DepTime']);
    $arr  = new DateTime($b['Flght_ArrTime']);
    $dur  = floor(($arr->getTimestamp()-$dep->getTimestamp())/3600).'h '.round((($arr->getTimestamp()-$dep->getTimestamp())%3600)/60).'m';
    $can_cancel = in_array($b['Book_Status'],['Pending','Confirmed']);
    $can_edit   = $b['Book_Status'] !== 'Cancelled';
    $is_newest  = ($idx === 0);
    $bj = htmlspecialchars(json_encode([
      'id'       => $b['Book_Id'],
      'ref'      => $b['Book_Ref'] ?? '#'.$b['Book_Id'],
      'status'   => $b['Book_Status'],
      'date'     => $b['Book_Date'],
      'dep_time' => $dep->format('H:i'),
      'arr_time' => $arr->format('H:i'),
      'dep_air'  => $b['Flght_DepAir'],
      'arr_air'  => $b['Flght_ArrAir'],
      'dep_city' => $b['dep_city'],
      'arr_city' => $b['arr_city'],
      'dur'      => $dur,
      'flight'   => $b['Flght_No'],
      'airline'  => $b['TProv_Name'],
      'amount'   => number_format($b['Pymt_AmountPaid']),
      'pay_method'=> $b['Pymt_Method'],
      'pay_status'=> $b['Pymt_Status'],
      'fname'    => $b['Pass_FName'] ?? '',
      'lname'    => $b['Pass_LName'] ?? '',
      'passno'   => $b['Pass_PassNo'] ?? '',
      'can_edit' => $can_edit,
      'can_cancel'=> $can_cancel,
      'can_delete'=> true,  // any booking can be deleted
    ]), ENT_QUOTES);
  ?>

  <div class="bcard <?=$scls?>" onclick="openDetail(<?=$bj?>)">

    <?php if ($is_newest): ?>
    <div class="newest-badge">🌸 Latest</div>
    <?php endif; ?>

    <!-- Card header -->
    <div class="bc-head">
      <div>
        <span class="bc-ref">Booking Ref: <strong><?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?></strong></span>
        <span class="bc-date"><?=$b['Book_Date']?></span>
      </div>
      <div class="bc-right">
        <span class="spill <?=$spill?>"><?=$b['Book_Status']?></span>
        <i class="fa-solid fa-chevron-right bc-chevron"></i>
      </div>
    </div>

    <!-- Card body -->
    <div class="bc-body">
      <!-- Route -->
      <div class="route-wrap">
        <div style="text-align:center">
          <div class="tm-xl"><?=$dep->format('H:i')?></div>
          <div class="apt-code"><?=$b['Flght_DepAir']?></div>
          <div class="apt-city"><?=htmlspecialchars($b['dep_city'])?></div>
        </div>
        <div class="route-mid">
          <div class="dur-badge"><?=$dur?></div>
          <div class="route-line">
            <div class="rl-seg"></div>
            <span class="rl-plane">✈</span>
            <div class="rl-seg"></div>
          </div>
          <div style="font-size:10px;font-weight:700;color:#10b981">Direct</div>
        </div>
        <div style="text-align:center">
          <div class="tm-xl"><?=$arr->format('H:i')?></div>
          <div class="apt-code"><?=$b['Flght_ArrAir']?></div>
          <div class="apt-city"><?=htmlspecialchars($b['arr_city'])?></div>
        </div>
      </div>

      <!-- Price -->
      <div class="price-wrap">
        <div class="price-main">₱<?=number_format($b['Pymt_AmountPaid'])?></div>
        <div class="price-sub"><?=$b['Pymt_Method']?> · <?=$b['Pymt_Status']?></div>
        <div class="flight-info"><?=$b['Flght_No']?> · <?=htmlspecialchars($b['TProv_Name'])?></div>
      </div>
    </div>

    <!-- Passenger row -->
    <?php if ($b['Pass_FName']): ?>
    <div class="bc-pax">
      <i class="fa-solid fa-user"></i>
      <?=htmlspecialchars($b['Pass_FName'].' '.$b['Pass_LName'])?>
      <span style="color:#94a3b8">·</span>
      Passport: <strong><?=htmlspecialchars($b['Pass_PassNo'])?></strong>
    </div>
    <?php endif; ?>
  </div>

  <?php endforeach; endif; ?>
</div><!-- /page -->

<!-- ══════════════════════════════════════════════════════════
     DETAIL MODAL
══════════════════════════════════════════════════════════ -->
<div class="modal-bg" id="detail-modal">
  <div class="modal-box">
    <div class="dm-hero">
      <button class="dm-close" onclick="closeDetail()">✕</button>
      <div class="dm-ref-label">Booking Reference</div>
      <div class="dm-ref-code" id="dm-ref"></div>
      <div class="dm-strip">
        <div class="dm-point">
          <div class="dm-time" id="dm-dep-time"></div>
          <div class="dm-code" id="dm-dep-air"></div>
          <div class="dm-city" id="dm-dep-city"></div>
        </div>
        <div class="dm-mid">
          <div class="dm-dur" id="dm-dur"></div>
          <div class="dm-line"><div class="dm-seg"></div><span class="dm-plane">✈</span><div class="dm-seg"></div></div>
          <div class="dm-direct">Direct Flight</div>
        </div>
        <div class="dm-point">
          <div class="dm-time" id="dm-arr-time"></div>
          <div class="dm-code" id="dm-arr-air"></div>
          <div class="dm-city" id="dm-arr-city"></div>
        </div>
      </div>
    </div>

    <div class="dm-grid">
      <div class="dm-cell">
        <div class="dm-cell-label"><i class="fa-regular fa-calendar"></i> Date Booked</div>
        <div class="dm-cell-val" id="dm-date"></div>
      </div>
      <div class="dm-cell">
        <div class="dm-cell-label"><i class="fa-solid fa-plane"></i> Flight</div>
        <div class="dm-cell-val" id="dm-flight"></div>
        <div class="dm-cell-sub" id="dm-airline"></div>
      </div>
      <div class="dm-cell">
        <div class="dm-cell-label"><i class="fa-solid fa-user"></i> Passenger</div>
        <div class="dm-cell-val" id="dm-passenger"></div>
        <div class="dm-cell-sub" id="dm-passport"></div>
      </div>
      <div class="dm-cell">
        <div class="dm-cell-label"><i class="fa-solid fa-circle-check"></i> Status</div>
        <div class="dm-cell-val" id="dm-status"></div>
        <div style="margin-top:5px" id="dm-pay-pill"></div>
      </div>
      <div class="dm-cell" style="grid-column:1/-1;border-bottom:none">
        <div class="dm-cell-label"><i class="fa-solid fa-receipt"></i> Total Paid</div>
        <div style="font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;color:var(--sk)" id="dm-amount"></div>
        <div class="dm-cell-sub" id="dm-pay-method"></div>
      </div>
    </div>

    <div class="dm-actions" id="dm-actions"></div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     EDIT PASSENGER MODAL
══════════════════════════════════════════════════════════ -->
<div class="modal-bg" id="edit-modal">
  <div class="sm-box">
    <div class="sm-title">
      <span>✏️ Edit Passenger</span>
      <button class="sm-close" onclick="closeEdit()">✕</button>
    </div>
    <form method="POST" action="bookings.php">
      <input type="hidden" name="edit_book_id" id="edit-bid">
      <div class="form-field">
        <label><i class="fa-solid fa-user"></i> First Name</label>
        <input type="text" name="pass_fname" id="edit-fname" placeholder="First Name" required>
      </div>
      <div class="form-field">
        <label><i class="fa-solid fa-user"></i> Last Name</label>
        <input type="text" name="pass_lname" id="edit-lname" placeholder="Last Name" required>
      </div>
      <div class="form-field">
        <label><i class="fa-solid fa-id-card"></i> Passport Number</label>
        <input type="text" name="pass_passno" id="edit-passno" placeholder="e.g. A1234567" required>
      </div>
      <button type="submit" class="btn-save"><i class="fa-solid fa-save"></i> Save Changes</button>
    </form>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     CANCEL MODAL
══════════════════════════════════════════════════════════ -->
<div class="modal-bg" id="cancel-modal">
  <div class="sm-box" style="text-align:center">
    <div style="font-size:52px;margin-bottom:14px">🚫</div>
    <h3 style="font-size:20px;font-weight:800;margin-bottom:8px;color:var(--dark)">Cancel Booking?</h3>
    <p style="color:#64748b;font-size:14px;margin-bottom:6px">
      Ref: <strong id="cancel-ref" style="color:#ef4444"></strong>
    </p>
    <p style="color:#94a3b8;font-size:13px;margin-bottom:24px;line-height:1.7">
      Your booking will be cancelled and your<br>
      payment marked as <strong style="color:var(--sk)">Refunded</strong>.<br>
      <span style="color:#ef4444;font-weight:600">This cannot be undone.</span>
    </p>
    <form method="POST" action="bookings.php">
      <input type="hidden" name="cancel_id" id="cancel-bid">
      <div style="display:flex;gap:10px">
        <button type="button" onclick="closeCancel()"
          style="flex:1;background:#f8fafc;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit">
          Keep Booking
        </button>
        <button type="submit"
          style="flex:1;background:#ef4444;color:#fff;border:none;border-radius:10px;padding:12px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit">
          <i class="fa-solid fa-ban"></i> Yes, Cancel
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════════
     DELETE MODAL
══════════════════════════════════════════════════════════ -->
<div class="modal-bg" id="delete-modal">
  <div class="sm-box" style="text-align:center">
    <div style="font-size:52px;margin-bottom:14px">🗑️</div>
    <h3 style="font-size:20px;font-weight:800;margin-bottom:8px;color:var(--dark)">Delete Booking?</h3>
    <p style="color:#64748b;font-size:14px;margin-bottom:6px">
      Ref: <strong id="delete-ref" style="color:#ef4444"></strong>
    </p>
    <p style="color:#94a3b8;font-size:13px;margin-bottom:24px;line-height:1.7">
      This will <strong style="color:#ef4444">permanently remove</strong> this booking,<br>
      its passenger info, and payment record<br>
      from the database.<br>
      <span style="color:#ef4444;font-weight:700">This cannot be undone.</span>
    </p>
    <form method="POST" action="bookings.php">
      <input type="hidden" name="delete_id" id="delete-bid">
      <div style="display:flex;gap:10px">
        <button type="button" onclick="closeDelete()"
          style="flex:1;background:#f8fafc;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit">
          Keep It
        </button>
        <button type="submit" class="btn-delete-confirm">
          <i class="fa-solid fa-trash"></i> Yes, Delete
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function openDetail(b) {
  document.getElementById('dm-ref').textContent      = b.ref;
  document.getElementById('dm-dep-time').textContent = b.dep_time;
  document.getElementById('dm-arr-time').textContent = b.arr_time;
  document.getElementById('dm-dep-air').textContent  = b.dep_air;
  document.getElementById('dm-arr-air').textContent  = b.arr_air;
  document.getElementById('dm-dep-city').textContent = b.dep_city;
  document.getElementById('dm-arr-city').textContent = b.arr_city;
  document.getElementById('dm-dur').textContent      = b.dur;
  document.getElementById('dm-date').textContent     = b.date;
  document.getElementById('dm-flight').textContent   = b.flight;
  document.getElementById('dm-airline').textContent  = b.airline;
  document.getElementById('dm-passenger').textContent= b.fname ? b.fname+' '+b.lname : '—';
  document.getElementById('dm-passport').textContent = b.passno ? 'Passport: '+b.passno : '';
  document.getElementById('dm-amount').textContent   = '₱'+b.amount;
  document.getElementById('dm-pay-method').textContent = b.pay_method+' · '+b.pay_status;
  const smap = {Confirmed:'pill-conf',Pending:'pill-pend',Cancelled:'pill-canc'};
  document.getElementById('dm-status').innerHTML =
    `<span class="${smap[b.status]||'pill-pend'}">${b.status}</span>`;
  document.getElementById('dm-pay-pill').innerHTML =
    `<span class="pill-pay"><i class="fa-solid fa-credit-card"></i> ${b.pay_method}</span>`;
  let btns = '';
  if (b.can_edit)   btns += `<button class="dm-btn dm-btn-edit" onclick="openEdit(${b.id},'${b.fname}','${b.lname}','${b.passno}')"><i class="fa-solid fa-pen"></i> Edit Passenger</button>`;
  if (b.can_cancel) btns += `<button class="dm-btn dm-btn-cancel" onclick="openCancel(${b.id},'${b.ref}')"><i class="fa-solid fa-ban"></i> Cancel</button>`;
  btns += `<button class="dm-btn dm-btn-delete" onclick="openDelete(${b.id},'${b.ref}')"><i class="fa-solid fa-trash"></i> Delete</button>`;
  btns += `<button class="dm-btn dm-btn-close" onclick="closeDetail()"><i class="fa-solid fa-xmark"></i> Close</button>`;
  document.getElementById('dm-actions').innerHTML = btns;
  document.getElementById('detail-modal').classList.add('show');
}
function closeDetail() { document.getElementById('detail-modal').classList.remove('show'); }

function openEdit(bid, fname, lname, passno) {
  closeDetail();
  document.getElementById('edit-bid').value   = bid;
  document.getElementById('edit-fname').value = fname;
  document.getElementById('edit-lname').value = lname;
  document.getElementById('edit-passno').value= passno;
  document.getElementById('edit-modal').classList.add('show');
}
function closeEdit() { document.getElementById('edit-modal').classList.remove('show'); }

function openCancel(bid, ref) {
  closeDetail();
  document.getElementById('cancel-bid').value         = bid;
  document.getElementById('cancel-ref').textContent   = ref;
  document.getElementById('cancel-modal').classList.add('show');
}
function closeCancel() { document.getElementById('cancel-modal').classList.remove('show'); }

function openDelete(bid, ref) {
  closeDetail();
  document.getElementById('delete-bid').value       = bid;
  document.getElementById('delete-ref').textContent = ref;
  document.getElementById('delete-modal').classList.add('show');
}
function closeDelete() { document.getElementById('delete-modal').classList.remove('show'); }

['detail-modal','edit-modal','cancel-modal','delete-modal'].forEach(id => {
  document.getElementById(id).addEventListener('click', function(e) {
    if (e.target === this) this.classList.remove('show');
  });
});
</script>
</body>
</html>