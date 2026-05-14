<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) { header('Location: login.php'); exit; }

$uid = intval($_SESSION['admin_id']);
$msg = ''; $error = ''; $msg_section = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'profile') {
        $username = sanitize($conn, $_POST['username'] ?? '');
        $email    = sanitize($conn, $_POST['email']    ?? '');
        if (!$username) {
            $error = 'Username cannot be empty.'; $msg_section = 'profile';
        } else {
            $conn->query("UPDATE Admin SET Admin_User='$username', Admin_Email='$email' WHERE Admin_Id=$uid");
            $_SESSION['admin_user'] = $username;
            $msg = 'Profile updated successfully!'; $msg_section = 'profile';
        }
    }
    if ($action === 'password') {
        $current = $_POST['current'] ?? '';
        $newpass = $_POST['newpass'] ?? '';
        $confirm = $_POST['confirm'] ?? '';
        $a = $conn->query("SELECT Admin_Pass FROM Admin WHERE Admin_Id=$uid")->fetch_assoc();
        if (!password_verify($current, $a['Admin_Pass']))  { $error='Current password is incorrect.'; $msg_section='password'; }
        elseif ($newpass !== $confirm)                      { $error='New passwords do not match.'; $msg_section='password'; }
        elseif (strlen($newpass) < 6)                       { $error='Password must be at least 6 characters.'; $msg_section='password'; }
        else {
            $hash = password_hash($newpass, PASSWORD_BCRYPT);
            $conn->query("UPDATE Admin SET Admin_Pass='$hash' WHERE Admin_Id=$uid");
            $msg = 'Password changed successfully!'; $msg_section = 'password';
        }
    }
}

$admin          = $conn->query("SELECT * FROM Admin WHERE Admin_Id=$uid")->fetch_assoc();
$total_bookings = $conn->query("SELECT COUNT(*) c FROM Booking")->fetch_assoc()['c'];
$conf           = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$pend           = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Pending'")->fetch_assoc()['c'];
$canc           = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];
$users          = $conn->query("SELECT COUNT(*) c FROM User")->fetch_assoc()['c'];
$rev            = $conn->query("SELECT COALESCE(SUM(Pymt_AmountPaid),0) c FROM Payment WHERE Pymt_Status='Paid'")->fetch_assoc()['c'];

$activity = $conn->query("SELECT b.Book_Ref,b.Book_Status,b.Book_Date,u.User_FName,u.User_LName FROM Booking b JOIN User u ON b.User_Id=u.User_Id ORDER BY b.Book_Date DESC LIMIT 5");
$acts = [];
if ($activity) while ($r=$activity->fetch_assoc()) $acts[] = $r;

$initials = strtoupper(substr($admin['Admin_User'],0,2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Wego · Admin Profile</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ══ SAKURA VARIABLES ══════════════════════════════════════════ */
:root{
  --sk:#e11d48; --sk-dark:#be123c; --sk-deeper:#9f1239;
  --sk-light:#fce7f3; --sk-lighter:#fdf2f8;
  --sk-pink:#fda4af; --sk-pink2:#fecdd3;
  --dark:#1a0208; --dark2:#3d0818;
  --sidebar:#1a0208;
  --success:#059669; --success-bg:#ecfdf5;
  --warn:#d97706;    --warn-bg:#fffbeb;
  --danger:#dc2626;  --danger-bg:#fef2f2; --danger-border:#fecaca;
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{font-size:15px}
body{font-family:'Outfit',sans-serif;background:var(--sk-lighter);color:#0f172a;display:flex;min-height:100vh}

/* ── PETALS ── */
.petal{position:fixed;pointer-events:none;width:9px;height:9px;background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);border-radius:50% 0 50% 0;opacity:.4;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.6}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

/* ══ SIDEBAR ══ */
.sidebar{width:240px;min-height:100vh;background:var(--sidebar);display:flex;flex-direction:column;flex-shrink:0;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10;box-shadow:4px 0 20px rgba(225,29,72,.15)}
.sidebar-top{padding:20px 16px 12px}

/* Logo */
.logo{display:flex;align-items:center;gap:10px;padding:0 6px 18px;border-bottom:1px solid rgba(225,29,72,.15);margin-bottom:18px}
.logo-mark{width:34px;height:34px;background:linear-gradient(135deg,var(--sk),var(--sk-dark));border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 4px 10px rgba(225,29,72,.3)}
.logo-text{font-family:'Outfit',sans-serif;font-size:18px;font-weight:900;color:#fff;letter-spacing:-.3px}
.logo-text .pk{color:#fda4af}
.logo-sub{font-size:10px;color:#475569;margin-top:1px}

/* Nav */
.nav-label{font-size:9.5px;font-weight:700;color:rgba(253,164,175,.4);letter-spacing:.9px;text-transform:uppercase;padding:0 10px 6px;margin-top:4px}
.nav-item{display:flex;align-items:center;gap:9px;padding:9px 12px;border-radius:10px;font-size:13px;color:#9b8a9e;cursor:pointer;transition:all .15s;margin-bottom:2px;text-decoration:none}
.nav-item:hover{background:rgba(225,29,72,.12);color:#fda4af}
.nav-item.active{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;box-shadow:0 3px 10px rgba(225,29,72,.3)}
.nav-badge{margin-left:auto;font-size:10px;font-weight:700;padding:1px 7px;border-radius:20px;color:#fff}
.nb-red{background:#ef4444}.nb-green{background:#10b981}.nb-amber{background:#f59e0b}.nb-blue{background:#0ea5e9}

.sidebar-divider{border:none;border-top:1px solid rgba(225,29,72,.12);margin:12px 0}

/* Sidebar footer */
.sidebar-footer{margin-top:auto;padding:12px 16px 16px;border-top:1px solid rgba(225,29,72,.12)}
.user-card{display:flex;align-items:center;gap:9px;padding:10px 12px;border-radius:10px;background:rgba(255,255,255,.05);border:1px solid rgba(225,29,72,.15);margin-bottom:8px}
.avatar-xs{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,var(--sk),var(--sk-deeper));display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0;border:2px solid rgba(225,29,72,.3)}
.user-card-name{font-size:12px;color:#e2d4eb;font-weight:600}
.user-card-role{font-size:10px;color:#4a3a55;margin-top:1px}
.logout-btn{display:flex;align-items:center;gap:8px;padding:9px 12px;border-radius:10px;font-size:13px;color:#fca5a5;cursor:pointer;transition:all .15s;text-decoration:none;border:none;background:rgba(239,68,68,.1);width:100%;font-family:'Outfit',sans-serif;border:1px solid rgba(239,68,68,.2)}
.logout-btn:hover{background:#ef4444;color:#fff}

/* ══ MAIN ══ */
.main{flex:1;display:flex;flex-direction:column;overflow:auto;min-height:100vh;position:relative;z-index:1}
.topbar{background:rgba(255,255,255,.9);backdrop-filter:blur(8px);border-bottom:1.5px solid var(--sk-pink2);height:60px;display:flex;align-items:center;padding:0 28px;justify-content:space-between;flex-shrink:0;position:sticky;top:0;z-index:5;box-shadow:0 2px 12px rgba(225,29,72,.06)}
.breadcrumb{display:flex;align-items:center;gap:7px;font-size:13px;color:#94a3b8}
.breadcrumb .current{color:var(--dark);font-weight:600}
.chip{font-size:12px;color:#64748b;background:var(--sk-lighter);padding:6px 12px;border-radius:8px;border:1px solid var(--sk-pink2);display:flex;align-items:center;gap:6px}

.content{flex:1;padding:28px 30px 40px;display:flex;flex-direction:column;gap:20px}
.page-header{display:flex;align-items:flex-start;justify-content:space-between;gap:14px}
.page-title{font-size:22px;font-weight:800;color:var(--dark);letter-spacing:-.3px}
.page-sub{font-size:13px;color:#94a3b8;margin-top:3px}

/* ══ PROFILE HERO ══ */
.profile-hero{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:18px;padding:24px 26px;display:flex;align-items:center;gap:20px;box-shadow:0 2px 12px rgba(225,29,72,.06);position:relative;overflow:hidden}
.profile-hero::before{content:'';position:absolute;right:-40px;top:-40px;width:200px;height:200px;border-radius:50%;background:var(--sk-light);opacity:.5}
.profile-hero::after{content:'';position:absolute;left:-30px;bottom:-30px;width:140px;height:140px;border-radius:50%;background:var(--sk-light);opacity:.3}
.avatar-lg{width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--sk),var(--sk-dark));display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:700;color:#fff;flex-shrink:0;border:3px solid var(--sk-light);position:relative;z-index:1;cursor:pointer;transition:transform .15s;box-shadow:0 6px 18px rgba(225,29,72,.3)}
.avatar-lg:hover{transform:scale(1.05)}
.avatar-edit{position:absolute;bottom:-2px;right:-2px;width:20px;height:20px;background:var(--sk);border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid #fff}
.profile-name{font-size:19px;font-weight:800;color:var(--dark);letter-spacing:-.3px;position:relative;z-index:1}
.profile-email{font-size:13px;color:#94a3b8;margin-top:3px;position:relative;z-index:1}
.profile-badges{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;position:relative;z-index:1}
.badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:20px;font-size:11.5px;font-weight:600}
.badge-pink{background:var(--sk-light);color:var(--sk)}
.badge-green{background:var(--success-bg);color:var(--success)}
.badge-amber{background:var(--warn-bg);color:var(--warn)}
.hero-stats{margin-left:auto;display:flex;gap:28px;position:relative;z-index:1}
.hero-stat{text-align:center}
.hero-stat-val{font-size:22px;font-weight:800;color:var(--dark);letter-spacing:-.5px}
.hero-stat-label{font-size:11px;color:#94a3b8;margin-top:2px}

/* ══ GRIDS ══ */
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}

/* ══ CARDS ══ */
.card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:16px;box-shadow:0 2px 12px rgba(225,29,72,.04);overflow:hidden}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid var(--sk-light);background:linear-gradient(135deg,#fff,var(--sk-lighter))}
.card-title{display:flex;align-items:center;gap:7px;font-size:13.5px;font-weight:700;color:var(--dark)}
.card-link{font-size:12px;color:var(--sk);cursor:pointer;font-weight:600;text-decoration:none}
.card-link:hover{text-decoration:underline}
.card-body{padding:20px}

/* ══ STAT MINI ══ */
.stat-mini{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:14px;padding:18px 20px;box-shadow:0 2px 12px rgba(225,29,72,.04);transition:all .15s}
.stat-mini:hover{border-color:var(--sk);transform:translateY(-2px);box-shadow:0 6px 20px rgba(225,29,72,.12)}
.stat-mini-label{font-size:11px;color:#94a3b8;font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px}
.stat-mini-val{font-size:26px;font-weight:900;letter-spacing:-.5px;line-height:1}
.stat-mini-sub{font-size:11.5px;color:#94a3b8;margin-top:6px}

/* ══ FORMS ══ */
.field{margin-bottom:18px}
.field:last-child{margin-bottom:0}
.field-label{font-size:12px;font-weight:600;color:#64748b;margin-bottom:6px;display:flex;align-items:center;gap:5px}
.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:18px}
.inp-wrap{position:relative}
.inp-wrap i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:13px;pointer-events:none}
.inp-wrap .inp{padding-left:36px}
.inp{width:100%;background:var(--sk-lighter);border:1.5px solid var(--sk-pink2);border-radius:10px;padding:10px 12px;font-size:13.5px;font-family:'Outfit',sans-serif;color:var(--dark);outline:none;transition:border .15s,background .15s,box-shadow .15s}
.inp:focus{border-color:var(--sk);background:#fff;box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.inp:disabled{opacity:.5;cursor:not-allowed}
.inp.error{border-color:var(--danger)}
.inp.success-inp{border-color:var(--success)}

/* pw strength */
.pw-strength{height:4px;border-radius:4px;background:var(--sk-pink2);margin-top:8px;overflow:hidden}
.pw-bar{height:100%;border-radius:4px;transition:width .3s,background .3s;width:0}
.pw-hint{font-size:11px;margin-top:4px;display:none;align-items:center;gap:4px}
.match-hint{font-size:11px;margin-top:4px;display:none;align-items:center;gap:4px}

/* ══ BUTTONS ══ */
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;border:none;transition:all .15s;font-family:'Outfit',sans-serif}
.btn-primary{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;box-shadow:0 4px 12px rgba(225,29,72,.28)}
.btn-primary:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(225,29,72,.38)}
.btn-primary.loading{background:var(--sk-dark);pointer-events:none}
.btn-primary.done{background:var(--success);pointer-events:none}
.btn-ghost{background:transparent;color:#64748b;border:1.5px solid var(--sk-pink2)}
.btn-ghost:hover{border-color:var(--sk);color:var(--sk);background:var(--sk-lighter)}
.btn-danger-ghost{background:transparent;color:var(--danger);border:1px solid var(--danger-border);display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;font-family:'Outfit',sans-serif;transition:all .15s}
.btn-danger-ghost:hover{background:var(--danger-bg)}

/* ══ TOGGLES ══ */
.toggle{width:36px;height:20px;background:var(--sk);border-radius:20px;position:relative;flex-shrink:0;cursor:default}
.toggle::after{content:'';position:absolute;width:14px;height:14px;background:#fff;border-radius:50%;top:3px;right:4px;transition:right .15s}
.toggle.off{background:#e2e8f0}
.toggle.off::after{right:18px}
.toggle-row{display:flex;align-items:center;justify-content:space-between;padding:11px 0;border-bottom:1px solid var(--sk-light)}
.toggle-row:last-child{border-bottom:none;padding-bottom:0}
.toggle-row:first-child{padding-top:0}
.toggle-name{font-size:13px;font-weight:600;color:var(--dark)}
.toggle-desc{font-size:11.5px;color:#94a3b8;margin-top:2px}

/* ══ ACTIVITY ══ */
.activity-item{display:flex;align-items:flex-start;gap:10px;padding:10px 0;border-bottom:1px solid var(--sk-light)}
.activity-item:last-child{border-bottom:none;padding-bottom:0}
.activity-item:first-child{padding-top:0}
.act-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0;margin-top:5px}
.act-text{font-size:12.5px;color:var(--dark);line-height:1.4}
.act-ref{color:var(--sk);font-weight:600;text-decoration:none}
.act-ref:hover{text-decoration:underline}
.act-time{font-size:11px;color:#94a3b8;margin-top:2px}

/* ══ SESSIONS ══ */
.session-item{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--sk-light)}
.session-item:last-child{border-bottom:none;padding-bottom:0}
.session-item:first-child{padding-top:0}
.session-icon{width:34px;height:34px;background:var(--sk-lighter);border:1.5px solid var(--sk-pink2);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:var(--sk)}
.session-device{font-size:13px;font-weight:600;color:var(--dark)}
.session-meta{font-size:11.5px;color:#94a3b8;margin-top:2px}
.session-current{margin-left:auto;font-size:11.5px;font-weight:600;color:var(--success);background:var(--success-bg);padding:3px 10px;border-radius:20px;white-space:nowrap}

/* ══ TOAST ══ */
.toast{position:fixed;bottom:24px;right:24px;background:var(--dark);color:#fff;padding:14px 20px;border-radius:14px;font-size:13px;font-weight:600;z-index:999;display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);transform:translateY(80px);opacity:0;transition:all .35s cubic-bezier(.175,.885,.32,1.275);max-width:360px}
.toast.show{transform:translateY(0);opacity:1}
.toast.t-success{border-left:4px solid #10b981}
.toast.t-error{border-left:4px solid #ef4444}

/* ══ AVATAR PICKER ══ */
#avatar-picker{display:none;position:fixed;inset:0;background:rgba(26,2,8,.5);z-index:400;align-items:center;justify-content:center;backdrop-filter:blur(6px)}
</style>
</head>
<body>

<div class="petal" style="left:5%;animation-duration:9s"></div>
<div class="petal" style="left:18%;animation-duration:11s;animation-delay:2s;width:7px;height:7px"></div>
<div class="petal" style="left:38%;animation-duration:8s;animation-delay:1s;width:11px;height:11px"></div>
<div class="petal" style="left:62%;animation-duration:13s;animation-delay:.5s"></div>
<div class="petal" style="left:80%;animation-duration:10s;animation-delay:3s;width:8px;height:8px"></div>
<div class="petal" style="left:94%;animation-duration:8.5s;animation-delay:1.5s"></div>

<!-- TOAST (PHP) -->
<?php if($msg||$error): ?>
<div id="toast" class="toast <?=$msg?'t-success':'t-error'?>">
  <i class="fa-solid fa-<?=$msg?'circle-check':'circle-exclamation'?>"></i>
  <?=htmlspecialchars($msg?:$error)?>
</div>
<script>window.addEventListener('load',()=>{const t=document.getElementById('toast');t.classList.add('show');setTimeout(()=>t.classList.remove('show'),4000);});</script>
<?php endif; ?>

<!-- ══ SIDEBAR ══════════════════════════════════════════════ -->
<div class="sidebar">
  <div class="sidebar-top">
    <!-- Logo — "Wego" only, no D -->
    <div class="logo">
      <div class="logo-mark">
        <i class="fa-solid fa-plane" style="color:#fff;font-size:14px"></i>
      </div>
      <div>
        <div class="logo-text"><span class="pk">W</span>ego<span style="color:#fda4af;font-size:20px">.</span></div>
        <div class="logo-sub">Admin Panel</div>
      </div>
    </div>

    <div class="nav-label">Main</div>
    <a href="admin_view.php?view=dashboard" class="nav-item">
      <i class="fa-solid fa-house" style="width:14px;font-size:13px"></i> Dashboard
    </a>
    <a href="admin_view.php?view=bookings" class="nav-item">
      <i class="fa-solid fa-file-lines" style="width:14px;font-size:13px"></i> All Bookings
      <?php if($pend>0): ?><span class="nav-badge nb-amber"><?=$pend?></span><?php endif; ?>
    </a>
    <a href="admin_view.php?view=insights" class="nav-item">
      <i class="fa-solid fa-chart-line" style="width:14px;font-size:13px"></i> Insights
    </a>
    <a href="admin_profile.php" class="nav-item active">
      <i class="fa-solid fa-user" style="width:14px;font-size:13px"></i> My Profile
    </a>

    <hr class="sidebar-divider">
    <div class="nav-label">Quick Filter</div>
    <a href="admin_view.php?view=bookings&status=Confirmed" class="nav-item">
      <i class="fa-solid fa-check" style="width:14px;font-size:13px"></i> Confirmed
      <span class="nav-badge nb-green"><?=$conf?></span>
    </a>
    <a href="admin_view.php?view=bookings&status=Pending" class="nav-item">
      <i class="fa-solid fa-clock" style="width:14px;font-size:13px"></i> Pending
      <span class="nav-badge nb-amber"><?=$pend?></span>
    </a>
    <a href="admin_view.php?view=bookings&status=Cancelled" class="nav-item">
      <i class="fa-solid fa-xmark" style="width:14px;font-size:13px"></i> Cancelled
      <span class="nav-badge nb-red"><?=$canc?></span>
    </a>
  </div>

  <div class="sidebar-footer">
    <div class="user-card">
      <div class="avatar-xs" id="sb-avatar"><?=$initials?></div>
      <div>
        <div class="user-card-name"><?=htmlspecialchars($admin['Admin_User'])?></div>
        <div class="user-card-role">Super Administrator</div>
      </div>
    </div>
    <a href="logout.php" class="logout-btn">
      <i class="fa-solid fa-right-from-bracket"></i> Log out
    </a>
  </div>
</div>

<!-- ══ MAIN ═══════════════════════════════════════════════════ -->
<div class="main">
  <div class="topbar">
    <div class="breadcrumb">
      <a href="admin_view.php" style="color:#94a3b8;text-decoration:none">Admin</a>
      <span>›</span>
      <span class="current">My Profile</span>
    </div>
    <div class="topbar-right">
      <span class="chip"><i class="fa-regular fa-calendar"></i><?=date('D, M j, Y')?></span>
    </div>
  </div>

  <div class="content">

    <div class="page-header">
      <div>
        <div class="page-title">My Profile</div>
        <div class="page-sub">Manage your account information and security settings</div>
      </div>
      <button class="btn btn-primary" onclick="document.getElementById('edit-form').scrollIntoView({behavior:'smooth'})">
        <i class="fa-solid fa-pen"></i> Edit Profile
      </button>
    </div>

    <!-- PROFILE HERO -->
    <div class="profile-hero">
      <div class="avatar-lg" id="main-avatar" onclick="openAvatarPicker()" title="Click to change avatar color">
        <?=$initials?>
        <div class="avatar-edit"><i class="fa-solid fa-pen" style="font-size:8px;color:#fff"></i></div>
      </div>
      <div style="flex:1;position:relative;z-index:1">
        <div class="profile-name"><?=htmlspecialchars($admin['Admin_User'])?></div>
        <div class="profile-email"><?=htmlspecialchars($admin['Admin_Email']??'No email set')?></div>
        <div class="profile-badges">
          <span class="badge badge-pink"><i class="fa-solid fa-shield-halved" style="font-size:10px"></i> Administrator</span>
          <span class="badge badge-green"><i class="fa-solid fa-circle-check" style="font-size:10px"></i> Active</span>
          <span class="badge badge-amber">Wego Platform</span>
        </div>
      </div>
      <div class="hero-stats">
        <div class="hero-stat"><div class="hero-stat-val"><?=$total_bookings?></div><div class="hero-stat-label">Total bookings</div></div>
        <div class="hero-stat"><div class="hero-stat-val"><?=$users?></div><div class="hero-stat-label">Users</div></div>
        <div class="hero-stat"><div class="hero-stat-val" style="color:var(--success)">₱<?=number_format($rev/1000,0)?>k</div><div class="hero-stat-label">Revenue</div></div>
      </div>
    </div>

    <!-- Avatar picker -->
    <div id="avatar-picker">
      <div style="background:#fff;border-radius:18px;padding:24px;width:300px;box-shadow:0 20px 60px rgba(0,0,0,.2);border-top:4px solid var(--sk)">
        <div style="font-size:15px;font-weight:700;color:var(--dark);margin-bottom:14px;display:flex;justify-content:space-between;align-items:center">
          Choose Avatar Color
          <button onclick="closeAvatarPicker()" style="background:var(--sk-light);border:none;border-radius:8px;width:30px;height:30px;cursor:pointer;font-size:13px;color:var(--sk)">✕</button>
        </div>
        <div style="display:grid;grid-template-columns:repeat(5,1fr);gap:10px">
          <?php $colors=[['#e11d48','#be123c'],['#059669','#10b981'],['#d97706','#f59e0b'],['#dc2626','#ef4444'],['#7c3aed','#8b5cf6'],['#0891b2','#06b6d4'],['#db2777','#ec4899'],['#1a0208','#3d0818'],['#047857','#065f46'],['#9333ea','#a855f7']];
          foreach($colors as [$c1,$c2]): ?>
          <div onclick="setAvatarColor('<?=$c1?>','<?=$c2?>')"
            style="width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,<?=$c1?>,<?=$c2?>);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;transition:transform .15s"
            onmouseover="this.style.transform='scale(1.15)'" onmouseout="this.style.transform='scale(1)'"><?=$initials?></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- STAT MINIS -->
    <div class="grid3">
      <div class="stat-mini"><div class="stat-mini-label">Confirmed</div><div class="stat-mini-val" style="color:var(--success)"><?=$conf?></div><div class="stat-mini-sub">Active bookings</div></div>
      <div class="stat-mini"><div class="stat-mini-label">Pending</div><div class="stat-mini-val" style="color:var(--warn)"><?=$pend?></div><div class="stat-mini-sub">Needs attention</div></div>
      <div class="stat-mini"><div class="stat-mini-label">Cancelled</div><div class="stat-mini-val" style="color:var(--danger)"><?=$canc?></div><div class="stat-mini-sub">This period</div></div>
    </div>

    <!-- EDIT FORMS -->
    <div class="grid2">
      <!-- Account Info -->
      <div class="card" id="edit-form">
        <div class="card-header">
          <div class="card-title"><i class="fa-solid fa-user" style="color:var(--sk)"></i> Account information</div>
        </div>
        <div class="card-body">
          <form method="POST" onsubmit="animateBtn(this)">
            <input type="hidden" name="action" value="profile">
            <div class="field">
              <div class="field-label"><i class="fa-solid fa-at" style="color:#94a3b8"></i> Username</div>
              <div class="inp-wrap"><i class="fa-solid fa-user"></i>
                <input type="text" name="username" class="inp <?=$msg_section==='profile'&&$error?'error':($msg_section==='profile'&&$msg?'success-inp':'')?>" value="<?=htmlspecialchars($admin['Admin_User'])?>" required>
              </div>
            </div>
            <div class="field">
              <div class="field-label"><i class="fa-solid fa-envelope" style="color:#94a3b8"></i> Email address</div>
              <div class="inp-wrap"><i class="fa-solid fa-envelope"></i>
                <input type="email" name="email" class="inp" value="<?=htmlspecialchars($admin['Admin_Email']??'')?>" placeholder="admin@email.com">
              </div>
            </div>
            <div class="field-grid" style="margin-bottom:18px">
              <div><div class="field-label">Role</div><div class="inp-wrap"><i class="fa-solid fa-shield-halved"></i><input class="inp" value="Administrator" disabled></div></div>
              <div><div class="field-label">Platform</div><div class="inp-wrap"><i class="fa-solid fa-globe"></i><input class="inp" value="Wego" disabled></div></div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center" id="profile-btn">
              <i class="fa-solid fa-floppy-disk" id="profile-icon"></i>
              <span id="profile-text">Save changes</span>
            </button>
          </form>
        </div>
      </div>

      <!-- Security -->
      <div class="card">
        <div class="card-header">
          <div class="card-title"><i class="fa-solid fa-lock" style="color:var(--sk)"></i> Security</div>
        </div>
        <div class="card-body">
          <form method="POST" onsubmit="animatePwBtn(this)">
            <input type="hidden" name="action" value="password">
            <div class="field">
              <div class="field-label"><i class="fa-solid fa-lock" style="color:#94a3b8"></i> Current password</div>
              <div class="inp-wrap"><i class="fa-solid fa-lock"></i>
                <input type="password" name="current" class="inp <?=$msg_section==='password'&&$error?'error':''?>" placeholder="••••••••" required>
              </div>
            </div>
            <div class="field">
              <div class="field-label"><i class="fa-solid fa-key" style="color:#94a3b8"></i> New password</div>
              <div class="inp-wrap"><i class="fa-solid fa-key"></i>
                <input type="password" name="newpass" id="newpass" class="inp" placeholder="Min 6 characters" oninput="checkStrength(this.value)" required>
              </div>
              <div class="pw-strength"><div class="pw-bar" id="pw-bar"></div></div>
              <div class="pw-hint" id="pw-hint"></div>
            </div>
            <div class="field">
              <div class="field-label"><i class="fa-solid fa-key" style="color:#94a3b8"></i> Confirm new password</div>
              <div class="inp-wrap"><i class="fa-solid fa-key"></i>
                <input type="password" name="confirm" id="confirm" class="inp" placeholder="Repeat" oninput="checkMatch()" required>
              </div>
              <div class="match-hint" id="match-hint"></div>
            </div>
            <button type="submit" class="btn btn-ghost" style="width:100%;justify-content:center" id="pw-btn">
              <i class="fa-solid fa-lock" id="pw-icon"></i>
              <span id="pw-text">Change password</span>
            </button>
          </form>
        </div>
      </div>
    </div>

    <!-- Permissions + Activity -->
    <div class="grid2">
      <div class="card">
        <div class="card-header">
          <div class="card-title"><i class="fa-solid fa-shield-halved" style="color:var(--sk)"></i> Admin permissions</div>
          <a href="admin_view.php" class="card-link">View all</a>
        </div>
        <div class="card-body" style="padding-top:14px;padding-bottom:14px">
          <?php foreach([['Manage bookings','View, edit, and delete all bookings',true],['Manage users','Create and modify user accounts',true],['View insights','Access analytics and reports dashboard',true],['Process refunds','Issue full or partial payment refunds',true],['Export reports','Download CSV and PDF data exports',false],['System settings','Modify global platform configuration',false]] as [$name,$desc,$on]): ?>
          <div class="toggle-row">
            <div><div class="toggle-name"><?=$name?></div><div class="toggle-desc"><?=$desc?></div></div>
            <div class="toggle <?=$on?'':'off'?>"></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <div class="card-title"><i class="fa-solid fa-bolt" style="color:var(--sk)"></i> Recent activity</div>
          <a href="admin_view.php?view=bookings" class="card-link">View all</a>
        </div>
        <div class="card-body" style="padding-top:14px;padding-bottom:14px">
          <?php if(empty($acts)): ?>
          <p style="font-size:13px;color:#94a3b8">No recent activity</p>
          <?php else: foreach($acts as $a):
            $dc=$a['Book_Status']==='Confirmed'?'#10b981':($a['Book_Status']==='Cancelled'?'#ef4444':'#f59e0b'); ?>
          <div class="activity-item">
            <div class="act-dot" style="background:<?=$dc?>"></div>
            <div>
              <div class="act-text"><?=$a['Book_Status']?> booking <a href="admin_view.php?view=bookings" class="act-ref"><?=htmlspecialchars($a['Book_Ref']??'#')?></a> · <?=htmlspecialchars($a['User_FName'].' '.$a['User_LName'])?></div>
              <div class="act-time"><i class="fa-regular fa-clock" style="margin-right:3px"></i><?=date('M j, Y',strtotime($a['Book_Date']))?></div>
            </div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>

    <!-- Sessions -->
    <div class="card">
      <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-desktop" style="color:var(--sk)"></i> Active sessions</div>
        <button class="btn-danger-ghost" onclick="showToast('All other sessions revoked.','success')">
          <i class="fa-solid fa-right-from-bracket"></i> Revoke all other sessions
        </button>
      </div>
      <div class="card-body">
        <div class="session-item">
          <div class="session-icon"><i class="fa-solid fa-desktop"></i></div>
          <div><div class="session-device">Browser on Windows · localhost</div><div class="session-meta"><i class="fa-solid fa-location-dot" style="margin-right:3px"></i>Cebu City, Philippines · <i class="fa-solid fa-circle" style="color:#10b981;font-size:7px;margin:0 3px"></i>Active now</div></div>
          <div class="session-current"><i class="fa-solid fa-circle-check" style="font-size:10px;margin-right:3px"></i>Current session</div>
        </div>
        <div class="session-item">
          <div class="session-icon"><i class="fa-solid fa-mobile-screen"></i></div>
          <div><div class="session-device">Mobile Browser · Android</div><div class="session-meta"><i class="fa-solid fa-location-dot" style="margin-right:3px"></i>Manila, Philippines · Last active 2 days ago</div></div>
          <button onclick="showToast('Session revoked.','success')" style="margin-left:auto;background:none;border:1px solid var(--danger-border);color:var(--danger);border-radius:8px;padding:5px 12px;font-size:11px;cursor:pointer;font-family:'Outfit',sans-serif;font-weight:600">Revoke</button>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- JS Toast -->
<div class="toast" id="js-toast" style="display:none">
  <i class="fa-solid fa-circle-check" id="js-toast-icon"></i>
  <span id="js-toast-msg"></span>
</div>

<script>
function showToast(msg, type) {
  const t=document.getElementById('js-toast'),i=document.getElementById('js-toast-icon'),m=document.getElementById('js-toast-msg');
  t.style.display='flex'; t.className='toast t-'+type;
  i.className='fa-solid fa-'+(type==='success'?'circle-check':'circle-exclamation');
  m.textContent=msg; t.classList.add('show');
  setTimeout(()=>{t.classList.remove('show');setTimeout(()=>t.style.display='none',400);},3500);
}
function animateBtn(form) {
  const btn=document.getElementById('profile-btn'),icon=document.getElementById('profile-icon'),text=document.getElementById('profile-text');
  btn.classList.add('loading'); icon.className='fa-solid fa-spinner fa-spin'; text.textContent='Saving...';
  setTimeout(()=>{icon.className='fa-solid fa-circle-check';text.textContent='Saved!';btn.classList.remove('loading');btn.classList.add('done');},600);
  return true;
}
function animatePwBtn(form) {
  const btn=document.getElementById('pw-btn'),icon=document.getElementById('pw-icon'),text=document.getElementById('pw-text');
  btn.style.cssText='background:var(--sk-light);color:var(--sk);pointer-events:none';
  icon.className='fa-solid fa-spinner fa-spin'; text.textContent='Changing...';
  return true;
}
function checkStrength(val) {
  const bar=document.getElementById('pw-bar'),hint=document.getElementById('pw-hint');
  if(!val){bar.style.width='0';hint.style.display='none';return;}
  hint.style.display='flex'; let s=0;
  if(val.length>=6) s++; if(val.length>=10) s++;
  if(/[A-Z]/.test(val)) s++; if(/[0-9]/.test(val)) s++;
  if(/[^A-Za-z0-9]/.test(val)) s++;
  const lvls=[{w:'20%',bg:'#ef4444',l:'Very weak'},{w:'40%',bg:'#f97316',l:'Weak'},{w:'60%',bg:'#f59e0b',l:'Fair'},{w:'80%',bg:'#10b981',l:'Strong'},{w:'100%',bg:'#059669',l:'Very strong'}];
  const lvl=lvls[Math.min(s-1,4)]; bar.style.width=lvl.w; bar.style.background=lvl.bg;
  hint.style.color=lvl.bg; hint.innerHTML='<i class="fa-solid fa-circle-check"></i> '+lvl.l;
}
function checkMatch() {
  const pw=document.getElementById('newpass').value,cf=document.getElementById('confirm').value,hint=document.getElementById('match-hint');
  if(!cf){hint.style.display='none';return;} hint.style.display='flex';
  if(pw===cf){hint.style.color='#10b981';hint.innerHTML='<i class="fa-solid fa-circle-check"></i> Passwords match';}
  else{hint.style.color='#dc2626';hint.innerHTML='<i class="fa-solid fa-circle-xmark"></i> Passwords do not match';}
}
function openAvatarPicker(){document.getElementById('avatar-picker').style.display='flex';}
function closeAvatarPicker(){document.getElementById('avatar-picker').style.display='none';}
function setAvatarColor(c1,c2){
  document.getElementById('main-avatar').style.background='linear-gradient(135deg,'+c1+','+c2+')';
  document.getElementById('sb-avatar').style.background=c1;
  closeAvatarPicker(); showToast('Avatar color updated!','success');
}
document.getElementById('avatar-picker').addEventListener('click',function(e){if(e.target===this)closeAvatarPicker();});
</script>
</body>
</html>