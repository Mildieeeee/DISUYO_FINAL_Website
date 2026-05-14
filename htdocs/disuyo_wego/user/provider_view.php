<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['is_provider']) || !$_SESSION['is_provider']) {
    header('Location: login.php'); exit;
}

$pid    = intval($_SESSION['provider_id']);
$pname  = $_SESSION['provider_name']  ?? 'Provider';
$pemail = $_SESSION['provider_email'] ?? '';
$msg    = ''; $msg_type = 'success';
$view   = $_GET['view'] ?? 'dashboard';

$prov     = $conn->query("SELECT * FROM travel_provider WHERE TProv_Id=$pid")->fetch_assoc();
$ptype    = $prov['TProv_Type']    ?? 'Airline';
$pcountry = $prov['TProv_Country'] ?? '';
$pphone   = $prov['TProv_Phone']   ?? '';
$pstatus  = $prov['TProv_Status']  ?? 'active';
$admin_name   = !empty($prov['TProv_AdminName']) ? $prov['TProv_AdminName'] : $pname;
$admin_airline= $pname;

// ── DELETE flight ─────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $fid = intval($_GET['delete']);
    $conn->query("DELETE FROM Flight WHERE Flght_Id=$fid AND TProv_Id=$pid");
    $msg = "Flight deleted."; $msg_type = 'danger';
    header("Location: provider_view.php?view=flights&msg=deleted"); exit;
}

// ── TOGGLE flight status ──────────────────────────────────────
if (isset($_GET['toggle_status'])) {
    $fid = intval($_GET['toggle_status']);
    $cur = $conn->query("SELECT Flight_Status FROM Flight WHERE Flght_Id=$fid AND TProv_Id=$pid")->fetch_assoc();
    if ($cur) {
        $new = $cur['Flight_Status'] === 'active' ? 'cancelled' : 'active';
        $conn->query("UPDATE Flight SET Flight_Status='$new' WHERE Flght_Id=$fid AND TProv_Id=$pid");
        $msg = "Flight set to ".ucfirst($new).".";
        $msg_type = $new === 'active' ? 'success' : 'danger';
    }
}

// ── SAVE flight ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_flight') {
    $fid    = intval($_POST['flight_id'] ?? 0);
    $fno    = sanitize($conn, trim($_POST['flight_no'] ?? ''));
    $dep    = sanitize($conn, trim($_POST['dep_air']   ?? ''));
    $arr    = sanitize($conn, trim($_POST['arr_air']   ?? ''));
    $dept   = sanitize($conn, trim($_POST['dep_time']  ?? ''));
    $arrt   = sanitize($conn, trim($_POST['arr_time']  ?? ''));
    $price  = floatval($_POST['price']    ?? 0);
    $priceb = !empty($_POST['price_biz']) ? floatval($_POST['price_biz']) : null;
    $seco   = intval($_POST['seats_eco']  ?? 0);
    $sbiz   = intval($_POST['seats_biz']  ?? 0);
    $fst    = sanitize($conn, $_POST['fstatus'] ?? 'active');
    $pbval  = $priceb !== null ? $priceb : 'NULL';
    if ($fid) {
        $conn->query("UPDATE Flight SET Flght_No='$fno',Flght_DepAir='$dep',Flght_ArrAir='$arr',
            Flght_DepTime='$dept',Flght_ArrTime='$arrt',Flight_Price=$price,
            Flight_PriceBusiness=$pbval,Flight_SeatsEco=$seco,
            Flight_SeatsBiz=$sbiz,Flight_Status='$fst'
            WHERE Flght_Id=$fid AND TProv_Id=$pid");
        $msg = "Flight updated successfully.";
    } else {
        $conn->query("INSERT INTO Flight (TProv_Id,Flght_No,Flght_DepAir,Flght_ArrAir,
            Flght_DepTime,Flght_ArrTime,Flight_Price,Flight_PriceBusiness,
            Flight_SeatsEco,Flight_SeatsBiz,Flight_Status)
            VALUES ($pid,'$fno','$dep','$arr','$dept','$arrt',
            $price,$pbval,$seco,$sbiz,'$fst')");
        $msg = "Flight added successfully.";
    }
}

// ── UPDATE profile ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    $nn     = sanitize($conn, trim($_POST['prov_name']      ?? ''));
    $ne     = sanitize($conn, trim($_POST['prov_email']     ?? ''));
    $nph    = sanitize($conn, trim($_POST['prov_phone']     ?? ''));
    $nco    = sanitize($conn, trim($_POST['prov_country']   ?? ''));
    $nty    = sanitize($conn, trim($_POST['prov_type']      ?? ''));
    $nadmin = sanitize($conn, trim($_POST['admin_fullname'] ?? ''));
    if ($nn && $ne) {
        $conn->query("UPDATE travel_provider SET TProv_Name='$nn',TProv_Email='$ne',
            TProv_Phone='$nph',TProv_Country='$nco',TProv_Type='$nty',TProv_AdminName='$nadmin'
            WHERE TProv_Id=$pid");
        $_SESSION['provider_name']  = $nn;
        $_SESSION['provider_email'] = $ne;
        $pname=$nn; $pemail=$ne; $admin_name=$nadmin?:$nn; $admin_airline=$nn;
        $prov=$conn->query("SELECT * FROM travel_provider WHERE TProv_Id=$pid")->fetch_assoc();
        $ptype=$nty; $pphone=$nph; $pcountry=$nco;
        $msg = "Profile updated successfully.";
    } else { $msg="Name and email are required."; $msg_type='danger'; }
}

// ── UPDATE Booking status (provider) ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_booking') {
    $bid    = intval($_POST['book_id'] ?? 0);
    $status = sanitize($conn, $_POST['status'] ?? '');
    // Verify this booking belongs to this provider
    $chk = $conn->query("SELECT Book_Status FROM Booking WHERE Book_Id=$bid AND TProv_Id=$pid")->fetch_assoc();
    if ($chk && in_array($status, ['Confirmed','Cancelled']) && $chk['Book_Status'] !== 'Cancelled') {
        $conn->query("UPDATE Booking SET Book_Status='$status' WHERE Book_Id=$bid AND TProv_Id=$pid");
        if ($status === 'Cancelled')
            $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Refunded' WHERE b.Book_Id=$bid");
        elseif ($status === 'Confirmed')
            $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Paid' WHERE b.Book_Id=$bid");
        $msg = "Booking status updated to <strong>$status</strong>.";
    } else {
        $msg = "Cannot update this booking."; $msg_type = 'danger';
    }
}

// ── DELETE Booking (provider) ─────────────────────────────────
if (isset($_GET['delete_booking'])) {
    $bid = intval($_GET['delete_booking']);
    $chk = $conn->query("SELECT b.Book_Id, b.Pymt_Id FROM Booking b WHERE b.Book_Id=$bid AND b.TProv_Id=$pid")->fetch_assoc();
    if ($chk) {
        $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
        $conn->query("DELETE FROM Booking WHERE Book_Id=$bid AND TProv_Id=$pid");
        $conn->query("DELETE FROM Payment WHERE Pymt_Id=".intval($chk['Pymt_Id']));
        $msg = "Booking deleted."; $msg_type = 'danger';
    }
    header("Location: provider_view.php?view=bookings"); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $cur=$_POST['cur_pass']??''; $new=$_POST['new_pass']??''; $cnf=$_POST['cnf_pass']??'';
    $rec=$conn->query("SELECT TProv_Pass FROM travel_provider WHERE TProv_Id=$pid")->fetch_assoc();
    if (!password_verify($cur,$rec['TProv_Pass']))    { $msg="Current password is incorrect."; $msg_type='danger'; }
    elseif (strlen($new)<6)                           { $msg="Password must be at least 6 characters."; $msg_type='danger'; }
    elseif ($new!==$cnf)                              { $msg="New passwords do not match."; $msg_type='danger'; }
    else { $hash=password_hash($new,PASSWORD_DEFAULT); $conn->query("UPDATE travel_provider SET TProv_Pass='$hash' WHERE TProv_Id=$pid"); $msg="Password changed successfully."; }
}

// ── DATA ──────────────────────────────────────────────────────
$filter_status = sanitize($conn, $_GET['status'] ?? '');
$filter_search = sanitize($conn, $_GET['search'] ?? '');
$fwhere = "f.TProv_Id=$pid";
if ($filter_status) $fwhere .= " AND f.Flight_Status='$filter_status'";
if ($filter_search) $fwhere .= " AND (f.Flght_No LIKE '%$filter_search%' OR f.Flght_DepAir LIKE '%$filter_search%' OR f.Flght_ArrAir LIKE '%$filter_search%')";

$flights = [];
$fres = $conn->query("SELECT f.*, a1.Air_City dep_city, a2.Air_City arr_city FROM Flight f LEFT JOIN airport a1 ON f.Flght_DepAir=a1.Air_Code LEFT JOIN airport a2 ON f.Flght_ArrAir=a2.Air_Code WHERE $fwhere ORDER BY f.Flght_DepTime DESC");
if ($fres) while ($r=$fres->fetch_assoc()) $flights[] = $r;

$total_f    = $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid")->fetch_assoc()['c'];
$active_f   = $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid AND Flight_Status='active'")->fetch_assoc()['c'];
$cancelled_f= $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid AND Flight_Status='cancelled'")->fetch_assoc()['c'];
$completed_f= $conn->query("SELECT COUNT(*) c FROM Flight WHERE TProv_Id=$pid AND Flight_Status='completed'")->fetch_assoc()['c'];
$total_bk   = $conn->query("SELECT COUNT(*) c FROM Booking WHERE TProv_Id=$pid")->fetch_assoc()['c'];
$conf_bk    = $conn->query("SELECT COUNT(*) c FROM Booking WHERE TProv_Id=$pid AND Book_Status='Confirmed'")->fetch_assoc()['c'];
$pend_bk    = $conn->query("SELECT COUNT(*) c FROM Booking WHERE TProv_Id=$pid AND Book_Status='Pending'")->fetch_assoc()['c'];
$canc_bk    = $conn->query("SELECT COUNT(*) c FROM Booking WHERE TProv_Id=$pid AND Book_Status='Cancelled'")->fetch_assoc()['c'];
$revenue    = floatval($conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE b.TProv_Id=$pid AND p.Pymt_Status='Paid'")->fetch_assoc()['c']);

$bookings = [];
$bres = $conn->query("SELECT b.*,u.User_FName,u.User_LName,u.User_Email,p.Pymt_Method,p.Pymt_AmountPaid,p.Pymt_Status,f.Flght_No,f.Flght_DepAir,f.Flght_ArrAir,f.Flght_DepTime,pas.Pass_FName,pas.Pass_LName,pas.Pass_PassNo FROM Booking b JOIN User u ON b.User_Id=u.User_Id JOIN Payment p ON b.Pymt_Id=p.Pymt_Id JOIN Flight f ON f.TProv_Id=b.TProv_Id LEFT JOIN Passenger pas ON pas.Book_Id=b.Book_Id WHERE b.TProv_Id=$pid GROUP BY b.Book_Id ORDER BY b.Book_Date DESC");
if ($bres) while ($r=$bres->fetch_assoc()) $bookings[] = $r;

$passengers = [];
$pres = $conn->query("SELECT pas.*,b.Book_Ref,b.Book_Status,b.Book_Date,f.Flght_No,f.Flght_DepAir,f.Flght_ArrAir,p.Pymt_AmountPaid,u.User_Email FROM Passenger pas JOIN Booking b ON pas.Book_Id=b.Book_Id JOIN Payment p ON b.Pymt_Id=p.Pymt_Id JOIN Flight f ON f.TProv_Id=b.TProv_Id JOIN User u ON b.User_Id=u.User_Id WHERE b.TProv_Id=$pid ORDER BY b.Book_Date DESC");
if ($pres) while ($r=$pres->fetch_assoc()) $passengers[] = $r;

$monthly_rev=[]; $monthly_bk=[]; $monthly_labels=[];
for ($i=5;$i>=0;$i--) {
    $m=date('Y-m',strtotime("-$i months")); $label=date('M Y',strtotime("-$i months"));
    $rev_r=$conn->query("SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) c FROM Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id WHERE b.TProv_Id=$pid AND DATE_FORMAT(b.Book_Date,'%Y-%m')='$m' AND p.Pymt_Status='Paid'")->fetch_assoc()['c'];
    $bk_r=$conn->query("SELECT COUNT(*) c FROM Booking WHERE TProv_Id=$pid AND DATE_FORMAT(Book_Date,'%Y-%m')='$m'")->fetch_assoc()['c'];
    $monthly_labels[]=$label; $monthly_rev[]=floatval($rev_r); $monthly_bk[]=intval($bk_r);
}

$airports = [];
$ar = $conn->query("SELECT Air_Code, Air_City FROM airport ORDER BY Air_City");
if ($ar) while ($r=$ar->fetch_assoc()) $airports[] = $r;

if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="flights_'.date('Y-m-d').'.csv"');
    $out = fopen('php://output','w');
    fputcsv($out,['Flight No','From','To','Departure','Arrival','Economy Price','Business Price','Eco Seats','Biz Seats','Status']);
    foreach ($flights as $f) fputcsv($out,[$f['Flght_No'],$f['Flght_DepAir'],$f['Flght_ArrAir'],$f['Flght_DepTime'],$f['Flght_ArrTime'],$f['Flight_Price'],$f['Flight_PriceBusiness'],$f['Flight_SeatsEco'],$f['Flight_SeatsBiz'],$f['Flight_Status']]);
    fclose($out); exit;
}

function airlineBadge($name) {
    $map=['Philippine'=>['PAL','#1e40af','#dbeafe'],'Cebu'=>['5J','#065f46','#d1fae5'],'AirAsia'=>['AK','#7f1d1d','#fee2e2'],'Singapore'=>['SQ','#7c3aed','#ede9fe'],'Emirates'=>['EK','#92400e','#fef3c7'],'Qatar'=>['QR','#701a75','#fdf4ff'],'Japan'=>['JL','#881337','#ffe4e6'],'Korean'=>['KE','#1e3a5f','#dbeafe'],'Thai'=>['TG','#4a1942','#f5d0fe']];
    foreach ($map as $key=>$val) if (strpos($name,$key)!==false) return $val;
    $words=explode(' ',$name);
    $ini=strtoupper(substr($words[0],0,1).(isset($words[1])?substr($words[1],0,1):''));
    return [$ini,'#be185d','#fce7f3'];
}
[$badge_ini,$badge_color,$badge_bg] = airlineBadge($pname);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=htmlspecialchars($pname)?> – Provider Portal · Wego</title>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* ══ SAKURA THEME ══════════════════════════════════════════════ */
:root{
  --sk:#e11d48; --sk-dark:#be123c; --sk-deeper:#9f1239;
  --sk-light:#fce7f3; --sk-lighter:#fdf2f8;
  --sk-pink:#fda4af; --sk-pink2:#fecdd3;
  --dark:#1a0208; --dark2:#3d0818;
  --sidebar:#1a0208;
}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--sk-lighter);font-family:'Outfit',sans-serif;display:flex;min-height:100vh;color:#0f172a}

/* ── PETALS ── */
.petal{position:fixed;pointer-events:none;width:9px;height:9px;background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);border-radius:50% 0 50% 0;opacity:.4;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.6}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

/* ══ SIDEBAR ══════════════════════════════════════════════════ */
.sidebar{width:250px;background:var(--sidebar);min-height:100vh;display:flex;flex-direction:column;position:fixed;left:0;top:0;z-index:50;box-shadow:4px 0 24px rgba(225,29,72,.2)}

.sb-identity{padding:18px 16px 14px;border-bottom:1px solid rgba(225,29,72,.15)}
.sb-airline-row{display:flex;align-items:center;gap:11px;margin-bottom:12px}
.sb-airline-badge{width:46px;height:46px;border-radius:13px;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:16px;flex-shrink:0;background:<?=$badge_bg?>;color:<?=$badge_color?>}
.sb-airline-name{font-size:14px;font-weight:800;color:#fff;line-height:1.2}
.sb-airline-type{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#475569;margin-top:2px}
.sb-admin-card{background:#3d0818;border:1px solid rgba(225,29,72,.25);border-radius:11px;padding:11px 14px}
.sb-admin-top-label{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:rgba(253,164,175,.5);margin-bottom:7px;display:flex;align-items:center;gap:5px}
.sb-admin-top-label::after{content:'';flex:1;height:1px;background:rgba(225,29,72,.2)}
.sb-admin-field{display:flex;flex-direction:column;margin-bottom:6px}
.sb-admin-field:last-child{margin-bottom:0}
.sb-admin-key{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:rgba(253,164,175,.5)}
.sb-admin-val{font-size:12px;font-weight:700;color:#fda4af;margin-top:1px}
.sb-admin-role-pill{display:inline-flex;align-items:center;gap:4px;background:rgba(225,29,72,.25);color:#fda4af;border-radius:20px;padding:2px 8px;font-size:10px;font-weight:700;margin-top:2px}

.sb-nav{padding:10px;flex:1;overflow-y:auto}
.sb-section-label{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:rgba(253,164,175,.4);padding:0 10px;margin:12px 0 4px}
.sb-btn{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:10px;font-size:13px;font-weight:600;color:#9b8a9e;cursor:pointer;transition:all .15s;text-decoration:none;width:100%;margin-bottom:2px}
.sb-btn:hover{background:rgba(225,29,72,.12);color:#fda4af}
.sb-btn.active{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;box-shadow:0 3px 10px rgba(225,29,72,.3)}
.sb-btn .ico{font-size:15px;width:20px;text-align:center;flex-shrink:0}
.sb-count{margin-left:auto;border-radius:20px;padding:2px 7px;font-size:10px;font-weight:700;color:#fff;flex-shrink:0}
.sb-count.blue{background:#0369a1}.sb-count.amber{background:#f59e0b}.sb-count.green{background:#10b981}.sb-count.red{background:#ef4444}
.sb-footer{padding:12px 14px;border-top:1px solid rgba(225,29,72,.15)}
.sb-logout{display:flex;align-items:center;justify-content:center;gap:8px;background:rgba(225,29,72,.15);color:#fda4af;border-radius:10px;padding:10px;font-size:13px;font-weight:600;text-decoration:none;transition:all .15s;width:100%;border:1px solid rgba(225,29,72,.2)}
.sb-logout:hover{background:var(--sk);color:#fff}

/* ══ MAIN ══════════════════════════════════════════════════════ */
.main{margin-left:250px;flex:1;display:flex;flex-direction:column;min-height:100vh}
.topbar{background:#fff;border-bottom:1.5px solid var(--sk-pink2);padding:0 28px;height:60px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:5;box-shadow:0 2px 12px rgba(225,29,72,.06)}
.topbar-left .tb-title{font-size:16px;font-weight:800;color:var(--dark)}
.topbar-left .tb-sub{font-size:11px;color:#64748b;margin-top:1px}
.topbar-right{display:flex;align-items:center;gap:10px}
.tb-date{font-size:12px;color:#64748b;background:var(--sk-lighter);padding:6px 14px;border-radius:8px;border:1px solid var(--sk-pink2);display:flex;align-items:center;gap:6px}
.btn-primary{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:9px 20px;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:7px;font-family:inherit;transition:all .15s;text-decoration:none;box-shadow:0 4px 12px rgba(225,29,72,.28)}
.btn-primary:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(225,29,72,.38)}
.btn-sec{background:#fff;color:#334155;border:1.5px solid var(--sk-pink2);border-radius:10px;padding:9px 16px;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:7px;font-family:inherit;text-decoration:none;transition:all .15s}
.btn-sec:hover{border-color:var(--sk);color:var(--sk)}
.content{padding:22px 28px;flex:1}

/* ══ KPI CARDS ══════════════════════════════════════════════ */
.kpi-row{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px}
.kpi{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:14px;padding:18px 20px;transition:all .15s;text-decoration:none;color:inherit;display:block;position:relative;overflow:hidden}
.kpi::after{content:'';position:absolute;bottom:-16px;right:-16px;width:70px;height:70px;border-radius:50%;background:rgba(225,29,72,.04)}
.kpi:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(225,29,72,.12);border-color:var(--sk)}
.kpi-ico{width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:20px;margin-bottom:12px}
.kpi-val{font-size:28px;font-weight:900;line-height:1}
.kpi-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-top:5px}
.kpi-sub{font-size:11px;color:#94a3b8;margin-top:3px}

/* ══ TABLES ══════════════════════════════════════════════════ */
.tbl-wrap{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:16px;overflow:hidden;margin-bottom:20px;box-shadow:0 2px 12px rgba(225,29,72,.04)}
.tbl-head{padding:14px 20px;border-bottom:1px solid var(--sk-light);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;background:linear-gradient(135deg,#fff,var(--sk-lighter))}
.tbl-head h3{font-size:15px;font-weight:800;color:var(--dark)}
table{width:100%;border-collapse:collapse}
th{background:var(--sk-lighter);padding:10px 16px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#64748b;border-bottom:1.5px solid var(--sk-pink2);white-space:nowrap}
td{padding:13px 16px;border-top:1px solid #f8fafc;font-size:13px;vertical-align:middle}
tr:hover td{background:var(--sk-lighter)}
.empty-cell{text-align:center;padding:52px;color:#64748b}

/* filter bar */
.filter-bar{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:12px;padding:11px 16px;display:flex;gap:8px;align-items:center;margin-bottom:16px;flex-wrap:wrap}
.sw{flex:1;min-width:160px;position:relative}
.sw i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:12px}
.si{width:100%;background:var(--sk-lighter);border:1.5px solid var(--sk-pink2);border-radius:8px;padding:8px 12px 8px 34px;font-size:13px;outline:none;font-family:inherit}
.si:focus{border-color:var(--sk);background:#fff}
.fpill{padding:7px 14px;border-radius:8px;border:1.5px solid var(--sk-pink2);background:var(--sk-lighter);font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;color:#64748b;transition:all .15s;white-space:nowrap}
.fpill:hover{border-color:var(--sk);color:var(--sk);background:var(--sk-light)}
.fpill.on{background:var(--sk);color:#fff;border-color:var(--sk)}
.btn-srch{background:var(--sk);color:#fff;border:none;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:700;cursor:pointer}

/* pills */
.pill{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;display:inline-block}
.p-active,.p-conf,.p-paid{background:#d1fae5;color:#065f46}
.p-cancel{background:#fee2e2;color:#991b1b}
.p-comp{background:#e0f2fe;color:#0369a1}
.p-pend{background:#fef3c7;color:#92400e}
.p-ref{background:#fef3c7;color:#92400e}

/* action btns */
.ab{border:none;border-radius:7px;padding:5px 11px;font-size:11px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:4px;font-family:inherit;transition:all .15s;text-decoration:none}
.ab-edit{background:var(--sk-light);color:#be185d}.ab-edit:hover{background:var(--sk);color:#fff}
.ab-del{background:#fee2e2;color:#991b1b}.ab-del:hover{background:#ef4444;color:#fff}
.ab-on{background:#d1fae5;color:#065f46}.ab-on:hover{background:#10b981;color:#fff}
.ab-off{background:#fef3c7;color:#92400e}.ab-off:hover{background:#f59e0b;color:#fff}

/* seat bar */
.seat-bar{width:64px;height:5px;background:var(--sk-pink2);border-radius:3px;margin-top:4px;overflow:hidden}
.seat-fill{height:100%;border-radius:3px;background:var(--sk)}
.seat-fill.warn{background:#f59e0b}.seat-fill.full{background:#ef4444}

/* ══ PROFILE ════════════════════════════════════════════════ */
.profile-layout{display:grid;grid-template-columns:290px 1fr;gap:20px;align-items:start}
.profile-card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:16px;overflow:hidden;box-shadow:0 2px 12px rgba(225,29,72,.04)}
.profile-banner{height:80px;background:linear-gradient(135deg,var(--sk),var(--sk-dark))}
.profile-avatar-wrap{padding:0 22px 20px;margin-top:-32px}
.profile-avatar{width:64px;height:64px;border-radius:16px;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:22px;background:<?=$badge_bg?>;color:<?=$badge_color?>;border:4px solid #fff;box-shadow:0 4px 14px rgba(0,0,0,.12)}
.profile-display-name{font-size:19px;font-weight:900;margin-top:12px;color:var(--dark)}
.profile-role-tag{display:inline-flex;align-items:center;gap:5px;background:var(--sk-light);color:#be185d;border-radius:20px;padding:3px 10px;font-size:11px;font-weight:700;margin-top:5px}
.profile-airline-tag{font-size:12px;color:#64748b;margin-top:6px;display:flex;align-items:center;gap:5px}
.pil{display:flex;align-items:flex-start;gap:12px;padding:11px 0;border-bottom:1px solid #f8fafc}
.pil:last-child{border-bottom:none}
.pil-icon{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:13px;flex-shrink:0;background:var(--sk-light);color:var(--sk)}
.pil-label{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:2px}
.pil-val{font-size:13px;font-weight:700;color:#0f172a}
.p-info-list{padding:0 22px 18px}

/* ══ FORMS ══════════════════════════════════════════════════ */
.form-section{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:14px;padding:22px;margin-bottom:16px;box-shadow:0 2px 12px rgba(225,29,72,.04)}
.fs-title{font-size:14px;font-weight:800;display:flex;align-items:center;gap:8px;margin-bottom:4px;color:var(--dark)}
.fs-sub{font-size:12px;color:#64748b;margin-bottom:18px;padding-bottom:14px;border-bottom:1px solid var(--sk-light)}
.fgrid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px}
.fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fg input,.fg select{width:100%;padding:11px 14px;border:1.5px solid var(--sk-pink2);border-radius:10px;font-size:14px;font-family:inherit;color:#0f172a;outline:none;transition:border .15s;box-sizing:border-box}
.fg input:focus,.fg select:focus{border-color:var(--sk);box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.fg input[readonly]{background:#f8fafc;color:#94a3b8;cursor:not-allowed}
.sbar{height:4px;border-radius:2px;background:var(--sk-light);margin-top:5px;overflow:hidden}
.sfill{height:100%;border-radius:2px;transition:all .3s;width:0}
.slbl{font-size:11px;margin-top:3px;font-weight:600}
.btn-save{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:11px 24px;font-size:14px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:7px;font-family:inherit;transition:all .15s;box-shadow:0 4px 12px rgba(225,29,72,.28)}
.btn-save:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(225,29,72,.38)}

/* ══ DASHBOARD GRID ═════════════════════════════════════════ */
.dash-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px}
.dash-card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:14px;overflow:hidden;box-shadow:0 2px 12px rgba(225,29,72,.04)}
.dc-head{padding:14px 18px;border-bottom:1px solid var(--sk-light);display:flex;justify-content:space-between;align-items:center;background:linear-gradient(135deg,#fff,var(--sk-lighter))}
.dc-title{font-size:14px;font-weight:800;color:var(--dark)}
.dc-link{font-size:12px;font-weight:700;color:var(--sk);text-decoration:none}
.dc-link:hover{text-decoration:underline}
.dc-body{padding:14px 18px}
.mini-row{display:flex;align-items:center;gap:12px;padding:9px 0;border-bottom:1px solid #fdf2f8}
.mini-row:last-child{border-bottom:none}
.mini-name{font-size:13px;font-weight:700}
.mini-sub{font-size:11px;color:#94a3b8;margin-top:1px}
.mini-right{margin-left:auto;text-align:right;flex-shrink:0}
.mini-val{font-size:13px;font-weight:800;color:var(--sk)}

/* analytics */
.analytics-grid{display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-bottom:16px}
.card{background:#fff;border:1.5px solid var(--sk-pink2);border-radius:14px;padding:20px}

/* settings */
.setting-row{display:flex;align-items:center;justify-content:space-between;padding:14px 0;border-bottom:1px solid #f8fafc}
.setting-row:last-child{border-bottom:none;padding-bottom:0}
.sr-title{font-size:14px;font-weight:700}
.sr-desc{font-size:12px;color:#64748b;margin-top:2px}
.sr-badge{font-size:11px;font-weight:700;padding:4px 10px;border-radius:20px}
.sr-on{background:#d1fae5;color:#065f46}
.sr-warn{background:#fef3c7;color:#92400e}
.restriction-item{display:flex;align-items:flex-start;gap:10px;padding:10px 0;border-bottom:1px solid #f8fafc}
.restriction-item:last-child{border-bottom:none}
.ri-label{font-size:13px;font-weight:700;min-width:220px}
.ri-desc{font-size:12px;color:#64748b}

/* notifications */
.notif-item{display:flex;align-items:flex-start;gap:14px;padding:14px 0;border-bottom:1px solid #f8fafc}
.notif-item:last-child{border-bottom:none}
.notif-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0;margin-top:3px}
.notif-body{flex:1}
.notif-title{font-size:13px;font-weight:700}
.notif-sub{font-size:11px;color:#94a3b8;margin-top:2px}
.notif-time{font-size:11px;color:#94a3b8;white-space:nowrap;margin-left:8px;flex-shrink:0}

/* ══ MODAL ══════════════════════════════════════════════════ */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(26,2,8,.65);z-index:300;align-items:center;justify-content:center;backdrop-filter:blur(6px);padding:20px}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:20px;width:100%;max-width:640px;max-height:92vh;overflow-y:auto;box-shadow:0 24px 64px rgba(225,29,72,.18);animation:slideUp .22s cubic-bezier(.175,.885,.32,1.275)}
@keyframes slideUp{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}

/* Modal hero header */
.modal-hero{background:linear-gradient(135deg,var(--sk),var(--sk-deeper));padding:22px 26px 18px;border-radius:20px 20px 0 0;position:relative}
.modal-hero-close{position:absolute;top:14px;right:14px;background:rgba(255,255,255,.2);border:none;width:32px;height:32px;border-radius:50%;cursor:pointer;font-size:14px;color:#fff;display:flex;align-items:center;justify-content:center;transition:background .15s}
.modal-hero-close:hover{background:rgba(255,255,255,.35)}
.modal-hero-title{font-size:18px;font-weight:900;color:#fff;margin-bottom:3px}
.modal-hero-sub{font-size:12px;color:rgba(255,255,255,.75)}

.modal-body{padding:22px 26px 24px}

/* Section labels inside modal */
.m-sec{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.1em;color:var(--sk);margin:18px 0 10px;padding-bottom:8px;border-bottom:1.5px solid var(--sk-light);display:flex;align-items:center;gap:6px}
.m-sec:first-child{margin-top:0}
.m-sec i{font-size:11px}

.fgm{margin-bottom:12px}
.fgm label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fgm input,.fgm select{width:100%;padding:11px 14px;border:1.5px solid var(--sk-pink2);border-radius:10px;font-size:14px;font-family:inherit;color:#0f172a;outline:none;transition:border .15s;box-sizing:border-box;background:#fff}
.fgm input:focus,.fgm select:focus{border-color:var(--sk);box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.fgrid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}

/* Modal footer */
.modal-foot{padding:16px 26px;border-top:1.5px solid var(--sk-light);display:flex;gap:10px;justify-content:flex-end;border-radius:0 0 20px 20px;background:linear-gradient(135deg,#fff,var(--sk-lighter));position:sticky;bottom:0}
.btn-m-save{background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:11px 26px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit;box-shadow:0 4px 12px rgba(225,29,72,.28);display:flex;align-items:center;gap:7px;transition:all .15s}
.btn-m-save:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(225,29,72,.38)}
.btn-m-cancel{background:#fff;color:#64748b;border:1.5px solid var(--sk-pink2);border-radius:10px;padding:11px 20px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit;transition:all .15s}
.btn-m-cancel:hover{border-color:var(--sk);color:var(--sk)}

/* ══ EDIT BOOKING MODAL ══════════════════════════════════════ */
.status-opt{display:flex;align-items:center;gap:10px;padding:11px 14px;border:1.5px solid var(--sk-pink2);border-radius:10px;cursor:pointer;transition:all .15s;margin-bottom:8px;background:#fff}
.status-opt:hover,.status-opt.sel{border-color:var(--sk);background:var(--sk-lighter)}
.status-opt input{accent-color:var(--sk)}
.toast{position:fixed;bottom:24px;right:24px;background:var(--dark);color:#fff;padding:13px 18px;border-radius:12px;font-size:14px;font-weight:600;z-index:999;display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);transform:translateY(80px);opacity:0;transition:all .3s;max-width:380px}
.toast.show{transform:translateY(0);opacity:1}
.toast-success{border-left:4px solid #10b981}
.toast-danger{border-left:4px solid #ef4444}
</style>
</head>
<body>

<div class="petal" style="left:4%;animation-duration:9s"></div>
<div class="petal" style="left:16%;animation-duration:11s;animation-delay:2s;width:7px;height:7px"></div>
<div class="petal" style="left:35%;animation-duration:8s;animation-delay:1s;width:11px;height:11px"></div>
<div class="petal" style="left:60%;animation-duration:13s;animation-delay:.5s"></div>
<div class="petal" style="left:80%;animation-duration:10s;animation-delay:3s;width:8px;height:8px"></div>
<div class="petal" style="left:94%;animation-duration:8.5s;animation-delay:1.5s"></div>

<!-- ══ SIDEBAR ══════════════════════════════════════════════ -->
<div class="sidebar">
  <div class="sb-identity">
    <div class="sb-airline-row">
      <div class="sb-airline-badge"><?=$badge_ini?></div>
      <div>
        <div class="sb-airline-name"><?=htmlspecialchars($pname)?></div>
        <div class="sb-airline-type"><?=htmlspecialchars($ptype)?></div>
      </div>
    </div>
    <div class="sb-admin-card">
      <div class="sb-admin-top-label">Logged in as</div>
      <div class="sb-admin-field"><span class="sb-admin-key">Admin Name</span><span class="sb-admin-val"><?=htmlspecialchars($admin_name)?></span></div>
      <div class="sb-admin-field"><span class="sb-admin-key">Role</span><span class="sb-admin-role-pill"><i class="fa-solid fa-shield-halved" style="font-size:9px"></i> Travel Provider Admin</span></div>
      <div class="sb-admin-field"><span class="sb-admin-key">Airline</span><span class="sb-admin-val">✈️ <?=htmlspecialchars($pname)?></span></div>
    </div>
  </div>

  <div class="sb-nav">
    <div class="sb-section-label">Overview</div>
    <a href="provider_view.php?view=dashboard"      class="sb-btn <?=$view==='dashboard'?'active':''?>"><span class="ico">🏠</span> Dashboard</a>
    <a href="provider_view.php?view=analytics"      class="sb-btn <?=$view==='analytics'?'active':''?>"><span class="ico">📊</span> Flight Reports</a>
    <a href="provider_view.php?view=notifications"  class="sb-btn <?=$view==='notifications'?'active':''?>"><span class="ico">🔔</span> Notifications <?php if($pend_bk>0): ?><span class="sb-count amber"><?=$pend_bk?></span><?php endif; ?></a>

    <div class="sb-section-label">Airline Operations</div>
    <a href="provider_view.php?view=flights"    class="sb-btn <?=$view==='flights'?'active':''?>"><span class="ico">✈️</span> My Flights <span class="sb-count blue"><?=$total_f?></span></a>
    <a href="provider_view.php?view=bookings"   class="sb-btn <?=$view==='bookings'?'active':''?>"><span class="ico">📋</span> Booking Management <span class="sb-count blue"><?=$total_bk?></span></a>
    <a href="provider_view.php?view=passengers" class="sb-btn <?=$view==='passengers'?'active':''?>"><span class="ico">👥</span> Passenger List <span class="sb-count green"><?=count($passengers)?></span></a>

    <div class="sb-section-label">My Account</div>
    <a href="provider_view.php?view=profile"  class="sb-btn <?=$view==='profile'?'active':''?>"><span class="ico">👤</span> Admin Profile</a>
    <a href="provider_view.php?view=company"  class="sb-btn <?=$view==='company'?'active':''?>"><span class="ico">🏢</span> Company Info</a>
    <a href="provider_view.php?view=settings" class="sb-btn <?=$view==='settings'?'active':''?>"><span class="ico">⚙️</span> Settings</a>
  </div>

  <div class="sb-footer">
    <a href="logout.php" class="sb-logout"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
  </div>
</div>

<!-- ══ MAIN ══════════════════════════════════════════════════ -->
<div class="main">
  <div class="topbar">
    <div class="topbar-left">
      <?php $titles=['dashboard'=>'Dashboard','flights'=>'My Flights','bookings'=>'Booking Management','passengers'=>'Passenger List','analytics'=>'Flight Reports & Analytics','profile'=>'Admin Profile','company'=>'Company Information','settings'=>'Settings','notifications'=>'Notifications']; ?>
      <div class="tb-title"><?=$titles[$view]??'Dashboard'?></div>
      <div class="tb-sub"><?=htmlspecialchars($pname)?> · Travel Provider Admin · <?=date('D, M j Y')?></div>
    </div>
    <div class="topbar-right">
      <div class="tb-date"><i class="fa-regular fa-calendar"></i><?=date('D, M j Y')?></div>
      <?php if($view==='flights'): ?>
      <a href="provider_view.php?export=1" class="btn-sec"><i class="fa-solid fa-file-csv"></i> Export CSV</a>
      <button class="btn-primary" onclick="openAddModal()"><i class="fa-solid fa-plus"></i> Add Flight</button>
      <?php endif; ?>
    </div>
  </div>

  <div class="content">

    <?php if($msg): ?>
    <div id="toast-el" class="toast toast-<?=$msg_type?> show">
      <i class="fa-solid fa-<?=$msg_type==='success'?'circle-check':'triangle-exclamation'?>"></i>
      <span><?=htmlspecialchars($msg)?></span>
    </div>
    <script>setTimeout(()=>document.getElementById('toast-el')?.classList.remove('show'),3500)</script>
    <?php endif; ?>

    <?php if($view==='dashboard'): ?>
    <!-- ════ DASHBOARD ════ -->
    <div class="kpi-row">
      <a href="provider_view.php?view=flights" class="kpi">
        <div class="kpi-ico" style="background:#dbeafe;color:#1d4ed8">✈️</div>
        <div class="kpi-val"><?=$total_f?></div>
        <div class="kpi-lbl">Total Flights</div>
        <div class="kpi-sub"><?=$active_f?> active · <?=$cancelled_f?> cancelled</div>
      </a>
      <a href="provider_view.php?view=bookings" class="kpi">
        <div class="kpi-ico" style="background:#ede9fe;color:#7c3aed">📋</div>
        <div class="kpi-val" style="color:#8b5cf6"><?=$total_bk?></div>
        <div class="kpi-lbl">Bookings</div>
        <div class="kpi-sub"><?=$conf_bk?> confirmed · <?=$pend_bk?> pending</div>
      </a>
      <a href="provider_view.php?view=passengers" class="kpi">
        <div class="kpi-ico" style="background:#d1fae5;color:#065f46">👥</div>
        <div class="kpi-val" style="color:#10b981"><?=count($passengers)?></div>
        <div class="kpi-lbl">Passengers</div>
        <div class="kpi-sub">Across your flights</div>
      </a>
      <div class="kpi">
        <div class="kpi-ico" style="background:#fef3c7;color:#92400e">💰</div>
        <div class="kpi-val" style="color:#f59e0b;font-size:20px">₱<?=number_format($revenue)?></div>
        <div class="kpi-lbl">Revenue</div>
        <div class="kpi-sub">From paid bookings</div>
      </div>
    </div>

    <div class="dash-grid">
      <div class="dash-card">
        <div class="dc-head"><div class="dc-title">📋 Recent Bookings</div><a href="provider_view.php?view=bookings" class="dc-link">View all →</a></div>
        <div class="dc-body">
          <?php $recent=array_slice($bookings,0,5); if(empty($recent)): ?>
          <div style="text-align:center;padding:24px;color:#94a3b8;font-size:13px">No bookings yet</div>
          <?php else: foreach($recent as $b): $smap=['Confirmed'=>'p-conf','Pending'=>'p-pend','Cancelled'=>'p-cancel']; ?>
          <div class="mini-row">
            <div><div class="mini-name"><?=htmlspecialchars($b['User_FName'].' '.$b['User_LName'])?></div><div class="mini-sub"><?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?> · <?=$b['Flght_DepAir']?>→<?=$b['Flght_ArrAir']?></div></div>
            <div class="mini-right"><div class="mini-val">₱<?=number_format($b['Pymt_AmountPaid'])?></div><span class="pill <?=$smap[$b['Book_Status']]??'p-pend'?>"><?=$b['Book_Status']?></span></div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
      <div class="dash-card">
        <div class="dc-head"><div class="dc-title">✈️ Active Flights</div><a href="provider_view.php?view=flights" class="dc-link">Manage →</a></div>
        <div class="dc-body">
          <?php $af=array_slice(array_values(array_filter($flights,fn($f)=>$f['Flight_Status']==='active')),0,5); if(empty($af)): ?>
          <div style="text-align:center;padding:24px;color:#94a3b8;font-size:13px">No active flights</div>
          <?php else: foreach($af as $f): ?>
          <div class="mini-row">
            <div style="background:#dbeafe;color:#1d4ed8;width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800;flex-shrink:0"><?=strtoupper(substr($f['Flght_No'],0,3))?></div>
            <div><div class="mini-name"><?=$f['Flght_DepAir']?> → <?=$f['Flght_ArrAir']?></div><div class="mini-sub"><?=htmlspecialchars($f['dep_city']??'')?> → <?=htmlspecialchars($f['arr_city']??'')?></div></div>
            <div class="mini-right"><div class="mini-val">₱<?=number_format($f['Flight_Price'])?></div></div>
          </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>

    <?php if($pend_bk>0): ?>
    <div style="background:#fffbeb;border:1.5px solid #fcd34d;border-radius:14px;padding:14px 20px;display:flex;align-items:center;gap:14px;box-shadow:0 2px 12px rgba(245,158,11,.1)">
      <span style="font-size:26px">⏳</span>
      <div><div style="font-size:14px;font-weight:800;color:#92400e"><?=$pend_bk?> Pending Booking<?=$pend_bk>1?'s':''?></div><div style="font-size:12px;color:#78350f;margin-top:2px">Review customer bookings on your flights.</div></div>
      <a href="provider_view.php?view=bookings" style="margin-left:auto;background:#f59e0b;color:#fff;border:none;border-radius:8px;padding:8px 18px;font-size:12px;font-weight:700;text-decoration:none">Review →</a>
    </div>
    <?php endif;

    elseif($view==='flights'): ?>
    <!-- ════ FLIGHTS ════ -->
    <div class="filter-bar">
      <div class="sw"><i class="fa-solid fa-magnifying-glass"></i>
        <form method="GET" id="fsrch" style="display:contents">
          <input type="hidden" name="view" value="flights">
          <input type="text" name="search" class="si" placeholder="Search flight no, airport..." value="<?=htmlspecialchars($filter_search)?>">
          <?php if($filter_status): ?><input type="hidden" name="status" value="<?=htmlspecialchars($filter_status)?>"><?php endif; ?>
        </form>
      </div>
      <button class="btn-srch" onclick="document.getElementById('fsrch').submit()"><i class="fa-solid fa-magnifying-glass"></i></button>
      <a href="provider_view.php?view=flights" class="fpill <?=!$filter_status?'on':''?>">All</a>
      <a href="provider_view.php?view=flights&status=active<?=$filter_search?'&search='.urlencode($filter_search):''?>" class="fpill <?=$filter_status==='active'?'on':''?>">Active</a>
      <a href="provider_view.php?view=flights&status=cancelled<?=$filter_search?'&search='.urlencode($filter_search):''?>" class="fpill <?=$filter_status==='cancelled'?'on':''?>">Cancelled</a>
      <?php if($filter_search||$filter_status): ?><a href="provider_view.php?view=flights" class="fpill">✕ Clear</a><?php endif; ?>
      <span style="font-size:12px;color:#64748b"><strong><?=count($flights)?></strong> flights</span>
    </div>

    <div class="tbl-wrap">
      <div class="tbl-head"><h3>✈️ My Flights</h3></div>
      <table>
        <thead><tr><th>Flight No</th><th>From</th><th>To</th><th>Departure</th><th>Arrival</th><th>Economy ₱</th><th>Business ₱</th><th>Eco Seats</th><th>Biz Seats</th><th>Status</th><th style="text-align:center">Actions</th></tr></thead>
        <tbody>
        <?php if(empty($flights)): ?>
          <tr><td colspan="11" class="empty-cell"><div style="font-size:48px;margin-bottom:12px">✈️</div><div style="font-weight:700;font-size:15px">No flights yet</div><div style="font-size:12px;margin-top:5px;color:#94a3b8">Click "Add Flight" to create your first route</div></td></tr>
        <?php else: foreach($flights as $f):
          $dep=new DateTime($f['Flght_DepTime']); $arr=new DateTime($f['Flght_ArrTime']);
          $ep=($f['Flight_SeatsEco']>0)?round(($f['Flight_BookedEco']??0)/$f['Flight_SeatsEco']*100):0;
          $bp=($f['Flight_SeatsBiz']>0)?round(($f['Flight_BookedBiz']??0)/$f['Flight_SeatsBiz']*100):0; ?>
          <tr>
            <td><span style="font-weight:800;color:var(--sk)"><?=htmlspecialchars($f['Flght_No'])?></span></td>
            <td><b><?=$f['Flght_DepAir']?></b><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($f['dep_city']??'')?></div></td>
            <td><b><?=$f['Flght_ArrAir']?></b><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($f['arr_city']??'')?></div></td>
            <td style="font-size:12px"><?=$dep->format('M j, Y')?><br><span style="color:#94a3b8"><?=$dep->format('H:i')?></span></td>
            <td style="font-size:12px"><?=$arr->format('M j, Y')?><br><span style="color:#94a3b8"><?=$arr->format('H:i')?></span></td>
            <td style="font-weight:700;color:var(--sk)">₱<?=number_format($f['Flight_Price'])?></td>
            <td style="color:#64748b"><?=$f['Flight_PriceBusiness']?'₱'.number_format($f['Flight_PriceBusiness']):'—'?></td>
            <td><div style="font-size:12px;font-weight:700"><?=$f['Flight_BookedEco']??0?> / <?=$f['Flight_SeatsEco']?></div><div class="seat-bar"><div class="seat-fill <?=$ep>=90?'full':($ep>=70?'warn':'')?>" style="width:<?=$ep?>%"></div></div></td>
            <td><div style="font-size:12px;font-weight:700"><?=$f['Flight_BookedBiz']??0?> / <?=$f['Flight_SeatsBiz']?></div><div class="seat-bar"><div class="seat-fill <?=$bp>=90?'full':($bp>=70?'warn':'')?>" style="width:<?=$bp?>%"></div></div></td>
            <td><span class="pill <?=$f['Flight_Status']==='active'?'p-active':($f['Flight_Status']==='completed'?'p-comp':'p-cancel')?>"><?=ucfirst($f['Flight_Status'])?></span></td>
            <td style="text-align:center;white-space:nowrap">
              <?php
              $f_safe = [
                'Flght_Id'            => $f['Flght_Id'],
                'Flght_No'            => $f['Flght_No'],
                'Flght_DepAir'        => $f['Flght_DepAir'],
                'Flght_ArrAir'        => $f['Flght_ArrAir'],
                'Flght_DepTime'       => $f['Flght_DepTime'],
                'Flght_ArrTime'       => $f['Flght_ArrTime'],
                'Flight_Price'        => $f['Flight_Price'],
                'Flight_PriceBusiness'=> $f['Flight_PriceBusiness'],
                'Flight_SeatsEco'     => $f['Flight_SeatsEco'],
                'Flight_SeatsBiz'     => $f['Flight_SeatsBiz'],
                'Flight_Status'       => $f['Flight_Status'],
              ];
              ?>
              <button class="ab ab-edit" onclick='openEditModal(<?=json_encode($f_safe,JSON_HEX_QUOT|JSON_HEX_APOS|JSON_HEX_TAG)?>)'><i class="fa-solid fa-pen"></i> Edit</button>
              <a href="provider_view.php?toggle_status=<?=$f['Flght_Id']?>&view=flights" class="ab <?=$f['Flight_Status']==='active'?'ab-off':'ab-on'?>"><i class="fa-solid fa-power-off"></i></a>
              <a href="provider_view.php?delete=<?=$f['Flght_Id']?>&view=flights" class="ab ab-del" onclick="return confirm('Delete this flight?')"><i class="fa-solid fa-trash"></i></a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <?php elseif($view==='bookings'): ?>
    <!-- ════ BOOKINGS ════ -->
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px">
      <?php foreach([['Total',$total_bk,'#0f172a'],['Confirmed',$conf_bk,'#10b981'],['Pending',$pend_bk,'#f59e0b'],['Cancelled',$canc_bk,'#ef4444']] as [$l,$v,$c]): ?>
      <div class="kpi" style="cursor:default"><div class="kpi-lbl"><?=$l?></div><div class="kpi-val" style="color:<?=$c?>"><?=$v?></div></div>
      <?php endforeach; ?>
    </div>
    <div class="tbl-wrap">
      <div class="tbl-head"><h3>📋 All Bookings — <?=htmlspecialchars($pname)?></h3><span style="font-size:12px;color:#64748b"><?=count($bookings)?> records</span></div>
      <table>
        <thead><tr><th>Ref</th><th>Traveller</th><th>Flight</th><th>Route</th><th>Passenger</th><th>Travel Date</th><th>Amount</th><th>Payment</th><th>Status</th><th style="text-align:center">Actions</th></tr></thead>
        <tbody>
        <?php if(empty($bookings)): ?>
          <tr><td colspan="10" class="empty-cell"><div style="font-size:36px;margin-bottom:10px">📋</div><div style="font-weight:700">No bookings yet</div></td></tr>
        <?php else: foreach($bookings as $b):
          $smap=['Confirmed'=>'p-conf','Pending'=>'p-pend','Cancelled'=>'p-cancel'];
          $pmap=['Paid'=>'p-paid','Refunded'=>'p-ref','Pending'=>'p-pend'];
          $dep=new DateTime($b['Flght_DepTime']);
          $is_canc = $b['Book_Status'] === 'Cancelled'; ?>
          <tr>
            <td><span style="font-weight:800;color:var(--sk);font-size:12px"><?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?></span></td>
            <td><div style="font-weight:700"><?=htmlspecialchars($b['User_FName'].' '.$b['User_LName'])?></div><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($b['User_Email'])?></div></td>
            <td style="font-weight:700;color:var(--sk)"><?=htmlspecialchars($b['Flght_No'])?></td>
            <td><b><?=$b['Flght_DepAir']?></b> <span style="color:var(--sk)">→</span> <b><?=$b['Flght_ArrAir']?></b></td>
            <td><?php if($b['Pass_FName']): ?><div style="font-weight:700;font-size:12px"><?=htmlspecialchars($b['Pass_FName'].' '.$b['Pass_LName'])?></div><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($b['Pass_PassNo'])?></div><?php else: ?>—<?php endif; ?></td>
            <td style="font-size:12px"><?=$dep->format('M j, Y')?><br><span style="color:#94a3b8"><?=$dep->format('H:i')?></span></td>
            <td style="font-weight:800;color:#10b981">₱<?=number_format($b['Pymt_AmountPaid'])?></td>
            <td><div style="font-size:11px;margin-bottom:2px"><?=htmlspecialchars($b['Pymt_Method'])?></div><span class="pill <?=$pmap[$b['Pymt_Status']]??'p-pend'?>"><?=$b['Pymt_Status']?></span></td>
            <td><span class="pill <?=$smap[$b['Book_Status']]??'p-pend'?>"><?=$b['Book_Status']?></span></td>
            <td style="text-align:center;white-space:nowrap">
              <?php if(!$is_canc): ?>
              <button class="ab ab-edit" onclick="openEditBooking(<?=htmlspecialchars(json_encode($b),ENT_QUOTES)?>)">
                <i class="fa-solid fa-pen"></i> Edit
              </button>
              <?php else: ?>
              <span style="font-size:11px;color:#94a3b8"><i class="fa-solid fa-lock"></i> Locked</span>
              <?php endif; ?>
              <a href="provider_view.php?delete_booking=<?=$b['Book_Id']?>&view=bookings"
                class="ab ab-del"
                onclick="return confirm('Delete booking <?=htmlspecialchars($b['Book_Ref']??'')?>? This cannot be undone.')">
                <i class="fa-solid fa-trash"></i>
              </a>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
      <?php if(!empty($bookings)): ?>
      <div style="padding:10px 16px;border-top:1px solid #fdf2f8;font-size:12px;color:#64748b;display:flex;justify-content:space-between;background:var(--sk-lighter)">
        <span><?=count($bookings)?> records</span>
        <span>Total Revenue: <strong style="color:var(--sk)">₱<?=number_format(array_sum(array_column($bookings,'Pymt_AmountPaid')))?></strong></span>
      </div>
      <?php endif; ?>
    </div>

    <?php elseif($view==='passengers'): ?>
    <!-- ════ PASSENGERS ════ -->
    <div class="tbl-wrap">
      <div class="tbl-head"><h3>👥 Passenger List — <?=htmlspecialchars($pname)?></h3><span style="font-size:12px;color:#64748b"><?=count($passengers)?> passengers</span></div>
      <table>
        <thead><tr><th>Passenger</th><th>Passport No</th><th>Booking Ref</th><th>Flight</th><th>Route</th><th>Travel Date</th><th>Fare Paid</th><th>Status</th></tr></thead>
        <tbody>
        <?php if(empty($passengers)): ?>
          <tr><td colspan="8" class="empty-cell"><div style="font-size:36px;margin-bottom:10px">👥</div><div style="font-weight:700">No passengers yet</div></td></tr>
        <?php else: foreach($passengers as $p): $smap=['Confirmed'=>'p-conf','Pending'=>'p-pend','Cancelled'=>'p-cancel']; ?>
          <tr>
            <td><div style="font-weight:700"><?=htmlspecialchars($p['Pass_FName'].' '.$p['Pass_LName'])?></div><div style="font-size:11px;color:#94a3b8"><?=htmlspecialchars($p['User_Email'])?></div></td>
            <td style="font-family:monospace;font-weight:700;letter-spacing:.05em"><?=htmlspecialchars($p['Pass_PassNo']??'—')?></td>
            <td><span style="font-weight:800;color:var(--sk);font-size:12px"><?=htmlspecialchars($p['Book_Ref'])?></span></td>
            <td style="font-weight:700;color:var(--sk)"><?=htmlspecialchars($p['Flght_No'])?></td>
            <td><b><?=$p['Flght_DepAir']?></b> <span style="color:var(--sk)">→</span> <b><?=$p['Flght_ArrAir']?></b></td>
            <td style="font-size:12px;color:#64748b"><?=$p['Book_Date']?></td>
            <td style="font-weight:800;color:#10b981">₱<?=number_format($p['Pymt_AmountPaid'])?></td>
            <td><span class="pill <?=$smap[$p['Book_Status']]??'p-pend'?>"><?=$p['Book_Status']?></span></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <?php elseif($view==='analytics'): ?>
    <!-- ════ ANALYTICS ════ -->
    <div class="analytics-grid">
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px">
          <div><div style="font-size:14px;font-weight:800;color:var(--dark)">📊 Revenue & Bookings</div><div style="font-size:12px;color:#94a3b8;margin-top:2px">Last 6 months performance</div></div>
        </div>
        <canvas id="mainChart" height="110"></canvas>
      </div>
      <div class="card">
        <div style="font-size:14px;font-weight:800;color:var(--dark);margin-bottom:3px">✈️ Flight Status</div>
        <div style="font-size:12px;color:#94a3b8;margin-bottom:16px">Current distribution</div>
        <canvas id="statusChart" height="160"></canvas>
        <div style="margin-top:14px;display:flex;flex-direction:column;gap:8px">
          <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700"><span style="color:#10b981">● Active</span><span><?=$active_f?></span></div>
          <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700"><span style="color:#ef4444">● Cancelled</span><span><?=$cancelled_f?></span></div>
          <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700"><span style="color:#0ea5e9">● Completed</span><span><?=$completed_f?></span></div>
        </div>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:14px">
      <?php foreach([['Total Flights',$total_f,'#0ea5e9'],['Total Bookings',$total_bk,'#8b5cf6'],['Passengers',count($passengers),'#10b981'],['Revenue','₱'.number_format($revenue),'#f59e0b']] as [$l,$v,$c]): ?>
      <div class="kpi" style="cursor:default"><div class="kpi-lbl"><?=$l?></div><div class="kpi-val" style="color:<?=$c?>;font-size:22px"><?=$v?></div></div>
      <?php endforeach; ?>
    </div>

    <?php elseif($view==='notifications'): ?>
    <!-- ════ NOTIFICATIONS ════ -->
    <div class="form-section">
      <div class="fs-title">🔔 Notifications</div>
      <div class="fs-sub">Recent activity on your airline account</div>
      <?php
      $notifs=[];
      if($pend_bk>0) $notifs[]=['#f59e0b',"⏳ $pend_bk pending booking".($pend_bk>1?'s':'')." waiting for review",'Go to Booking Management',date('H:i')];
      foreach(array_slice($bookings,0,6) as $bk) $notifs[]=['#10b981',"New booking {$bk['Book_Ref']} — {$bk['User_FName']} {$bk['User_LName']}","Flight {$bk['Flght_No']} · ₱".number_format($bk['Pymt_AmountPaid']),$bk['Book_Date']];
      foreach(array_slice($flights,0,4) as $fl) $notifs[]=['#0ea5e9',"Flight {$fl['Flght_No']} ({$fl['Flght_DepAir']}→{$fl['Flght_ArrAir']}) is ".strtolower($fl['Flight_Status']),'₱'.number_format($fl['Flight_Price']).' economy',date('Y-m-d',strtotime($fl['Flght_DepTime']))];
      if(empty($notifs)) $notifs[]=['#94a3b8','All caught up — no notifications yet','Check back when you add flights or receive bookings',date('Y-m-d')];
      foreach($notifs as [$color,$title,$sub,$time]): ?>
      <div class="notif-item">
        <div class="notif-dot" style="background:<?=$color?>"></div>
        <div class="notif-body"><div class="notif-title"><?=htmlspecialchars($title)?></div><div class="notif-sub"><?=htmlspecialchars($sub)?></div></div>
        <div class="notif-time"><?=htmlspecialchars($time)?></div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php elseif($view==='profile'): ?>
    <!-- ════ PROFILE ════ -->
    <div class="profile-layout">
      <div class="profile-card">
        <div class="profile-banner"></div>
        <div class="profile-avatar-wrap">
          <div class="profile-avatar"><?=$badge_ini?></div>
          <div class="profile-display-name"><?=htmlspecialchars($admin_name)?></div>
          <div class="profile-role-tag"><i class="fa-solid fa-shield-halved" style="font-size:10px"></i> Travel Provider Admin</div>
          <div class="profile-airline-tag">✈️ <?=htmlspecialchars($pname)?></div>
        </div>
        <div class="p-info-list">
          <?php foreach([['fa-user-tie','Admin Name',$admin_name],['fa-shield-halved','Role','Travel Provider Admin'],['fa-plane','Airline',$pname],['fa-tag','Type',$ptype],['fa-envelope','Email',$pemail],['fa-phone','Phone',$pphone?:'—'],['fa-globe','Country',$pcountry?:'—'],['fa-hashtag','Provider ID','#'.$pid]] as [$ico,$lbl,$val]): ?>
          <div class="pil"><div class="pil-icon"><i class="fa-solid <?=$ico?>"></i></div><div><div class="pil-label"><?=$lbl?></div><div class="pil-val"><?=htmlspecialchars($val)?></div></div></div>
          <?php endforeach; ?>
          <div class="pil"><div class="pil-icon"><i class="fa-solid fa-circle-check"></i></div><div><div class="pil-label">Status</div><span class="pill p-active" style="margin-top:3px"><i class="fa-solid fa-circle-check"></i> Active</span></div></div>
        </div>
      </div>
      <div>
        <form method="POST" action="provider_view.php?view=profile">
          <input type="hidden" name="action" value="update_profile">
          <div class="form-section">
            <div class="fs-title">✏️ Edit Admin Profile</div>
            <div class="fs-sub">Update your Travel Provider Admin account information</div>
            <div class="fgrid">
              <div class="fg" style="grid-column:1/-1">
                <label><i class="fa-solid fa-user-tie" style="color:var(--sk)"></i> Admin Full Name *</label>
                <input type="text" name="admin_fullname" value="<?=htmlspecialchars($admin_name)?>" placeholder="e.g. Juan Dela Cruz" required>
              </div>
              <div class="fg"><label>Company / Airline Name</label><input type="text" name="prov_name" value="<?=htmlspecialchars($pname)?>" required></div>
              <div class="fg"><label>Provider Type</label><input type="text" name="prov_type" value="Airline" readonly style="background:#fdf2f8;color:#be185d;font-weight:700;cursor:not-allowed"></div>
              <div class="fg"><label>Email Address</label><input type="email" name="prov_email" value="<?=htmlspecialchars($pemail)?>" required></div>
              <div class="fg"><label>Phone Number</label><input type="text" name="prov_phone" value="<?=htmlspecialchars($pphone)?>"></div>
              <div class="fg"><label>Country / Region</label><input type="text" name="prov_country" value="<?=htmlspecialchars($pcountry)?>"></div>
              <div class="fg"><label>Role (read-only)</label><input type="text" value="Travel Provider Admin" readonly></div>
            </div>
            <button type="submit" class="btn-save"><i class="fa-solid fa-save"></i> Save Profile</button>
          </div>
        </form>
        <form method="POST" action="provider_view.php?view=profile">
          <input type="hidden" name="action" value="change_password">
          <div class="form-section">
            <div class="fs-title">🔑 Change Password</div>
            <div class="fs-sub">Update your login password</div>
            <div class="fgrid">
              <div class="fg"><label>Current Password</label><input type="password" name="cur_pass" placeholder="Enter current password" required></div>
              <div class="fg"><label>New Password</label><input type="password" name="new_pass" id="np-inp" placeholder="Min 6 characters" required oninput="pwStr(this)"><div class="sbar"><div class="sfill" id="np-bar"></div></div><div class="slbl" id="np-lbl"></div></div>
              <div class="fg"><label>Confirm New Password</label><input type="password" name="cnf_pass" placeholder="Repeat new password" oninput="matchPw(this)"></div>
            </div>
            <button type="submit" class="btn-save"><i class="fa-solid fa-lock"></i> Change Password</button>
          </div>
        </form>
      </div>
    </div>

    <?php elseif($view==='company'): ?>
    <!-- ════ COMPANY ════ -->
    <div class="profile-layout">
      <div class="profile-card">
        <div class="profile-banner" style="background:linear-gradient(135deg,#1e293b,#0f172a)"></div>
        <div class="profile-avatar-wrap">
          <div class="profile-avatar"><?=$badge_ini?></div>
          <div class="profile-display-name"><?=htmlspecialchars($pname)?></div>
          <div class="profile-role-tag">✈️ <?=htmlspecialchars($ptype)?></div>
        </div>
        <div class="p-info-list">
          <?php foreach([['fa-plane','Total Flights',$total_f,'#0ea5e9'],['fa-ticket','Total Bookings',$total_bk,'#8b5cf6'],['fa-users','Passengers',count($passengers),'#10b981'],['fa-peso-sign','Revenue','₱'.number_format($revenue),'#f59e0b']] as [$ico,$lbl,$val,$clr]): ?>
          <div class="pil"><div class="pil-icon"><i class="fa-solid <?=$ico?>"></i></div><div><div class="pil-label"><?=$lbl?></div><div class="pil-val" style="color:<?=$clr?>"><?=$val?></div></div></div>
          <?php endforeach; ?>
        </div>
      </div>
      <form method="POST" action="provider_view.php?view=company">
        <input type="hidden" name="action" value="update_profile">
        <div class="form-section">
          <div class="fs-title">🏢 Airline / Company Information</div>
          <div class="fs-sub">Update your company details visible to the platform</div>
          <div class="fgrid">
            <div class="fg"><label>Company / Airline Name</label><input type="text" name="prov_name" value="<?=htmlspecialchars($pname)?>" required></div>
            <div class="fg"><label>Provider Type</label><input type="text" name="prov_type" value="Airline" readonly style="background:#fdf2f8;color:#be185d;font-weight:700;cursor:not-allowed"></div>
            <div class="fg"><label>Country / Region</label><input type="text" name="prov_country" value="<?=htmlspecialchars($pcountry)?>"></div>
            <div class="fg"><label>Business Phone</label><input type="text" name="prov_phone" value="<?=htmlspecialchars($pphone)?>"></div>
            <div class="fg"><label>Business Email</label><input type="email" name="prov_email" value="<?=htmlspecialchars($pemail)?>" required></div>
            <div class="fg"><label>Provider ID (read-only)</label><input type="text" value="#<?=$pid?>" readonly></div>
          </div>
          <input type="hidden" name="admin_fullname" value="<?=htmlspecialchars($admin_name)?>">
          <button type="submit" class="btn-save"><i class="fa-solid fa-save"></i> Save Company Info</button>
        </div>
      </form>
    </div>

    <?php elseif($view==='settings'): ?>
    <!-- ════ SETTINGS ════ -->
    <div style="max-width:680px">
      <div class="form-section">
        <div class="fs-title">⚙️ Account Settings</div>
        <div class="fs-sub">Your current portal configuration</div>
        <?php foreach([['Portal Access','Full access to manage your airline flights, bookings, schedules and pricing.','sr-on','✅ Enabled'],['Email Notifications','Receive email alerts when new bookings are made on your flights.','sr-on','✅ Enabled'],['Two-Factor Auth','Extra security layer for your provider admin account.','sr-warn','⚠️ Not set up']] as [$title,$desc,$cls,$label]): ?>
        <div class="setting-row"><div><div class="sr-title"><?=$title?></div><div class="sr-desc"><?=$desc?></div></div><span class="sr-badge <?=$cls?>"><?=$label?></span></div>
        <?php endforeach; ?>
      </div>
      <div class="form-section">
        <div class="fs-title" style="color:#be123c">🔒 Account Scope & Restrictions</div>
        <div class="fs-sub">As a Travel Provider Admin, your access is limited to your own airline only</div>
        <?php foreach([['❌ Manage other airlines','Only the Super Admin can view or manage other provider accounts.','#fee2e2','#991b1b'],['❌ Manage platform users','Customer/user management belongs to the Super Admin.','#fee2e2','#991b1b'],['❌ System-wide settings','Platform configuration and system controls are Super Admin only.','#fee2e2','#991b1b'],['✅ Manage your own flights','Add, edit, schedule and deactivate flights for your airline.','#d1fae5','#065f46'],['✅ View your bookings','View all customer bookings on your flights (read-only).','#d1fae5','#065f46'],['✅ Set your own pricing','Update Economy and Business class prices for your routes.','#d1fae5','#065f46'],['✅ View your passengers','Access the full passenger list for your flights.','#d1fae5','#065f46']] as [$lbl,$desc,$bg,$clr]): ?>
        <div class="restriction-item"><div class="ri-label" style="color:<?=$clr?>"><?=$lbl?></div><div class="ri-desc"><?=$desc?></div></div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div>

<!-- ══ EDIT BOOKING MODAL ══════════════════════════════════════ -->
<div class="modal-bg" id="booking-modal">
  <div class="modal-box" style="max-width:480px">
    <div class="modal-hero" style="background:linear-gradient(135deg,#0f172a,#1e293b)">
      <button class="modal-hero-close" onclick="closeBookingModal()">✕</button>
      <div style="display:flex;align-items:center;gap:14px">
        <div style="width:48px;height:48px;background:rgba(255,255,255,.1);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0">📋</div>
        <div>
          <div class="modal-hero-title" id="bm-title">Edit Booking</div>
          <div class="modal-hero-sub" id="bm-ref"></div>
        </div>
      </div>
      <!-- Flight strip -->
      <div style="display:flex;align-items:center;justify-content:space-between;margin-top:16px;background:rgba(255,255,255,.08);border-radius:10px;padding:12px 16px">
        <div style="text-align:center">
          <div style="font-size:24px;font-weight:900;color:#fff" id="bm-dep-t"></div>
          <div style="font-size:12px;font-weight:700;color:#94a3b8" id="bm-dep-a"></div>
        </div>
        <div style="flex:1;text-align:center">
          <div style="font-size:11px;color:#475569;background:#1e293b;padding:3px 10px;border-radius:20px;display:inline-block" id="bm-fno"></div>
          <div style="height:1px;background:rgba(255,255,255,.1);margin:6px 16px"></div>
          <div style="color:var(--sk);font-size:16px">✈</div>
        </div>
        <div style="text-align:center">
          <div style="font-size:24px;font-weight:900;color:#fff" id="bm-arr-t"></div>
          <div style="font-size:12px;font-weight:700;color:#94a3b8" id="bm-arr-a"></div>
        </div>
      </div>
    </div>

    <div style="padding:20px 24px">
      <!-- Traveller & amount summary -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:18px">
        <div style="background:var(--sk-lighter);border-radius:10px;padding:12px;border:1px solid var(--sk-pink2)">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#94a3b8;margin-bottom:5px">Traveller</div>
          <div style="font-weight:700;font-size:13px" id="bm-user"></div>
          <div style="font-size:11px;color:#94a3b8" id="bm-email"></div>
        </div>
        <div style="background:var(--sk-lighter);border-radius:10px;padding:12px;border:1px solid var(--sk-pink2)">
          <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#94a3b8;margin-bottom:5px">Amount</div>
          <div style="font-weight:900;font-size:20px;color:var(--sk)" id="bm-amount"></div>
          <div style="font-size:11px;color:#94a3b8" id="bm-pay"></div>
        </div>
      </div>

      <!-- Status update -->
      <div style="border-top:1px solid var(--sk-light);padding-top:16px">
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#94a3b8;margin-bottom:10px">Update Booking Status</div>

        <div id="bm-locked" style="display:none;background:#fef2f2;border:1.5px solid #fecaca;border-radius:10px;padding:14px;text-align:center;margin-bottom:12px">
          <div style="font-size:24px;margin-bottom:4px">🔒</div>
          <div style="font-weight:700;font-size:13px;color:#991b1b">Cancelled bookings cannot be modified</div>
        </div>

        <form method="POST" action="provider_view.php?view=bookings" id="booking-form">
          <input type="hidden" name="action" value="update_booking">
          <input type="hidden" name="book_id" id="bm-bid">
          <div id="bm-status-opts">
            <div class="status-opt" onclick="pickBkStatus('Confirmed',this)">
              <input type="radio" name="status" value="Confirmed"> <span>✅</span>
              <div><div style="font-size:13px;font-weight:700">Confirmed</div><div style="font-size:11px;color:#64748b">Payment marked as Paid</div></div>
            </div>
            <div class="status-opt" onclick="pickBkStatus('Cancelled',this)">
              <input type="radio" name="status" value="Cancelled"> <span>❌</span>
              <div><div style="font-size:13px;font-weight:700">Cancelled</div><div style="font-size:11px;color:#64748b">Payment marked as Refunded</div></div>
            </div>
          </div>

          <div style="display:flex;gap:8px;margin-top:16px">
            <button type="submit" id="bm-save" style="flex:1;background:linear-gradient(135deg,var(--sk),var(--sk-dark));color:#fff;border:none;border-radius:10px;padding:12px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit;display:flex;align-items:center;justify-content:center;gap:7px">
              <i class="fa-solid fa-save"></i> Save Changes
            </button>
            <button type="button" onclick="closeBookingModal()" style="flex:1;background:var(--sk-lighter);color:#64748b;border:1.5px solid var(--sk-pink2);border-radius:10px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit">
              Close
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- ══ FLIGHT MODAL ══════════════════════════════════════════ -->
<div class="modal-bg" id="flight-modal">
  <div class="modal-box">
    <!-- Hero header -->
    <div class="modal-hero">
      <button class="modal-hero-close" onclick="closeModal()">✕</button>
      <div style="display:flex;align-items:center;gap:14px">
        <div style="width:48px;height:48px;background:rgba(255,255,255,.2);border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0">✈️</div>
        <div>
          <div class="modal-hero-title" id="modal-title">Add New Flight</div>
          <div class="modal-hero-sub" id="modal-sub"><?=htmlspecialchars($pname)?> · Add a new flight route</div>
        </div>
      </div>
    </div>

    <div class="modal-body">
      <form method="POST" action="provider_view.php?view=flights" id="flight-form">
        <input type="hidden" name="action" value="save_flight">
        <input type="hidden" name="flight_id" id="f-id" value="0">

        <div class="m-sec"><i class="fa-solid fa-circle-info"></i> Flight Information</div>
        <div class="fgrid2" style="margin-bottom:12px">
          <div class="fgm"><label>Flight Number *</label><input type="text" name="flight_no" id="f-no" placeholder="e.g. PR101" required></div>
          <div class="fgm"><label>Status</label><select name="fstatus" id="f-status"><option value="active">Active</option><option value="cancelled">Cancelled</option><option value="completed">Completed</option></select></div>
        </div>

        <div class="m-sec"><i class="fa-solid fa-route"></i> Route</div>
        <div class="fgrid2" style="margin-bottom:12px">
          <div class="fgm"><label>Departure Airport *</label>
            <select name="dep_air" id="f-dep" required><option value="">Select origin</option>
              <?php foreach($airports as $a): ?><option value="<?=$a['Air_Code']?>"><?=htmlspecialchars($a['Air_City'])?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?>
            </select>
          </div>
          <div class="fgm"><label>Arrival Airport *</label>
            <select name="arr_air" id="f-arr" required><option value="">Select destination</option>
              <?php foreach($airports as $a): ?><option value="<?=$a['Air_Code']?>"><?=htmlspecialchars($a['Air_City'])?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?>
            </select>
          </div>
          <div class="fgm"><label>Departure Date & Time *</label><input type="datetime-local" name="dep_time" id="f-dep-t" required></div>
          <div class="fgm"><label>Arrival Date & Time *</label><input type="datetime-local" name="arr_time" id="f-arr-t" required></div>
        </div>

        <div class="m-sec"><i class="fa-solid fa-tag"></i> Pricing & Seats</div>
        <div class="fgrid2">
          <div class="fgm"><label>Economy Price (₱) *</label><input type="number" name="price" id="f-price" step="0.01" min="0" placeholder="e.g. 3500" required></div>
          <div class="fgm"><label>Business Price (₱)</label><input type="number" name="price_biz" id="f-price-b" step="0.01" min="0" placeholder="Optional"></div>
          <div class="fgm"><label>Economy Seats *</label><input type="number" name="seats_eco" id="f-seco" min="0" placeholder="e.g. 150" required></div>
          <div class="fgm"><label>Business Seats</label><input type="number" name="seats_biz" id="f-sbiz" min="0" value="0" placeholder="e.g. 20"></div>
        </div>
      </form>
    </div>

    <div class="modal-foot">
      <button class="btn-m-cancel" onclick="closeModal()"><i class="fa-solid fa-xmark"></i> Cancel</button>
      <button class="btn-m-save" onclick="document.getElementById('flight-form').submit()"><i class="fa-solid fa-save"></i> Save Flight</button>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
const AIRLINE = <?=json_encode($pname)?>;

function openAddModal() {
  const modal = document.getElementById('flight-modal');
  if (!modal) return;
  document.getElementById('modal-title').textContent = 'Add New Flight';
  document.getElementById('modal-sub').textContent   = AIRLINE + ' · Add a new flight route';
  document.getElementById('flight-form').reset();
  document.getElementById('f-id').value      = '0';
  document.getElementById('f-no').value      = '';
  document.getElementById('f-price').value   = '';
  document.getElementById('f-price-b').value = '';
  document.getElementById('f-seco').value    = '';
  document.getElementById('f-sbiz').value    = '0';
  document.getElementById('f-dep-t').value   = '';
  document.getElementById('f-arr-t').value   = '';
  modal.classList.add('show');
}
function openEditModal(f) {
  const modal = document.getElementById('flight-modal');
  if (!modal) return;
  document.getElementById('modal-title').textContent = 'Edit Flight ' + f.Flght_No;
  document.getElementById('modal-sub').textContent   = AIRLINE + ' · Update flight details';
  document.getElementById('f-id').value      = f.Flght_Id;
  document.getElementById('f-no').value      = f.Flght_No;
  document.getElementById('f-price').value   = f.Flight_Price;
  document.getElementById('f-price-b').value = f.Flight_PriceBusiness || '';
  document.getElementById('f-seco').value    = f.Flight_SeatsEco;
  document.getElementById('f-sbiz').value    = f.Flight_SeatsBiz || 0;
  document.getElementById('f-dep-t').value   = (f.Flght_DepTime||'').replace(' ','T');
  document.getElementById('f-arr-t').value   = (f.Flght_ArrTime||'').replace(' ','T');
  setOpt('f-dep',    f.Flght_DepAir);
  setOpt('f-arr',    f.Flght_ArrAir);
  setOpt('f-status', f.Flight_Status);
  modal.classList.add('show');
}
function closeModal() { const m=document.getElementById('flight-modal'); if(m) m.classList.remove('show'); }
const _fModal = document.getElementById('flight-modal');
if (_fModal) _fModal.addEventListener('click', function(e){ if(e.target===this) closeModal(); });

const _bModal = document.getElementById('booking-modal');
if (_bModal) _bModal.addEventListener('click', function(e){ if(e.target===this) closeBookingModal(); });

function openEditBooking(b) {
  const dep = b.Flght_DepTime ? b.Flght_DepTime.substring(11,16) : '';
  const arr = b.Flght_ArrTime ? b.Flght_ArrTime.substring(11,16) : '';
  document.getElementById('bm-title').textContent   = 'Edit Booking';
  document.getElementById('bm-ref').textContent     = 'Ref: ' + (b.Book_Ref || '#' + b.Book_Id);
  document.getElementById('bm-dep-t').textContent   = dep;
  document.getElementById('bm-arr-t').textContent   = arr;
  document.getElementById('bm-dep-a').textContent   = b.Flght_DepAir;
  document.getElementById('bm-arr-a').textContent   = b.Flght_ArrAir;
  document.getElementById('bm-fno').textContent     = b.Flght_No;
  document.getElementById('bm-user').textContent    = b.User_FName + ' ' + b.User_LName;
  document.getElementById('bm-email').textContent   = b.User_Email;
  document.getElementById('bm-amount').textContent  = '₱' + parseFloat(b.Pymt_AmountPaid).toLocaleString();
  document.getElementById('bm-pay').textContent     = b.Pymt_Method + ' · ' + b.Pymt_Status;
  document.getElementById('bm-bid').value           = b.Book_Id;

  const isCanc = b.Book_Status === 'Cancelled';
  document.getElementById('bm-locked').style.display      = isCanc ? 'block' : 'none';
  document.getElementById('bm-status-opts').style.display = isCanc ? 'none'  : 'block';
  document.getElementById('bm-save').style.display        = isCanc ? 'none'  : 'flex';

  // Pre-select current status
  document.querySelectorAll('#booking-form .status-opt').forEach(o => { o.classList.remove('sel'); o.querySelector('input').checked = false; });
  document.querySelectorAll('#booking-form input[type=radio]').forEach(r => {
    if (r.value === b.Book_Status) { r.checked = true; r.closest('.status-opt').classList.add('sel'); }
  });

  document.getElementById('booking-modal').classList.add('show');
}
function closeBookingModal() { const m=document.getElementById('booking-modal'); if(m) m.classList.remove('show'); }
function pickBkStatus(val, el) {
  el.closest('form').querySelectorAll('.status-opt').forEach(o => o.classList.remove('sel'));
  el.classList.add('sel');
  el.querySelector('input').checked = true;
}
function setOpt(id, val) {
  const s = document.getElementById(id);
  if (!s) return;
  for (let i = 0; i < s.options.length; i++) {
    if (s.options[i].value === val) { s.selectedIndex = i; break; }
  }
}
function pwStr(inp) {
  const v=inp.value; let s=0;
  if(v.length>=6) s++; if(v.length>=10) s++;
  if(/[A-Z]/.test(v)&&/[0-9]/.test(v)) s++; if(/[^A-Za-z0-9]/.test(v)) s++;
  const ls=[{w:'0%',c:'transparent',t:''},{w:'25%',c:'#ef4444',t:'Weak'},{w:'50%',c:'#f59e0b',t:'Fair'},{w:'75%',c:'#0ea5e9',t:'Good'},{w:'100%',c:'#10b981',t:'Strong'}];
  const l=ls[Math.min(s,4)];
  document.getElementById('np-bar').style.cssText=`width:${l.w};background:${l.c}`;
  const lb=document.getElementById('np-lbl'); lb.textContent=l.t; lb.style.color=l.c;
}
function matchPw(inp) {
  inp.style.borderColor=inp.value===document.getElementById('np-inp').value?'#10b981':'#ef4444';
}

<?php if($view==='analytics'): ?>
new Chart(document.getElementById('mainChart').getContext('2d'),{
  type:'bar',
  data:{labels:<?=json_encode($monthly_labels)?>,datasets:[
    {label:'Revenue',data:<?=json_encode($monthly_rev)?>,backgroundColor:'rgba(225,29,72,.8)',borderColor:'#e11d48',borderWidth:2,borderRadius:6,yAxisID:'y'},
    {label:'Bookings',data:<?=json_encode($monthly_bk)?>,type:'line',backgroundColor:'rgba(139,92,246,.1)',borderColor:'#8b5cf6',borderWidth:2,yAxisID:'y1',tension:.4,pointRadius:5,pointBackgroundColor:'#8b5cf6',fill:true}
  ]},
  options:{responsive:true,interaction:{mode:'index',intersect:false},plugins:{legend:{display:false}},
    scales:{y:{position:'left',grid:{color:'#fce7f3'},ticks:{callback:v=>'₱'+(v>=1000?Math.round(v/1000)+'k':v),font:{size:11}}},y1:{position:'right',grid:{drawOnChartArea:false},ticks:{font:{size:11}}},x:{grid:{display:false},ticks:{font:{size:11}}}}}
});
new Chart(document.getElementById('statusChart').getContext('2d'),{
  type:'doughnut',
  data:{labels:['Active','Cancelled','Completed'],datasets:[{data:[<?=$active_f?>,<?=$cancelled_f?>,<?=$completed_f?>],backgroundColor:['#10b981','#ef4444','#0ea5e9'],borderWidth:0,hoverOffset:6}]},
  options:{responsive:true,cutout:'72%',plugins:{legend:{display:false}}}
});
<?php endif; ?>
</script>
</body>
</html>