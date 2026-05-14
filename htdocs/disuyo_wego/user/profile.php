<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = intval($_SESSION['user_id']);
$msg = ''; $error = '';
$tab = $_GET['tab'] ?? 'personal';

// ── SAVE PERSONAL INFO ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_personal'])) {
    $fname   = sanitize($conn, $_POST['fname']   ?? '');
    $lname   = sanitize($conn, $_POST['lname']   ?? '');
    $phone   = sanitize($conn, $_POST['phone']   ?? '');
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

// ── DELETE ACCOUNT ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_account'])) {
    // Get all booking IDs for this user
    $bids_res = $conn->query("SELECT Book_Id, Pymt_Id FROM Booking WHERE User_Id=$uid");
    $bids = []; $pids = [];
    if ($bids_res) {
        while ($row = $bids_res->fetch_assoc()) {
            $bids[] = intval($row['Book_Id']);
            $pids[] = intval($row['Pymt_Id']);
        }
    }
    // Delete in safe FK order: Passenger → Booking → Payment → User
    foreach ($bids as $bid) {
        $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
    }
    if (!empty($bids)) {
        $bid_list = implode(',', $bids);
        $conn->query("DELETE FROM Booking WHERE Book_Id IN ($bid_list)");
    }
    if (!empty($pids)) {
        $pid_list = implode(',', $pids);
        $conn->query("DELETE FROM Payment WHERE Pymt_Id IN ($pid_list)");
    }
    $conn->query("DELETE FROM User WHERE User_Id=$uid");

    // Destroy session and redirect to register
    session_destroy();
    header('Location: ../user/register.php?deleted=1');
    exit;
}

$user         = $conn->query("SELECT * FROM User WHERE User_Id=$uid")->fetch_assoc();
$stats        = $conn->query("SELECT COUNT(*) as total, SUM(Book_Total) as spent FROM Booking WHERE User_Id=$uid AND Book_Status='Confirmed'")->fetch_assoc();
$cancelled    = $conn->query("SELECT COUNT(*) as c FROM Booking WHERE User_Id=$uid AND Book_Status='Cancelled'")->fetch_assoc()['c'];
$initials     = strtoupper(substr($user['User_FName'],0,1).substr($user['User_LName'],0,1));
$member_since = date('F Y', strtotime($user['User_CreDate']));
$countries    = ['Philippines','Singapore','Japan','Thailand','Malaysia','UAE','Australia','USA','UK','South Korea','Vietnam','Indonesia','Taiwan','Qatar','India','China','Germany','France','Other'];
$pay_methods  = [
    ['Credit Card','fa-credit-card','#1d4ed8'],
    ['Debit Card','fa-credit-card','#0369a1'],
    ['GCash','fa-mobile-screen','#007DFF'],
    ['Maya','fa-heart','#00A651'],
    ['PayPal','fa-paypal','#003087'],
    ['Bank Transfer','fa-building-columns','#334155'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>My Profile – Wego</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
:root{
  --sk:#e11d48; --sk-dark:#be123c; --sk-deeper:#9f1239;
  --sk-light:#fce7f3; --sk-lighter:#fdf2f8;
  --sk-pink:#fda4af; --sk-pink2:#fecdd3;
  --dark:#1a0208; --dark2:#3d0818;
}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--sk-lighter);font-family:'Outfit',sans-serif;color:#0f172a;min-height:100vh}

.petal{position:fixed;pointer-events:none;width:10px;height:10px;
  background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);
  border-radius:50% 0 50% 0;opacity:.4;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.6}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

.navbar{background:rgba(26,2,8,.88);backdrop-filter:blur(12px);padding:0 32px;height:60px;
  display:flex;align-items:center;justify-content:space-between;
  border-bottom:1px solid rgba(225,29,72,.2);position:sticky;top:0;z-index:100}
.wego-logo{font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;text-decoration:none}
.wego-logo .pk{color:#fda4af}.wego-logo .wh{color:#fff}.wego-logo .dot{color:#fda4af;font-size:26px}
.nav-links{display:flex;align-items:center;gap:8px}
.nav-link{color:rgba(255,255,255,.7);text-decoration:none;font-size:14px;font-weight:600;padding:8px 14px;border-radius:8px;transition:all .15s}
.nav-link:hover{color:#fff;background:rgba(255,255,255,.08)}

.nav-dropdown{position:relative}
.nav-dropdown-btn{display:flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;
  font-size:14px;font-weight:600;color:rgba(255,255,255,.8);background:rgba(253,164,175,.15);
  border:1.5px solid rgba(253,164,175,.3);cursor:pointer;transition:all .15s;font-family:inherit}
.nav-dropdown-btn:hover{border-color:#fda4af;color:#fda4af}
.nav-dropdown-menu{display:none;position:absolute;top:calc(100% + 10px);right:0;background:#fff;
  border:1.5px solid var(--sk-pink2);border-radius:14px;min-width:200px;
  box-shadow:0 8px 30px rgba(225,29,72,.12);padding:8px;z-index:999}
.nav-dropdown-menu.show{display:block}
.nav-dropdown-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:10px;
  font-size:14px;font-weight:600;color:#0f172a;text-decoration:none;transition:background .15s}
.nav-dropdown-item:hover{background:var(--sk-light);color:var(--sk)}
.nav-dropdown-item i{width:18px;text-align:center;color:var(--sk);font-size:15px}
.nav-dropdown-divider{height:1px;background:var(--sk-pink2);margin:4px 0}
.nav-dropdown-item.danger{color:#ef4444}
.nav-dropdown-item.danger i{color:#ef4444}
.nav-dropdown-item.danger:hover{background:#fef2f2}

.page-wrap{max-width:1060px;margin:0 auto;padding:28px 24px 60px;position:relative;z-index:1}
.page-grid{display:grid;grid-template-columns:268px 1fr;gap:20px;align-items:start}

.stats-strip{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:22px}
.stat-card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:14px;padding:18px 20px;text-align:center;transition:all .15s}
.stat-card:hover{border-color:var(--sk);transform:translateY(-2px);box-shadow:0 4px 18px rgba(225,29,72,.1)}
.stat-val{font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;line-height:1}
.stat-lbl{font-size:10px;color:#94a3b8;margin-top:6px;font-weight:700;text-transform:uppercase;letter-spacing:.06em}

.sidebar{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:18px;overflow:hidden;position:sticky;top:80px;box-shadow:0 4px 20px rgba(225,29,72,.05)}
.sb-top{padding:22px 18px 16px;border-bottom:1px solid var(--sk-light);text-align:center;background:linear-gradient(160deg,var(--sk-lighter),#fff)}
.sb-avatar{width:68px;height:68px;border-radius:50%;background:linear-gradient(135deg,var(--sk),var(--sk-dark));
  display:flex;align-items:center;justify-content:center;font-family:'Outfit',sans-serif;
  font-size:24px;font-weight:900;color:#fff;margin:0 auto 12px;
  box-shadow:0 6px 18px rgba(225,29,72,.3);border:3px solid #fff}
.sb-name{font-size:15px;font-weight:800;color:var(--dark);margin-bottom:2px}
.sb-email{font-size:11px;color:#94a3b8;margin-bottom:10px}
.sb-verified{display:inline-flex;align-items:center;gap:4px;background:#d1fae5;color:#065f46;border-radius:20px;padding:3px 10px;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.04em}
.sb-meta{display:flex;flex-direction:column;gap:5px;margin-top:12px}
.sb-meta-item{display:flex;align-items:center;gap:6px;font-size:11px;color:#64748b}
.sb-meta-item i{color:var(--sk);width:12px}

.sb-progress{padding:14px 18px;border-bottom:1px solid var(--sk-light)}
.sb-prog-row{display:flex;justify-content:space-between;font-size:10px;font-weight:700;color:var(--sk);text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px}
.sb-prog-bar{height:5px;background:var(--sk-light);border-radius:4px;overflow:hidden}
.sb-prog-fill{height:100%;background:linear-gradient(90deg,var(--sk),var(--sk-dark));border-radius:4px}
.sb-prog-sub{font-size:10px;color:#94a3b8;margin-top:5px}

.sb-nav{padding:10px}
.sb-sec-lbl{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;padding:6px 10px;margin-top:4px}
.sb-item{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:10px;font-size:13px;font-weight:600;color:#64748b;text-decoration:none;transition:all .15s;margin-bottom:1px}
.sb-item:hover{background:var(--sk-light);color:var(--sk)}
.sb-item.active{background:var(--sk-light);color:var(--sk);font-weight:700}
.sb-item i{width:16px;text-align:center;font-size:14px;flex-shrink:0;color:#94a3b8}
.sb-item:hover i,.sb-item.active i{color:var(--sk)}
.sb-item .sb-arr{margin-left:auto;font-size:10px}
.sb-div{height:1px;background:var(--sk-light);margin:6px 0}
.sb-item.danger{color:#ef4444}
.sb-item.danger:hover{background:#fef2f2}
.sb-item.danger i{color:#ef4444}

.main-card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:18px;overflow:hidden;box-shadow:0 4px 20px rgba(225,29,72,.04)}
.main-header{padding:22px 28px;border-bottom:1px solid var(--sk-light)}
.main-title{font-family:'Outfit',sans-serif;font-size:20px;font-weight:900;color:var(--dark);margin-bottom:3px}
.main-sub{font-size:13px;color:#94a3b8}
.main-body{padding:24px 28px}

.sec-label{font-size:12px;font-weight:800;color:var(--dark);margin-bottom:14px;display:flex;align-items:center;gap:8px}
.sec-label i{color:var(--sk)}

.fg2{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px}
.fg1{margin-bottom:16px}
.fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fg .req{color:var(--sk)}
.inp-wrap{position:relative}
.inp-wrap > i{position:absolute;left:13px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:13px;pointer-events:none}
.inp-wrap input,.inp-wrap select{padding-left:38px !important}
.fg input,.fg select{width:100%;padding:11px 14px;border:1.5px solid var(--sk-pink2);border-radius:10px;font-size:14px;color:#0f172a;font-family:inherit;outline:none;transition:all .15s;box-sizing:border-box;background:#fff}
.fg input:focus,.fg select:focus{border-color:var(--sk);box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.fg input:disabled{background:#fdf2f8;color:#94a3b8;cursor:not-allowed;border-color:var(--sk-pink2)}
.field-hint{font-size:11px;color:#94a3b8;margin-top:4px;display:flex;align-items:center;gap:4px}
.form-divider{border:none;border-top:1.5px solid var(--sk-light);margin:22px 0}

.pw-strength{height:4px;border-radius:4px;background:var(--sk-light);margin-top:8px;overflow:hidden}
.pw-bar{height:100%;border-radius:4px;transition:width .3s,background .3s;width:0}

.pay-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.pay-item{display:flex;align-items:center;gap:12px;padding:13px 16px;border:1.5px solid var(--sk-pink2);border-radius:12px;background:linear-gradient(135deg,#fff5f7,#fff);transition:all .15s}
.pay-item:hover{border-color:var(--sk);box-shadow:0 2px 10px rgba(225,29,72,.08)}
.pay-item-label{font-size:13px;font-weight:600;color:#0f172a;flex:1}

.danger-zone{border:1.5px solid #fecaca;border-radius:12px;padding:18px 20px;margin-top:22px;background:#fef2f2}
.danger-title{font-size:13px;font-weight:800;color:#dc2626;margin-bottom:4px;display:flex;align-items:center;gap:6px}
.danger-sub{font-size:12px;color:#94a3b8;margin-bottom:14px}
.btn-danger{background:#fff;color:#dc2626;border:1.5px solid #fecaca;border-radius:9px;padding:9px 18px;font-size:13px;font-weight:700;cursor:pointer;transition:all .15s;font-family:inherit;display:inline-flex;align-items:center;gap:6px}
.btn-danger:hover{background:#ef4444;color:#fff;border-color:#ef4444}

.save-footer{padding:18px 28px;background:linear-gradient(135deg,#fff5f7,#fce7f3);border-top:1px solid var(--sk-light);display:flex;justify-content:flex-end}
.btn-save{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:12px 28px;font-size:14px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .2s;font-family:inherit;min-width:150px;justify-content:center;box-shadow:0 4px 14px rgba(225,29,72,.25)}
.btn-save:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(225,29,72,.35)}
.btn-save.loading{background:var(--sk-dark);pointer-events:none}
.btn-save.done{background:#10b981;pointer-events:none}

.toast{position:fixed;bottom:28px;right:28px;background:var(--dark);color:#fff;padding:14px 20px;border-radius:14px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);transform:translateY(80px);opacity:0;transition:all .35s;z-index:999}
.toast.show{transform:translateY(0);opacity:1}
.toast.success{border-left:4px solid #10b981}
.toast.error{border-left:4px solid #ef4444}

/* DELETE MODAL */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(26,2,8,.65);z-index:400;align-items:center;justify-content:center;backdrop-filter:blur(6px)}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:18px;padding:32px;width:440px;box-shadow:0 24px 60px rgba(0,0,0,.3);text-align:center;border-top:4px solid #ef4444;animation:popUp .25s cubic-bezier(.175,.885,.32,1.275)}
@keyframes popUp{from{transform:scale(.92) translateY(16px);opacity:0}to{transform:scale(1) translateY(0);opacity:1}}

/* confirm input */
.confirm-input{width:100%;padding:11px 14px;border:1.5px solid #fecaca;border-radius:10px;font-size:14px;font-family:inherit;outline:none;margin-top:10px;margin-bottom:6px;transition:border .15s;box-sizing:border-box;text-align:center;letter-spacing:.04em}
.confirm-input:focus{border-color:#ef4444;box-shadow:0 0 0 3px rgba(239,68,68,.15)}
.btn-del-confirm{width:100%;background:#ef4444;color:#fff;border:none;border-radius:10px;padding:13px;font-size:14px;font-weight:800;cursor:pointer;font-family:inherit;margin-top:4px;transition:all .15s;display:flex;align-items:center;justify-content:center;gap:8px}
.btn-del-confirm:disabled{background:#fca5a5;cursor:not-allowed}
.btn-del-confirm:not(:disabled):hover{background:#dc2626}
.btn-keep{width:100%;background:#f8fafc;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit;margin-top:8px;transition:all .15s}
.btn-keep:hover{border-color:#94a3b8}

footer{background:var(--dark);color:rgba(255,255,255,.35);text-align:center;padding:20px;font-size:12px;border-top:1px solid rgba(225,29,72,.15);position:relative;z-index:1}
</style>
</head>
<body>

<div class="petal" style="left:5%;animation-duration:9s"></div>
<div class="petal" style="left:18%;animation-duration:11s;animation-delay:2s;width:8px;height:8px"></div>
<div class="petal" style="left:38%;animation-duration:8s;animation-delay:1s;width:12px;height:12px"></div>
<div class="petal" style="left:62%;animation-duration:13s;animation-delay:.5s"></div>
<div class="petal" style="left:80%;animation-duration:10s;animation-delay:3s;width:9px;height:9px"></div>
<div class="petal" style="left:93%;animation-duration:8.5s;animation-delay:1.5s"></div>

<nav class="navbar">
  <a href="index.php" class="wego-logo">
    <span class="pk">W</span><span class="wh">ego</span><span class="dot">.</span>
  </a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Home</a>
    <a href="search.php" class="nav-link">Flights</a>
    <div class="nav-dropdown">
      <button class="nav-dropdown-btn" onclick="toggleDropdown()">
        <i class="fa-solid fa-suitcase-rolling"></i> My Trips
        <i class="fa-solid fa-chevron-down" style="font-size:10px"></i>
      </button>
      <div class="nav-dropdown-menu" id="nav-dropdown">
        <a href="bookings.php" class="nav-dropdown-item"><i class="fa-solid fa-plane"></i> My Bookings</a>
        <a href="profile.php" class="nav-dropdown-item"><i class="fa-solid fa-circle-user"></i> My Profile</a>
        <div class="nav-dropdown-divider"></div>
        <a href="logout.php" class="nav-dropdown-item danger"><i class="fa-solid fa-right-from-bracket"></i> Log Out</a>
      </div>
    </div>
  </div>
</nav>

<!-- TOAST -->
<div class="toast <?=$msg?'success':($error?'error':'')?>" id="toast">
  <i class="fa-solid fa-<?=$msg?'circle-check':'circle-exclamation'?>"></i>
  <span id="toast-msg"><?=htmlspecialchars($msg ?: $error)?></span>
</div>

<div class="page-wrap">

  <div class="stats-strip">
    <div class="stat-card">
      <div class="stat-val" style="color:#10b981"><?=$stats['total']??0?></div>
      <div class="stat-lbl">Confirmed Bookings</div>
    </div>
    <div class="stat-card">
      <div class="stat-val" style="color:var(--sk)">₱<?=number_format($stats['spent']??0)?></div>
      <div class="stat-lbl">Total Spent</div>
    </div>
    <div class="stat-card">
      <div class="stat-val" style="color:#ef4444"><?=$cancelled?></div>
      <div class="stat-lbl">Cancelled</div>
    </div>
  </div>

  <div class="page-grid">

    <div class="sidebar">
      <div class="sb-top">
        <div class="sb-avatar"><?=$initials?></div>
        <div class="sb-name"><?=htmlspecialchars($user['User_FName'].' '.$user['User_LName'])?></div>
        <div class="sb-email"><?=htmlspecialchars($user['User_Email'])?></div>
        <span class="sb-verified"><i class="fa-solid fa-circle-check"></i> Verified Member</span>
        <div class="sb-meta">
          <div class="sb-meta-item"><i class="fa-solid fa-calendar-check"></i> Member since <?=$member_since?></div>
          <div class="sb-meta-item"><i class="fa-solid fa-clock"></i> Last login: <?=date('M j, Y')?></div>
          <?php if ($user['User_Country']): ?>
          <div class="sb-meta-item"><i class="fa-solid fa-location-dot"></i> <?=htmlspecialchars($user['User_Country'])?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="sb-progress">
        <div class="sb-prog-row"><span>Profile Set-Up</span><span>80%</span></div>
        <div class="sb-prog-bar"><div class="sb-prog-fill" style="width:80%"></div></div>
        <div class="sb-prog-sub">Complete your profile to book faster</div>
      </div>
      <div class="sb-nav">
        <a href="bookings.php" class="sb-item"><i class="fa-solid fa-plane"></i> My Trips</a>
        <div class="sb-div"></div>
        <div class="sb-sec-lbl">My Profile</div>
        <a href="profile.php?tab=personal" class="sb-item <?=$tab==='personal'?'active':''?>">
          <i class="fa-solid fa-user"></i> My Personal Info
          <?php if ($tab==='personal'): ?><span class="sb-arr"><i class="fa-solid fa-chevron-right"></i></span><?php endif; ?>
        </a>
        <a href="profile.php?tab=payment" class="sb-item <?=$tab==='payment'?'active':''?>">
          <i class="fa-solid fa-credit-card"></i> Payment Methods
          <?php if ($tab==='payment'): ?><span class="sb-arr"><i class="fa-solid fa-chevron-right"></i></span><?php endif; ?>
        </a>
        <div class="sb-div"></div>
        <a href="bookings.php" class="sb-item"><i class="fa-solid fa-suitcase"></i> My Bookings</a>
        <a href="search.php" class="sb-item"><i class="fa-solid fa-magnifying-glass"></i> Search Flights</a>
        <div class="sb-div"></div>
        <a href="logout.php" class="sb-item danger"><i class="fa-solid fa-right-from-bracket"></i> Log Out</a>
      </div>
    </div>

    <div>
      <?php if ($tab === 'personal'): ?>
      <div class="main-card">
        <div class="main-header">
          <div class="main-title">My Personal Info</div>
          <div class="main-sub">Update your name, contact details and password</div>
        </div>
        <form method="POST" onsubmit="animateSave(this)">
          <input type="hidden" name="save_personal" value="1">
          <div class="main-body">
            <div class="sec-label"><i class="fa-solid fa-user"></i> Basic Information</div>
            <div class="fg2">
              <div class="fg">
                <label>First Name <span class="req">*</span></label>
                <div class="inp-wrap"><i class="fa-solid fa-user"></i>
                  <input type="text" name="fname" value="<?=htmlspecialchars($user['User_FName'])?>" required placeholder="First Name">
                </div>
              </div>
              <div class="fg">
                <label>Last Name <span class="req">*</span></label>
                <div class="inp-wrap"><i class="fa-solid fa-user"></i>
                  <input type="text" name="lname" value="<?=htmlspecialchars($user['User_LName'])?>" required placeholder="Last Name">
                </div>
              </div>
            </div>
            <div class="fg1 fg">
              <label>Email Address</label>
              <div class="inp-wrap"><i class="fa-solid fa-envelope"></i>
                <input type="email" value="<?=htmlspecialchars($user['User_Email'])?>" disabled>
              </div>
              <div class="field-hint"><i class="fa-solid fa-lock" style="color:var(--sk)"></i> Email cannot be changed</div>
            </div>
            <div class="fg2">
              <div class="fg">
                <label>Phone Number <span class="req">*</span></label>
                <div class="inp-wrap"><i class="fa-solid fa-phone"></i>
                  <input type="text" name="phone" value="<?=htmlspecialchars($user['User_Phone']??'')?>" required placeholder="e.g. 09123456789">
                </div>
              </div>
              <div class="fg">
                <label>Country</label>
                <div class="inp-wrap"><i class="fa-solid fa-location-dot"></i>
                  <select name="country">
                    <?php foreach ($countries as $c): ?>
                    <option <?=$user['User_Country']===$c?'selected':''?>><?=$c?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            </div>
            <hr class="form-divider">
            <div class="sec-label">
              <i class="fa-solid fa-lock"></i> Change Password
              <span style="font-size:11px;font-weight:400;color:#94a3b8">(leave blank to keep current)</span>
            </div>
            <div class="fg2">
              <div class="fg">
                <label>New Password</label>
                <div class="inp-wrap"><i class="fa-solid fa-key"></i>
                  <input type="password" name="newpass" id="newpass" placeholder="Min 6 characters" oninput="checkStrength(this.value)">
                </div>
                <div class="pw-strength"><div class="pw-bar" id="pw-bar"></div></div>
                <div class="field-hint" id="pw-hint" style="display:none"></div>
              </div>
              <div class="fg">
                <label>Confirm Password</label>
                <div class="inp-wrap"><i class="fa-solid fa-key"></i>
                  <input type="password" name="confirm" id="confirm" placeholder="Repeat password" oninput="checkMatch()">
                </div>
                <div class="field-hint" id="match-hint" style="display:none"></div>
              </div>
            </div>

            <!-- DANGER ZONE -->
            <div class="danger-zone">
              <div class="danger-title"><i class="fa-solid fa-triangle-exclamation"></i> Danger Zone</div>
              <div class="danger-sub">Permanently delete your account and all booking data. This cannot be undone.</div>
              <button type="button" class="btn-danger" onclick="openDeleteModal()">
                <i class="fa-solid fa-trash"></i> Delete My Account
              </button>
            </div>
          </div>
          <div class="save-footer">
            <button type="submit" class="btn-save">
              <i class="fa-solid fa-floppy-disk" id="save-icon"></i>
              <span id="save-text">Save Changes</span>
            </button>
          </div>
        </form>
      </div>

      <?php else: ?>
      <div class="main-card">
        <div class="main-header">
          <div class="main-title">Preferred Payment Method</div>
          <div class="main-sub">All payment methods are accepted at checkout</div>
        </div>
        <div class="main-body">
          <div class="pay-grid">
            <?php foreach ($pay_methods as [$name,$icon,$color]): ?>
            <div class="pay-item">
              <i class="fa-solid fa-circle-check" style="color:var(--sk);font-size:16px;flex-shrink:0"></i>
              <span class="pay-item-label"><?=$name?></span>
              <i class="fa-solid <?=$icon?>" style="color:<?=$color?>;font-size:16px"></i>
            </div>
            <?php endforeach; ?>
          </div>
          <p style="font-size:12px;color:#94a3b8;margin-top:16px;display:flex;align-items:center;gap:6px">
            <i class="fa-solid fa-circle-info" style="color:var(--sk)"></i>
            All payment methods above are available during checkout.
          </p>
        </div>
      </div>
      <?php endif; ?>
    </div>

  </div>
</div>

<!-- ══ DELETE ACCOUNT MODAL ══════════════════════════════════ -->
<div class="modal-bg" id="delete-modal">
  <div class="modal-box">
    <div style="font-size:56px;margin-bottom:12px">🗑️</div>
    <h3 style="font-size:20px;font-weight:900;margin-bottom:8px;color:#1a0208">Delete Account?</h3>
    <p style="color:#64748b;font-size:13px;margin-bottom:4px;line-height:1.6">
      This will permanently delete your account,<br>
      all bookings, passengers, and payment records<br>
      from the database.
    </p>
    <p style="color:#ef4444;font-size:12px;font-weight:800;margin-bottom:16px;margin-top:6px">
      ⚠️ This cannot be undone.
    </p>

    <!-- Type-to-confirm -->
    <p style="font-size:12px;color:#64748b;margin-bottom:2px">
      Type <strong style="color:#ef4444">DELETE</strong> to confirm:
    </p>
    <input type="text" class="confirm-input" id="confirm-input"
      placeholder="Type DELETE here"
      oninput="checkConfirmInput(this.value)">
    <p id="confirm-hint" style="font-size:11px;color:#94a3b8;min-height:16px;margin-bottom:10px"></p>

    <!-- Hidden form that actually submits -->
    <form method="POST" action="profile.php" id="delete-account-form">
      <input type="hidden" name="delete_account" value="1">
    </form>

    <button class="btn-del-confirm" id="btn-del-confirm" onclick="submitDelete()" disabled>
      <i class="fa-solid fa-trash"></i> Yes, Permanently Delete
    </button>
    <button class="btn-keep" onclick="closeDeleteModal()">
      Keep My Account
    </button>
  </div>
</div>

<footer>© 2025 Wego by Disuyo · All rights reserved.</footer>

<script>
<?php if ($msg || $error): ?>
window.addEventListener('load', () => {
  const t = document.getElementById('toast');
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 4000);
});
<?php endif; ?>

function toggleDropdown() { document.getElementById('nav-dropdown').classList.toggle('show'); }
document.addEventListener('click', function(e) {
  const dd = document.getElementById('nav-dropdown');
  if (dd && !e.target.closest('.nav-dropdown')) dd.classList.remove('show');
});

function animateSave(form) {
  const icon = document.getElementById('save-icon');
  const text = document.getElementById('save-text');
  const btn  = form.querySelector('.btn-save');
  if (!btn) return true;
  btn.classList.add('loading');
  icon.className = 'fa-solid fa-spinner fa-spin';
  text.textContent = 'Saving...';
  setTimeout(() => {
    btn.classList.remove('loading');
    btn.classList.add('done');
    icon.className = 'fa-solid fa-circle-check';
    text.textContent = 'Saved!';
  }, 800);
  return true;
}

function checkStrength(val) {
  const bar  = document.getElementById('pw-bar');
  const hint = document.getElementById('pw-hint');
  if (!val) { bar.style.width = '0'; hint.style.display = 'none'; return; }
  hint.style.display = 'flex';
  let s = 0;
  if (val.length >= 6)  s++;
  if (val.length >= 10) s++;
  if (/[A-Z]/.test(val)) s++;
  if (/[0-9]/.test(val)) s++;
  if (/[^A-Za-z0-9]/.test(val)) s++;
  const lvls = [
    {w:'20%',bg:'#ef4444',l:'Very weak'},
    {w:'40%',bg:'#f97316',l:'Weak'},
    {w:'60%',bg:'#f59e0b',l:'Fair'},
    {w:'80%',bg:'#10b981',l:'Strong'},
    {w:'100%',bg:'#059669',l:'Very strong'}
  ];
  const l = lvls[Math.min(s - 1, 4)];
  if (!l) return;
  bar.style.width = l.w; bar.style.background = l.bg;
  hint.style.color = l.bg;
  hint.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + l.l;
}

function checkMatch() {
  const pw   = document.getElementById('newpass').value;
  const cf   = document.getElementById('confirm').value;
  const hint = document.getElementById('match-hint');
  if (!cf) { hint.style.display = 'none'; return; }
  hint.style.display = 'flex';
  if (pw === cf) {
    hint.style.color = '#10b981';
    hint.innerHTML = '<i class="fa-solid fa-circle-check"></i> Passwords match';
  } else {
    hint.style.color = '#ef4444';
    hint.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> Passwords do not match';
  }
}

// DELETE MODAL
function openDeleteModal() {
  document.getElementById('confirm-input').value = '';
  document.getElementById('btn-del-confirm').disabled = true;
  document.getElementById('confirm-hint').textContent = '';
  document.getElementById('delete-modal').classList.add('show');
  setTimeout(() => document.getElementById('confirm-input').focus(), 300);
}
function closeDeleteModal() {
  document.getElementById('delete-modal').classList.remove('show');
}
function checkConfirmInput(val) {
  const btn  = document.getElementById('btn-del-confirm');
  const hint = document.getElementById('confirm-hint');
  if (val === 'DELETE') {
    btn.disabled = false;
    hint.style.color = '#ef4444';
    hint.textContent = '✓ Confirmed — click the button below to delete.';
  } else {
    btn.disabled = true;
    hint.style.color = '#94a3b8';
    hint.textContent = val.length > 0 ? 'Keep typing...' : '';
  }
}
function submitDelete() {
  if (document.getElementById('confirm-input').value !== 'DELETE') return;
  document.getElementById('delete-account-form').submit();
}
document.getElementById('delete-modal').addEventListener('click', function(e) {
  if (e.target === this) closeDeleteModal();
});
</script>
</body>
</html>