<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) { header('Location: login.php'); exit; }

$uid  = intval($_SESSION['admin_id']);
$msg  = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'profile') {
        $username = sanitize($conn, $_POST['username'] ?? '');
        $email    = sanitize($conn, $_POST['email'] ?? '');
        $phone    = sanitize($conn, $_POST['phone'] ?? '');
        if (!$username) { $error = 'Username cannot be empty.'; }
        else {
            $conn->query("UPDATE Admin SET Admin_User='$username', Admin_Email='$email' WHERE Admin_Id=$uid");
            $_SESSION['admin_user'] = $username;
            $msg = 'Profile updated successfully!';
        }
    } elseif ($action === 'password') {
        $current = $_POST['current'] ?? '';
        $newpass = $_POST['newpass'] ?? '';
        $confirm = $_POST['confirm'] ?? '';
        $a = $conn->query("SELECT Admin_Pass FROM Admin WHERE Admin_Id=$uid")->fetch_assoc();
        if (!password_verify($current, $a['Admin_Pass'])) {
            $error = 'Current password is incorrect.';
        } elseif ($newpass !== $confirm) {
            $error = 'New passwords do not match.';
        } elseif (strlen($newpass) < 6) {
            $error = 'Password must be at least 6 characters.';
        } else {
            $hash = password_hash($newpass, PASSWORD_BCRYPT);
            $conn->query("UPDATE Admin SET Admin_Pass='$hash' WHERE Admin_Id=$uid");
            $msg = 'Password changed successfully!';
        }
    }
}

$admin = $conn->query("SELECT * FROM Admin WHERE Admin_Id=$uid")->fetch_assoc();
$total_bookings = $conn->query("SELECT COUNT(*) c FROM Booking")->fetch_assoc()['c'];
$conf   = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$pend   = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Pending'")->fetch_assoc()['c'];
$canc   = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];
$users  = $conn->query("SELECT COUNT(*) c FROM User")->fetch_assoc()['c'];
$rev    = $conn->query("SELECT COALESCE(SUM(Pymt_AmountPaid),0) c FROM Payment WHERE Pymt_Status='Paid'")->fetch_assoc()['c'];

// Recent bookings activity
$activity = $conn->query("SELECT b.Book_Ref, b.Book_Status, b.Book_Date, u.User_FName, u.User_LName
                           FROM Booking b JOIN User u ON b.User_Id=u.User_Id
                           ORDER BY b.Book_Date DESC LIMIT 5");
$acts = [];
if ($activity) while ($r=$activity->fetch_assoc()) $acts[] = $r;

$initials = strtoupper(substr($admin['Admin_User'],0,2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>DWego · Admin Profile</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --brand:#1A56E8;--brand-hover:#1446CC;--brand-soft:#EEF3FD;--brand-muted:#93B4F8;
  --bg:#F4F6FB;--surface:#FFFFFF;--surface2:#F0F3FA;--surface3:#E8ECF5;
  --sidebar-bg:#0C1425;--sidebar-border:#1A2540;--sidebar-hover:#172035;--sidebar-active:#1A3A8A;
  --text1:#0F172A;--text2:#475569;--text3:#94A3B8;
  --border:#E2E8F0;--border2:#CBD5E1;
  --success:#059669;--success-bg:#ECFDF5;--warn:#D97706;--warn-bg:#FFFBEB;
  --danger:#DC2626;--danger-bg:#FEF2F2;--danger-border:#FECACA;
  --radius-sm:6px;--radius:10px;--radius-lg:14px;--radius-xl:18px;
  --shadow-sm:0 1px 3px rgba(15,23,42,0.06),0 1px 2px rgba(15,23,42,0.04);
  --shadow:0 4px 12px rgba(15,23,42,0.07),0 1px 3px rgba(15,23,42,0.04);
  --transition:0.18s cubic-bezier(0.4,0,0.2,1);
}
html{font-size:15px}
body{font-family:'DM Sans',sans-serif;background:var(--bg);color:var(--text1);display:flex;min-height:100vh;overflow:auto}

/* SIDEBAR */
.sidebar{width:240px;min-height:100vh;background:var(--sidebar-bg);display:flex;flex-direction:column;flex-shrink:0;position:sticky;top:0;height:100vh;overflow-y:auto;z-index:10}
.sidebar-top{padding:22px 16px 12px}
.logo{display:flex;align-items:center;gap:10px;padding:0 6px 20px;border-bottom:1px solid var(--sidebar-border);margin-bottom:20px}
.logo-mark{width:34px;height:34px;background:var(--brand);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.logo-name{font-size:17px;font-weight:600;color:#fff;letter-spacing:-0.4px}
.logo-name em{color:var(--brand-muted);font-style:normal}
.logo-sub{font-size:10px;color:#4A5568;margin-top:1px}
.nav-label{font-size:9.5px;font-weight:500;color:#3D5068;letter-spacing:.9px;text-transform:uppercase;padding:0 8px 6px;margin-top:4px}
.nav-item{display:flex;align-items:center;gap:9px;padding:9px 10px;border-radius:var(--radius-sm);font-size:13px;color:#7A90A8;cursor:pointer;transition:all var(--transition);margin-bottom:1px;position:relative;text-decoration:none}
.nav-item:hover{background:var(--sidebar-hover);color:#BDC9DA}
.nav-item.active{background:var(--sidebar-active);color:#fff}
.nav-badge{margin-left:auto;font-size:10px;font-weight:600;padding:1px 6px;border-radius:20px;color:#fff;min-width:18px;text-align:center}
.nb-red{background:#EF4444}.nb-green{background:#10B981}.nb-amber{background:#F59E0B}.nb-blue{background:var(--brand)}
.sidebar-divider{border:none;border-top:1px solid var(--sidebar-border);margin:14px 0}
.sidebar-footer{margin-top:auto;padding:12px 16px 16px;border-top:1px solid var(--sidebar-border)}
.user-card{display:flex;align-items:center;gap:9px;padding:8px;border-radius:9px;background:#0F1B2D;margin-bottom:8px}
.avatar-xs{width:32px;height:32px;border-radius:50%;background:#1A3A8A;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:600;color:#93C5FD;flex-shrink:0;border:2px solid #1E3A8A}
.user-card-name{font-size:12px;color:#CBD5E1;font-weight:500}
.user-card-role{font-size:10px;color:#4A5568;margin-top:1px}
.logout-btn{display:flex;align-items:center;gap:8px;padding:7px 8px;border-radius:6px;font-size:12px;color:#EF4444;cursor:pointer;transition:background var(--transition);text-decoration:none;border:none;background:transparent;width:100%}
.logout-btn:hover{background:rgba(239,68,68,0.08)}

/* MAIN */
.main{flex:1;display:flex;flex-direction:column;overflow:auto;min-height:100vh}
.topbar{background:var(--surface);border-bottom:1px solid var(--border);height:56px;display:flex;align-items:center;padding:0 28px;justify-content:space-between;flex-shrink:0;position:sticky;top:0;z-index:5}
.breadcrumb{display:flex;align-items:center;gap:7px;font-size:13px;color:var(--text3)}
.breadcrumb .current{color:var(--text1);font-weight:500}
.topbar-right{display:flex;align-items:center;gap:10px}
.chip{font-size:12px;color:var(--text2);background:var(--surface2);padding:5px 11px;border-radius:6px;border:1px solid var(--border)}

/* CONTENT */
.content{flex:1;overflow-y:auto;padding:28px 30px 40px;display:flex;flex-direction:column;gap:20px}
.page-header{display:flex;align-items:flex-start;justify-content:space-between;gap:14px}
.page-title{font-size:20px;font-weight:600;color:var(--text1);letter-spacing:-0.3px}
.page-sub{font-size:13px;color:var(--text3);margin-top:3px}

/* PROFILE HERO */
.profile-hero{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-xl);padding:24px 26px;display:flex;align-items:center;gap:20px;box-shadow:var(--shadow-sm)}
.avatar-lg{width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,var(--brand),#3B82F6);display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:600;color:#fff;flex-shrink:0;border:3px solid var(--brand-soft)}
.profile-name{font-size:19px;font-weight:600;color:var(--text1);letter-spacing:-0.3px}
.profile-email{font-size:13px;color:var(--text3);margin-top:3px}
.profile-badges{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}
.badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:20px;font-size:11.5px;font-weight:500}
.badge-blue{background:var(--brand-soft);color:var(--brand)}
.badge-green{background:var(--success-bg);color:var(--success)}
.badge-amber{background:var(--warn-bg);color:var(--warn)}
.hero-stats{margin-left:auto;display:flex;gap:28px}
.hero-stat{text-align:center}
.hero-stat-val{font-size:22px;font-weight:600;color:var(--text1);letter-spacing:-0.5px}
.hero-stat-label{font-size:11px;color:var(--text3);margin-top:2px}

/* GRID */
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:0}

/* CARD */
.card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);overflow:hidden}
.card-full{grid-column:1/-1}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid var(--border)}
.card-title{display:flex;align-items:center;gap:7px;font-size:13.5px;font-weight:500;color:var(--text1)}
.card-link{font-size:12px;color:var(--brand);cursor:pointer;font-weight:500}
.card-body{padding:20px}

/* STAT MINI */
.stat-mini{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:18px 20px;box-shadow:var(--shadow-sm)}
.stat-mini-label{font-size:11px;color:var(--text3);font-weight:500;text-transform:uppercase;letter-spacing:.5px;margin-bottom:8px}
.stat-mini-val{font-size:26px;font-weight:600;letter-spacing:-0.5px;line-height:1}
.stat-mini-sub{font-size:11.5px;color:var(--text3);margin-top:6px}

/* FORM */
.field{margin-bottom:18px}
.field:last-child{margin-bottom:0}
.field-label{font-size:12px;font-weight:500;color:var(--text2);margin-bottom:6px}
.field-val{font-size:13.5px;color:var(--text1)}
.field-val.muted{color:var(--text3)}
.field-val.link{color:var(--brand)}
.field-val.secret{letter-spacing:3px;color:var(--text3)}
.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:18px}
.inp{width:100%;background:var(--surface2);border:1.5px solid var(--border);border-radius:var(--radius);padding:9px 12px;font-size:13.5px;font-family:inherit;color:var(--text1);outline:none;transition:border var(--transition),background var(--transition)}
.inp:focus{border-color:var(--brand);background:var(--surface)}
.inp:disabled{opacity:.5;cursor:not-allowed}

/* BUTTONS */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:var(--radius);font-size:13px;font-weight:500;cursor:pointer;border:none;transition:all var(--transition);font-family:inherit}
.btn-primary{background:var(--brand);color:#fff}
.btn-primary:hover{background:var(--brand-hover)}
.btn-ghost{background:transparent;color:var(--text2);border:1px solid var(--border)}
.btn-ghost:hover{background:var(--surface2)}
.btn-danger-ghost{background:transparent;color:var(--danger);border:1px solid var(--danger-border);display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:var(--radius);font-size:13px;font-weight:500;cursor:pointer;font-family:inherit}
.btn-danger-ghost:hover{background:var(--danger-bg)}

/* TOGGLE */
.toggle{width:36px;height:20px;background:var(--brand);border-radius:20px;position:relative;flex-shrink:0;cursor:pointer}
.toggle::after{content:'';position:absolute;width:14px;height:14px;background:#fff;border-radius:50%;top:3px;right:4px;transition:right var(--transition)}
.toggle.off{background:#CBD5E1}
.toggle.off::after{right:18px}
.toggle-row{display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)}
.toggle-row:last-child{border-bottom:none;padding-bottom:0}
.toggle-row:first-child{padding-top:0}
.toggle-name{font-size:13px;font-weight:500;color:var(--text1)}
.toggle-desc{font-size:11.5px;color:var(--text3);margin-top:2px}

/* ACTIVITY */
.activity-item{display:flex;align-items:flex-start;gap:10px;padding:10px 0;border-bottom:1px solid var(--border)}
.activity-item:last-child{border-bottom:none;padding-bottom:0}
.activity-item:first-child{padding-top:0}
.act-icon{width:28px;height:28px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.act-icon.blue{background:#EFF6FF}.act-icon.red{background:#FEF2F2}.act-icon.green{background:#ECFDF5}.act-icon.amber{background:#FFFBEB}
.act-text{font-size:12.5px;color:var(--text1);line-height:1.4}
.act-ref{color:var(--brand);font-weight:500}
.act-time{font-size:11px;color:var(--text3);margin-top:2px}

/* SESSION */
.session-item{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--border)}
.session-item:last-child{border-bottom:none;padding-bottom:0}
.session-item:first-child{padding-top:0}
.session-icon{width:34px;height:34px;background:var(--surface2);border:1px solid var(--border);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:var(--text2)}
.session-device{font-size:13px;font-weight:500;color:var(--text1)}
.session-meta{font-size:11.5px;color:var(--text3);margin-top:2px}
.session-current{margin-left:auto;font-size:11.5px;font-weight:500;color:var(--success);background:var(--success-bg);padding:3px 10px;border-radius:20px}

.alert-ok{background:var(--success-bg);border:1px solid var(--success-border);color:var(--success);padding:10px 14px;border-radius:var(--radius);font-size:13px;margin-bottom:16px}
.alert-err{background:var(--danger-bg);border:1px solid var(--danger-border);color:var(--danger);padding:10px 14px;border-radius:var(--radius);font-size:13px;margin-bottom:16px}
</style>
</head>
<body>

<!-- SIDEBAR -->
<div class="sidebar">
  <div class="sidebar-top">
    <div class="logo">
      <div class="logo-mark">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5"><path d="M5 17H3a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11a2 2 0 0 1 2 2v3"/><rect x="9" y="11" width="14" height="10" rx="2"/></svg>
      </div>
      <div class="logo-text">
        <div class="logo-name">D<em>Wego</em></div>
        <div class="logo-sub">Admin Panel</div>
      </div>
    </div>

    <div class="nav-label">Main</div>
    <a href="admin_view.php?view=bookings" class="nav-item">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      All Bookings
      <?php if($pend>0): ?><span class="nav-badge nb-amber"><?=$pend?></span><?php endif; ?>
    </a>
    <a href="admin_view.php?view=insights" class="nav-item">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
      Insights
    </a>
    <a href="admin_profile.php" class="nav-item active">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      My Profile
    </a>

    <hr class="sidebar-divider">
    <div class="nav-label">Quick Filter</div>
    <a href="admin_view.php?view=bookings&status=Confirmed" class="nav-item">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
      Confirmed <span class="nav-badge nb-green"><?=$conf?></span>
    </a>
    <a href="admin_view.php?view=bookings&status=Pending" class="nav-item">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      Pending <span class="nav-badge nb-amber"><?=$pend?></span>
    </a>
    <a href="admin_view.php?view=bookings&status=Cancelled" class="nav-item">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
      Cancelled <span class="nav-badge nb-red"><?=$canc?></span>
    </a>
  </div>

  <div class="sidebar-footer">
    <div class="user-card">
      <div class="avatar-xs"><?=$initials?></div>
      <div>
        <div class="user-card-name"><?=htmlspecialchars($admin['Admin_User'])?></div>
        <div class="user-card-role">Administrator</div>
      </div>
    </div>
    <a href="logout.php" class="logout-btn">
      <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
      Log out
    </a>
  </div>
</div>

<!-- MAIN -->
<div class="main">
  <div class="topbar">
    <div class="breadcrumb">
      <span>Admin</span><span class="sep">›</span><span class="current">My Profile</span>
    </div>
    <div class="topbar-right">
      <span class="chip"><?=date('D, M j, Y')?></span>
    </div>
  </div>

  <div class="content">
    <div class="page-header">
      <div>
        <div class="page-title">My Profile</div>
        <div class="page-sub">Manage your account information and security settings</div>
      </div>
      <button class="btn btn-primary" onclick="document.getElementById('edit-form').scrollIntoView({behavior:'smooth'})">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
        Edit profile
      </button>
    </div>

    <!-- PROFILE HERO -->
    <div class="profile-hero">
      <div class="avatar-lg"><?=$initials?></div>
      <div style="flex:1">
        <div class="profile-name"><?=htmlspecialchars($admin['Admin_User'])?></div>
        <div class="profile-email"><?=htmlspecialchars($admin['Admin_Email'] ?? 'No email set')?></div>
        <div class="profile-badges">
          <span class="badge badge-blue"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg> Administrator</span>
          <span class="badge badge-green"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> Active</span>
          <span class="badge badge-amber">DWego Platform</span>
        </div>
      </div>
      <div class="hero-stats">
        <div class="hero-stat">
          <div class="hero-stat-val"><?=$total_bookings?></div>
          <div class="hero-stat-label">Total bookings</div>
        </div>
        <div class="hero-stat">
          <div class="hero-stat-val"><?=$users?></div>
          <div class="hero-stat-label">Users</div>
        </div>
        <div class="hero-stat">
          <div class="hero-stat-val" style="color:#059669">₱<?=number_format($rev/1000,0)?>k</div>
          <div class="hero-stat-label">Revenue</div>
        </div>
      </div>
    </div>

    <!-- STAT MINI CARDS -->
    <div class="grid3">
      <div class="stat-mini">
        <div class="stat-mini-label">Confirmed</div>
        <div class="stat-mini-val" style="color:#059669"><?=$conf?></div>
        <div class="stat-mini-sub">Active bookings</div>
      </div>
      <div class="stat-mini">
        <div class="stat-mini-label">Pending</div>
        <div class="stat-mini-val" style="color:#D97706"><?=$pend?></div>
        <div class="stat-mini-sub">Needs attention</div>
      </div>
      <div class="stat-mini">
        <div class="stat-mini-label">Cancelled</div>
        <div class="stat-mini-val" style="color:#DC2626"><?=$canc?></div>
        <div class="stat-mini-sub">This period</div>
      </div>
    </div>

    <!-- ROW 1: Edit Profile + Security -->
    <div class="grid2">
      <!-- EDIT PROFILE -->
      <div class="card" id="edit-form">
        <div class="card-header">
          <div class="card-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            Account information
          </div>
        </div>
        <div class="card-body">
          <?php if($msg&&strpos($msg,'Profile')!==false): ?><div class="alert-ok">✓ <?=$msg?></div><?php endif; ?>
          <?php if($error&&$_POST['action']??''==='profile'): ?><div class="alert-err">✕ <?=$error?></div><?php endif; ?>
          <form method="POST">
            <input type="hidden" name="action" value="profile">
            <div class="field">
              <div class="field-label">Username</div>
              <input type="text" name="username" class="inp" value="<?=htmlspecialchars($admin['Admin_User'])?>" required>
            </div>
            <div class="field">
              <div class="field-label">Email address</div>
              <input type="email" name="email" class="inp" value="<?=htmlspecialchars($admin['Admin_Email']??'')?>" placeholder="admin@email.com">
            </div>
            <div class="field-grid" style="margin-bottom:18px">
              <div class="field" style="margin-bottom:0">
                <div class="field-label">Role</div>
                <input class="inp" value="Administrator" disabled>
              </div>
              <div class="field" style="margin-bottom:0">
                <div class="field-label">Platform</div>
                <input class="inp" value="DWego" disabled>
              </div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13"/><polyline points="7 3 7 8 15 8"/></svg>
              Save changes
            </button>
          </form>
        </div>
      </div>

      <!-- SECURITY -->
      <div class="card">
        <div class="card-header">
          <div class="card-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            Security
          </div>
        </div>
        <div class="card-body">
          <?php if($msg&&strpos($msg,'Password')!==false): ?><div class="alert-ok">✓ <?=$msg?></div><?php endif; ?>
          <?php if($error&&($_POST['action']??'')==='password'): ?><div class="alert-err">✕ <?=$error?></div><?php endif; ?>
          <form method="POST">
            <input type="hidden" name="action" value="password">
            <div class="field">
              <div class="field-label">Current password</div>
              <input type="password" name="current" class="inp" placeholder="••••••••" required>
            </div>
            <div class="field">
              <div class="field-label">New password</div>
              <input type="password" name="newpass" class="inp" placeholder="Min 6 characters" required>
            </div>
            <div class="field">
              <div class="field-label">Confirm new password</div>
              <input type="password" name="confirm" class="inp" placeholder="Repeat" required>
            </div>
            <button type="submit" class="btn btn-ghost" style="width:100%;justify-content:center">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              Change password
            </button>
          </form>
        </div>
      </div>
    </div>

    <!-- ROW 2: Permissions + Activity -->
    <div class="grid2">
      <!-- PERMISSIONS -->
      <div class="card">
        <div class="card-header">
          <div class="card-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            Admin permissions
          </div>
          <span class="card-link">View all</span>
        </div>
        <div class="card-body" style="padding-top:14px;padding-bottom:14px">
          <div class="toggle-row"><div class="toggle-info"><div class="toggle-name">Manage bookings</div><div class="toggle-desc">View, edit, and delete all bookings</div></div><div class="toggle"></div></div>
          <div class="toggle-row"><div class="toggle-info"><div class="toggle-name">Manage users</div><div class="toggle-desc">Create and modify user accounts</div></div><div class="toggle"></div></div>
          <div class="toggle-row"><div class="toggle-info"><div class="toggle-name">View insights</div><div class="toggle-desc">Access analytics and reports dashboard</div></div><div class="toggle"></div></div>
          <div class="toggle-row"><div class="toggle-info"><div class="toggle-name">Process refunds</div><div class="toggle-desc">Issue full or partial payment refunds</div></div><div class="toggle"></div></div>
          <div class="toggle-row"><div class="toggle-info"><div class="toggle-name">Export reports</div><div class="toggle-desc">Download CSV and PDF data exports</div></div><div class="toggle off"></div></div>
          <div class="toggle-row"><div class="toggle-info"><div class="toggle-name">System settings</div><div class="toggle-desc">Modify global platform configuration</div></div><div class="toggle off"></div></div>
        </div>
      </div>

      <!-- RECENT ACTIVITY -->
      <div class="card">
        <div class="card-header">
          <div class="card-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
            Recent activity
          </div>
          <a href="admin_view.php?view=bookings" class="card-link">View all</a>
        </div>
        <div class="card-body" style="padding-top:14px;padding-bottom:14px">
          <?php if(empty($acts)): ?>
          <p style="font-size:13px;color:var(--text3)">No recent activity</p>
          <?php else: ?>
          <?php foreach($acts as $a):
            $icons = ['Confirmed'=>['green','#059669','M20 6 9 17 4 12'],
                      'Cancelled'=>['red','#DC2626','M15 9 9 15 M9 9 15 15'],
                      'Pending'=>['amber','#D97706','M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z']];
            $ic = $icons[$a['Book_Status']] ?? ['blue','#1A56E8',''];
          ?>
          <div class="activity-item">
            <div class="act-icon <?=$ic[0]?>">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="<?=$ic[1]?>" stroke-width="2"><polyline points="<?=$ic[2]?>"/></svg>
            </div>
            <div>
              <div class="act-text">
                <?=$a['Book_Status']?> booking <span class="act-ref"><?=htmlspecialchars($a['Book_Ref']??'#'.$a['Book_Id']??'')?></span> · <?=htmlspecialchars($a['User_FName'].' '.$a['User_LName'])?>
              </div>
              <div class="act-time"><?=date('M j, Y', strtotime($a['Book_Date']))?></div>
            </div>
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- SESSIONS -->
    <div class="card card-full">
      <div class="card-header">
        <div class="card-title">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
          Active sessions
        </div>
        <button class="btn-danger-ghost">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          Revoke all other sessions
        </button>
      </div>
      <div class="card-body">
        <div class="session-item">
          <div class="session-icon">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
          </div>
          <div class="session-info">
            <div class="session-device">Browser on Windows · localhost</div>
            <div class="session-meta">Cebu City, Philippines · Active now</div>
          </div>
          <div class="session-current">Current session</div>
        </div>
      </div>
    </div>

  </div>
</div>

</body>
</html>
