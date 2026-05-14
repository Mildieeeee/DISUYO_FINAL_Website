<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['is_provider']) || !$_SESSION['is_provider']) { header('Location: login.php'); exit; }

$pid  = intval($_SESSION['provider_id']);
$name = $_SESSION['provider_name'];
$msg  = ''; $msg_type = 'success';

// DELETE flight
if (isset($_GET['delete'])) {
    $fid = intval($_GET['delete']);
    $conn->query("DELETE FROM Flight WHERE Flght_Id=$fid AND TProv_Id=$pid");
    $msg = "Flight deleted successfully."; $msg_type = 'danger';
}

// ADD / EDIT flight
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action'])) {
    $fid    = intval($_POST['flight_id'] ?? 0);
    $fno    = sanitize($conn, $_POST['flight_no']);
    $dep    = sanitize($conn, $_POST['dep_air']);
    $arr    = sanitize($conn, $_POST['arr_air']);
    $dept   = sanitize($conn, $_POST['dep_time']);
    $arrt   = sanitize($conn, $_POST['arr_time']);
    $price  = floatval($_POST['price']);
    $priceb = $_POST['price_biz'] ? floatval($_POST['price_biz']) : 'NULL';
    $seco   = intval($_POST['seats_eco']);
    $sbiz   = intval($_POST['seats_biz'] ?? 0);
    $status = sanitize($conn, $_POST['fstatus'] ?? 'active');

    if ($fid) {
        $conn->query("UPDATE Flight SET Flght_No='$fno',Flght_DepAir='$dep',Flght_ArrAir='$arr',
                      Flght_DepTime='$dept',Flght_ArrTime='$arrt',Flight_Price=$price,
                      Flight_PriceBusiness=".($priceb==='NULL'?'NULL':$priceb).",
                      Flight_SeatsEco=$seco,Flight_SeatsBiz=$sbiz,Flight_Status='$status'
                      WHERE Flght_Id=$fid AND TProv_Id=$pid");
        $msg = "Flight updated successfully.";
    } else {
        $conn->query("INSERT INTO Flight (TProv_Id,Flght_No,Flght_DepAir,Flght_ArrAir,Flght_DepTime,Flght_ArrTime,
                      Flight_Price,Flight_PriceBusiness,Flight_SeatsEco,Flight_SeatsBiz,Flight_Status)
                      VALUES ($pid,'$fno','$dep','$arr','$dept','$arrt',$price,
                      ".($priceb==='NULL'?'NULL':$priceb).",$seco,$sbiz,'$status')");
        $msg = "Flight added successfully.";
    }
}

$filter_search = sanitize($conn, $_GET['search'] ?? '');
$filter_status = sanitize($conn, $_GET['status'] ?? '');
$sort_by       = sanitize($conn, $_GET['sort_by'] ?? 'date_desc');

$where = "f.TProv_Id=$pid";
if ($filter_status) $where .= " AND f.Flight_Status='$filter_status'";
if ($filter_search) $where .= " AND (f.Flght_No LIKE '%$filter_search%' OR f.Flght_DepAir LIKE '%$filter_search%' OR f.Flght_ArrAir LIKE '%$filter_search%' OR a1.Air_City LIKE '%$filter_search%' OR a2.Air_City LIKE '%$filter_search%')";

$order_by = match($sort_by) {
    'date_asc'    => "f.Flght_DepTime ASC",
    'price_desc'  => "f.Flight_Price DESC",
    'price_asc'   => "f.Flight_Price ASC",
    default       => "f.Flght_DepTime DESC"
};

$flights_q = $conn->query("SELECT f.*,a1.Air_City dep_city,a2.Air_City arr_city FROM Flight f
                            JOIN airport a1 ON f.Flght_DepAir=a1.Air_Code
                            JOIN airport a2 ON f.Flght_ArrAir=a2.Air_Code
                            WHERE $where ORDER BY $order_by");
$frows = [];
if ($flights_q) while ($r=$flights_q->fetch_assoc()) $frows[] = $r;

$airports    = getAirports($conn);
$total_f     = $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid")->fetch_assoc()['c'];
$active_f    = $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid AND Flight_Status='active'")->fetch_assoc()['c'];
$cancelled_f = $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid AND Flight_Status='cancelled'")->fetch_assoc()['c'];
$completed_f = $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid AND Flight_Status='completed'")->fetch_assoc()['c'];
$bookings    = $conn->query("SELECT COUNT(*) c FROM Booking WHERE TProv_Id=$pid")->fetch_assoc()['c'];
$revenue     = $conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE b.TProv_Id=$pid AND p.Pymt_Status='Paid'")->fetch_assoc()['c'];

$edit_flight = null;
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    $r = $conn->query("SELECT * FROM Flight WHERE Flght_Id=$eid AND TProv_Id=$pid");
    if ($r) $edit_flight = $r->fetch_assoc();
}

function airlineInitials($name) {
    if (str_contains($name,'Philippine')) return ['PAL','#1e40af','#dbeafe'];
    if (str_contains($name,'Cebu'))       return ['5J', '#065f46','#d1fae5'];
    if (str_contains($name,'AirAsia'))    return ['AK', '#7f1d1d','#fee2e2'];
    if (str_contains($name,'Singapore'))  return ['SQ', '#7c3aed','#ede9fe'];
    if (str_contains($name,'Emirates'))   return ['EK', '#92400e','#fef3c7'];
    if (str_contains($name,'Qatar'))      return ['QR', '#701a75','#fdf4ff'];
    if (str_contains($name,'Cathay'))     return ['CX', '#0c4a6e','#e0f2fe'];
    if (str_contains($name,'Japan'))      return ['JL', '#881337','#ffe4e6'];
    if (str_contains($name,'Korean'))     return ['KE', '#1e3a5f','#dbeafe'];
    if (str_contains($name,'Thai'))       return ['TG', '#4a1942','#f5d0fe'];
    return ['AIR','#374151','#f3f4f6'];
}
[$initials, $badgeColor, $badgeBg] = airlineInitials($name);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($name)?> – Provider Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{background:#f1f5f9;font-family:'Outfit',sans-serif;display:flex;min-height:100vh;font-size:14px;color:#0f172a}

/* ── SIDEBAR ── */
.sidebar{width:230px;background:#0f172a;min-height:100vh;display:flex;flex-direction:column;position:fixed;left:0;top:0;z-index:50;box-shadow:4px 0 24px rgba(0,0,0,.15)}
.sb-brand{padding:22px 20px 18px;border-bottom:1px solid #1e293b;display:flex;align-items:center;gap:10px}
.sb-logo-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:13px;flex-shrink:0;background:<?=$badgeBg?>;color:<?=$badgeColor?>}
.sb-logo-text{font-size:16px;font-weight:900;color:#fff;letter-spacing:-.3px;line-height:1.2}
.sb-sub{font-size:11px;color:#475569;margin-top:2px}

.sb-section{padding:16px 12px 8px}
.sb-section-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#475569;padding:0 6px;margin-bottom:8px}
.sb-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;font-size:13px;font-weight:600;color:#94a3b8;cursor:pointer;transition:all .15s;text-decoration:none;border:none;background:transparent;width:100%;text-align:left;margin-bottom:2px}
.sb-item:hover{background:#1e293b;color:#e2e8f0}
.sb-item.active{background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;box-shadow:0 4px 12px rgba(14,165,233,.3)}
.sb-item i{width:18px;text-align:center;font-size:14px}
.sb-count{margin-left:auto;padding:2px 8px;border-radius:20px;font-size:10px;font-weight:800}
.sb-count.green{background:#065f46;color:#6ee7b7}
.sb-count.yellow{background:#78350f;color:#fcd34d}
.sb-count.red{background:#7f1d1d;color:#fca5a5}
.sb-count.blue{background:#1e3a5f;color:#7dd3fc}

.sb-footer{margin-top:auto;padding:16px;border-top:1px solid #1e293b}
.sb-user-info{display:flex;align-items:center;gap:10px;padding:10px;background:#1e293b;border-radius:10px;margin-bottom:10px}
.sb-avatar{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:12px;flex-shrink:0;background:<?=$badgeBg?>;color:<?=$badgeColor?>}
.sb-user-name{font-size:12px;font-weight:700;color:#e2e8f0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.sb-logout{display:flex;align-items:center;justify-content:center;gap:8px;background:#1e293b;color:#94a3b8;border-radius:10px;padding:10px;font-size:13px;font-weight:600;text-decoration:none;transition:all .15s;border:none;width:100%;cursor:pointer;font-family:'Outfit',sans-serif}
.sb-logout:hover{background:#7f1d1d;color:#fca5a5}

/* ── MAIN ── */
.main{margin-left:230px;flex:1;padding:28px;min-height:100vh}

/* ── TOP BAR ── */
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px}
.page-title{font-size:22px;font-weight:800;color:#0f172a;letter-spacing:-.3px}
.page-sub{font-size:13px;color:#64748b;margin-top:3px;font-weight:500}
.btn-add{background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;border:none;border-radius:10px;padding:10px 20px;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .2s;font-family:'Outfit',sans-serif}
.btn-add:hover{transform:translateY(-1px);box-shadow:0 4px 16px rgba(14,165,233,.3)}

/* ── KPI CARDS ── */
.kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:24px}
.kpi{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;padding:18px 20px;transition:all .2s;text-decoration:none;color:inherit;display:block;position:relative;overflow:hidden;cursor:pointer}
.kpi:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.08);border-color:#cbd5e1}
.kpi.active{border-color:#0ea5e9;background:linear-gradient(135deg,#f0f9ff,#e0f2fe)}
.kpi-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:16px;margin-bottom:12px}
.kpi-val{font-size:30px;font-weight:900;line-height:1;letter-spacing:-.5px}
.kpi-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-top:6px}
.kpi-sub{font-size:11px;color:#94a3b8;margin-top:4px;font-weight:500;display:flex;align-items:center;gap:4px}
.kpi-glow{position:absolute;right:-12px;bottom:-12px;font-size:54px;opacity:.06;pointer-events:none}

/* ── FILTER BAR ── */
.filter-bar{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;padding:14px 18px;display:flex;gap:10px;align-items:center;margin-bottom:16px;flex-wrap:wrap}
.search-wrap{flex:1;position:relative;min-width:200px}
.search-icon{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:12px}
.search-input{width:100%;background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 12px 10px 36px;font-size:13px;outline:none;font-family:'Outfit',sans-serif;font-weight:500;color:#0f172a;transition:all .15s}
.search-input:focus{border-color:#0ea5e9;background:#fff;box-shadow:0 0 0 3px rgba(14,165,233,.1)}
.sort-select{background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 12px;font-size:13px;font-family:'Outfit',sans-serif;font-weight:600;color:#0f172a;outline:none;cursor:pointer}
.sort-select:focus{border-color:#0ea5e9}
.btn-search{background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;border:none;border-radius:10px;padding:10px 18px;font-size:13px;font-weight:700;cursor:pointer;font-family:'Outfit',sans-serif;display:flex;align-items:center;gap:6px;white-space:nowrap}
.btn-clear{background:#f8fafc;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 14px;font-size:13px;font-weight:600;text-decoration:none;white-space:nowrap;font-family:'Outfit',sans-serif}
.btn-clear:hover{border-color:#0ea5e9;color:#0ea5e9}
.rec-count{font-size:12px;color:#64748b;font-weight:600;white-space:nowrap;margin-left:auto}

/* ── TABLE ── */
.tbl-wrap{background:#fff;border:1.5px solid #e2e8f0;border-radius:16px;overflow:hidden}
.tbl-header{padding:16px 22px;border-bottom:1px solid #f1f5f9;display:flex;justify-content:space-between;align-items:center}
.tbl-title{font-size:15px;font-weight:800;display:flex;align-items:center;gap:8px}
.tbl-badge{background:#e0f2fe;color:#0369a1;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}
table{width:100%;border-collapse:collapse}
th{background:#f8fafc;padding:11px 16px;text-align:left;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#64748b;border-bottom:1px solid #e2e8f0;white-space:nowrap}
td{padding:13px 16px;border-top:1px solid #f8fafc;font-size:13px;vertical-align:middle;font-weight:500}
tbody tr{transition:background .1s}
tbody tr:hover td{background:#f8fafc}

/* Badges */
.fno-badge{font-weight:800;font-size:12px;color:#0ea5e9;letter-spacing:.03em}
.pill{padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;display:inline-flex;align-items:center;gap:4px;white-space:nowrap}
.p-active  {background:#d1fae5;color:#065f46}
.p-cancel  {background:#fee2e2;color:#991b1b}
.p-comp    {background:#e0f2fe;color:#0369a1}

/* Seat bar */
.seat-bar{width:80px;height:6px;background:#e2e8f0;border-radius:3px;margin-top:4px;overflow:hidden}
.seat-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,#0ea5e9,#0284c7)}
.seat-fill.warn{background:linear-gradient(90deg,#f59e0b,#d97706)}
.seat-fill.full{background:linear-gradient(90deg,#ef4444,#dc2626)}

/* Action btns */
.act-btn{border:none;border-radius:8px;padding:6px 12px;font-size:11px;font-weight:700;cursor:pointer;transition:all .15s;display:inline-flex;align-items:center;gap:5px;font-family:'Outfit',sans-serif}
.act-edit{background:#e0f2fe;color:#0369a1}
.act-edit:hover{background:#0ea5e9;color:#fff}
.act-del{background:#fee2e2;color:#991b1b}
.act-del:hover{background:#ef4444;color:#fff}

.tbl-footer{padding:12px 22px;border-top:1px solid #f1f5f9;display:flex;justify-content:space-between;align-items:center;font-size:12px;color:#64748b;font-weight:600}

/* ── MODAL ── */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.6);z-index:300;align-items:center;justify-content:center;backdrop-filter:blur(6px);padding:20px}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:20px;width:100%;max-width:660px;max-height:90vh;overflow-y:auto;box-shadow:0 24px 64px rgba(0,0,0,.2)}
.modal-head{padding:20px 24px;border-bottom:1px solid #f1f5f9;display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;background:#fff;z-index:1;border-radius:20px 20px 0 0}
.modal-head h3{font-size:17px;font-weight:800;display:flex;align-items:center;gap:8px}
.modal-close{width:32px;height:32px;border-radius:8px;background:#f1f5f9;border:none;cursor:pointer;color:#64748b;font-size:15px;display:flex;align-items:center;justify-content:center;transition:all .15s}
.modal-close:hover{background:#fee2e2;color:#ef4444}
.modal-body{padding:24px}
.modal-foot{padding:16px 24px;border-top:1px solid #f1f5f9;display:flex;gap:10px;justify-content:flex-end;position:sticky;bottom:0;background:#fff;border-radius:0 0 20px 20px}

/* Form fields */
.form-section-title{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#0ea5e9;margin-bottom:14px;display:flex;align-items:center;gap:8px;padding-bottom:8px;border-bottom:1px solid #e0f2fe}
.fg{margin-bottom:14px}
.fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fg input,.fg select{width:100%;background:#fff;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 14px;font-size:14px;font-family:'Outfit',sans-serif;font-weight:500;outline:none;transition:all .15s;color:#0f172a}
.fg input:focus,.fg select:focus{border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.1)}
.fgrid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.fgrid3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
.form-section{margin-bottom:20px}

.btn-save{background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;border:none;border-radius:10px;padding:11px 28px;font-size:14px;font-weight:700;cursor:pointer;font-family:'Outfit',sans-serif;display:flex;align-items:center;gap:8px;transition:all .2s}
.btn-save:hover{box-shadow:0 4px 16px rgba(14,165,233,.3);transform:translateY(-1px)}
.btn-cancel{background:#f8fafc;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:11px 20px;font-size:14px;font-weight:600;cursor:pointer;font-family:'Outfit',sans-serif;text-decoration:none;display:inline-flex;align-items:center}

/* Delete modal */
.del-modal-box{background:#fff;border-radius:20px;width:100%;max-width:380px;padding:32px;text-align:center;box-shadow:0 24px 64px rgba(0,0,0,.2)}
.del-icon{width:64px;height:64px;background:#fee2e2;border-radius:16px;display:flex;align-items:center;justify-content:center;font-size:28px;margin:0 auto 16px}

/* Toast */
.toast{position:fixed;bottom:24px;right:24px;background:#0f172a;color:#fff;padding:14px 20px;border-radius:14px;font-size:14px;font-weight:600;z-index:500;display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.25);transform:translateY(80px);opacity:0;transition:all .3s;max-width:360px}
.toast.show{transform:translateY(0);opacity:1}
.toast-success{border-left:4px solid #10b981}
.toast-danger{border-left:4px solid #ef4444}

/* Empty */
.empty-state{text-align:center;padding:64px 24px}
.empty-icon{font-size:52px;margin-bottom:14px}
.empty-title{font-size:17px;font-weight:800;margin-bottom:6px}
.empty-sub{font-size:13px;color:#64748b;font-weight:500}
</style>
</head>
<body>

<!-- ═══ SIDEBAR ═══ -->
<div class="sidebar">
  <div class="sb-brand">
    <div class="sb-logo-icon"><?=$initials?></div>
    <div>
      <div class="sb-logo-text"><?=htmlspecialchars($name)?></div>
      <div class="sb-sub">Provider Portal</div>
    </div>
  </div>

  <div class="sb-section">
    <div class="sb-section-label">Main Menu</div>
    <a href="provider_view.php" class="sb-item active">
      <i class="fa-solid fa-plane"></i> My Flights
      <span class="sb-count blue"><?=$total_f?></span>
    </a>
    <a href="#" class="sb-item" style="opacity:.4;cursor:not-allowed" onclick="return false">
      <i class="fa-solid fa-chart-line"></i> Analytics
    </a>
    <a href="#" class="sb-item" style="opacity:.4;cursor:not-allowed" onclick="return false">
      <i class="fa-solid fa-ticket"></i> Bookings
    </a>
  </div>

  <div class="sb-section">
    <div class="sb-section-label">Quick Filter</div>
    <a href="provider_view.php?status=active" class="sb-item <?=$filter_status==='active'?'active':''?>">
      <i class="fa-solid fa-circle-check"></i> Active
      <span class="sb-count green"><?=$active_f?></span>
    </a>
    <a href="provider_view.php?status=cancelled" class="sb-item <?=$filter_status==='cancelled'?'active':''?>">
      <i class="fa-solid fa-circle-xmark"></i> Cancelled
      <span class="sb-count red"><?=$cancelled_f?></span>
    </a>
    <a href="provider_view.php?status=completed" class="sb-item <?=$filter_status==='completed'?'active':''?>">
      <i class="fa-solid fa-circle-dot"></i> Completed
      <span class="sb-count blue"><?=$completed_f?></span>
    </a>
  </div>

  <div class="sb-footer">
    <div class="sb-user-info">
      <div class="sb-avatar"><?=$initials?></div>
      <div>
        <div class="sb-user-name"><?=htmlspecialchars($name)?></div>
        <div style="font-size:10px;color:#475569;font-weight:600">Travel Provider</div>
      </div>
    </div>
    <a href="logout.php" class="sb-logout">
      <i class="fa-solid fa-right-from-bracket"></i> Logout
    </a>
  </div>
</div>

<!-- ═══ MAIN ═══ -->
<div class="main">

  <!-- Toast -->
  <?php if($msg): ?>
  <div id="toast-el" class="toast toast-<?=$msg_type?> show">
    <i class="fa-solid fa-<?=$msg_type==='success'?'circle-check':'triangle-exclamation'?>"></i>
    <span><?=$msg?></span>
  </div>
  <script>setTimeout(()=>{document.getElementById('toast-el')?.classList.remove('show')},3500)</script>
  <?php endif; ?>

  <!-- Top Bar -->
  <div class="topbar">
    <div>
      <div class="page-title">✈️ Flight Management</div>
      <div class="page-sub">Manage all flights for <?=htmlspecialchars($name)?></div>
    </div>
    <button class="btn-add" onclick="openModal()">
      <i class="fa-solid fa-plus"></i> Add New Flight
    </button>
  </div>

  <!-- KPI Cards -->
  <div class="kpi-grid">
    <a href="provider_view.php" class="kpi <?=!$filter_status?'active':''?>">
      <div class="kpi-icon" style="background:#dbeafe;color:#1d4ed8"><i class="fa-solid fa-plane"></i></div>
      <div class="kpi-val"><?=$total_f?></div>
      <div class="kpi-label">Total Flights</div>
      <div class="kpi-sub"><i class="fa-solid fa-route" style="color:#0ea5e9"></i> All routes</div>
      <div class="kpi-glow">✈</div>
    </a>
    <a href="provider_view.php?status=active" class="kpi <?=$filter_status==='active'?'active':''?>">
      <div class="kpi-icon" style="background:#d1fae5;color:#065f46"><i class="fa-solid fa-circle-check"></i></div>
      <div class="kpi-val" style="color:#10b981"><?=$active_f?></div>
      <div class="kpi-label">Active Flights</div>
      <div class="kpi-sub"><i class="fa-solid fa-circle" style="color:#10b981;font-size:8px"></i> Running</div>
      <div class="kpi-glow">🟢</div>
    </a>
    <div class="kpi" style="cursor:default">
      <div class="kpi-icon" style="background:#e0f2fe;color:#0369a1"><i class="fa-solid fa-ticket"></i></div>
      <div class="kpi-val" style="color:#0ea5e9"><?=$bookings?></div>
      <div class="kpi-label">Total Bookings</div>
      <div class="kpi-sub"><i class="fa-solid fa-users" style="color:#0ea5e9"></i> From your flights</div>
      <div class="kpi-glow">🎫</div>
    </div>
    <div class="kpi" style="cursor:default">
      <div class="kpi-icon" style="background:#fef3c7;color:#92400e"><i class="fa-solid fa-peso-sign"></i></div>
      <div class="kpi-val" style="color:#f59e0b;font-size:22px">₱<?=number_format($revenue)?></div>
      <div class="kpi-label">Revenue</div>
      <div class="kpi-sub"><i class="fa-solid fa-arrow-trend-up" style="color:#10b981"></i> Confirmed payments</div>
      <div class="kpi-glow">💰</div>
    </div>
  </div>

  <!-- Filter Bar -->
  <div class="filter-bar">
    <form method="GET" action="provider_view.php" style="display:contents">
      <?php if($filter_status): ?><input type="hidden" name="status" value="<?=htmlspecialchars($filter_status)?>"><?php endif; ?>
      <div class="search-wrap">
        <i class="fa-solid fa-magnifying-glass search-icon"></i>
        <input type="text" name="search" class="search-input" value="<?=htmlspecialchars($filter_search)?>" placeholder="Search flight no, route, city...">
      </div>
      <select name="sort_by" class="sort-select" onchange="this.form.submit()">
        <option value="date_desc"  <?=$sort_by==='date_desc' ?'selected':''?>>📅 Newest First</option>
        <option value="date_asc"   <?=$sort_by==='date_asc'  ?'selected':''?>>📅 Oldest First</option>
        <option value="price_desc" <?=$sort_by==='price_desc'?'selected':''?>>💰 High Price</option>
        <option value="price_asc"  <?=$sort_by==='price_asc' ?'selected':''?>>💰 Low Price</option>
      </select>
      <button type="submit" class="btn-search"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
      <a href="provider_view.php<?=$filter_status?'?status='.urlencode($filter_status):''?>" class="btn-clear">Clear</a>
      <span class="rec-count"><strong><?=count($frows)?></strong> records</span>
    </form>
  </div>

  <!-- Table -->
  <div class="tbl-wrap">
    <div class="tbl-header">
      <div class="tbl-title">
        <i class="fa-solid fa-list" style="color:#0ea5e9"></i>
        My Flights
        <span class="tbl-badge"><?=count($frows)?></span>
        <?php if($filter_status): ?>
        <span class="pill <?=$filter_status==='active'?'p-active':($filter_status==='cancelled'?'p-cancel':'p-comp')?>"><?=ucfirst($filter_status)?></span>
        <?php endif; ?>
      </div>
      <div style="font-size:12px;color:#64748b;font-weight:600">
        <span style="color:#10b981;font-weight:700"><?=$active_f?></span> active ·
        <span style="color:#ef4444;font-weight:700"><?=$cancelled_f?></span> cancelled ·
        <span style="color:#0ea5e9;font-weight:700"><?=$completed_f?></span> completed
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>Flight No.</th>
          <th>Route</th>
          <th>Departure</th>
          <th>Arrival</th>
          <th>Economy</th>
          <th>Business</th>
          <th>Seat Availability</th>
          <th>Status</th>
          <th style="text-align:center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($frows)): ?>
        <tr><td colspan="9">
          <div class="empty-state">
            <div class="empty-icon">✈️</div>
            <div class="empty-title">No flights yet</div>
            <div class="empty-sub">Click <strong>Add New Flight</strong> to get started.</div>
          </div>
        </td></tr>
        <?php else:
        foreach($frows as $f):
          $dep = new DateTime($f['Flght_DepTime']);
          $arr = new DateTime($f['Flght_ArrTime']);
          $smap = ['active'=>'p-active','cancelled'=>'p-cancel','completed'=>'p-comp'];
          $eco_avail = $f['Flight_SeatsEco'] - $f['Flight_BookedEco'];
          $biz_avail = $f['Flight_SeatsBiz'] - $f['Flight_BookedBiz'];
          $eco_pct   = $f['Flight_SeatsEco'] > 0 ? round(($f['Flight_BookedEco']/$f['Flight_SeatsEco'])*100) : 0;
          $biz_pct   = $f['Flight_SeatsBiz'] > 0 ? round(($f['Flight_BookedBiz']/$f['Flight_SeatsBiz'])*100) : 0;
          $eco_cls   = $eco_pct >= 90 ? 'full' : ($eco_pct >= 70 ? 'warn' : '');
        ?>
        <tr>
          <td><span class="fno-badge"><?=htmlspecialchars($f['Flght_No'])?></span></td>
          <td>
            <div style="font-weight:700;display:flex;align-items:center;gap:5px">
              <span><?=$f['Flght_DepAir']?></span>
              <span style="color:#0ea5e9;font-size:10px"><i class="fa-solid fa-arrow-right"></i></span>
              <span><?=$f['Flght_ArrAir']?></span>
            </div>
            <div style="font-size:11px;color:#94a3b8;font-weight:500;margin-top:2px"><?=$f['dep_city']?> → <?=$f['arr_city']?></div>
          </td>
          <td>
            <div style="font-weight:700"><?=$dep->format('M j, Y')?></div>
            <div style="font-size:11px;color:#94a3b8;font-weight:500"><?=$dep->format('H:i')?></div>
          </td>
          <td>
            <div style="font-weight:700"><?=$arr->format('M j, Y')?></div>
            <div style="font-size:11px;color:#94a3b8;font-weight:500"><?=$arr->format('H:i')?></div>
          </td>
          <td style="font-weight:700;color:#0f172a">₱<?=number_format($f['Flight_Price'])?></td>
          <td style="font-weight:700;color:#0f172a">
            <?=$f['Flight_PriceBusiness']?'₱'.number_format($f['Flight_PriceBusiness']):'<span style="color:#94a3b8">—</span>'?>
          </td>
          <td>
            <div style="font-size:12px;font-weight:600;margin-bottom:3px">
              Eco: <strong><?=$eco_avail?>/<?=$f['Flight_SeatsEco']?></strong>
            </div>
            <div class="seat-bar"><div class="seat-fill <?=$eco_cls?>" style="width:<?=$eco_pct?>%"></div></div>
            <?php if($f['Flight_SeatsBiz'] > 0): ?>
            <div style="font-size:12px;font-weight:600;margin-top:6px;margin-bottom:2px">
              Biz: <strong><?=$biz_avail?>/<?=$f['Flight_SeatsBiz']?></strong>
            </div>
            <div class="seat-bar"><div class="seat-fill" style="width:<?=$biz_pct?>%;background:linear-gradient(90deg,#7c3aed,#6d28d9)"></div></div>
            <?php endif; ?>
          </td>
          <td><span class="pill <?=$smap[$f['Flight_Status']]??'p-active'?>"><?=ucfirst($f['Flight_Status'])?></span></td>
          <td style="text-align:center">
            <div style="display:flex;gap:6px;justify-content:center">
              <a href="provider_view.php?edit=<?=$f['Flght_Id']?>" class="act-btn act-edit">
                <i class="fa-solid fa-pen"></i> Edit
              </a>
              <button class="act-btn act-del" onclick="openDel(<?=$f['Flght_Id']?>,'<?=htmlspecialchars($f['Flght_No'])?>')">
                <i class="fa-solid fa-trash"></i> Del
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <?php if(!empty($frows)): ?>
    <div class="tbl-footer">
      <span><?=count($frows)?> flight<?=count($frows)!=1?'s':''?> shown</span>
      <span>Active: <strong style="color:#10b981"><?=$active_f?></strong> of <?=$total_f?> total</span>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ═══ ADD/EDIT MODAL ═══ -->
<div class="modal-bg" id="flight-modal" <?=$edit_flight?'style="display:flex"':''?>>
  <div class="modal-box">
    <div class="modal-head">
      <h3>
        <i class="fa-solid fa-<?=$edit_flight?'pen':'plus'?>" style="color:#0ea5e9"></i>
        <?=$edit_flight?'Edit Flight':'Add New Flight'?>
      </h3>
      <button class="modal-close" onclick="closeModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="flight_id" value="<?=$edit_flight?$edit_flight['Flght_Id']:0?>">

        <div class="form-section">
          <div class="form-section-title"><i class="fa-solid fa-plane"></i> Flight Information</div>
          <div class="fgrid3">
            <div class="fg">
              <label>Flight Number *</label>
              <input type="text" name="flight_no" placeholder="e.g. PR101" required value="<?=$edit_flight?htmlspecialchars($edit_flight['Flght_No']):''?>">
            </div>
            <div class="fg">
              <label>Economy Price (₱) *</label>
              <input type="number" name="price" step="0.01" placeholder="e.g. 2500" required value="<?=$edit_flight?$edit_flight['Flight_Price']:''?>">
            </div>
            <div class="fg">
              <label>Business Price (₱)</label>
              <input type="number" name="price_biz" step="0.01" placeholder="Optional" value="<?=$edit_flight?$edit_flight['Flight_PriceBusiness']:''?>">
            </div>
          </div>
        </div>

        <div class="form-section">
          <div class="form-section-title"><i class="fa-solid fa-route"></i> Route</div>
          <div class="fgrid2">
            <div class="fg">
              <label>Departure Airport *</label>
              <select name="dep_air" required>
                <option value="">Select airport</option>
                <?php foreach($airports as $a): ?>
                <option value="<?=$a['Air_Code']?>" <?=$edit_flight&&$edit_flight['Flght_DepAir']===$a['Air_Code']?'selected':''?>>
                  <?=$a['Air_City']?> (<?=$a['Air_Code']?>)
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="fg">
              <label>Arrival Airport *</label>
              <select name="arr_air" required>
                <option value="">Select airport</option>
                <?php foreach($airports as $a): ?>
                <option value="<?=$a['Air_Code']?>" <?=$edit_flight&&$edit_flight['Flght_ArrAir']===$a['Air_Code']?'selected':''?>>
                  <?=$a['Air_City']?> (<?=$a['Air_Code']?>)
                </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="fgrid2">
            <div class="fg">
              <label>Departure Date & Time *</label>
              <input type="datetime-local" name="dep_time" required value="<?=$edit_flight?str_replace(' ','T',substr($edit_flight['Flght_DepTime'],0,16)):''?>">
            </div>
            <div class="fg">
              <label>Arrival Date & Time *</label>
              <input type="datetime-local" name="arr_time" required value="<?=$edit_flight?str_replace(' ','T',substr($edit_flight['Flght_ArrTime'],0,16)):''?>">
            </div>
          </div>
        </div>

        <div class="form-section">
          <div class="form-section-title"><i class="fa-solid fa-chair"></i> Seats & Status</div>
          <div class="fgrid3">
            <div class="fg">
              <label>Economy Seats *</label>
              <input type="number" name="seats_eco" placeholder="e.g. 150" required value="<?=$edit_flight?$edit_flight['Flight_SeatsEco']:150?>">
            </div>
            <div class="fg">
              <label>Business Seats</label>
              <input type="number" name="seats_biz" placeholder="e.g. 20" value="<?=$edit_flight?$edit_flight['Flight_SeatsBiz']:0?>">
            </div>
            <div class="fg">
              <label>Flight Status</label>
              <select name="fstatus">
                <option value="active"    <?=$edit_flight&&$edit_flight['Flight_Status']==='active'   ?'selected':''?>>✅ Active</option>
                <option value="cancelled" <?=$edit_flight&&$edit_flight['Flight_Status']==='cancelled'?'selected':''?>>❌ Cancelled</option>
                <option value="completed" <?=$edit_flight&&$edit_flight['Flight_Status']==='completed'?'selected':''?>>✔️ Completed</option>
              </select>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-foot">
        <button type="button" class="btn-cancel" onclick="closeModal()">Cancel</button>
        <button type="submit" class="btn-save">
          <i class="fa-solid fa-floppy-disk"></i>
          <?=$edit_flight?'Update Flight':'Add Flight'?>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ═══ DELETE MODAL ═══ -->
<div class="modal-bg" id="del-modal">
  <div class="del-modal-box">
    <div class="del-icon">🗑️</div>
    <h3 style="font-size:18px;font-weight:800;margin-bottom:8px">Delete Flight?</h3>
    <p style="font-size:13px;color:#64748b;margin-bottom:4px">Flight: <strong id="del-fno" style="color:#ef4444"></strong></p>
    <p style="font-size:12px;color:#94a3b8;margin-bottom:24px;font-weight:500">This action cannot be undone.</p>
    <div style="display:flex;gap:10px">
      <button onclick="closeDel()" class="btn-cancel" style="flex:1;justify-content:center;border-radius:12px;padding:12px">Cancel</button>
      <a id="del-link" href="#" style="flex:1;background:#ef4444;color:#fff;border-radius:12px;padding:12px;font-size:14px;font-weight:700;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px">
        <i class="fa-solid fa-trash"></i> Delete
      </a>
    </div>
  </div>
</div>

<script>
function openModal() {
  document.getElementById('flight-modal').style.display = 'flex';
  document.body.style.overflow = 'hidden';
}
function closeModal() {
  document.getElementById('flight-modal').style.display = 'none';
  document.body.style.overflow = '';
  if (window.location.search.includes('edit')) window.location.href = 'provider_view.php';
}
function openDel(id, fno) {
  document.getElementById('del-fno').textContent = fno;
  document.getElementById('del-link').href = 'provider_view.php?delete=' + id;
  document.getElementById('del-modal').style.display = 'flex';
}
function closeDel() { document.getElementById('del-modal').style.display = 'none'; }

['flight-modal','del-modal'].forEach(id => {
  document.getElementById(id).addEventListener('click', function(e) {
    if (e.target === this) {
      this.style.display = 'none';
      document.body.style.overflow = '';
    }
  });
});

<?php if($edit_flight): ?>
document.body.style.overflow = 'hidden';
<?php endif; ?>
</script>
</body>
</html>