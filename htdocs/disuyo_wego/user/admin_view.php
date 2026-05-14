<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) { header('Location: login.php'); exit; }

$msg = ''; $msg_type = 'success';
$view = $_GET['view'] ?? 'dashboard';

// ════════════════════════════════════════
//  PROVIDER CRUD
// ════════════════════════════════════════

// ── CREATE Provider ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='create_provider') {
    $name    = sanitize($conn, trim($_POST['name']          ?? ''));
    $email   = sanitize($conn, trim($_POST['email']         ?? ''));
    $phone   = sanitize($conn, trim($_POST['phone']         ?? ''));
    $country = sanitize($conn, trim($_POST['country']       ?? ''));
    $type    = sanitize($conn, trim($_POST['type']          ?? 'Airline'));
    $aname   = sanitize($conn, trim($_POST['admin_fname']   ?? '').' '.trim($_POST['admin_lname'] ?? ''));
    $pass    = trim($_POST['pass'] ?? '');
    if (!$name || !$email || !$pass) {
        $msg = 'Company name, email and password are required.'; $msg_type = 'danger';
    } else {
        $dup = $conn->query("SELECT TProv_Id FROM travel_provider WHERE TProv_Email='$email'")->fetch_assoc();
        if ($dup) { $msg = 'A provider with that email already exists.'; $msg_type = 'danger'; }
        else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $ok = $conn->query("INSERT INTO travel_provider 
                (TProv_Name,TProv_Email,TProv_Pass,TProv_Phone,TProv_Country,TProv_Type,TProv_Status,TProv_AdminName)
                VALUES ('$name','$email','$hash','$phone','$country','$type','active','$aname')");
            $msg = $ok ? "✅ Provider <strong>$name</strong> created." : "❌ DB error: ".$conn->error;
            if (!$ok) $msg_type = 'danger';
        }
    }
}

// ── EDIT Provider ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='edit_provider') {
    $id      = intval($_POST['prov_id'] ?? 0);
    $name    = sanitize($conn, trim($_POST['name']       ?? ''));
    $email   = sanitize($conn, trim($_POST['email']      ?? ''));
    $phone   = sanitize($conn, trim($_POST['phone']      ?? ''));
    $country = sanitize($conn, trim($_POST['country']    ?? ''));
    $type    = sanitize($conn, trim($_POST['type']       ?? 'Airline'));
    $status  = sanitize($conn, trim($_POST['status']     ?? 'active'));
    $afname  = sanitize($conn, trim($_POST['admin_fname']?? ''));
    $alname  = sanitize($conn, trim($_POST['admin_lname']?? ''));
    $aname   = trim("$afname $alname") ?: '';
    $pass    = trim($_POST['pass'] ?? '');
    if (!$id || !$name || !$email) {
        $msg = 'Name and email are required.'; $msg_type = 'danger';
    } else {
        $dup = $conn->query("SELECT TProv_Id FROM travel_provider WHERE TProv_Email='$email' AND TProv_Id!=$id")->fetch_assoc();
        if ($dup) { $msg = 'Another provider already uses that email.'; $msg_type = 'danger'; }
        else {
            if ($pass) {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $conn->query("UPDATE travel_provider SET TProv_Name='$name',TProv_Email='$email',TProv_Pass='$hash',
                    TProv_Phone='$phone',TProv_Country='$country',TProv_Type='$type',TProv_Status='$status',TProv_AdminName='$aname'
                    WHERE TProv_Id=$id");
            } else {
                $conn->query("UPDATE travel_provider SET TProv_Name='$name',TProv_Email='$email',
                    TProv_Phone='$phone',TProv_Country='$country',TProv_Type='$type',TProv_Status='$status',TProv_AdminName='$aname'
                    WHERE TProv_Id=$id");
            }
            $msg = "✅ Provider <strong>$name</strong> updated.";
        }
    }
}

// ── DELETE Provider (hard delete) ─────────────────────────────
if (isset($_GET['delete_prov'])) {
    $id = intval($_GET['delete_prov']);
    $p  = $conn->query("SELECT TProv_Name FROM travel_provider WHERE TProv_Id=$id")->fetch_assoc();
    if ($p) {
        // Delete cascade: Flights → Bookings/Passengers/Payments → Provider
        $flights = $conn->query("SELECT Flght_Id FROM Flight WHERE TProv_Id=$id");
        while ($f = $flights->fetch_assoc()) {
            $fid = intval($f['Flght_Id']);
        }
        $bids = $conn->query("SELECT b.Book_Id, b.Pymt_Id FROM Booking b WHERE b.TProv_Id=$id");
        while ($b = $bids->fetch_assoc()) {
            $bid = intval($b['Book_Id']); $pid = intval($b['Pymt_Id']);
            $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
            $conn->query("DELETE FROM Booking WHERE Book_Id=$bid");
            $conn->query("DELETE FROM Payment WHERE Pymt_Id=$pid");
        }
        $conn->query("DELETE FROM Flight WHERE TProv_Id=$id");
        $conn->query("DELETE FROM travel_provider WHERE TProv_Id=$id");
        $msg = "🗑️ Provider <strong>{$p['TProv_Name']}</strong> permanently deleted."; $msg_type = 'danger';
    }
    header("Location: admin_view.php?view=providers&msg=".urlencode(strip_tags($msg))."&mt=$msg_type"); exit;
}

// ── TOGGLE Provider status ────────────────────────────────────
if (isset($_GET['toggle_prov'])) {
    $id  = intval($_GET['toggle_prov']);
    $cur = $conn->query("SELECT TProv_Status,TProv_Name FROM travel_provider WHERE TProv_Id=$id")->fetch_assoc();
    if ($cur) {
        $new = $cur['TProv_Status']==='active' ? 'inactive' : 'active';
        $conn->query("UPDATE travel_provider SET TProv_Status='$new' WHERE TProv_Id=$id");
        $msg = "Provider <strong>{$cur['TProv_Name']}</strong> → <strong>$new</strong>.";
        if ($new==='inactive') $msg_type='danger';
    }
}

// ── APPROVE / REJECT ─────────────────────────────────────────
if (isset($_GET['approve'])) {
    $id = intval($_GET['approve']);
    $p  = $conn->query("SELECT TProv_Name FROM travel_provider WHERE TProv_Id=$id")->fetch_assoc();
    if ($p) { $conn->query("UPDATE travel_provider SET TProv_Status='active' WHERE TProv_Id=$id"); $msg = "✅ <strong>{$p['TProv_Name']}</strong> approved and is now active."; }
    $back = $_GET['view'] ?? 'requests';
    header("Location: admin_view.php?view=$back"); exit;
}
if (isset($_GET['reject'])) {
    $id = intval($_GET['reject']);
    $p  = $conn->query("SELECT TProv_Name FROM travel_provider WHERE TProv_Id=$id")->fetch_assoc();
    if ($p) { $conn->query("UPDATE travel_provider SET TProv_Status='inactive' WHERE TProv_Id=$id"); $msg = "❌ <strong>{$p['TProv_Name']}</strong> application rejected."; $msg_type='danger'; }
    $back = $_GET['view'] ?? 'requests';
    header("Location: admin_view.php?view=$back"); exit;
}

// ════════════════════════════════════════
//  USER CRUD
// ════════════════════════════════════════

// ── EDIT User ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='edit_user') {
    $id      = intval($_POST['user_id'] ?? 0);
    $fname   = sanitize($conn, trim($_POST['fname']   ?? ''));
    $lname   = sanitize($conn, trim($_POST['lname']   ?? ''));
    $email   = sanitize($conn, trim($_POST['email']   ?? ''));
    $phone   = sanitize($conn, trim($_POST['phone']   ?? ''));
    $country = sanitize($conn, trim($_POST['country'] ?? ''));
    $status  = sanitize($conn, trim($_POST['status']  ?? 'active'));
    $pass    = trim($_POST['pass'] ?? '');
    if (!$id || !$fname || !$email) {
        $msg = 'Name and email are required.'; $msg_type = 'danger';
    } else {
        if ($pass) {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $conn->query("UPDATE User SET User_FName='$fname',User_LName='$lname',User_Email='$email',
                User_Phone='$phone',User_Country='$country',User_Status='$status',User_Pass='$hash' WHERE User_Id=$id");
        } else {
            $conn->query("UPDATE User SET User_FName='$fname',User_LName='$lname',User_Email='$email',
                User_Phone='$phone',User_Country='$country',User_Status='$status' WHERE User_Id=$id");
        }
        $msg = "✅ User <strong>$fname $lname</strong> updated.";
    }
}

// ── DELETE User (hard delete) ────────────────────────────────
if (isset($_GET['delete_user'])) {
    $id = intval($_GET['delete_user']);
    $u  = $conn->query("SELECT User_FName,User_LName FROM User WHERE User_Id=$id")->fetch_assoc();
    if ($u) {
        $bids = $conn->query("SELECT Book_Id,Pymt_Id FROM Booking WHERE User_Id=$id");
        while ($b = $bids->fetch_assoc()) {
            $bid = intval($b['Book_Id']); $pid = intval($b['Pymt_Id']);
            $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
            $conn->query("DELETE FROM Booking WHERE Book_Id=$bid");
            $conn->query("DELETE FROM Payment WHERE Pymt_Id=$pid");
        }
        $conn->query("DELETE FROM User WHERE User_Id=$id");
        $msg = "🗑️ User <strong>{$u['User_FName']} {$u['User_LName']}</strong> deleted."; $msg_type='danger';
    }
    header("Location: admin_view.php?view=users"); exit;
}

// ── TOGGLE User ───────────────────────────────────────────────
if (isset($_GET['toggle_user'])) {
    $id  = intval($_GET['toggle_user']);
    $cur = $conn->query("SELECT User_Status,User_FName,User_LName FROM User WHERE User_Id=$id")->fetch_assoc();
    if ($cur) {
        $new = ($cur['User_Status']??'active')==='active' ? 'inactive' : 'active';
        $conn->query("UPDATE User SET User_Status='$new' WHERE User_Id=$id");
        $msg = "User <strong>{$cur['User_FName']} {$cur['User_LName']}</strong> → <strong>$new</strong>.";
    }
}

// ════════════════════════════════════════
//  BOOKING CRUD
// ════════════════════════════════════════

// ── UPDATE Booking status ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['book_id'])) {
    $bid    = intval($_POST['book_id'] ?? 0);
    $status = sanitize($conn, $_POST['status']);
    $cur    = $conn->query("SELECT Book_Status FROM Booking WHERE Book_Id=$bid")->fetch_assoc();
    if ($cur && $cur['Book_Status']!=='Cancelled' && in_array($status,['Pending','Confirmed','Cancelled'])) {
        $conn->query("UPDATE Booking SET Book_Status='$status' WHERE Book_Id=$bid");
        if ($status==='Cancelled')   $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Refunded' WHERE b.Book_Id=$bid");
        elseif($status==='Confirmed')$conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Paid'     WHERE b.Book_Id=$bid");
        $msg = "Booking updated to <strong>$status</strong>.";
    }
}

// ── DELETE Booking ────────────────────────────────────────────
if (isset($_GET['delete_book'])) {
    $bid = intval($_GET['delete_book']);
    $r   = $conn->query("SELECT Pymt_Id FROM Booking WHERE Book_Id=$bid")->fetch_assoc();
    $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
    $conn->query("DELETE FROM Booking   WHERE Book_Id=$bid");
    if ($r) $conn->query("DELETE FROM Payment WHERE Pymt_Id=".intval($r['Pymt_Id']));
    $msg = "Booking deleted."; $msg_type = 'danger';
}

// ── MSG from redirect ─────────────────────────────────────────
if (!$msg && isset($_GET['msg'])) { $msg = htmlspecialchars($_GET['msg']); $msg_type = $_GET['mt'] ?? 'success'; }

// ════════════════════════════════════════
//  STATS & DATA
// ════════════════════════════════════════
$total_bookings = $conn->query("SELECT COUNT(*) c FROM Booking")->fetch_assoc()['c'];
$conf           = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$pend           = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Pending'")->fetch_assoc()['c'];
$canc           = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];
$rev            = $conn->query("SELECT COALESCE(SUM(Pymt_AmountPaid),0) c FROM Payment WHERE Pymt_Status='Paid'")->fetch_assoc()['c'];
$total_users    = $conn->query("SELECT COUNT(*) c FROM User")->fetch_assoc()['c'];
$total_flights  = $conn->query("SELECT COUNT(*) c FROM Flight")->fetch_assoc()['c'];
$active_flights = $conn->query("SELECT COUNT(*) c FROM Flight WHERE Flight_Status='active'")->fetch_assoc()['c'];
$total_prov     = $conn->query("SELECT COUNT(*) c FROM travel_provider WHERE TProv_Status!='pending'")->fetch_assoc()['c'];
$active_prov    = $conn->query("SELECT COUNT(*) c FROM travel_provider WHERE TProv_Status='active'")->fetch_assoc()['c'];
$pending_prov   = $conn->query("SELECT COUNT(*) c FROM travel_provider WHERE TProv_Status='pending' OR TProv_Status IS NULL")->fetch_assoc()['c'];

// Bookings list
$filter_status = sanitize($conn, $_GET['status'] ?? '');
$filter_search = sanitize($conn, $_GET['search'] ?? '');
$sort_by       = sanitize($conn, $_GET['sort_by'] ?? 'date_desc');
$bwhere = "1=1";
if ($filter_status) $bwhere .= " AND b.Book_Status='$filter_status'";
if ($filter_search) $bwhere .= " AND (u.User_FName LIKE '%$filter_search%' OR u.User_LName LIKE '%$filter_search%' OR b.Book_Ref LIKE '%$filter_search%' OR u.User_Email LIKE '%$filter_search%' OR tp.TProv_Name LIKE '%$filter_search%' OR f.Flght_No LIKE '%$filter_search%')";
$order_by = match($sort_by) { 'az'=>"u.User_FName ASC",'za'=>"u.User_FName DESC",'date_asc'=>"b.Book_Date ASC",'amount_desc'=>"b.Book_Total DESC", default=>"b.Book_Id DESC" };
$bookings = [];
$bres = $conn->query("SELECT b.*,u.User_FName,u.User_LName,u.User_Email,p.Pymt_Method,p.Pymt_AmountPaid,p.Pymt_Status,f.Flght_No,f.Flght_DepAir,f.Flght_ArrAir,f.Flght_DepTime,f.Flght_ArrTime,tp.TProv_Name,pas.Pass_FName,pas.Pass_LName,pas.Pass_PassNo FROM Booking b JOIN User u ON b.User_Id=u.User_Id JOIN Payment p ON b.Pymt_Id=p.Pymt_Id JOIN travel_provider tp ON b.TProv_Id=tp.TProv_Id JOIN Flight f ON f.TProv_Id=b.TProv_Id LEFT JOIN Passenger pas ON pas.Book_Id=b.Book_Id WHERE $bwhere GROUP BY b.Book_Id ORDER BY $order_by");
if ($bres) while ($r=$bres->fetch_assoc()) $bookings[] = $r;

$prov_search = sanitize($conn, $_GET['psearch'] ?? '');
$prov_filter = sanitize($conn, $_GET['pfilter'] ?? '');
$pwhere = "tp.TProv_Status != 'pending' AND tp.TProv_Status IS NOT NULL";
if ($prov_search) $pwhere .= " AND (tp.TProv_Name LIKE '%$prov_search%' OR tp.TProv_Email LIKE '%$prov_search%')";
if ($prov_filter) $pwhere .= " AND tp.TProv_Status='$prov_filter'";
$providers = [];
$pres = $conn->query("SELECT tp.*, (SELECT COUNT(*) FROM Flight f WHERE f.TProv_Id=tp.TProv_Id) AS flight_count, (SELECT COUNT(*) FROM Booking b WHERE b.TProv_Id=tp.TProv_Id) AS booking_count, (SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) FROM Booking b JOIN Payment p ON b.Pymt_Id=p.Pymt_Id WHERE b.TProv_Id=tp.TProv_Id AND p.Pymt_Status='Paid') AS total_revenue FROM travel_provider tp WHERE $pwhere ORDER BY FIELD(tp.TProv_Status,'pending','active','inactive'), tp.TProv_Id DESC");
if ($pres) while ($r=$pres->fetch_assoc()) $providers[] = $r;

$pending_list = [];
$plres = $conn->query("SELECT * FROM travel_provider WHERE TProv_Status='pending' OR TProv_Status IS NULL ORDER BY TProv_Id DESC");
if ($plres) while ($r=$plres->fetch_assoc()) $pending_list[] = $r;

// Users list
$users = [];
$ures = $conn->query("SELECT u.*, (SELECT COUNT(*) FROM Booking b WHERE b.User_Id=u.User_Id) AS booking_count, (SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) FROM Booking b JOIN Payment p ON b.Pymt_Id=p.Pymt_Id WHERE b.User_Id=u.User_Id AND p.Pymt_Status='Paid') AS total_spent FROM User u ORDER BY u.User_Id DESC");
if ($ures) while ($r=$ures->fetch_assoc()) $users[] = $r;

// Analytics
$monthly = []; $monthly_labels = []; $monthly_rev = []; $monthly_bk = [];
for ($i=5;$i>=0;$i--) {
    $m=date('Y-m',strtotime("-$i months")); $label=date('M Y',strtotime("-$i months"));
    $r=$conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE DATE_FORMAT(b.Book_Date,'%Y-%m')='$m' AND p.Pymt_Status='Paid'")->fetch_assoc()['c'];
    $cnt=$conn->query("SELECT COUNT(*) c FROM Booking WHERE DATE_FORMAT(Book_Date,'%Y-%m')='$m'")->fetch_assoc()['c'];
    $monthly[]=['label'=>$label,'revenue'=>floatval($r),'bookings'=>intval($cnt)];
    $monthly_labels[]=$label; $monthly_rev[]=floatval($r); $monthly_bk[]=intval($cnt);
}
$top_airlines=$conn->query("SELECT tp.TProv_Name,COUNT(b.Book_Id) as cnt,COALESCE(SUM(p.Pymt_AmountPaid),0) as rev FROM Booking b JOIN travel_provider tp ON b.TProv_Id=tp.TProv_Id JOIN Payment p ON b.Pymt_Id=p.Pymt_Id WHERE p.Pymt_Status='Paid' GROUP BY b.TProv_Id ORDER BY cnt DESC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Super Admin – Wego Platform</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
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
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--sk-lighter);font-family:'Outfit',sans-serif;display:flex;min-height:100vh;color:#0f172a}

/* ── PETALS ── */
.petal{position:fixed;pointer-events:none;width:9px;height:9px;background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);border-radius:50% 0 50% 0;opacity:.4;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.6}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

/* ── SIDEBAR ── */
.sidebar{width:240px;background:var(--sidebar);min-height:100vh;display:flex;flex-direction:column;position:fixed;left:0;top:0;z-index:50;box-shadow:4px 0 20px rgba(225,29,72,.15)}
.sb-brand{padding:20px 16px 16px;border-bottom:1px solid rgba(225,29,72,.15)}

/* Logo — matches admin_profile.php exactly */
.logo{display:flex;align-items:center;gap:10px}
.logo-mark{width:34px;height:34px;background:linear-gradient(135deg,var(--sk),var(--sk-dark));border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 4px 10px rgba(225,29,72,.3)}
.logo-text{font-family:'Outfit',sans-serif;font-size:18px;font-weight:900;color:#fff;letter-spacing:-.3px}
.logo-text .pk{color:#fda4af}
.logo-sub{font-size:10px;color:#475569;margin-top:1px}
.sb-role-pill{display:inline-flex;align-items:center;gap:5px;background:rgba(225,29,72,.2);color:#fda4af;border:1px solid rgba(225,29,72,.3);border-radius:20px;padding:2px 10px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;margin-top:8px}

.sb-nav{padding:12px 10px;flex:1;overflow-y:auto}
.sb-section{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:rgba(253,164,175,.4);padding:0 10px;margin:14px 0 5px}
.sb-btn{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:10px;font-size:13px;font-weight:600;color:#9b8a9e;cursor:pointer;transition:all .15s;text-decoration:none;border:none;background:transparent;width:100%;text-align:left;margin-bottom:2px}
.sb-btn:hover{background:rgba(225,29,72,.12);color:#fda4af}
.sb-btn.active{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;box-shadow:0 3px 12px rgba(225,29,72,.35)}
.sb-btn .ico{font-size:15px;width:20px;text-align:center;flex-shrink:0}
.sb-count{margin-left:auto;border-radius:20px;padding:2px 7px;font-size:10px;font-weight:700;color:#fff;flex-shrink:0}
.sb-count.r{background:#ef4444}.sb-count.a{background:#f59e0b}.sb-count.g{background:#10b981}.sb-count.b{background:#0ea5e9}.sb-count.pk{background:var(--sk)}

.sb-footer{padding:12px 14px 16px;border-top:1px solid rgba(225,29,72,.12)}
.sb-user{display:flex;align-items:center;gap:9px;padding:10px 12px;background:rgba(255,255,255,.05);border-radius:10px;border:1px solid rgba(225,29,72,.15);margin-bottom:8px}
.sb-avatar{width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,var(--sk),var(--sk-deeper));display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0;border:2px solid rgba(225,29,72,.3)}
.sb-uname{font-size:12px;font-weight:600;color:#e2d4eb}
.sb-urole{font-size:10px;color:#4a3a55;margin-top:1px}
.sb-logout{display:flex;align-items:center;justify-content:center;gap:7px;background:rgba(239,68,68,.1);color:#fca5a5;border:1px solid rgba(239,68,68,.2);border-radius:10px;padding:9px;font-size:13px;font-weight:600;text-decoration:none;transition:all .15s;font-family:'Outfit',sans-serif}
.sb-logout:hover{background:#ef4444;color:#fff;border-color:#ef4444}

/* ── MAIN ── */
.main{margin-left:240px;flex:1;display:flex;flex-direction:column;min-height:100vh;position:relative;z-index:1}
.topbar{background:rgba(255,255,255,.9);backdrop-filter:blur(8px);border-bottom:1.5px solid var(--sk-pink2);padding:0 28px;height:60px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:10;box-shadow:0 2px 12px rgba(225,29,72,.06)}
.topbar-left .tb-title{font-size:17px;font-weight:800;color:var(--dark)}
.topbar-left .tb-sub{font-size:11px;color:#94a3b8;margin-top:1px}
.topbar-right{display:flex;align-items:center;gap:10px}
.tb-date{font-size:12px;color:#64748b;background:var(--sk-lighter);padding:6px 14px;border-radius:8px;border:1px solid var(--sk-pink2);display:flex;align-items:center;gap:6px}
.btn-add{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:9px 20px;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:7px;font-family:inherit;box-shadow:0 4px 14px rgba(225,29,72,.3);transition:all .15s}
.btn-add:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(225,29,72,.4)}
.content{padding:24px 28px;flex:1}

/* ── KPI ── */
.kpi-row{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:22px}
.kpi{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:16px;padding:20px 22px;transition:all .2s;text-decoration:none;color:inherit;display:block;position:relative;overflow:hidden}
.kpi::after{content:'';position:absolute;bottom:-20px;right:-20px;width:80px;height:80px;border-radius:50%;opacity:.05;background:var(--sk)}
.kpi:hover{transform:translateY(-3px);box-shadow:0 8px 28px rgba(225,29,72,.13);border-color:var(--sk)}
.kpi-top{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:14px}
.kpi-icon{width:46px;height:46px;border-radius:13px;display:flex;align-items:center;justify-content:center;font-size:22px}
.kpi-badge{font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px}
.badge-up{background:#d1fae5;color:#065f46}
.badge-warn{background:#fef3c7;color:#92400e}
.badge-pink{background:var(--sk-light);color:var(--sk-deeper)}
.kpi-lbl{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#94a3b8;margin-bottom:5px}
.kpi-val{font-size:30px;font-weight:900;line-height:1;letter-spacing:-.5px}
.kpi-sub{font-size:12px;color:#94a3b8;margin-top:5px}

/* ── ALERT BANNER ── */
.alert-banner{background:linear-gradient(135deg,#fff7ed,#fef3c7);border:1.5px solid #fcd34d;border-radius:14px;padding:14px 20px;margin-bottom:20px;display:flex;align-items:center;gap:14px}
.ab-btn{margin-left:auto;background:#f59e0b;color:#fff;border:none;border-radius:8px;padding:8px 18px;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;white-space:nowrap;font-family:inherit;transition:all .15s}
.ab-btn:hover{background:#d97706}

/* ── TABLES ── */
.tbl-card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:16px;overflow:hidden;margin-bottom:20px}
.tbl-head{padding:14px 20px;border-bottom:1px solid var(--sk-light);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:linear-gradient(135deg,#fff,var(--sk-lighter))}
.tbl-head h3{font-size:15px;font-weight:800;color:var(--dark);display:flex;align-items:center;gap:8px}
table{width:100%;border-collapse:collapse}
th{background:var(--sk-lighter);padding:10px 16px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#64748b;border-bottom:1.5px solid var(--sk-pink2)}
td{padding:13px 16px;border-top:1px solid #fdf2f8;font-size:13px;vertical-align:middle}
tr:hover td{background:#fdf2f8}
.empty-row{text-align:center;padding:52px;color:#64748b}

/* ── PILLS ── */
.pill{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;display:inline-block}
.p-conf{background:#d1fae5;color:#065f46}
.p-pend{background:#fef3c7;color:#92400e}
.p-canc{background:#fee2e2;color:#991b1b}
.p-paid{background:#d1fae5;color:#065f46}
.p-ref{background:#fef3c7;color:#92400e}
.p-active{background:#d1fae5;color:#065f46}
.p-inactive{background:#fee2e2;color:#991b1b}
.p-pending-pill{background:#fef3c7;color:#92400e}
.p-type{background:var(--sk-light);color:var(--sk-deeper)}

/* ── FILTER BAR ── */
.filter-bar{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:12px;padding:11px 16px;display:flex;gap:8px;align-items:center;margin-bottom:16px;flex-wrap:wrap}
.sw{flex:1;min-width:160px;position:relative}
.sw i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:12px}
.si{width:100%;background:var(--sk-lighter);border:1.5px solid var(--sk-pink2);border-radius:8px;padding:8px 12px 8px 34px;font-size:13px;outline:none;font-family:inherit}
.si:focus{border-color:var(--sk);background:#fff}
.fpill{padding:7px 14px;border-radius:8px;border:1.5px solid var(--sk-pink2);background:var(--sk-lighter);font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;color:#64748b;transition:all .15s;white-space:nowrap}
.fpill.on,.fpill:hover{border-color:var(--sk);color:var(--sk);background:var(--sk-light)}
.fpill.on{background:var(--sk);color:#fff}
.btn-srch{background:var(--sk);color:#fff;border:none;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:700;cursor:pointer}

/* ── ACTION BUTTONS ── */
.ab{border:none;border-radius:7px;padding:5px 10px;font-size:11px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:4px;font-family:inherit;transition:all .15s;text-decoration:none;white-space:nowrap}
.ab-view{background:#ede9fe;color:#7c3aed}.ab-view:hover{background:#8b5cf6;color:#fff}
.ab-edit{background:#e0f2fe;color:#0369a1}.ab-edit:hover{background:#0ea5e9;color:#fff}
.ab-toggle{background:var(--sk-light);color:var(--sk-deeper)}.ab-toggle:hover{background:var(--sk);color:#fff}
.ab-del{background:#fee2e2;color:#991b1b}.ab-del:hover{background:#ef4444;color:#fff}
.ab-approve{background:#d1fae5;color:#065f46}.ab-approve:hover{background:#10b981;color:#fff}
.ab-reject{background:#fee2e2;color:#991b1b}.ab-reject:hover{background:#ef4444;color:#fff}

/* ── DASHBOARD SECTION GRID ── */
.section-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px}
.section-card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:16px;overflow:hidden}
.sc-head{padding:16px 20px;border-bottom:1px solid var(--sk-light);display:flex;justify-content:space-between;align-items:center;background:linear-gradient(135deg,#fff,var(--sk-lighter))}
.sc-title{font-size:14px;font-weight:800;color:var(--dark);display:flex;align-items:center;gap:8px}
.sc-link{font-size:12px;font-weight:700;color:var(--sk);text-decoration:none}
.sc-body{padding:14px 20px}
.prov-row{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid #fdf2f8}
.prov-row:last-child{border-bottom:none}
.prov-badge{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:12px;flex-shrink:0}

/* ── TOAST ── */
.toast{position:fixed;bottom:24px;right:24px;background:var(--dark);color:#fff;padding:14px 20px;border-radius:12px;font-size:14px;font-weight:600;z-index:999;display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.3);transform:translateY(80px);opacity:0;transition:all .3s;max-width:420px}
.toast.show{transform:translateY(0);opacity:1}
.toast-success{border-left:4px solid #10b981}
.toast-danger{border-left:4px solid #ef4444}

/* ── MODALS ── */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(26,2,8,.65);z-index:300;align-items:center;justify-content:center;backdrop-filter:blur(6px);padding:20px}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:20px;width:600px;max-height:92vh;overflow-y:auto;box-shadow:0 24px 60px rgba(0,0,0,.3);animation:slideUp .25s cubic-bezier(.175,.885,.32,1.275)}
.modal-box.sm{width:420px}
@keyframes slideUp{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}
.mhero{padding:24px 28px 20px;border-radius:20px 20px 0 0;position:relative}
.mhero.pink{background:linear-gradient(135deg,var(--sk),var(--sk-deeper))}
.mhero.blue{background:linear-gradient(135deg,#0ea5e9,#0369a1)}
.mhero.green{background:linear-gradient(135deg,#10b981,#059669)}
.mhero.red{background:linear-gradient(135deg,#ef4444,#b91c1c);text-align:center}
.mhero.amber{background:linear-gradient(135deg,#f59e0b,#d97706);text-align:center}
.mhero.purple{background:linear-gradient(135deg,#8b5cf6,#7c3aed)}
.mclose{position:absolute;top:16px;right:16px;background:rgba(255,255,255,.2);border:none;width:34px;height:34px;border-radius:50%;cursor:pointer;font-size:15px;color:#fff;display:flex;align-items:center;justify-content:center;transition:background .15s}
.mclose:hover{background:rgba(255,255,255,.35)}
.mtitle{font-size:20px;font-weight:900;color:#fff;margin-bottom:3px}
.msub{font-size:13px;color:rgba(255,255,255,.75)}
.mbody{padding:24px 28px 28px}
.msep{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:var(--sk);margin:16px 0 10px;padding-bottom:8px;border-bottom:1px solid var(--sk-light)}
.msep:first-child{margin-top:0}
.fgm{margin-bottom:12px}
.fgm label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fgm input,.fgm select{width:100%;padding:11px 14px;border:1.5px solid var(--sk-pink2);border-radius:10px;font-size:14px;font-family:inherit;outline:none;transition:border .15s;box-sizing:border-box;background:#fff}
.fgm input:focus,.fgm select:focus{border-color:var(--sk);box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.fgrid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.fgrid2 .full{grid-column:1/-1}
.sbar{height:4px;border-radius:2px;background:var(--sk-light);margin-top:5px;overflow:hidden}
.sfill{height:100%;border-radius:2px;transition:all .3s;width:0}
.slbl{font-size:11px;margin-top:3px;font-weight:600}
.btn-submit{width:100%;padding:14px;border:none;border-radius:12px;color:#fff;font-size:15px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;font-family:inherit;transition:all .2s;margin-top:18px}
.btn-submit.pink{background:linear-gradient(135deg,var(--sk),var(--sk-dark));box-shadow:0 4px 16px rgba(225,29,72,.3)}
.btn-submit.blue{background:linear-gradient(135deg,#0ea5e9,#0284c7);box-shadow:0 4px 16px rgba(14,165,233,.3)}
.btn-submit.green{background:linear-gradient(135deg,#10b981,#059669)}
.btn-submit.red{background:#ef4444}
.btn-submit:hover{transform:translateY(-1px)}

/* confirm */
.confirm-btns{display:flex;gap:10px;margin-top:20px}
.cbtn-yes{flex:1;border:none;border-radius:10px;padding:12px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit;color:#fff}
.cbtn-no{flex:1;background:#f8fafc;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit}

/* status opts in edit booking */
.status-opt{display:flex;align-items:center;gap:10px;padding:10px 14px;border:1.5px solid var(--sk-pink2);border-radius:10px;cursor:pointer;transition:all .15s;margin-bottom:8px;background:#fff}
.status-opt:hover,.status-opt.sel{border-color:var(--sk);background:var(--sk-lighter)}
.status-opt input{accent-color:var(--sk)}

/* monitor */
.monitor-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px}
.monitor-item{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:12px;padding:16px;text-align:center}
.monitor-val{font-size:20px;font-weight:900;margin-bottom:4px}
.monitor-lbl{font-size:11px;color:#64748b}
.health-bar{height:5px;border-radius:3px;background:var(--sk-light);margin-top:8px;overflow:hidden}
.health-fill{height:100%;border-radius:3px;background:var(--sk)}

/* analytics */
.analytics-grid{display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:16px}
.card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:16px;padding:20px}
.t-btn{padding:6px 14px;border-radius:8px;border:1.5px solid var(--sk-pink2);background:var(--sk-lighter);color:#64748b;font-size:12px;font-weight:700;cursor:pointer;transition:all .15s}
.t-btn.on{background:var(--sk);color:#fff;border-color:var(--sk)}
</style>
</head>
<body>

<div class="petal" style="left:4%;animation-duration:9s"></div>
<div class="petal" style="left:18%;animation-duration:11s;animation-delay:2s;width:7px;height:7px"></div>
<div class="petal" style="left:38%;animation-duration:8s;animation-delay:1s;width:11px;height:11px"></div>
<div class="petal" style="left:62%;animation-duration:13s;animation-delay:.5s"></div>
<div class="petal" style="left:82%;animation-duration:10s;animation-delay:3s;width:8px;height:8px"></div>
<div class="petal" style="left:95%;animation-duration:8.5s;animation-delay:1.5s"></div>

<!-- ── SIDEBAR ── -->
<div class="sidebar">
  <div class="sb-brand">
    <div class="logo">
      <div class="logo-mark">
        <i class="fa-solid fa-plane" style="color:#fff;font-size:14px"></i>
      </div>
      <div>
        <div class="logo-text"><span class="pk">W</span>ego<span style="color:#fda4af;font-size:20px">.</span></div>
        <div class="logo-sub">Admin Panel</div>
      </div>
    </div>
    <div class="sb-role-pill"><i class="fa-solid fa-shield-halved" style="font-size:9px"></i> Super Admin</div>
  </div>
  <div class="sb-nav">
    <div class="sb-section">Platform</div>
    <a href="admin_view.php?view=dashboard" class="sb-btn <?=$view==='dashboard'?'active':''?>"><span class="ico">🏠</span> Dashboard</a>
    <a href="admin_view.php?view=insights"  class="sb-btn <?=$view==='insights'?'active':''?>"><span class="ico">📊</span> Analytics & Reports</a>
    <a href="admin_view.php?view=monitor"   class="sb-btn <?=$view==='monitor'?'active':''?>"><span class="ico">🖥️</span> System Monitor</a>

    <div class="sb-section">Provider Management</div>
    <a href="admin_view.php?view=providers" class="sb-btn <?=$view==='providers'?'active':''?>">
      <span class="ico">✈️</span> Travel Providers <?php if($active_prov>0): ?><span class="sb-count g"><?=$active_prov?></span><?php endif; ?>
    </a>
    <a href="admin_view.php?view=requests" class="sb-btn <?=$view==='requests'?'active':''?>">
      <span class="ico">⏳</span> Provider Requests <?php if($pending_prov>0): ?><span class="sb-count a"><?=$pending_prov?></span><?php endif; ?>
    </a>

    <div class="sb-section">Bookings & Users</div>
    <a href="admin_view.php?view=bookings" class="sb-btn <?=$view==='bookings'?'active':''?>">
      <span class="ico">📋</span> All Bookings <?php if($pend>0): ?><span class="sb-count a"><?=$pend?></span><?php endif; ?>
    </a>
    <a href="admin_view.php?view=users" class="sb-btn <?=$view==='users'?'active':''?>">
      <span class="ico">👥</span> User Management <span class="sb-count b"><?=$total_users?></span>
    </a>

    <div class="sb-section">Account</div>
    <a href="admin_profile.php" class="sb-btn"><span class="ico">👤</span> My Profile</a>
  </div>
  <div class="sb-footer">
    <div class="sb-user">
      <div class="sb-avatar"><?=strtoupper(substr($_SESSION['admin_user']??'A',0,1))?></div>
      <div><div class="sb-uname"><?=htmlspecialchars($_SESSION['admin_user']??'Admin')?></div><div class="sb-urole">Super Administrator</div></div>
    </div>
    <a href="logout.php" class="sb-logout"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
  </div>
</div>

<!-- ── MAIN ── -->
<div class="main">
  <div class="topbar">
    <div class="topbar-left">
      <?php $titles=['dashboard'=>'Platform Dashboard','insights'=>'Analytics & Reports','providers'=>'Travel Provider Management','requests'=>'Provider Requests','bookings'=>'Booking Management','users'=>'User Management','monitor'=>'System Monitor']; ?>
      <div class="tb-title"><?=$titles[$view]??'Dashboard'?></div>
      <div class="tb-sub">Super Admin · Wego Platform · <?=date('l, F j Y')?></div>
    </div>
    <div class="topbar-right">
      <div class="tb-date"><i class="fa-regular fa-calendar"></i><?=date('D, M j Y')?></div>
      <button class="btn-add" onclick="openCreateProvider()"><i class="fa-solid fa-plus"></i> Add Travel Provider</button>
    </div>
  </div>

  <div class="content">

    <!-- TOAST -->
    <?php if($msg): ?>
    <div id="toast-el" class="toast toast-<?=$msg_type?> show">
      <i class="fa-solid fa-<?=$msg_type==='success'?'circle-check':'triangle-exclamation'?>"></i><span><?=$msg?></span>
    </div>
    <script>setTimeout(()=>document.getElementById('toast-el')?.classList.remove('show'),5000)</script>
    <?php endif; ?>

    <!-- Pending banner -->
    <?php if($pending_prov>0): ?>
    <div class="alert-banner">
      <div style="font-size:26px">🔔</div>
      <div><div style="font-size:14px;font-weight:800;color:#92400e"><?=$pending_prov?> Provider Application<?=$pending_prov>1?'s':''?> Awaiting Approval</div><div style="font-size:12px;color:#78350f;margin-top:2px">Review pending provider registrations.</div></div>
      <a href="admin_view.php?view=requests" class="ab-btn">Review Now →</a>
    </div>
    <?php endif; ?>

    <!-- ════ DASHBOARD ════ -->
    <?php if($view==='dashboard'): ?>
    <div class="kpi-row">
      <a href="admin_view.php?view=bookings" class="kpi">
        <div class="kpi-top"><div class="kpi-icon" style="background:var(--sk-light)">📋</div><span class="kpi-badge badge-warn"><?=$pend?> pending</span></div>
        <div class="kpi-lbl">Total Bookings</div><div class="kpi-val"><?=$total_bookings?></div>
        <div class="kpi-sub"><?=$conf?> confirmed · <?=$canc?> cancelled</div>
      </a>
      <div class="kpi">
        <div class="kpi-top"><div class="kpi-icon" style="background:#d1fae5">💰</div><span class="kpi-badge badge-up">Paid</span></div>
        <div class="kpi-lbl">Total Revenue</div><div class="kpi-val" style="color:#10b981;font-size:22px">₱<?=number_format($rev)?></div>
        <div class="kpi-sub">Confirmed payments only</div>
      </div>
      <a href="admin_view.php?view=providers" class="kpi">
        <div class="kpi-top"><div class="kpi-icon" style="background:#e0f2fe">✈️</div><?php if($pending_prov>0): ?><span class="kpi-badge badge-warn"><?=$pending_prov?> pending</span><?php else: ?><span class="kpi-badge badge-up">Active</span><?php endif; ?></div>
        <div class="kpi-lbl">Travel Providers</div><div class="kpi-val" style="color:#0ea5e9"><?=$active_prov?></div>
        <div class="kpi-sub"><?=$total_prov?> total · <?=$total_flights?> flights</div>
      </a>
      <a href="admin_view.php?view=users" class="kpi">
        <div class="kpi-top"><div class="kpi-icon" style="background:#ede9fe">👥</div><span class="kpi-badge badge-up">Active</span></div>
        <div class="kpi-lbl">Registered Users</div><div class="kpi-val" style="color:#8b5cf6"><?=$total_users?></div>
        <div class="kpi-sub">Travellers on Wego</div>
      </a>
    </div>

    <div class="section-row">
      <div class="section-card">
        <div class="sc-head"><div class="sc-title">🏆 Top Travel Providers</div><a href="admin_view.php?view=providers" class="sc-link">Manage all →</a></div>
        <div class="sc-body">
          <?php
          $prov_colors=[['#fce7f3','#be185d'],['#e0f2fe','#0369a1'],['#d1fae5','#065f46'],['#ede9fe','#7c3aed'],['#fef3c7','#92400e']];
          $tp_res=$conn->query("SELECT tp.*,(SELECT COUNT(*) FROM Flight f WHERE f.TProv_Id=tp.TProv_Id) AS fc,(SELECT COUNT(*) FROM Booking b WHERE b.TProv_Id=tp.TProv_Id) AS bc,(SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) FROM Booking b JOIN Payment p ON b.Pymt_Id=p.Pymt_Id WHERE b.TProv_Id=tp.TProv_Id AND p.Pymt_Status='Paid') AS rev FROM travel_provider tp WHERE tp.TProv_Status='active' ORDER BY bc DESC LIMIT 5");
          if($tp_res&&$tp_res->num_rows>0):$ci=0;
          while($tp=$tp_res->fetch_assoc()):[$bg,$fc]=$prov_colors[$ci%5];$ci++;
          $ini=strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$tp['TProv_Name']),0,2))));
          ?>
          <div class="prov-row">
            <div class="prov-badge" style="background:<?=$bg?>;color:<?=$fc?>"><?=$ini?></div>
            <div><div style="font-weight:700;font-size:13px"><?=htmlspecialchars($tp['TProv_Name'])?></div><div style="font-size:11px;color:#94a3b8"><?=$tp['fc']?> flights · <?=$tp['bc']?> bookings</div></div>
            <div style="margin-left:auto;text-align:right"><div style="font-weight:800;font-size:13px;color:var(--sk)">₱<?=number_format($tp['rev'])?></div><div style="font-size:10px;color:#94a3b8">revenue</div></div>
          </div>
          <?php endwhile;else: ?><div style="text-align:center;padding:24px;color:#94a3b8;font-size:13px">No providers yet</div><?php endif; ?>
        </div>
      </div>
      <div class="section-card">
        <div class="sc-head">
          <div class="sc-title">⏳ Pending Provider Requests</div>
          <a href="admin_view.php?view=requests" class="sc-link">View all →</a>
        </div>
        <div class="sc-body">
          <?php if(empty($pending_list)): ?>
          <div style="text-align:center;padding:28px;color:#94a3b8"><div style="font-size:36px;margin-bottom:10px">🎉</div><div style="font-size:13px;font-weight:600">All caught up!</div></div>
          <?php else:$ci=0;foreach($pending_list as $p):[$bg,$fc]=$prov_colors[$ci%5];$ci++;$ini=strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$p['TProv_Name']),0,2)))); ?>
          <div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid #fdf2f8">
            <div class="prov-badge" style="background:<?=$bg?>;color:<?=$fc?>"><?=$ini?></div>
            <div><div style="font-weight:700;font-size:13px"><?=htmlspecialchars($p['TProv_Name'])?></div><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($p['TProv_Email'])?></div></div>
            <div style="margin-left:auto;display:flex;gap:6px">
              <button class="ab ab-view" onclick="openViewRequest(<?=htmlspecialchars(json_encode($p),ENT_QUOTES)?>)"><i class="fa-solid fa-eye"></i></button>
              <a href="admin_view.php?approve=<?=$p['TProv_Id']?>" class="ab ab-approve" onclick="return confirm('Approve <?=htmlspecialchars($p['TProv_Name'])?>?')"><i class="fa-solid fa-check"></i></a>
              <a href="admin_view.php?reject=<?=$p['TProv_Id']?>"  class="ab ab-reject"  onclick="return confirm('Reject?')"><i class="fa-solid fa-xmark"></i></a>
            </div>
          </div>
          <?php endforeach;endif; ?>
        </div>
      </div>
    </div>

    <div class="tbl-card">
      <div class="tbl-head"><h3>📋 Recent Bookings</h3><a href="admin_view.php?view=bookings" style="font-size:12px;font-weight:700;color:var(--sk);text-decoration:none">View all →</a></div>
      <table>
        <thead><tr><th>Ref</th><th>Traveller</th><th>Route</th><th>Airline</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>
          <?php
          $smap=['Confirmed'=>'p-conf','Cancelled'=>'p-canc','Pending'=>'p-pend'];
          $rres=$conn->query("SELECT b.Book_Ref,b.Book_Status,u.User_FName,u.User_LName,f.Flght_DepAir,f.Flght_ArrAir,tp.TProv_Name,p.Pymt_AmountPaid FROM Booking b JOIN User u ON b.User_Id=u.User_Id JOIN Payment p ON b.Pymt_Id=p.Pymt_Id JOIN travel_provider tp ON b.TProv_Id=tp.TProv_Id JOIN Flight f ON f.TProv_Id=b.TProv_Id GROUP BY b.Book_Id ORDER BY b.Book_Id DESC LIMIT 8");
          if($rres&&$rres->num_rows>0):while($rb=$rres->fetch_assoc()): ?>
          <tr>
            <td><span style="font-weight:800;color:var(--sk);font-size:12px"><?=htmlspecialchars($rb['Book_Ref'])?></span></td>
            <td style="font-weight:600"><?=htmlspecialchars($rb['User_FName'].' '.$rb['User_LName'])?></td>
            <td><b><?=$rb['Flght_DepAir']?></b> <span style="color:var(--sk)">→</span> <b><?=$rb['Flght_ArrAir']?></b></td>
            <td style="color:#64748b;font-size:12px"><?=htmlspecialchars($rb['TProv_Name'])?></td>
            <td style="font-weight:800;color:var(--sk)">₱<?=number_format($rb['Pymt_AmountPaid'])?></td>
            <td><span class="pill <?=$smap[$rb['Book_Status']]??'p-pend'?>"><?=$rb['Book_Status']?></span></td>
          </tr>
          <?php endwhile;else: ?>
          <tr><td colspan="6" class="empty-row">No bookings yet</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- ════ PROVIDER REQUESTS ════ -->
    <?php elseif($view==='requests'): ?>

    <!-- Stats strip -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:22px">
      <div class="kpi" style="cursor:default">
        <div class="kpi-top"><div class="kpi-icon" style="background:#fef3c7">⏳</div><span class="kpi-badge badge-warn">Needs action</span></div>
        <div class="kpi-lbl">Pending Applications</div>
        <div class="kpi-val" style="color:#f59e0b"><?=$pending_prov?></div>
        <div class="kpi-sub">Awaiting your review</div>
      </div>
      <div class="kpi" style="cursor:default">
        <div class="kpi-top"><div class="kpi-icon" style="background:#d1fae5">✅</div><span class="kpi-badge badge-up">Active</span></div>
        <div class="kpi-lbl">Approved Providers</div>
        <div class="kpi-val" style="color:#10b981"><?=$active_prov?></div>
        <div class="kpi-sub">Currently active on platform</div>
      </div>
      <div class="kpi" style="cursor:default">
        <div class="kpi-top"><div class="kpi-icon" style="background:#fee2e2">❌</div></div>
        <div class="kpi-lbl">Rejected / Inactive</div>
        <div class="kpi-val" style="color:#ef4444"><?=$conn->query("SELECT COUNT(*) c FROM travel_provider WHERE TProv_Status='inactive'")->fetch_assoc()['c']?></div>
        <div class="kpi-sub">Suspended or rejected</div>
      </div>
    </div>

    <?php if($pending_prov > 0): ?>
    <div class="alert-banner" style="margin-bottom:20px">
      <div style="font-size:26px">🔔</div>
      <div><div style="font-size:14px;font-weight:800;color:#92400e"><?=$pending_prov?> Application<?=$pending_prov>1?'s':''?> need your attention</div><div style="font-size:12px;color:#78350f;margin-top:2px">Review, approve or reject each provider application below.</div></div>
    </div>
    <?php endif; ?>

    <div class="tbl-card">
      <div class="tbl-head">
        <h3>⏳ Provider Applications <span class="pill p-pending-pill" style="margin-left:8px"><?=$pending_prov?> Awaiting Action</span></h3>
        <button class="btn-add" onclick="openCreateProvider()"><i class="fa-solid fa-plus"></i> Add Provider Directly</button>
      </div>
      <table>
        <thead>
          <tr>
            <th>Applicant</th>
            <th>Country</th>
            <th>Phone</th>
            <th>Applied</th>
            <th>Status</th>
            <th style="text-align:center">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $all_requests = [];
          $rreq = $conn->query("SELECT * FROM travel_provider WHERE TProv_Status='pending' OR TProv_Status IS NULL ORDER BY TProv_Id DESC");
          if ($rreq) while ($r = $rreq->fetch_assoc()) $all_requests[] = $r;
          $req_colors=[['#fce7f3','#be185d'],['#e0f2fe','#0369a1'],['#d1fae5','#065f46'],['#ede9fe','#7c3aed'],['#fef3c7','#92400e']];
          if(empty($all_requests)): ?>
          <tr><td colspan="6" class="empty-row">
            <div style="font-size:48px;margin-bottom:14px">🎉</div>
            <div style="font-size:16px;font-weight:700;color:var(--dark)">All caught up!</div>
            <div style="font-size:13px;color:#94a3b8;margin-top:6px">No pending provider applications at this time.</div>
          </td></tr>
          <?php else: foreach($all_requests as $ri => $req):
            [$bg,$fc]=$req_colors[$ri%count($req_colors)];
            $ini=strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$req['TProv_Name']),0,2)))); ?>
          <tr style="background:#fffbeb">
            <td>
              <div style="display:flex;align-items:center;gap:12px">
                <div style="width:42px;height:42px;border-radius:12px;background:<?=$bg?>;color:<?=$fc?>;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px;flex-shrink:0"><?=$ini?></div>
                <div>
                  <div style="font-weight:700;font-size:14px"><?=htmlspecialchars($req['TProv_Name'])?></div>
                  <div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($req['TProv_Email'])?></div>
                  <div style="font-size:10px;color:#be185d;font-weight:700;margin-top:2px">✈️ Airline</div>
                </div>
              </div>
            </td>
            <td style="font-size:12px;color:#64748b"><?=htmlspecialchars($req['TProv_Country']??'—')?></td>
            <td style="font-size:12px;color:#64748b"><?=htmlspecialchars($req['TProv_Phone']??'—')?></td>
            <td style="font-size:12px;color:#64748b">
              <?php if($req['TProv_Status']==='pending'): ?>
              <span style="background:#fef3c7;color:#92400e;padding:2px 8px;border-radius:20px;font-size:10px;font-weight:700">⏳ Pending</span>
              <?php else: ?>
              <span style="background:#fee2e2;color:#991b1b;padding:2px 8px;border-radius:20px;font-size:10px;font-weight:700">❌ Rejected</span>
              <?php endif; ?>
            </td>
            <td><?php if($req['TProv_Status']==='pending'): ?><span class="pill p-pending-pill">Awaiting Review</span><?php else: ?><span class="pill p-inactive">Rejected</span><?php endif; ?></td>
            <td style="text-align:center;white-space:nowrap">
              <!-- VIEW -->
              <button class="ab ab-view" onclick="openViewRequest(<?=htmlspecialchars(json_encode($req),ENT_QUOTES)?>)">
                <i class="fa-solid fa-eye"></i> View
              </button>
              <?php if($req['TProv_Status']==='pending'): ?>
              <!-- APPROVE -->
              <a href="admin_view.php?approve=<?=$req['TProv_Id']?>" class="ab ab-approve"
                onclick="return confirm('Approve <?=htmlspecialchars($req['TProv_Name'])?>? They will get full portal access.')">
                <i class="fa-solid fa-check"></i> Approve
              </a>
              <!-- REJECT -->
              <a href="admin_view.php?reject=<?=$req['TProv_Id']?>" class="ab ab-reject"
                onclick="return confirm('Reject <?=htmlspecialchars($req['TProv_Name'])?>?')">
                <i class="fa-solid fa-xmark"></i> Reject
              </a>
              <?php else: ?>
              <!-- RE-APPROVE rejected ones -->
              <a href="admin_view.php?approve=<?=$req['TProv_Id']?>" class="ab ab-approve"
                onclick="return confirm('Re-approve and activate <?=htmlspecialchars($req['TProv_Name'])?>?')">
                <i class="fa-solid fa-rotate-right"></i> Re-approve
              </a>
              <?php endif; ?>
              <!-- DELETE -->
              <button class="ab ab-del" onclick="confirmDeleteProv(<?=$req['TProv_Id']?>,'<?=htmlspecialchars($req['TProv_Name'])?>')">
                <i class="fa-solid fa-trash"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <?php if(!empty($all_requests)): ?>
      <div style="padding:10px 16px;border-top:1px solid #fdf2f8;font-size:12px;color:#64748b;background:var(--sk-lighter)">
        <?=count($all_requests)?> pending application<?=count($all_requests)!=1?'s':''?>
      </div>
      <?php endif; ?>
    </div>

    <!-- ════ PROVIDERS ════ -->
    <?php elseif($view==='providers'): ?>
    <div class="filter-bar">
      <div class="sw"><i class="fa-solid fa-magnifying-glass"></i>
        <form method="GET" id="psrch" style="display:contents">
          <input type="hidden" name="view" value="providers">
          <input type="text" name="psearch" class="si" placeholder="Search provider name or email..." value="<?=htmlspecialchars($prov_search)?>">
          <?php if($prov_filter): ?><input type="hidden" name="pfilter" value="<?=htmlspecialchars($prov_filter)?>"><?php endif; ?>
        </form>
      </div>
      <button class="btn-srch" onclick="document.getElementById('psrch').submit()"><i class="fa-solid fa-magnifying-glass"></i></button>
      <a href="admin_view.php?view=providers" class="fpill <?=!$prov_filter?'on':''?>">All</a>
      <a href="admin_view.php?view=providers&pfilter=active"   class="fpill <?=$prov_filter==='active'?'on':''?>">Active</a>
      <a href="admin_view.php?view=providers&pfilter=pending"  class="fpill <?=$prov_filter==='pending'?'on':''?>">Pending <?php if($pending_prov>0): ?><span style="background:#f59e0b;color:#fff;border-radius:20px;padding:0 6px;font-size:10px;margin-left:2px"><?=$pending_prov?></span><?php endif; ?></a>
      <a href="admin_view.php?view=providers&pfilter=inactive" class="fpill <?=$prov_filter==='inactive'?'on':''?>">Inactive</a>
      <?php if($prov_search||$prov_filter): ?><a href="admin_view.php?view=providers" class="fpill">✕ Clear</a><?php endif; ?>
      <span style="font-size:12px;color:#64748b"><strong><?=count($providers)?></strong> records</span>
    </div>

    <div class="tbl-card">
      <div class="tbl-head">
        <h3>Travel Provider Accounts</h3>
        <button class="btn-add" onclick="openCreateProvider()"><i class="fa-solid fa-plus"></i> Add Provider</button>
      </div>
      <table>
        <thead><tr><th>Provider</th><th>Admin</th><th>Type</th><th>Country</th><th>Flights</th><th>Bookings</th><th>Revenue</th><th>Status</th><th>Portal</th><th style="text-align:center">Actions</th></tr></thead>
        <tbody>
          <?php if(empty($providers)): ?>
          <tr><td colspan="9" class="empty-row"><div style="font-size:40px;margin-bottom:10px">✈️</div><div style="font-weight:700">No providers found</div></td></tr>
          <?php else:
          $prov_colors=[['#fce7f3','#be185d'],['#e0f2fe','#0369a1'],['#d1fae5','#065f46'],['#ede9fe','#7c3aed'],['#fef3c7','#92400e'],['#fee2e2','#991b1b']];
          foreach($providers as $i=>$p):[$bg,$fc]=$prov_colors[$i%count($prov_colors)];
          $ini=strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$p['TProv_Name']),0,2)))); ?>
          <tr <?=$p['TProv_Status']==='pending'?'style="background:#fffbeb"':''?>>
            <td>
              <div style="display:flex;align-items:center;gap:11px">
                <div style="width:40px;height:40px;border-radius:10px;background:<?=$bg?>;color:<?=$fc?>;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:12px;flex-shrink:0"><?=$ini?></div>
                <div><div style="font-weight:700"><?=htmlspecialchars($p['TProv_Name'])?></div><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($p['TProv_Email'])?></div></div>
              </div>
            </td>
            <td>
              <?php if(!empty($p['TProv_AdminName'])): ?>
              <div style="display:flex;align-items:center;gap:8px">
                <div style="width:30px;height:30px;border-radius:50%;background:var(--sk-light);color:var(--sk);display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800;flex-shrink:0"><?=strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$p['TProv_AdminName']),0,2))))?></div>
                <div><div style="font-weight:700;font-size:12px"><?=htmlspecialchars($p['TProv_AdminName'])?></div><div style="font-size:10px;color:#94a3b8">Provider Admin</div></div>
              </div>
              <?php else: ?>
              <span style="font-size:11px;color:#94a3b8;font-style:italic">Not assigned</span>
              <?php endif; ?>
            </td>
            <td><span class="pill p-type"><?=htmlspecialchars($p['TProv_Type']??'Airline')?></span></td>
            <td style="font-size:12px;color:#64748b"><?=htmlspecialchars($p['TProv_Country']??'—')?></td>            <td style="font-weight:700;color:#0ea5e9"><?=$p['flight_count']?></td>
            <td style="font-weight:700;color:#8b5cf6"><?=$p['booking_count']?></td>
            <td style="font-weight:800;color:#10b981">₱<?=number_format($p['total_revenue'])?></td>
            <td><span class="pill <?=$p['TProv_Status']==='active'?'p-active':($p['TProv_Status']==='pending'?'p-pending-pill':'p-inactive')?>"><?=ucfirst($p['TProv_Status'])?></span></td>
            <td><?php if($p['TProv_Status']==='active'): ?><span style="font-size:11px;font-weight:700;color:#10b981"><i class="fa-solid fa-circle-check"></i> Full Access</span><?php elseif($p['TProv_Status']==='pending'): ?><span style="font-size:11px;font-weight:700;color:#f59e0b">⏳ Pending</span><?php else: ?><span style="font-size:11px;font-weight:700;color:#ef4444"><i class="fa-solid fa-ban"></i> Blocked</span><?php endif; ?></td>
            <td style="text-align:center;white-space:nowrap">
              <?php if($p['TProv_Status']==='pending'): ?>
              <a href="admin_view.php?approve=<?=$p['TProv_Id']?>" class="ab ab-approve" onclick="return confirm('Approve?')"><i class="fa-solid fa-check"></i></a>
              <a href="admin_view.php?reject=<?=$p['TProv_Id']?>"  class="ab ab-reject"  onclick="return confirm('Reject?')"><i class="fa-solid fa-xmark"></i></a>
              <?php else: ?>
              <button class="ab ab-edit"   onclick="openEditProvider(<?=htmlspecialchars(json_encode($p),ENT_QUOTES)?>)"><i class="fa-solid fa-pen"></i> Edit</button>
              <button class="ab ab-toggle" onclick="confirmToggleProv(<?=$p['TProv_Id']?>,'<?=htmlspecialchars($p['TProv_Name'])?>', '<?=$p['TProv_Status']?>')"><i class="fa-solid fa-power-off"></i> <?=$p['TProv_Status']==='active'?'Suspend':'Activate'?></button>
              <button class="ab ab-del"    onclick="confirmDeleteProv(<?=$p['TProv_Id']?>,'<?=htmlspecialchars($p['TProv_Name'])?>')"><i class="fa-solid fa-trash"></i></button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach;endif; ?>
        </tbody>
      </table>
      <?php if(!empty($providers)): ?>
      <div style="padding:10px 16px;border-top:1px solid #fdf2f8;font-size:12px;color:#64748b;display:flex;justify-content:space-between;background:var(--sk-lighter)">
        <span><?=count($providers)?> records</span>
        <span>Total Revenue: <strong style="color:#10b981">₱<?=number_format(array_sum(array_column($providers,'total_revenue')))?></strong></span>
      </div>
      <?php endif; ?>
    </div>

    <!-- ════ BOOKINGS ════ -->
    <?php elseif($view==='bookings'): ?>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px">
      <?php foreach([['Total',$total_bookings,'#0f172a'],['Confirmed',$conf,'#10b981'],['Pending',$pend,'#f59e0b'],['Cancelled',$canc,'#ef4444']] as [$l,$v,$c]): ?>
      <a href="admin_view.php?view=bookings<?=$l!=='Total'?'&status='.$l:''?>" class="kpi" style="<?=$filter_status===$l||($l==='Total'&&!$filter_status)?'border-color:var(--sk);background:var(--sk-lighter)':''?>">
        <div class="kpi-lbl"><?=$l?></div><div class="kpi-val" style="color:<?=$c?>"><?=$v?></div>
      </a>
      <?php endforeach; ?>
    </div>
    <div class="filter-bar">
      <div class="sw"><i class="fa-solid fa-magnifying-glass"></i>
        <form method="GET" id="bsrch" style="display:contents">
          <input type="hidden" name="view" value="bookings">
          <?php if($filter_status): ?><input type="hidden" name="status" value="<?=htmlspecialchars($filter_status)?>"><?php endif; ?>
          <input type="text" name="search" class="si" placeholder="Search ref, user, airline..." value="<?=htmlspecialchars($filter_search)?>">
        </form>
      </div>
      <button class="btn-srch" onclick="document.getElementById('bsrch').submit()"><i class="fa-solid fa-magnifying-glass"></i></button>
      <select onchange="location.href='admin_view.php?view=bookings&sort_by='+this.value+'<?=$filter_status?'&status='.urlencode($filter_status):''?>'" style="background:var(--sk-lighter);border:1.5px solid var(--sk-pink2);border-radius:8px;padding:8px 10px;font-size:12px;outline:none;font-family:inherit;cursor:pointer">
        <option value="date_desc" <?=$sort_by==='date_desc'?'selected':''?>>📅 Newest</option>
        <option value="date_asc"  <?=$sort_by==='date_asc'?'selected':''?>>📅 Oldest</option>
        <option value="amount_desc" <?=$sort_by==='amount_desc'?'selected':''?>>💰 Highest</option>
        <option value="az" <?=$sort_by==='az'?'selected':''?>>🔤 A→Z</option>
      </select>
      <?php if($filter_search||$filter_status): ?><a href="admin_view.php?view=bookings" class="fpill">✕ Clear</a><?php endif; ?>
      <span style="font-size:12px;color:#64748b"><strong><?=count($bookings)?></strong> records</span>
    </div>
    <div class="tbl-card">
      <div class="tbl-head"><h3>All Bookings</h3><span style="font-size:12px;color:#64748b"><?=count($bookings)?> records</span></div>
      <table>
        <thead><tr><th>Ref</th><th>Traveller</th><th>Flight</th><th>Route</th><th>Airline</th><th>Date</th><th>Amount</th><th>Status</th><th style="text-align:center">Actions</th></tr></thead>
        <tbody>
          <?php $smap=['Confirmed'=>'p-conf','Cancelled'=>'p-canc','Pending'=>'p-pend'];
          if(empty($bookings)): ?>
          <tr><td colspan="9" class="empty-row">No bookings found</td></tr>
          <?php else:foreach($bookings as $b):$dep=new DateTime($b['Flght_DepTime']);$is_canc=$b['Book_Status']==='Cancelled'; ?>
          <tr>
            <td><span style="font-weight:800;color:var(--sk);font-size:12px"><?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?></span></td>
            <td><div style="font-weight:700"><?=htmlspecialchars($b['User_FName'].' '.$b['User_LName'])?></div><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($b['User_Email'])?></div></td>
            <td style="font-weight:700;color:#0ea5e9"><?=htmlspecialchars($b['Flght_No'])?></td>
            <td><b><?=$b['Flght_DepAir']?></b> <span style="color:var(--sk)">→</span> <b><?=$b['Flght_ArrAir']?></b></td>
            <td style="font-size:12px;color:#64748b"><?=htmlspecialchars($b['TProv_Name'])?></td>
            <td style="font-size:12px"><?=$dep->format('M j, Y')?><br><span style="color:#94a3b8"><?=$dep->format('H:i')?></span></td>
            <td style="font-weight:800;color:var(--sk)">₱<?=number_format($b['Pymt_AmountPaid'])?></td>
            <td><span class="pill <?=$smap[$b['Book_Status']]??'p-pend'?>"><?=$b['Book_Status']?></span></td>
            <td style="text-align:center;white-space:nowrap">
              <?php if(!$is_canc): ?>
              <button class="ab ab-edit" onclick="openEditBooking(<?=htmlspecialchars(json_encode($b),ENT_QUOTES)?>,'<?=$dep->format('M j Y')?>')"><i class="fa-solid fa-pen"></i> Edit</button>
              <?php else: ?><span style="font-size:11px;color:#94a3b8"><i class="fa-solid fa-lock"></i> Locked</span><?php endif; ?>
              <a href="admin_view.php?delete_book=<?=$b['Book_Id']?>&view=bookings" class="ab ab-del" onclick="return confirm('Delete booking <?=htmlspecialchars($b['Book_Ref']??'')?>? This cannot be undone.')"><i class="fa-solid fa-trash"></i></a>
            </td>
          </tr>
          <?php endforeach;endif; ?>
        </tbody>
      </table>
      <?php if(!empty($bookings)): ?>
      <div style="padding:10px 16px;border-top:1px solid #fdf2f8;font-size:12px;color:#64748b;display:flex;justify-content:space-between;background:var(--sk-lighter)">
        <span><?=count($bookings)?> records</span>
        <span>Subtotal: <strong style="color:var(--sk)">₱<?=number_format(array_sum(array_column($bookings,'Pymt_AmountPaid')))?></strong></span>
      </div>
      <?php endif; ?>
    </div>

    <!-- ════ USERS ════ -->
    <?php elseif($view==='users'): ?>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:20px">
      <div class="kpi" style="cursor:default"><div class="kpi-lbl">Total Users</div><div class="kpi-val"><?=$total_users?></div></div>
      <div class="kpi" style="cursor:default"><div class="kpi-lbl">Total Bookings</div><div class="kpi-val" style="color:#0ea5e9"><?=$total_bookings?></div></div>
      <div class="kpi" style="cursor:default"><div class="kpi-lbl">Total Revenue</div><div class="kpi-val" style="color:var(--sk);font-size:20px">₱<?=number_format($rev)?></div></div>
    </div>
    <div class="tbl-card">
      <div class="tbl-head"><h3>👥 Registered Users</h3><span style="font-size:12px;color:#64748b"><?=count($users)?> users</span></div>
      <table>
        <thead><tr><th>User</th><th>Email</th><th>Bookings</th><th>Total Spent</th><th>Status</th><th style="text-align:center">Actions</th></tr></thead>
        <tbody>
          <?php if(empty($users)): ?>
          <tr><td colspan="6" class="empty-row">No users yet</td></tr>
          <?php else:$uc=['#fce7f3','#e0f2fe','#d1fae5','#ede9fe','#fef3c7'];
          foreach($users as $i=>$u):$bg=$uc[$i%5];$ini=strtoupper(substr($u['User_FName'],0,1).substr($u['User_LName']??'',0,1));$ustatus=$u['User_Status']??'active'; ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:10px">
                <div style="width:36px;height:36px;border-radius:10px;background:<?=$bg?>;color:#be185d;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:12px;flex-shrink:0"><?=$ini?></div>
                <div><div style="font-weight:700"><?=htmlspecialchars($u['User_FName'].' '.$u['User_LName'])?></div><div style="font-size:11px;color:#94a3b8">ID: <?=$u['User_Id']?></div></div>
              </div>
            </td>
            <td style="font-size:12px;color:#64748b"><?=htmlspecialchars($u['User_Email'])?></td>
            <td style="font-weight:700;color:#8b5cf6"><?=$u['booking_count']?></td>
            <td style="font-weight:700;color:#10b981">₱<?=number_format($u['total_spent'])?></td>
            <td><span class="pill <?=$ustatus==='active'?'p-active':'p-inactive'?>"><?=ucfirst($ustatus)?></span></td>
            <td style="text-align:center;white-space:nowrap">
              <button class="ab ab-edit"   onclick="openEditUser(<?=htmlspecialchars(json_encode($u),ENT_QUOTES)?>)"><i class="fa-solid fa-pen"></i> Edit</button>
              <a     class="ab ab-toggle"  href="admin_view.php?toggle_user=<?=$u['User_Id']?>&view=users" onclick="return confirm('Toggle status for <?=htmlspecialchars($u['User_FName'])?>?')"><i class="fa-solid fa-power-off"></i> <?=$ustatus==='active'?'Suspend':'Activate'?></a>
              <button class="ab ab-del"    onclick="confirmDeleteUser(<?=$u['User_Id']?>,'<?=htmlspecialchars($u['User_FName'].' '.$u['User_LName'])?>')"><i class="fa-solid fa-trash"></i></button>
            </td>
          </tr>
          <?php endforeach;endif; ?>
        </tbody>
      </table>
    </div>

    <!-- ════ ANALYTICS ════ -->
    <?php elseif($view==='insights'): ?>
    <div class="analytics-grid">
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px">
          <div><div style="font-size:14px;font-weight:800;color:var(--dark)"><span id="chart-title">Monthly</span> Revenue & Bookings</div><div style="font-size:12px;color:#94a3b8">Platform-wide performance</div></div>
          <div style="display:flex;gap:6px"><button class="t-btn on" id="btn-m" onclick="switchChart('monthly')">Monthly</button><button class="t-btn" id="btn-y" onclick="switchChart('yearly')">Yearly</button></div>
        </div>
        <canvas id="mainChart" height="110"></canvas>
      </div>
      <div class="card">
        <div style="font-size:14px;font-weight:800;color:var(--dark);margin-bottom:3px">✈️ Top Airlines</div>
        <div style="font-size:12px;color:#94a3b8;margin-bottom:16px">By confirmed bookings</div>
        <?php if($top_airlines&&$top_airlines->num_rows>0):while($a=$top_airlines->fetch_assoc()): ?>
        <div style="margin-bottom:14px">
          <div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600;margin-bottom:5px"><span><?=htmlspecialchars($a['TProv_Name'])?></span><span style="color:var(--sk)"><?=$a['cnt']?> bookings</span></div>
          <div style="background:var(--sk-light);border-radius:20px;height:6px;overflow:hidden"><div style="background:var(--sk);height:100%;border-radius:20px;width:<?=$total_bookings>0?min(100,round($a['cnt']/$total_bookings*100)):0?>%"></div></div>
          <div style="font-size:11px;color:#64748b;margin-top:2px">₱<?=number_format($a['rev'])?> revenue</div>
        </div>
        <?php endwhile;else: ?><p style="color:#94a3b8;font-size:13px">No data yet</p><?php endif; ?>
      </div>
    </div>

    <!-- ════ MONITOR ════ -->
    <?php elseif($view==='monitor'): ?>
    <div class="monitor-grid">
      <?php $items=[['Platform','✅ Online','#10b981',100],['Database','✅ Connected','#10b981',100],['Flights',$active_flights.'/'.$total_flights,'#0ea5e9',$total_flights>0?round($active_flights/$total_flights*100):0],['Pending Bookings',$pend.' awaiting','#f59e0b',$total_bookings>0?round($pend/$total_bookings*100):0],['Active Providers',$active_prov.' active','var(--sk)',$total_prov>0?round($active_prov/$total_prov*100):0],['Pending Requests',$pending_prov.' waiting','#f59e0b',100]];
      foreach($items as [$l,$v,$c,$pct]): ?>
      <div class="monitor-item"><div class="monitor-val" style="color:<?=$c?>"><?=$v?></div><div class="monitor-lbl"><?=$l?></div><div class="health-bar"><div class="health-fill" style="width:<?=$pct?>%;background:<?=$c?>"></div></div></div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div><!-- /content -->
</div><!-- /main -->

<!-- ════════════════════════════════════════
     MODALS
════════════════════════════════════════ -->

<!-- CREATE PROVIDER -->
<div class="modal-bg" id="create-modal">
  <div class="modal-box">
    <div class="mhero pink">
      <button class="mclose" onclick="closeModal('create-modal')">✕</button>
      <div style="display:flex;align-items:center;gap:14px">
        <div style="width:50px;height:50px;background:rgba(255,255,255,.2);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:26px;flex-shrink:0">✈️</div>
        <div>
          <div class="mtitle">Add Travel Provider</div>
          <div class="msub">Create airline account and assign a Provider Administrator</div>
        </div>
      </div>
      <!-- Steps -->
      <div style="display:flex;align-items:center;gap:0;margin-top:18px">
        <div style="display:flex;align-items:center;gap:6px"><div style="width:22px;height:22px;border-radius:50%;background:#fff;color:var(--sk);font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center">1</div><span style="font-size:11px;font-weight:700;color:rgba(255,255,255,.9)">Company</span></div>
        <div style="flex:1;height:1px;background:rgba(255,255,255,.3);margin:0 8px"></div>
        <div style="display:flex;align-items:center;gap:6px"><div style="width:22px;height:22px;border-radius:50%;background:rgba(255,255,255,.25);color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center">2</div><span style="font-size:11px;font-weight:700;color:rgba(255,255,255,.65)">Admin Account</span></div>
        <div style="flex:1;height:1px;background:rgba(255,255,255,.3);margin:0 8px"></div>
        <div style="display:flex;align-items:center;gap:6px"><div style="width:22px;height:22px;border-radius:50%;background:rgba(255,255,255,.25);color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center">3</div><span style="font-size:11px;font-weight:700;color:rgba(255,255,255,.65)">Access</span></div>
      </div>
    </div>
    <div class="mbody">
      <form method="POST" action="admin_view.php?view=providers">
        <input type="hidden" name="action" value="create_provider">

        <!-- STEP 1: Company -->
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px">
          <div style="width:26px;height:26px;border-radius:8px;background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0">1</div>
          <div><div style="font-size:13px;font-weight:800;color:var(--dark)">Airline / Company Details</div><div style="font-size:11px;color:#94a3b8">Information about the travel provider organization</div></div>
        </div>
        <div class="fgrid2" style="margin-bottom:16px">
          <div class="fgm full"><label>Company / Airline Name <span style="color:var(--sk)">*</span></label><input type="text" name="name" id="cp-company" placeholder="e.g. Philippine Airlines" required oninput="updateAdminCard()"></div>
          <div class="fgm"><label>Type</label><input type="text" name="type" value="Airline" readonly style="background:#fdf2f8;color:#be185d;font-weight:700;cursor:not-allowed"></div>
          <div class="fgm"><label>Country</label><input type="text" name="country" placeholder="Philippines"></div>
          <div class="fgm"><label>Business Phone</label><input type="text" name="phone" placeholder="+63 2 8888 1111"></div>
        </div>

        <hr style="border:none;border-top:1.5px solid var(--sk-light);margin:16px 0">

        <!-- STEP 2: Admin Account -->
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px">
          <div style="width:26px;height:26px;border-radius:8px;background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0">2</div>
          <div><div style="font-size:13px;font-weight:800;color:var(--dark)">Assign Provider Administrator</div><div style="font-size:11px;color:#94a3b8">The person who will manage this airline on Wego</div></div>
        </div>

        <!-- Admin identity preview card -->
        <div style="background:linear-gradient(135deg,#1a0208,#3d0818);border-radius:12px;padding:14px 16px;margin-bottom:14px;display:flex;align-items:center;gap:14px;border:1px solid rgba(225,29,72,.2)">
          <div style="width:46px;height:46px;border-radius:13px;background:linear-gradient(135deg,var(--sk),var(--sk-deeper));display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:900;color:#fff;flex-shrink:0" id="cp-avatar">👤</div>
          <div style="flex:1;min-width:0">
            <div style="font-size:13px;font-weight:700;color:#fff" id="cp-preview-name">Admin Name</div>
            <div style="font-size:10px;font-weight:700;color:#fda4af;letter-spacing:.06em;margin-top:2px">TRAVEL PROVIDER ADMIN</div>
            <div style="font-size:11px;color:#6b5b75;margin-top:2px" id="cp-preview-airline">Airline: —</div>
          </div>
          <div style="text-align:right;flex-shrink:0">
            <div style="font-size:10px;color:#6b5b75">Login Email</div>
            <div style="font-size:11px;font-weight:700;color:#8b7a95" id="cp-preview-email">—</div>
          </div>
        </div>

        <div class="fgrid2" style="margin-bottom:16px">
          <div class="fgm">
            <label>Admin First Name <span style="color:var(--sk)">*</span></label>
            <input type="text" name="admin_fname" id="cp-fname" placeholder="e.g. Juan" required oninput="updateAdminCard()">
          </div>
          <div class="fgm">
            <label>Admin Last Name <span style="color:var(--sk)">*</span></label>
            <input type="text" name="admin_lname" id="cp-lname" placeholder="e.g. Dela Cruz" required oninput="updateAdminCard()">
          </div>
          <div class="fgm">
            <label>Admin Login Email <span style="color:var(--sk)">*</span></label>
            <input type="email" name="email" id="cp-email" placeholder="juan@airline.com" required oninput="updateAdminCard()">
          </div>
          <div class="fgm">
            <label>Admin Password <span style="color:var(--sk)">*</span></label>
            <input type="password" name="pass" id="cp-pass" placeholder="Strong password" required oninput="pw('cp-pass','cp-bar','cp-lbl')">
            <div class="sbar"><div class="sfill" id="cp-bar"></div></div>
            <div class="slbl" id="cp-lbl"></div>
          </div>
        </div>

        <hr style="border:none;border-top:1.5px solid var(--sk-light);margin:16px 0">

        <!-- STEP 3: Access -->
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
          <div style="width:26px;height:26px;border-radius:8px;background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0">3</div>
          <div><div style="font-size:13px;font-weight:800;color:var(--dark)">Portal Access — Granted Automatically</div><div style="font-size:11px;color:#94a3b8">Admin can only manage their assigned airline</div></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:16px">
          <?php foreach(['✈️ Manage Own Flights','📋 View Own Bookings','💰 Set Flight Pricing','📊 Revenue Analytics','👥 View Passenger List','🗓️ Flight Schedules'] as $perm): ?>
          <div style="display:flex;align-items:center;gap:8px;background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:10px;padding:8px 12px;font-size:12px;font-weight:700;color:#15803d"><?=$perm?></div>
          <?php endforeach; ?>
        </div>

        <button type="submit" class="btn-submit pink">
          <i class="fa-solid fa-user-check"></i> Create Provider & Assign Admin Account
        </button>
      </form>
    </div>
  </div>
</div>

<!-- VIEW REQUEST MODAL -->
<div class="modal-bg" id="view-request-modal">
  <div class="modal-box sm" style="width:480px">
    <div class="mhero" style="background:linear-gradient(135deg,#f59e0b,#d97706);text-align:center;padding:28px 28px 22px">
      <button class="mclose" onclick="closeModal('view-request-modal')">✕</button>
      <div style="font-size:48px;margin-bottom:10px">⏳</div>
      <div class="mtitle" id="vr-name"></div>
      <div class="msub" id="vr-email"></div>
    </div>
    <div style="padding:0">
      <div style="display:grid;grid-template-columns:1fr 1fr">
        <div style="padding:15px 22px;border-right:1px solid #fce7f3;border-bottom:1px solid #fce7f3">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:5px">Type</div>
          <div style="font-size:14px;font-weight:700">✈️ Airline</div>
        </div>
        <div style="padding:15px 22px;border-bottom:1px solid #fce7f3">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:5px">Country</div>
          <div style="font-size:14px;font-weight:700" id="vr-country">—</div>
        </div>
        <div style="padding:15px 22px;border-right:1px solid #fce7f3;border-bottom:1px solid #fce7f3">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:5px">Phone</div>
          <div style="font-size:14px;font-weight:700" id="vr-phone">—</div>
        </div>
        <div style="padding:15px 22px;border-bottom:1px solid #fce7f3">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:5px">Status</div>
          <div><span class="pill p-pending-pill">Pending Approval</span></div>
        </div>
      </div>
      <div style="padding:16px 22px;border-bottom:1px solid #fce7f3;background:#fffbeb">
        <div style="font-size:12px;color:#92400e;font-weight:600;display:flex;align-items:center;gap:8px">
          <i class="fa-solid fa-circle-info"></i>
          This airline has applied to join Wego. Approve to grant them full portal access to manage flights and bookings.
        </div>
      </div>
      <div style="padding:18px 22px;display:flex;gap:10px;background:linear-gradient(135deg,#fff5f7,#fce7f3);border-radius:0 0 20px 20px">
        <a id="vr-approve-link" href="#" class="cbtn-yes" style="flex:1;background:#10b981;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px;padding:12px;border-radius:10px;font-weight:700;font-size:13px" onclick="return confirm('Approve this provider?')">
          <i class="fa-solid fa-check"></i> Approve
        </a>
        <a id="vr-reject-link" href="#" class="cbtn-yes" style="flex:1;background:#ef4444;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px;padding:12px;border-radius:10px;font-weight:700;font-size:13px" onclick="return confirm('Reject this application?')">
          <i class="fa-solid fa-xmark"></i> Reject
        </a>
        <button onclick="closeModal('view-request-modal')" class="cbtn-no" style="flex:0 0 auto;padding:12px 18px">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- EDIT PROVIDER -->
<div class="modal-bg" id="edit-prov-modal">
  <div class="modal-box">
    <div class="mhero blue">
      <button class="mclose" onclick="closeModal('edit-prov-modal')">✕</button>
      <div class="mtitle" id="ep-title">✏️ Edit Provider</div>
      <div class="msub" id="ep-sub"></div>
    </div>
    <div class="mbody">
      <form method="POST" action="admin_view.php?view=providers">
        <input type="hidden" name="action" value="edit_provider">
        <input type="hidden" name="prov_id" id="ep-id">
        <div class="msep">Company Details</div>
        <div class="fgrid2">
          <div class="fgm full"><label>Company Name *</label><input type="text" name="name" id="ep-name" required></div>
          <div class="fgm"><label>Type</label><input type="text" name="type" value="Airline" id="ep-type" readonly style="background:#fdf2f8;color:#be185d;font-weight:700;cursor:not-allowed"></div>
          <div class="fgm"><label>Country</label><input type="text" name="country" id="ep-country"></div>
          <div class="fgm"><label>Phone</label><input type="text" name="phone" id="ep-phone"></div>
        </div>
        <div class="msep">Login & Status</div>
        <div class="fgrid2">
          <div class="fgm"><label>Email *</label><input type="email" name="email" id="ep-email" required></div>
          <div class="fgm"><label>Account Status</label><select name="status" id="ep-status"><option value="active">Active — Full Access</option><option value="inactive">Inactive — Suspended</option><option value="pending">Pending — Awaiting Approval</option></select></div>
          <div class="fgm"><label>New Password</label><input type="password" name="pass" id="ep-pass" placeholder="Leave blank to keep current" oninput="pw('ep-pass','ep-bar','ep-lbl')"><div class="sbar"><div class="sfill" id="ep-bar"></div></div><div class="slbl" id="ep-lbl"></div></div>
          <div class="fgm"><label>Confirm Password</label><input type="password" id="ep-confirm" placeholder="Repeat new password"></div>
        </div>
        <div class="msep" style="color:#10b981;border-color:#d1fae5">👤 Provider Administrator</div>
        <div style="background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:12px;padding:12px 16px;margin-bottom:12px;font-size:12px;color:#15803d;display:flex;align-items:center;gap:8px">
          <i class="fa-solid fa-circle-info"></i>
          Update the name of the administrator managing this airline. Their login credentials are above.
        </div>
        <div class="fgrid2">
          <div class="fgm"><label>Admin First Name</label><input type="text" name="admin_fname" id="ep-admin-fname" placeholder="e.g. Juan"></div>
          <div class="fgm"><label>Admin Last Name</label><input type="text" name="admin_lname" id="ep-admin-lname" placeholder="e.g. Dela Cruz"></div>
        </div>
        <button type="submit" class="btn-submit blue"><i class="fa-solid fa-save"></i> Save Changes</button>
      </form>
    </div>
  </div>
</div>

<!-- DELETE PROVIDER CONFIRM -->
<div class="modal-bg" id="del-prov-modal">
  <div class="modal-box sm">
    <div class="mhero red"><button class="mclose" onclick="closeModal('del-prov-modal')">✕</button><div style="font-size:48px;margin-bottom:10px">🗑️</div><div class="mtitle">Delete Provider?</div><div class="msub">All flights, bookings & data will be removed</div></div>
    <div style="padding:24px 28px;text-align:center">
      <p style="font-size:14px;font-weight:700;color:#1a0208;margin-bottom:8px" id="del-prov-name"></p>
      <p style="font-size:13px;color:#64748b;margin-bottom:20px;line-height:1.7">This will permanently delete the provider and <strong style="color:#ef4444">all their flights, bookings, passengers and payments</strong> from the database.<br><span style="color:#ef4444;font-weight:700">This cannot be undone.</span></p>
      <div class="confirm-btns">
        <button onclick="closeModal('del-prov-modal')" class="cbtn-no">Cancel</button>
        <a id="del-prov-link" href="#" class="cbtn-yes" style="background:#ef4444;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px"><i class="fa-solid fa-trash"></i> Yes, Delete Permanently</a>
      </div>
    </div>
  </div>
</div>

<!-- TOGGLE PROVIDER CONFIRM -->
<div class="modal-bg" id="toggle-prov-modal">
  <div class="modal-box sm">
    <div class="mhero amber" style="text-align:center;padding:28px"><button class="mclose" onclick="closeModal('toggle-prov-modal')">✕</button><div style="font-size:44px;margin-bottom:8px" id="tprov-icon">⚡</div><div class="mtitle" id="tprov-title">Toggle Status</div><div class="msub" id="tprov-name"></div></div>
    <div style="padding:24px 28px;text-align:center">
      <p style="font-size:13px;color:#64748b;margin-bottom:20px;line-height:1.6" id="tprov-msg"></p>
      <div class="confirm-btns">
        <button onclick="closeModal('toggle-prov-modal')" class="cbtn-no">Cancel</button>
        <a id="tprov-link" href="#" class="cbtn-yes" style="text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px">Confirm</a>
      </div>
    </div>
  </div>
</div>

<!-- EDIT USER -->
<div class="modal-bg" id="edit-user-modal">
  <div class="modal-box">
    <div class="mhero purple">
      <button class="mclose" onclick="closeModal('edit-user-modal')">✕</button>
      <div class="mtitle" id="eu-title">✏️ Edit User</div>
      <div class="msub" id="eu-sub"></div>
    </div>
    <div class="mbody">
      <form method="POST" action="admin_view.php?view=users">
        <input type="hidden" name="action" value="edit_user">
        <input type="hidden" name="user_id" id="eu-id">
        <div class="msep">Personal Details</div>
        <div class="fgrid2">
          <div class="fgm"><label>First Name *</label><input type="text" name="fname" id="eu-fname" required></div>
          <div class="fgm"><label>Last Name *</label><input type="text" name="lname" id="eu-lname" required></div>
          <div class="fgm full"><label>Email *</label><input type="email" name="email" id="eu-email" required></div>
          <div class="fgm"><label>Phone</label><input type="text" name="phone" id="eu-phone"></div>
          <div class="fgm"><label>Country</label><input type="text" name="country" id="eu-country"></div>
          <div class="fgm"><label>Account Status</label><select name="status" id="eu-status"><option value="active">Active</option><option value="inactive">Suspended</option></select></div>
        </div>
        <div class="msep">Reset Password <span style="font-weight:400;color:#94a3b8">(leave blank to keep)</span></div>
        <div class="fgrid2">
          <div class="fgm"><label>New Password</label><input type="password" name="pass" id="eu-pass" placeholder="Leave blank to keep" oninput="pw('eu-pass','eu-bar','eu-lbl')"><div class="sbar"><div class="sfill" id="eu-bar"></div></div><div class="slbl" id="eu-lbl"></div></div>
          <div class="fgm"><label>Confirm Password</label><input type="password" id="eu-confirm" placeholder="Repeat"></div>
        </div>
        <button type="submit" class="btn-submit blue"><i class="fa-solid fa-save"></i> Save User Changes</button>
      </form>
    </div>
  </div>
</div>

<!-- DELETE USER CONFIRM -->
<div class="modal-bg" id="del-user-modal">
  <div class="modal-box sm">
    <div class="mhero red"><button class="mclose" onclick="closeModal('del-user-modal')">✕</button><div style="font-size:48px;margin-bottom:10px">🗑️</div><div class="mtitle">Delete User?</div><div class="msub">All bookings & data will be removed</div></div>
    <div style="padding:24px 28px;text-align:center">
      <p style="font-size:14px;font-weight:700;color:#1a0208;margin-bottom:8px" id="del-user-name"></p>
      <p style="font-size:13px;color:#64748b;margin-bottom:20px;line-height:1.7">This permanently deletes the user and <strong style="color:#ef4444">all their bookings, passengers and payments</strong>.<br><span style="color:#ef4444;font-weight:700">Cannot be undone.</span></p>
      <div class="confirm-btns">
        <button onclick="closeModal('del-user-modal')" class="cbtn-no">Cancel</button>
        <a id="del-user-link" href="#" class="cbtn-yes" style="background:#ef4444;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px"><i class="fa-solid fa-trash"></i> Yes, Delete</a>
      </div>
    </div>
  </div>
</div>

<!-- EDIT BOOKING -->
<div class="modal-bg" id="edit-booking-modal">
  <div class="modal-box sm">
    <div class="mhero" style="background:linear-gradient(135deg,#0f172a,#1e293b);padding:20px 24px">
      <button class="mclose" onclick="closeModal('edit-booking-modal')">✕</button>
      <div class="mtitle">✏️ Edit Booking</div>
      <div style="display:flex;align-items:center;justify-content:space-between;margin-top:14px">
        <div style="text-align:center"><div style="font-size:28px;font-weight:900;color:#fff" id="eb-dep-t"></div><div style="font-size:12px;font-weight:700;color:#94a3b8" id="eb-dep-a"></div></div>
        <div style="flex:1;text-align:center"><div style="font-size:11px;color:#475569;background:#1e293b;padding:3px 10px;border-radius:20px;display:inline-block" id="eb-dur"></div><div style="color:var(--sk);font-size:18px;margin-top:4px">✈</div></div>
        <div style="text-align:center"><div style="font-size:28px;font-weight:900;color:#fff" id="eb-arr-t"></div><div style="font-size:12px;font-weight:700;color:#94a3b8" id="eb-arr-a"></div></div>
      </div>
      <div style="font-size:12px;color:#64748b;margin-top:12px;display:flex;gap:16px" id="eb-meta"></div>
    </div>
    <div style="padding:20px 24px">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px">
        <div style="background:var(--sk-lighter);border-radius:10px;padding:12px;border:1px solid var(--sk-pink2)"><div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#94a3b8;margin-bottom:5px">Traveller</div><div style="font-weight:700;font-size:13px" id="eb-user"></div><div style="font-size:11px;color:#94a3b8" id="eb-email"></div></div>
        <div style="background:var(--sk-lighter);border-radius:10px;padding:12px;border:1px solid var(--sk-pink2)"><div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#94a3b8;margin-bottom:5px">Amount</div><div style="font-weight:900;font-size:20px;color:var(--sk)" id="eb-amount"></div><div style="font-size:11px;color:#94a3b8" id="eb-pay"></div></div>
      </div>
      <div style="border-top:1px solid var(--sk-light);padding-top:16px">
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#94a3b8;margin-bottom:10px">Update Status</div>
        <div id="eb-locked" style="display:none;background:#fef2f2;border:1.5px solid #fecaca;border-radius:10px;padding:14px;text-align:center;margin-bottom:12px"><div style="font-size:24px;margin-bottom:4px">🔒</div><div style="font-weight:700;font-size:13px;color:#991b1b">Cancelled bookings cannot be modified</div></div>
        <form method="POST" action="admin_view.php?view=bookings" id="eb-form">
          <input type="hidden" name="book_id" id="eb-bid">
          <div id="eb-status-opts">
            <div class="status-opt" onclick="pickStatus('Confirmed',this)"><input type="radio" name="status" value="Confirmed"> <span>✅</span><div style="font-size:12px;font-weight:700">Confirmed</div></div>
            <div class="status-opt" onclick="pickStatus('Pending',this)"><input type="radio" name="status" value="Pending"> <span>⏳</span><div style="font-size:12px;font-weight:700">Pending</div></div>
            <div class="status-opt" onclick="pickStatus('Cancelled',this)"><input type="radio" name="status" value="Cancelled"> <span>❌</span><div style="font-size:12px;font-weight:700">Cancelled</div></div>
          </div>
          <div style="display:flex;gap:8px;margin-top:16px">
            <button type="submit" id="eb-save" style="flex:1;background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:12px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit"><i class="fa-solid fa-save"></i> Save</button>
            <button type="button" onclick="closeModal('edit-booking-modal')" style="flex:1;background:var(--sk-lighter);color:#64748b;border:1.5px solid var(--sk-pink2);border-radius:10px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit">Close</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
// ── MODAL HELPERS ──────────────────────────────────────────────
function closeModal(id) { document.getElementById(id).classList.remove('show'); }
['create-modal','view-request-modal','edit-prov-modal','del-prov-modal','toggle-prov-modal',
 'edit-user-modal','del-user-modal','edit-booking-modal'].forEach(id => {
  document.getElementById(id)?.addEventListener('click', function(e) { if(e.target===this) closeModal(id); });
});

// ── LIVE ADMIN CARD PREVIEW ────────────────────────────────────
function updateAdminCard() {
  const fname   = document.getElementById('cp-fname')?.value   || '';
  const lname   = document.getElementById('cp-lname')?.value   || '';
  const email   = document.getElementById('cp-email')?.value   || '—';
  const company = document.getElementById('cp-company')?.value || '—';
  const fullName= [fname, lname].filter(Boolean).join(' ') || 'Admin Name';
  const words   = fullName.trim().split(' ').filter(Boolean);
  const initials= ((words[0]?.[0]||'')+(words[words.length-1]?.[0]||'')).toUpperCase() || '👤';
  const av = document.getElementById('cp-avatar');
  const pn = document.getElementById('cp-preview-name');
  const pe = document.getElementById('cp-preview-email');
  const pa = document.getElementById('cp-preview-airline');
  if(av) av.textContent = initials || '👤';
  if(pn) pn.textContent = fullName;
  if(pe) pe.textContent = email;
  if(pa) pa.textContent = 'Airline: ' + company;
}

// ── CREATE PROVIDER ────────────────────────────────────────────
function openCreateProvider() { document.getElementById('create-modal').classList.add('show'); }

// ── VIEW REQUEST ───────────────────────────────────────────────
function openViewRequest(p) {
  document.getElementById('vr-name').textContent    = p.TProv_Name;
  document.getElementById('vr-email').textContent   = p.TProv_Email;
  document.getElementById('vr-country').textContent = p.TProv_Country || '—';
  document.getElementById('vr-phone').textContent   = p.TProv_Phone   || '—';
  document.getElementById('vr-approve-link').href   = 'admin_view.php?approve=' + p.TProv_Id + '&view=requests';
  document.getElementById('vr-reject-link').href    = 'admin_view.php?reject='  + p.TProv_Id + '&view=requests';
  document.getElementById('view-request-modal').classList.add('show');
}

// ── EDIT PROVIDER ──────────────────────────────────────────────
function openEditProvider(p) {
  document.getElementById('ep-id').value      = p.TProv_Id;
  document.getElementById('ep-name').value    = p.TProv_Name;
  document.getElementById('ep-email').value   = p.TProv_Email;
  document.getElementById('ep-phone').value   = p.TProv_Phone  || '';
  document.getElementById('ep-country').value = p.TProv_Country|| '';
  document.getElementById('ep-title').textContent = '✏️ Edit: ' + p.TProv_Name;
  document.getElementById('ep-sub').textContent   = p.TProv_Email;
  document.getElementById('ep-pass').value    = '';
  document.getElementById('ep-confirm').value = '';
  document.getElementById('ep-bar').style.width = '0';
  document.getElementById('ep-lbl').textContent  = '';
  // Populate admin name fields
  const adminName = p.TProv_AdminName || '';
  const parts = adminName.split(' ');
  document.getElementById('ep-admin-fname').value = parts[0] || '';
  document.getElementById('ep-admin-lname').value = parts.slice(1).join(' ') || '';
  setSelect('ep-status', p.TProv_Status || 'active');
  document.getElementById('edit-prov-modal').classList.add('show');
}

// ── DELETE PROVIDER ────────────────────────────────────────────
function confirmDeleteProv(id, name) {
  document.getElementById('del-prov-name').textContent = name;
  document.getElementById('del-prov-link').href = 'admin_view.php?delete_prov=' + id + '&view=providers';
  document.getElementById('del-prov-modal').classList.add('show');
}

// ── TOGGLE PROVIDER ────────────────────────────────────────────
function confirmToggleProv(id, name, status) {
  const isActive = status === 'active';
  document.getElementById('tprov-icon').textContent  = isActive ? '⏸️' : '▶️';
  document.getElementById('tprov-title').textContent = isActive ? 'Suspend Provider?' : 'Activate Provider?';
  document.getElementById('tprov-name').textContent  = name;
  document.getElementById('tprov-msg').innerHTML     = isActive
    ? `<strong>${name}</strong> will be <strong style="color:#ef4444">suspended</strong>. Portal access disabled immediately.`
    : `<strong>${name}</strong> will be <strong style="color:#10b981">activated</strong>. Full portal access restored.`;
  const link = document.getElementById('tprov-link');
  link.href = 'admin_view.php?toggle_prov=' + id + '&view=providers';
  link.style.background = isActive ? '#ef4444' : '#10b981';
  link.textContent = isActive ? 'Yes, Suspend' : 'Yes, Activate';
  document.getElementById('toggle-prov-modal').classList.add('show');
}

// ── EDIT USER ──────────────────────────────────────────────────
function openEditUser(u) {
  document.getElementById('eu-id').value      = u.User_Id;
  document.getElementById('eu-fname').value   = u.User_FName;
  document.getElementById('eu-lname').value   = u.User_LName  || '';
  document.getElementById('eu-email').value   = u.User_Email;
  document.getElementById('eu-phone').value   = u.User_Phone  || '';
  document.getElementById('eu-country').value = u.User_Country|| '';
  document.getElementById('eu-title').textContent = '✏️ Edit: ' + u.User_FName + ' ' + (u.User_LName||'');
  document.getElementById('eu-sub').textContent   = u.User_Email;
  document.getElementById('eu-pass').value    = '';
  document.getElementById('eu-confirm').value = '';
  document.getElementById('eu-bar').style.width = '0';
  document.getElementById('eu-lbl').textContent  = '';
  setSelect('eu-status', u.User_Status || 'active');
  document.getElementById('edit-user-modal').classList.add('show');
}

// ── DELETE USER ────────────────────────────────────────────────
function confirmDeleteUser(id, name) {
  document.getElementById('del-user-name').textContent = name;
  document.getElementById('del-user-link').href = 'admin_view.php?delete_user=' + id;
  document.getElementById('del-user-modal').classList.add('show');
}

// ── EDIT BOOKING ───────────────────────────────────────────────
function openEditBooking(b, depFmt) {
  const t  = b.Flght_DepTime ? b.Flght_DepTime.substring(11,16) : depFmt;
  const at = b.Flght_ArrTime ? b.Flght_ArrTime.substring(11,16) : '';
  const m  = Math.round((new Date(b.Flght_ArrTime) - new Date(b.Flght_DepTime))/60000);
  document.getElementById('eb-dep-t').textContent = t;
  document.getElementById('eb-arr-t').textContent = at;
  document.getElementById('eb-dep-a').textContent = b.Flght_DepAir;
  document.getElementById('eb-arr-a').textContent = b.Flght_ArrAir;
  document.getElementById('eb-dur').textContent   = Math.floor(m/60)+'h '+(m%60)+'m';
  document.getElementById('eb-meta').innerHTML    = `<span>📅 ${depFmt}</span><span>✈ ${b.Flght_No}</span><span>🏢 ${b.TProv_Name}</span>`;
  document.getElementById('eb-user').textContent  = b.User_FName+' '+b.User_LName;
  document.getElementById('eb-email').textContent = b.User_Email;
  document.getElementById('eb-amount').textContent= '₱'+parseFloat(b.Pymt_AmountPaid).toLocaleString();
  document.getElementById('eb-pay').textContent   = b.Pymt_Method+' · '+b.Pymt_Status;
  document.getElementById('eb-bid').value         = b.Book_Id;
  const isCanc = b.Book_Status === 'Cancelled';
  document.getElementById('eb-locked').style.display      = isCanc ? 'block' : 'none';
  document.getElementById('eb-status-opts').style.display = isCanc ? 'none'  : 'block';
  document.getElementById('eb-save').style.display        = isCanc ? 'none'  : 'block';
  document.querySelectorAll('#eb-form .status-opt').forEach(o => { o.classList.remove('sel'); o.querySelector('input').checked=false; });
  document.querySelectorAll('#eb-form input[type=radio]').forEach(r => { if(r.value===b.Book_Status){r.checked=true;r.closest('.status-opt').classList.add('sel');} });
  document.getElementById('edit-booking-modal').classList.add('show');
}
function pickStatus(val, el) {
  el.closest('form').querySelectorAll('.status-opt').forEach(o=>o.classList.remove('sel'));
  el.classList.add('sel'); el.querySelector('input').checked=true;
}

// ── HELPERS ────────────────────────────────────────────────────
function setSelect(id, val) {
  const sel = document.getElementById(id);
  for (let i=0;i<sel.options.length;i++) if(sel.options[i].value===val){sel.selectedIndex=i;break;}
}
function pw(inputId, barId, labelId) {
  const val=document.getElementById(inputId).value; let s=0;
  if(val.length>=6) s++; if(val.length>=10) s++;
  if(/[A-Z]/.test(val)&&/[0-9]/.test(val)) s++; if(/[^A-Za-z0-9]/.test(val)) s++;
  const ls=[{w:'0%',c:'transparent',t:''},{w:'25%',c:'#ef4444',t:'Weak'},{w:'50%',c:'#f59e0b',t:'Fair'},{w:'75%',c:'#0ea5e9',t:'Good'},{w:'100%',c:'#10b981',t:'Strong'}];
  const l=ls[Math.min(s,4)];
  document.getElementById(barId).style.width=l.w;
  document.getElementById(barId).style.background=l.c;
  document.getElementById(labelId).textContent=l.t;
  document.getElementById(labelId).style.color=l.c;
}

// ── ANALYTICS CHART ────────────────────────────────────────────
<?php if($view==='insights'): ?>
const mData={labels:<?=json_encode(array_column($monthly,'label'))?>,rev:<?=json_encode(array_column($monthly,'revenue'))?>,bk:<?=json_encode(array_column($monthly,'bookings'))?>};
const yData={
  labels:<?php $ylbls=[];for($i=4;$i>=0;$i--) $ylbls[]=date('Y',strtotime("-$i years"));echo json_encode($ylbls);?>,
  rev:<?php $yr=[];for($i=4;$i>=0;$i--){$y=date('Y',strtotime("-$i years"));$r=$conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE YEAR(b.Book_Date)='$y' AND p.Pymt_Status='Paid'")->fetch_assoc()['c'];$yr[]=floatval($r);}echo json_encode($yr);?>,
  bk:<?php $yb=[];for($i=4;$i>=0;$i--){$y=date('Y',strtotime("-$i years"));$c=$conn->query("SELECT COUNT(*) c FROM Booking WHERE YEAR(Book_Date)='$y'")->fetch_assoc()['c'];$yb[]=intval($c);}echo json_encode($yb);?>
};
const ctx=document.getElementById('mainChart').getContext('2d');
const chart=new Chart(ctx,{type:'bar',data:{labels:mData.labels,datasets:[
  {label:'Revenue',data:mData.rev,backgroundColor:'rgba(225,29,72,0.8)',borderColor:'#e11d48',borderWidth:2,borderRadius:6,yAxisID:'y'},
  {label:'Bookings',data:mData.bk,backgroundColor:'rgba(139,92,246,0.1)',borderColor:'#8b5cf6',borderWidth:2,type:'line',yAxisID:'y1',tension:.4,pointRadius:5,pointBackgroundColor:'#8b5cf6',fill:true}
]},options:{responsive:true,interaction:{mode:'index',intersect:false},plugins:{legend:{display:false}},scales:{
  y:{position:'left',grid:{color:'#fdf2f8'},ticks:{callback:v=>'₱'+(v>=1000?Math.round(v/1000)+'k':v),font:{size:11}}},
  y1:{position:'right',grid:{drawOnChartArea:false},ticks:{font:{size:11}}},
  x:{grid:{display:false},ticks:{font:{size:11}}}
}}});
function switchChart(type) {
  const d=type==='monthly'?mData:yData;
  chart.data.labels=d.labels;chart.data.datasets[0].data=d.rev;chart.data.datasets[1].data=d.bk;chart.update();
  document.getElementById('chart-title').textContent=type==='monthly'?'Monthly':'Yearly';
  document.getElementById('btn-m').className='t-btn'+(type==='monthly'?' on':'');
  document.getElementById('btn-y').className='t-btn'+(type==='yearly'?' on':'');
}
<?php endif; ?>
</script>
</body>
</html>