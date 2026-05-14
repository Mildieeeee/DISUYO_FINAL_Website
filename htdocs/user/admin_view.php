<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) { header('Location: login.php'); exit; }

$msg = ''; $msg_type = 'success';
$view = $_GET['view'] ?? 'bookings';

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['book_id'])) {
    $bid    = intval($_POST['book_id']);
    $status = sanitize($conn, $_POST['status']);
    if (in_array($status, ['Pending','Confirmed','Cancelled'])) {
        $conn->query("UPDATE Booking SET Book_Status='$status' WHERE Book_Id=$bid");
        if ($status==='Cancelled') $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Refunded' WHERE b.Book_Id=$bid");
        elseif ($status==='Confirmed') $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Paid' WHERE b.Book_Id=$bid");
        $msg = "Booking updated to <strong>$status</strong>.";
    }
}

if (isset($_GET['delete'])) {
    $bid = intval($_GET['delete']);
    $r = $conn->query("SELECT Pymt_Id FROM Booking WHERE Book_Id=$bid")->fetch_assoc();
    $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
    $conn->query("DELETE FROM Booking WHERE Book_Id=$bid");
    if ($r) $conn->query("DELETE FROM Payment WHERE Pymt_Id=".$r['Pymt_Id']);
    $msg = "Booking deleted."; $msg_type = 'danger';
}

$filter_status = sanitize($conn, $_GET['status'] ?? '');
$filter_search = sanitize($conn, $_GET['search'] ?? '');
$sort_by       = sanitize($conn, $_GET['sort_by'] ?? 'date_desc');
$where = "1=1";
if ($filter_status) $where .= " AND b.Book_Status='$filter_status'";
if ($filter_search) $where .= " AND (u.User_FName LIKE '%$filter_search%' OR u.User_LName LIKE '%$filter_search%' OR b.Book_Ref LIKE '%$filter_search%' OR u.User_Email LIKE '%$filter_search%' OR tp.TProv_Name LIKE '%$filter_search%' OR f.Flght_No LIKE '%$filter_search%' OR f.Flght_DepAir LIKE '%$filter_search%' OR f.Flght_ArrAir LIKE '%$filter_search%' OR b.Book_Status LIKE '%$filter_search%' OR p.Pymt_Method LIKE '%$filter_search%' OR pas.Pass_FName LIKE '%$filter_search%' OR pas.Pass_LName LIKE '%$filter_search%')";

$order_by = match($sort_by) {
    'az'        => "u.User_FName ASC",
    'za'        => "u.User_FName DESC",
    'date_asc'  => "b.Book_Date ASC",
    'amount_desc'=> "b.Book_Total DESC",
    'amount_asc' => "b.Book_Total ASC",
    default     => "b.Book_Date DESC"
};

$sql = "SELECT b.*, u.User_FName, u.User_LName, u.User_Email,
        p.Pymt_Method, p.Pymt_AmountPaid, p.Pymt_Status,
        f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir, f.Flght_DepTime, f.Flght_ArrTime,
        tp.TProv_Name, pas.Pass_FName, pas.Pass_LName, pas.Pass_PassNo
        FROM Booking b
        JOIN User u ON b.User_Id=u.User_Id
        JOIN Payment p ON b.Pymt_Id=p.Pymt_Id
        JOIN Travel_Provider tp ON b.TProv_Id=tp.TProv_Id
        JOIN Flight f ON f.TProv_Id=b.TProv_Id
        LEFT JOIN Passenger pas ON pas.Book_Id=b.Book_Id
        WHERE $where GROUP BY b.Book_Id ORDER BY $order_by";
$result = $conn->query($sql);
$bookings = [];
if ($result) while ($r=$result->fetch_assoc()) $bookings[] = $r;

$total = $conn->query("SELECT COUNT(*) c FROM Booking")->fetch_assoc()['c'];
$conf  = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$pend  = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Pending'")->fetch_assoc()['c'];
$canc  = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];
$rev   = $conn->query("SELECT COALESCE(SUM(Pymt_AmountPaid),0) c FROM Payment WHERE Pymt_Status='Paid'")->fetch_assoc()['c'];
$users = $conn->query("SELECT COUNT(*) c FROM User")->fetch_assoc()['c'];

// Monthly data
$monthly = [];
for ($i = 5; $i >= 0; $i--) {
    $m = date('Y-m', strtotime("-$i months"));
    $label = date('M Y', strtotime("-$i months"));
    $r = $conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE DATE_FORMAT(b.Book_Date,'%Y-%m')='$m' AND p.Pymt_Status='Paid'")->fetch_assoc()['c'];
    $cnt = $conn->query("SELECT COUNT(*) c FROM Booking WHERE DATE_FORMAT(Book_Date,'%Y-%m')='$m'")->fetch_assoc()['c'];
    $monthly[] = ['label'=>$label,'revenue'=>floatval($r),'bookings'=>intval($cnt)];
}

// Yearly data
$yearly = [];
for ($i = 4; $i >= 0; $i--) {
    $y = date('Y', strtotime("-$i years"));
    $r = $conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE YEAR(b.Book_Date)='$y' AND p.Pymt_Status='Paid'")->fetch_assoc()['c'];
    $cnt = $conn->query("SELECT COUNT(*) c FROM Booking WHERE YEAR(Book_Date)='$y'")->fetch_assoc()['c'];
    $yearly[] = ['label'=>$y,'revenue'=>floatval($r),'bookings'=>intval($cnt)];
}

// Top airlines
$top_airlines = $conn->query("SELECT tp.TProv_Name, COUNT(b.Book_Id) as cnt, COALESCE(SUM(p.Pymt_AmountPaid),0) as rev FROM Booking b JOIN Travel_Provider tp ON b.TProv_Id=tp.TProv_Id JOIN Payment p ON b.Pymt_Id=p.Pymt_Id WHERE p.Pymt_Status='Paid' GROUP BY b.TProv_Id ORDER BY cnt DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{background:#f1f5f9;font-family:'Plus Jakarta Sans',sans-serif;display:flex;min-height:100vh}

/* SIDEBAR */
.sidebar{width:220px;background:#0f172a;min-height:100vh;display:flex;flex-direction:column;position:fixed;left:0;top:0;z-index:10}
.sb-brand{padding:20px 18px;border-bottom:1px solid #1e293b}
.sb-logo{font-family:'Outfit',sans-serif;font-size:20px;font-weight:900;color:#fff}
.sb-logo span{color:#0ea5e9}
.sb-sub{font-size:11px;color:#64748b;margin-top:2px}
.sb-nav{padding:16px 10px;flex:1}
.sb-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#475569;padding:0 8px;margin:16px 0 6px}
.sb-btn{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;font-size:13px;font-weight:600;color:#94a3b8;cursor:pointer;transition:all .15s;text-decoration:none;border:none;background:transparent;width:100%;text-align:left;margin-bottom:2px}
.sb-btn:hover{background:#1e293b;color:#fff}
.sb-btn.active{background:#0ea5e9;color:#fff}
.sb-btn .icon{font-size:15px;width:20px;text-align:center}
.sb-badge{background:#ef4444;color:#fff;border-radius:20px;padding:1px 7px;font-size:10px;font-weight:700;margin-left:auto}
.sb-badge.warn{background:#f59e0b}
.sb-footer{padding:16px;border-top:1px solid #1e293b}
.sb-user{font-size:12px;color:#64748b;margin-bottom:10px;display:flex;align-items:center;gap:6px}
.sb-logout{display:block;text-align:center;background:#1e293b;color:#94a3b8;border-radius:8px;padding:8px;font-size:13px;font-weight:600;text-decoration:none;transition:all .15s}
.sb-logout:hover{background:#ef4444;color:#fff}

/* MAIN */
.main{margin-left:220px;flex:1;padding:24px;min-height:100vh}
.page-header{margin-bottom:22px}
.page-title{font-family:'Outfit',sans-serif;font-size:24px;font-weight:800;color:#0f172a}
.page-sub{font-size:13px;color:#64748b;margin-top:3px}

/* KPI */
.kpi-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:12px;margin-bottom:20px}
.kpi-card{background:#fff;border:1.5px solid #e2e8f0;border-radius:12px;padding:16px 18px;cursor:pointer;transition:all .15s;text-decoration:none;color:inherit;display:block}
.kpi-card:hover{border-color:#0ea5e9;transform:translateY(-2px);box-shadow:0 4px 16px rgba(14,165,233,.12)}
.kpi-card.af{border-color:#0ea5e9;background:#f0f9ff}
.kpi-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.kpi-val{font-family:'Outfit',sans-serif;font-size:28px;font-weight:900;color:#0f172a;line-height:1}
.kpi-sub{font-size:11px;margin-top:5px;color:#64748b}

/* FILTER */
.filter-bar{background:#fff;border:1.5px solid #e2e8f0;border-radius:12px;padding:12px 16px;display:flex;gap:10px;align-items:center;margin-bottom:16px}
.search-wrap{flex:1;position:relative}
.search-wrap i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:12px}
.search-input{width:100%;background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:8px;padding:9px 12px 9px 34px;font-size:13px;outline:none;font-family:inherit}
.search-input:focus{border-color:#0ea5e9;background:#fff}
.btn-search{background:#0ea5e9;color:#fff;border:none;border-radius:8px;padding:9px 18px;font-size:13px;font-weight:700;cursor:pointer;white-space:nowrap}
.btn-clear{background:#f1f5f9;color:#64748b;border:1.5px solid #e2e8f0;border-radius:8px;padding:9px 16px;font-size:13px;font-weight:600;text-decoration:none;white-space:nowrap}

/* TABLE */
.tbl-wrap{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;overflow:hidden}
.tbl-header{padding:14px 20px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center}
.tbl-header h3{font-family:'Outfit',sans-serif;font-size:15px;font-weight:800}
table{width:100%;border-collapse:collapse}
th{background:#f8fafc;padding:10px 14px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;border-bottom:1px solid #e2e8f0}
td{padding:12px 14px;border-top:1px solid #f1f5f9;font-size:13px;vertical-align:middle}
tr:hover td{background:#f8fafc}
.pill{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}
.pill-conf{background:#d1fae5;color:#065f46}
.pill-pend{background:#fef3c7;color:#92400e}
.pill-canc{background:#fee2e2;color:#991b1b}
.pill-paid{background:#d1fae5;color:#065f46}
.pill-ref{background:#fef3c7;color:#92400e}
.act-btn{border:none;border-radius:7px;padding:5px 11px;font-size:11px;font-weight:700;cursor:pointer;transition:all .15s;display:inline-flex;align-items:center;gap:4px}
.act-edit{background:#e0f2fe;color:#0369a1}
.act-edit:hover{background:#0ea5e9;color:#fff}
.act-del{background:#fee2e2;color:#991b1b}
.act-del:hover{background:#ef4444;color:#fff}

/* INSIGHTS */
.ins-grid{display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:16px}
.card{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;padding:20px}
.card-title{font-family:'Outfit',sans-serif;font-size:15px;font-weight:800;margin-bottom:4px}
.card-sub{font-size:12px;color:#64748b;margin-bottom:16px}
.toggle-btns{display:flex;gap:6px}
.t-btn{padding:6px 14px;border-radius:8px;border:1.5px solid #e2e8f0;background:#f1f5f9;color:#64748b;font-size:12px;font-weight:700;cursor:pointer;transition:all .15s}
.t-btn.on{background:#0ea5e9;color:#fff;border-color:#0ea5e9}

/* MODAL */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.6);z-index:300;align-items:center;justify-content:center;backdrop-filter:blur(4px)}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:16px;padding:26px;width:400px;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.status-opt{display:flex;align-items:center;gap:10px;padding:11px 14px;border:1.5px solid #e2e8f0;border-radius:10px;cursor:pointer;transition:all .15s;margin-bottom:8px}
.status-opt:hover,.status-opt.sel{border-color:#0ea5e9;background:#f0f9ff}
.status-opt input{accent-color:#0ea5e9}
.toast{position:fixed;bottom:24px;right:24px;background:#0f172a;color:#fff;padding:14px 20px;border-radius:12px;font-size:14px;font-weight:600;z-index:400;display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);transform:translateY(80px);opacity:0;transition:all .3s}
.toast.show{transform:translateY(0);opacity:1}
.toast-success{border-left:4px solid #10b981}
.toast-danger{border-left:4px solid #ef4444}
</style>
</head>
<body>

<!-- SIDEBAR -->
<div class="sidebar">
  <div class="sb-brand">
    <div class="sb-logo">D<span>Wego</span>.</div>
    <div class="sb-sub">Admin Panel</div>
  </div>
  <div class="sb-nav">
    <div class="sb-label">Main Menu</div>
    <a href="admin_view.php?view=bookings" class="sb-btn <?=$view==='bookings'?'active':''?>">
      <span class="icon">📋</span> All Bookings
      <?php if($pend>0): ?><span class="sb-badge warn"><?=$pend?></span><?php endif; ?>
    </a>
    <a href="admin_view.php?view=insights" class="sb-btn <?=$view==='insights'?'active':''?>">
      <span class="icon">📊</span> Insights
    </a>
    <a href="admin_profile.php" class="sb-btn">
      <span class="icon">👤</span> My Profile
    </a>
    <div class="sb-label">Quick Filter</div>
    <a href="admin_view.php?view=bookings&status=Confirmed" class="sb-btn <?=$filter_status==='Confirmed'?'active':''?>">
      <span class="icon">✅</span> Confirmed <span class="sb-badge" style="background:#10b981"><?=$conf?></span>
    </a>
    <a href="admin_view.php?view=bookings&status=Pending" class="sb-btn <?=$filter_status==='Pending'?'active':''?>">
      <span class="icon">⏳</span> Pending <span class="sb-badge warn"><?=$pend?></span>
    </a>
    <a href="admin_view.php?view=bookings&status=Cancelled" class="sb-btn <?=$filter_status==='Cancelled'?'active':''?>">
      <span class="icon">❌</span> Cancelled <span class="sb-badge"><?=$canc?></span>
    </a>
  </div>
  <div class="sb-footer">
    <div class="sb-user"><i class="fa-solid fa-shield-halved" style="color:#0ea5e9"></i> <?=htmlspecialchars($_SESSION['admin_user'])?></div>
    <a href="logout.php" class="sb-logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
  </div>
</div>

<!-- MAIN CONTENT -->
<div class="main">

  <?php if($msg): ?>
  <div id="toast" class="toast toast-<?=$msg_type?> show">
    <i class="fa-solid fa-<?=$msg_type==='success'?'check-circle':'triangle-exclamation'?>"></i> <?=$msg?>
  </div>
  <script>setTimeout(()=>{document.getElementById('toast')?.classList.remove('show')},3000)</script>
  <?php endif; ?>

  <!-- KPI CARDS (always visible) -->
  <div class="kpi-grid">
    <a href="admin_view.php?view=bookings" class="kpi-card <?=!$filter_status&&$view==='bookings'?'af':''?>">
      <div class="kpi-label">Total Bookings</div>
      <div class="kpi-val"><?=$total?></div>
      <div class="kpi-sub"><?=$users?> users registered</div>
    </a>
    <a href="admin_view.php?view=bookings&status=Confirmed" class="kpi-card <?=$filter_status==='Confirmed'?'af':''?>">
      <div class="kpi-label">Confirmed</div>
      <div class="kpi-val" style="color:#10b981"><?=$conf?></div>
      <div class="kpi-sub">Active bookings</div>
    </a>
    <a href="admin_view.php?view=bookings&status=Pending" class="kpi-card <?=$filter_status==='Pending'?'af':''?>">
      <div class="kpi-label">Pending</div>
      <div class="kpi-val" style="color:#f59e0b"><?=$pend?></div>
      <div class="kpi-sub">Needs attention</div>
    </a>
    <a href="admin_view.php?view=bookings&status=Cancelled" class="kpi-card <?=$filter_status==='Cancelled'?'af':''?>">
      <div class="kpi-label">Cancelled</div>
      <div class="kpi-val" style="color:#ef4444"><?=$canc?></div>
      <div class="kpi-sub">This period</div>
    </a>
    <div class="kpi-card" style="cursor:default">
      <div class="kpi-label">Total Revenue</div>
      <div class="kpi-val" style="color:#0ea5e9;font-size:22px">₱<?=number_format($rev)?></div>
      <div class="kpi-sub">Paid payments</div>
    </div>
  </div>

  <?php if($view === 'insights'): ?>
  <!-- ===== INSIGHTS VIEW ===== -->
  <div class="page-header">
    <div class="page-title">📊 Insights</div>
    <div class="page-sub">Revenue & booking analytics</div>
  </div>

  <div class="ins-grid">
    <!-- CHART -->
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px">
        <div>
          <div class="card-title"><span id="chart-title">Monthly</span> Revenue & Bookings</div>
          <div class="card-sub" id="chart-sub">Last 6 months performance</div>
        </div>
        <div class="toggle-btns">
          <button class="t-btn on" id="btn-m" onclick="switchChart('monthly')">Monthly</button>
          <button class="t-btn" id="btn-y" onclick="switchChart('yearly')">Yearly</button>
        </div>
      </div>
      <canvas id="mainChart" height="100"></canvas>
    </div>

    <!-- TOP AIRLINES -->
    <div class="card">
      <div class="card-title">✈️ Top Airlines</div>
      <div class="card-sub">By number of bookings</div>
      <?php if($top_airlines && $top_airlines->num_rows > 0): ?>
      <?php while($a=$top_airlines->fetch_assoc()): ?>
      <div style="margin-bottom:14px">
        <div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600;margin-bottom:5px">
          <span><?=htmlspecialchars($a['TProv_Name'])?></span>
          <span style="color:#0ea5e9"><?=$a['cnt']?> bookings</span>
        </div>
        <div style="background:#f1f5f9;border-radius:20px;height:6px;overflow:hidden">
          <div style="background:#0ea5e9;height:100%;border-radius:20px;width:<?=min(100,round($a['cnt']/$total*100))?>%"></div>
        </div>
        <div style="font-size:11px;color:#64748b;margin-top:3px">₱<?=number_format($a['rev'])?> revenue</div>
      </div>
      <?php endwhile; ?>
      <?php else: ?>
      <p style="color:#94a3b8;font-size:13px">No booking data yet</p>
      <?php endif; ?>
    </div>
  </div>

  <?php else: ?>
  <!-- ===== BOOKINGS VIEW ===== -->
  <div class="page-header">
    <div class="page-title">📋 All Bookings</div>
    <div class="page-sub"><?=date('l, F j, Y')?></div>
  </div>

  <div class="tbl-wrap">
    <div class="tbl-header">
      <h3>All Bookings <?php if($filter_status): ?><span class="pill <?=$filter_status==='Confirmed'?'pill-conf':($filter_status==='Pending'?'pill-pend':'pill-canc')?>" style="font-size:12px;margin-left:8px"><?=$filter_status?></span><?php endif; ?></h3>
      <form method="GET" action="admin_view.php" style="display:flex;gap:8px;align-items:center">
        <input type="hidden" name="view" value="bookings">
        <?php if($filter_status): ?>
        <input type="hidden" name="status" value="<?=htmlspecialchars($filter_status)?>">
        <?php endif; ?>
        <div class="search-wrap" style="max-width:220px">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="text" name="search" class="search-input"
                 value="<?=htmlspecialchars($filter_search)?>"
                 placeholder="Search ref, user, airline...">
        </div>
        <select name="sort_by" style="background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:12px;outline:none;font-family:inherit;cursor:pointer" onchange="this.form.submit()">
          <option value="date_desc" <?=$sort_by==='date_desc'?'selected':''?>>📅 Newest</option>
          <option value="date_asc"  <?=$sort_by==='date_asc'?'selected':''?>>📅 Oldest</option>
          <option value="az"        <?=$sort_by==='az'?'selected':''?>>🔤 A→Z</option>
          <option value="za"        <?=$sort_by==='za'?'selected':''?>>🔤 Z→A</option>
          <option value="amount_desc" <?=$sort_by==='amount_desc'?'selected':''?>>💰 High</option>
          <option value="amount_asc"  <?=$sort_by==='amount_asc'?'selected':''?>>💰 Low</option>
        </select>
        <button type="submit" class="btn-search" style="padding:8px 14px;font-size:12px"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
        <a href="admin_view.php?view=bookings<?=$filter_status?'&status='.urlencode($filter_status):''?>" class="btn-clear" style="padding:8px 12px;font-size:12px">Clear</a>
        <span style="font-size:12px;color:#64748b;white-space:nowrap"><strong><?=count($bookings)?></strong> records</span>
      </form>
    </div>
    <table>
      <thead>
        <tr>
          <th>REF</th><th>USER</th><th>FLIGHT</th><th>ROUTE</th><th>AIRLINE</th>
          <th>DATE</th><th>PASSENGER</th><th>AMOUNT</th><th>PAYMENT</th><th>STATUS</th>
          <th style="text-align:center">ACTIONS</th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($bookings)): ?>
        <tr><td colspan="11" style="text-align:center;padding:48px;color:#64748b">
          <div style="font-size:40px;margin-bottom:12px">📋</div>
          <div style="font-weight:700">No bookings found</div>
          <div style="font-size:13px;margin-top:4px">Try a different search or filter</div>
        </td></tr>
        <?php else: ?>
        <?php foreach($bookings as $b):
          $smap=['Confirmed'=>'pill-conf','Cancelled'=>'pill-canc','Pending'=>'pill-pend'];
          $pmap=['Paid'=>'pill-paid','Refunded'=>'pill-ref','Failed'=>'pill-canc'];
          $dep=new DateTime($b['Flght_DepTime']);
          $arr=new DateTime($b['Flght_ArrTime']);
          $dur=floor(($arr->getTimestamp()-$dep->getTimestamp())/3600).'h '.round((($arr->getTimestamp()-$dep->getTimestamp())%3600)/60).'m';
        ?>
        <tr style="cursor:pointer" onclick="openDetail(<?=htmlspecialchars(json_encode($b))?>, '<?=$dep->format('M j, Y')?>', '<?=$arr->format('H:i')?>', '<?=$dur?>')" title="Click to view details">
          <td><span style="font-weight:800;color:#0ea5e9;font-size:12px"><?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?></span></td>
          <td>
            <div style="font-weight:600"><?=htmlspecialchars($b['User_FName'].' '.$b['User_LName'])?></div>
            <div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($b['User_Email'])?></div>
          </td>
          <td style="font-weight:700"><?=htmlspecialchars($b['Flght_No'])?></td>
          <td><b><?=$b['Flght_DepAir']?></b><span style="color:#0ea5e9;margin:0 3px">→</span><b><?=$b['Flght_ArrAir']?></b></td>
          <td style="color:#64748b;font-size:12px"><?=htmlspecialchars($b['TProv_Name'])?></td>
          <td style="font-size:12px"><?=$dep->format('M j, Y')?><br><span style="color:#94a3b8"><?=$dep->format('H:i')?></span></td>
          <td>
            <?php if($b['Pass_FName']): ?>
            <div style="font-weight:600;font-size:12px"><?=htmlspecialchars($b['Pass_FName'].' '.$b['Pass_LName'])?></div>
            <div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($b['Pass_PassNo'])?></div>
            <?php else: ?><span style="color:#94a3b8">—</span><?php endif; ?>
          </td>
          <td style="font-weight:800;color:#0ea5e9">₱<?=number_format($b['Pymt_AmountPaid'])?></td>
          <td>
            <div style="font-size:11px;margin-bottom:2px"><?=$b['Pymt_Method']?></div>
            <span class="pill <?=$pmap[$b['Pymt_Status']]??'pill-pend'?>"><?=$b['Pymt_Status']?></span>
          </td>
          <td><span class="pill <?=$smap[$b['Book_Status']]??'pill-pend'?>"><?=$b['Book_Status']?></span></td>
          <td style="text-align:center" onclick="event.stopPropagation()">
            <button class="act-btn act-del" onclick="openDel(<?=$b['Book_Id']?>,'<?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?>')">
              <i class="fa-solid fa-trash"></i> Del
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
    <?php if(!empty($bookings)): ?>
    <div style="padding:10px 16px;border-top:1px solid #f1f5f9;font-size:12px;color:#64748b;display:flex;justify-content:space-between">
      <span><?=count($bookings)?> records</span>
      <span>Total: <strong style="color:#0ea5e9">₱<?=number_format(array_sum(array_column($bookings,'Pymt_AmountPaid')))?></strong></span>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<!-- DETAIL MODAL -->
<div class="modal-bg" id="detail-modal">
  <div class="modal-box" style="width:520px;max-height:90vh;overflow-y:auto">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
      <h3 style="font-family:'Outfit',sans-serif;font-size:18px;font-weight:800">✈️ Booking Details</h3>
      <button onclick="closeDetail()" style="background:#f1f5f9;border:none;width:30px;height:30px;border-radius:50%;cursor:pointer;font-size:14px;color:#64748b">✕</button>
    </div>

    <!-- FLIGHT INFO -->
    <div style="background:#f8fafc;border-radius:10px;padding:14px;margin-bottom:14px">
      <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:10px">Flight Information</div>
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <div style="text-align:center">
          <div style="font-family:'Outfit',sans-serif;font-size:24px;font-weight:900" id="d-dep-time"></div>
          <div style="font-size:13px;font-weight:700;color:#64748b" id="d-dep-air"></div>
        </div>
        <div style="text-align:center;flex:1">
          <div style="font-size:11px;color:#64748b;background:#e2e8f0;padding:3px 10px;border-radius:20px;display:inline-block" id="d-dur"></div>
          <div style="height:2px;background:#e2e8f0;margin:6px 16px;position:relative">
            <span style="position:absolute;top:-8px;left:50%;transform:translateX(-50%);color:#0ea5e9">✈</span>
          </div>
          <div style="font-size:11px;color:#10b981;font-weight:700">Direct</div>
        </div>
        <div style="text-align:center">
          <div style="font-family:'Outfit',sans-serif;font-size:24px;font-weight:900" id="d-arr-time"></div>
          <div style="font-size:13px;font-weight:700;color:#64748b" id="d-arr-air"></div>
        </div>
      </div>
      <div style="display:flex;gap:12px;flex-wrap:wrap;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;padding-top:10px;margin-top:4px">
        <span id="d-date"></span>
        <span id="d-flight-no"></span>
        <span id="d-airline"></span>
      </div>
    </div>

    <!-- BOOKING INFO -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px">
      <div style="background:#f8fafc;border-radius:10px;padding:12px">
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:8px">User</div>
        <div style="font-weight:700;font-size:13px" id="d-user"></div>
        <div style="font-size:11px;color:#94a3b8" id="d-email"></div>
      </div>
      <div style="background:#f8fafc;border-radius:10px;padding:12px">
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:8px">Passenger</div>
        <div style="font-weight:700;font-size:13px" id="d-passenger"></div>
        <div style="font-size:11px;color:#94a3b8" id="d-passport"></div>
      </div>
      <div style="background:#f8fafc;border-radius:10px;padding:12px">
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:8px">Payment</div>
        <div style="font-weight:700;font-size:16px;color:#0ea5e9" id="d-amount"></div>
        <div style="font-size:11px;color:#94a3b8" id="d-payment"></div>
      </div>
      <div style="background:#f8fafc;border-radius:10px;padding:12px">
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:8px">Booking Ref</div>
        <div style="font-weight:800;font-size:14px;color:#0ea5e9" id="d-ref"></div>
        <div style="font-size:11px;color:#94a3b8" id="d-book-date"></div>
      </div>
    </div>

    <!-- EDIT STATUS -->
    <div style="border-top:1px solid #e2e8f0;padding-top:14px">
      <div style="font-size:12px;font-weight:700;color:#64748b;margin-bottom:10px">UPDATE STATUS</div>
      <!-- FIX: action="admin_view.php" added so the form POSTs correctly -->
      <form method="POST" action="admin_view.php" id="detail-edit-form">
        <input type="hidden" name="book_id" id="d-book-id">
        <div style="display:flex;gap:8px;margin-bottom:12px">
          <div class="status-opt" onclick="pickStatus('Confirmed',this)" style="flex:1;padding:10px 12px">
            <input type="radio" name="status" value="Confirmed"><span>✅</span>
            <div><div style="font-weight:700;font-size:12px">Confirmed</div></div>
          </div>
          <div class="status-opt" onclick="pickStatus('Pending',this)" style="flex:1;padding:10px 12px">
            <input type="radio" name="status" value="Pending"><span>⏳</span>
            <div><div style="font-weight:700;font-size:12px">Pending</div></div>
          </div>
          <div class="status-opt" onclick="pickStatus('Cancelled',this)" style="flex:1;padding:10px 12px">
            <input type="radio" name="status" value="Cancelled"><span>❌</span>
            <div><div style="font-weight:700;font-size:12px">Cancelled</div></div>
          </div>
        </div>
        <div style="display:flex;gap:8px">
          <button type="submit" style="flex:1;background:#0ea5e9;color:#fff;border:none;border-radius:10px;padding:11px;font-size:14px;font-weight:700;cursor:pointer">
            <i class="fa-solid fa-save"></i> Save Changes
          </button>
          <button type="button" onclick="closeDetail()" style="flex:1;background:#f1f5f9;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:11px;font-size:14px;font-weight:600;cursor:pointer">Close</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- DELETE MODAL -->
<div class="modal-bg" id="del-modal">
  <div class="modal-box" style="text-align:center">
    <div style="font-size:48px;margin-bottom:12px">🗑️</div>
    <h3 style="font-family:'Outfit',sans-serif;font-size:18px;font-weight:800">Delete Booking?</h3>
    <p style="color:#64748b;font-size:13px;margin:8px 0 4px">Ref: <strong id="del-ref" style="color:#ef4444"></strong></p>
    <p style="color:#94a3b8;font-size:12px;margin-bottom:22px">This cannot be undone.</p>
    <div style="display:flex;gap:10px">
      <button onclick="closeDel()" style="flex:1;background:#f1f5f9;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:11px;font-size:14px;font-weight:600;cursor:pointer">Cancel</button>
      <a id="d-link" href="#" style="flex:1;background:#ef4444;color:#fff;border-radius:10px;padding:11px;font-size:14px;font-weight:700;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px"><i class="fa-solid fa-trash"></i> Delete</a>
    </div>
  </div>
</div>

<div class="toast" id="toast-el"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
// ── DETAIL MODAL ─────────────────────────────────────────────────────────────
function openDetail(b, depFmt, arrTime, dur) {
  const depTime = b.Flght_DepTime ? b.Flght_DepTime.substring(11,16) : depFmt;
  document.getElementById('d-dep-time').textContent  = depTime;
  document.getElementById('d-arr-time').textContent  = arrTime;
  document.getElementById('d-dep-air').textContent   = b.Flght_DepAir;
  document.getElementById('d-arr-air').textContent   = b.Flght_ArrAir;
  document.getElementById('d-dur').textContent       = dur;
  document.getElementById('d-date').textContent      = '📅 ' + depFmt;
  document.getElementById('d-flight-no').textContent = '✈ ' + b.Flght_No;
  document.getElementById('d-airline').textContent   = '🏢 ' + b.TProv_Name;
  document.getElementById('d-user').textContent      = b.User_FName + ' ' + b.User_LName;
  document.getElementById('d-email').textContent     = b.User_Email;
  document.getElementById('d-passenger').textContent = b.Pass_FName ? b.Pass_FName + ' ' + b.Pass_LName : '—';
  document.getElementById('d-passport').textContent  = b.Pass_PassNo ? 'Passport: ' + b.Pass_PassNo : '';
  document.getElementById('d-amount').textContent    = '₱' + parseFloat(b.Pymt_AmountPaid).toLocaleString();
  document.getElementById('d-payment').textContent   = b.Pymt_Method + ' · ' + b.Pymt_Status;
  document.getElementById('d-ref').textContent       = b.Book_Ref || '#' + b.Book_Id;
  document.getElementById('d-book-date').textContent = 'Booked: ' + b.Book_Date;
  document.getElementById('d-book-id').value         = b.Book_Id;

  // Highlight the current status
  document.querySelectorAll('#detail-edit-form .status-opt').forEach(o => {
    o.classList.remove('sel');
    o.querySelector('input').checked = false;
  });
  document.querySelectorAll('#detail-edit-form .status-opt input').forEach(r => {
    if (r.value === b.Book_Status) {
      r.checked = true;
      r.closest('.status-opt').classList.add('sel');
    }
  });

  document.getElementById('detail-modal').classList.add('show');
}

function closeDetail() {
  document.getElementById('detail-modal').classList.remove('show');
}

// ── DELETE MODAL ──────────────────────────────────────────────────────────────
function openDel(id, ref) {
  document.getElementById('del-ref').textContent = ref;
  document.getElementById('d-link').href = 'admin_view.php?delete=' + id + '&view=bookings';
  document.getElementById('del-modal').classList.add('show');
}

function closeDel() {
  document.getElementById('del-modal').classList.remove('show');
}

// ── STATUS PICKER ─────────────────────────────────────────────────────────────
function pickStatus(val, el) {
  el.closest('form').querySelectorAll('.status-opt').forEach(o => o.classList.remove('sel'));
  el.classList.add('sel');
  el.querySelector('input').checked = true;
}

// ── CLOSE ON BACKDROP CLICK ───────────────────────────────────────────────────
document.getElementById('detail-modal').addEventListener('click', function(e) {
  if (e.target === this) closeDetail();
});
document.getElementById('del-modal').addEventListener('click', function(e) {
  if (e.target === this) closeDel();
});

// ── CHART (insights view only) ────────────────────────────────────────────────
<?php if($view === 'insights'): ?>
const mData = {
  labels: <?=json_encode(array_column($monthly,'label'))?>,
  rev:    <?=json_encode(array_column($monthly,'revenue'))?>,
  bk:     <?=json_encode(array_column($monthly,'bookings'))?>
};
const yData = {
  labels: <?=json_encode(array_column($yearly,'label'))?>,
  rev:    <?=json_encode(array_column($yearly,'revenue'))?>,
  bk:     <?=json_encode(array_column($yearly,'bookings'))?>
};
const ctx   = document.getElementById('mainChart').getContext('2d');
const chart = new Chart(ctx, {
  type: 'bar',
  data: {
    labels: mData.labels,
    datasets: [
      { label:'Revenue',  data:mData.rev, backgroundColor:'rgba(14,165,233,0.8)', borderColor:'#0ea5e9', borderWidth:2, borderRadius:6, yAxisID:'y' },
      { label:'Bookings', data:mData.bk,  backgroundColor:'rgba(245,158,11,0.8)', borderColor:'#f59e0b', borderWidth:2, type:'line', yAxisID:'y1', tension:0.4, pointBackgroundColor:'#f59e0b', pointRadius:5 }
    ]
  },
  options: {
    responsive: true,
    interaction: { mode:'index', intersect:false },
    plugins: {
      legend: { display:false },
      tooltip: { callbacks: { label: c => c.dataset.label==='Revenue' ? ' ₱'+c.parsed.y.toLocaleString() : ' '+c.parsed.y+' bookings' } }
    },
    scales: {
      y:  { type:'linear', position:'left',  grid:{ color:'#f1f5f9' }, ticks:{ callback: v => '₱'+(v>=1000?Math.round(v/1000)+'k':v), font:{size:11} } },
      y1: { type:'linear', position:'right', grid:{ drawOnChartArea:false }, ticks:{ font:{size:11}, stepSize:1 } },
      x:  { grid:{ display:false }, ticks:{ font:{size:11} } }
    }
  }
});

function switchChart(type) {
  const d = type==='monthly' ? mData : yData;
  chart.data.labels            = d.labels;
  chart.data.datasets[0].data  = d.rev;
  chart.data.datasets[1].data  = d.bk;
  chart.update();
  document.getElementById('chart-title').textContent = type==='monthly' ? 'Monthly' : 'Yearly';
  document.getElementById('chart-sub').textContent   = type==='monthly' ? 'Last 6 months performance' : 'Last 5 years performance';
  document.getElementById('btn-m').className = 't-btn' + (type==='monthly' ? ' on' : '');
  document.getElementById('btn-y').className = 't-btn' + (type==='yearly'  ? ' on' : '');
}
<?php endif; ?>
</script>
</body>
</html>