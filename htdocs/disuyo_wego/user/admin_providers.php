<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['is_admin']) || !$_SESSION['is_admin']) { header('Location: login.php'); exit; }

$msg = ''; $msg_type = 'success';
$view = $_GET['view'] ?? 'providers'; // providers | pending

// ── APPROVE Provider (pending → active) ───────────────────────────────────────
if (isset($_GET['approve'])) {
    $id   = intval($_GET['approve']);
    $prov = $conn->query("SELECT TProv_Name FROM travel_provider WHERE TProv_Id=$id AND TProv_Status='pending'")->fetch_assoc();
    if ($prov) {
        $conn->query("UPDATE travel_provider SET TProv_Status='active' WHERE TProv_Id=$id");
        $msg = "✅ <strong>{$prov['TProv_Name']}</strong> has been approved and can now log in to the Provider Portal.";
    }
}

// ── REJECT Provider (pending → inactive) ──────────────────────────────────────
if (isset($_GET['reject'])) {
    $id   = intval($_GET['reject']);
    $prov = $conn->query("SELECT TProv_Name FROM travel_provider WHERE TProv_Id=$id")->fetch_assoc();
    if ($prov) {
        $conn->query("UPDATE travel_provider SET TProv_Status='inactive' WHERE TProv_Id=$id");
        $msg = "❌ <strong>{$prov['TProv_Name']}</strong> application has been rejected.";
        $msg_type = 'danger';
    }
}

// ── CREATE Provider (Super Admin creates directly — auto-approved) ─────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $name    = sanitize($conn, trim($_POST['name']    ?? ''));
    $email   = sanitize($conn, trim($_POST['email']   ?? ''));
    $phone   = sanitize($conn, trim($_POST['phone']   ?? ''));
    $country = sanitize($conn, trim($_POST['country'] ?? ''));
    $type    = sanitize($conn, trim($_POST['type']    ?? 'Airline'));
    $pass    = trim($_POST['pass'] ?? '');
    $status  = 'active'; // Admin-created accounts are immediately active

    if (!$name || !$email || !$pass) {
        $msg = 'Company name, email and password are required.'; $msg_type = 'danger';
    } else {
        $dup = $conn->query("SELECT TProv_Id FROM travel_provider WHERE TProv_Email='$email'")->fetch_assoc();
        if ($dup) {
            $msg = 'A provider with that email already exists.'; $msg_type = 'danger';
        } else {
            $hashed = password_hash($pass, PASSWORD_DEFAULT);
            $aname  = sanitize($conn, trim($_POST['admin_name'] ?? $name));
            $insert = $conn->query("INSERT INTO travel_provider 
                (TProv_Name, TProv_Email, TProv_Pass, TProv_Phone, TProv_Country, TProv_Type, TProv_Status, TProv_AdminName)
                VALUES ('$name','$email','$hashed','$phone','$country','$type','active','$aname')");
            if ($insert) {
                $msg = "✅ Provider account for <strong>$name</strong> created. They can now log in with <strong>$email</strong>.";
            } else {
                $msg = "❌ Database error: ".$conn->error; $msg_type = 'danger';
            }
        }
    }
}

// ── UPDATE Provider ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    $id      = intval($_POST['prov_id'] ?? 0);
    $name    = sanitize($conn, trim($_POST['name']    ?? ''));
    $email   = sanitize($conn, trim($_POST['email']   ?? ''));
    $phone   = sanitize($conn, trim($_POST['phone']   ?? ''));
    $country = sanitize($conn, trim($_POST['country'] ?? ''));
    $type    = sanitize($conn, trim($_POST['type']    ?? 'Airline'));
    $pass    = trim($_POST['pass'] ?? '');
    $status  = sanitize($conn, $_POST['status'] ?? 'active');

    if (!$id || !$name || !$email) {
        $msg = 'Name and email are required.'; $msg_type = 'danger';
    } else {
        $dup = $conn->query("SELECT TProv_Id FROM travel_provider WHERE TProv_Email='$email' AND TProv_Id!=$id")->fetch_assoc();
        if ($dup) {
            $msg = 'Another provider already uses that email.'; $msg_type = 'danger';
        } else {
            if ($pass) {
                $hashed = password_hash($pass, PASSWORD_DEFAULT);
                $conn->query("UPDATE travel_provider SET TProv_Name='$name',TProv_Email='$email',TProv_Pass='$hashed',
                    TProv_Phone='$phone',TProv_Country='$country',TProv_Type='$type',TProv_Status='$status'
                    WHERE TProv_Id=$id");
            } else {
                $conn->query("UPDATE travel_provider SET TProv_Name='$name',TProv_Email='$email',
                    TProv_Phone='$phone',TProv_Country='$country',TProv_Type='$type',TProv_Status='$status'
                    WHERE TProv_Id=$id");
            }
            $msg = "Provider <strong>$name</strong> updated successfully.";
        }
    }
}

// ── TOGGLE Status ─────────────────────────────────────────────────────────────
if (isset($_GET['toggle'])) {
    $id  = intval($_GET['toggle']);
    $cur = $conn->query("SELECT TProv_Status,TProv_Name FROM travel_provider WHERE TProv_Id=$id")->fetch_assoc();
    if ($cur) {
        $new = $cur['TProv_Status'] === 'active' ? 'inactive' : 'active';
        $conn->query("UPDATE travel_provider SET TProv_Status='$new' WHERE TProv_Id=$id");
        $msg = "Provider <strong>{$cur['TProv_Name']}</strong> set to <strong>$new</strong>.";
        if ($new === 'inactive') $msg_type = 'danger';
    }
}

// ── DELETE (soft — deactivate) ────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id   = intval($_GET['delete']);
    $prov = $conn->query("SELECT TProv_Name FROM travel_provider WHERE TProv_Id=$id")->fetch_assoc();
    if ($prov) {
        $conn->query("UPDATE travel_provider SET TProv_Status='inactive' WHERE TProv_Id=$id");
        $msg = "Provider <strong>{$prov['TProv_Name']}</strong> has been deactivated.";
        $msg_type = 'danger';
    }
}

// ── FETCH Data ────────────────────────────────────────────────────────────────
$search = sanitize($conn, $_GET['search'] ?? '');
$filter = sanitize($conn, $_GET['filter'] ?? '');

// Pending registrations
$pending_res = $conn->query("SELECT * FROM travel_provider WHERE TProv_Status='pending' ORDER BY TProv_Id DESC");
$pending = [];
if ($pending_res) while ($r = $pending_res->fetch_assoc()) $pending[] = $r;
$pending_count = count($pending);

// Active + inactive providers
$where = "tp.TProv_Status != 'pending'";
if ($search) $where .= " AND (tp.TProv_Name LIKE '%$search%' OR tp.TProv_Email LIKE '%$search%' OR tp.TProv_Country LIKE '%$search%' OR tp.TProv_Type LIKE '%$search%')";
if ($filter) $where .= " AND tp.TProv_Status='$filter'";

$providers = [];
$res = $conn->query("SELECT tp.*,
    (SELECT COUNT(*) FROM Flight f WHERE f.TProv_Id=tp.TProv_Id) AS flight_count,
    (SELECT COUNT(*) FROM Booking b WHERE b.TProv_Id=tp.TProv_Id) AS booking_count,
    (SELECT COALESCE(SUM(p.Pymt_AmountPaid),0) FROM Booking b JOIN Payment p ON b.Pymt_Id=p.Pymt_Id WHERE b.TProv_Id=tp.TProv_Id AND p.Pymt_Status='Paid') AS total_revenue
    FROM travel_provider tp WHERE $where ORDER BY tp.TProv_Id DESC");
if ($res) while ($r = $res->fetch_assoc()) $providers[] = $r;

// KPIs
$total_prov   = $conn->query("SELECT COUNT(*) c FROM travel_provider WHERE TProv_Status != 'pending'")->fetch_assoc()['c'];
$active_prov  = $conn->query("SELECT COUNT(*) c FROM travel_provider WHERE TProv_Status='active'")->fetch_assoc()['c'];
$inactive_prov= $conn->query("SELECT COUNT(*) c FROM travel_provider WHERE TProv_Status='inactive'")->fetch_assoc()['c'];
$total_flights= $conn->query("SELECT COUNT(*) c FROM Flight")->fetch_assoc()['c'];

// For sidebar badges
$pend_bookings = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Pending'")->fetch_assoc()['c'];
$conf_bookings = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$canc_bookings = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Travel Providers – Admin · Wego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{background:#f1f5f9;font-family:'Outfit',sans-serif;display:flex;min-height:100vh;color:#0f172a}

/* ── SIDEBAR ── */
.sidebar{width:230px;background:#0f172a;min-height:100vh;display:flex;flex-direction:column;position:fixed;left:0;top:0;z-index:10}
.sb-brand{padding:20px 18px;border-bottom:1px solid #1e293b}
.sb-logo{font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;color:#fff}
.sb-logo .pk{color:#fda4af}.sb-logo .dot{color:#fda4af;font-size:26px}
.sb-sub{font-size:11px;color:#64748b;margin-top:2px}
.sb-nav{padding:16px 10px;flex:1}
.sb-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#475569;padding:0 8px;margin:16px 0 6px}
.sb-btn{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;font-size:13px;font-weight:600;color:#94a3b8;cursor:pointer;transition:all .15s;text-decoration:none;border:none;background:transparent;width:100%;text-align:left;margin-bottom:2px}
.sb-btn:hover{background:#1e293b;color:#fff}
.sb-btn.active{background:linear-gradient(135deg,#e11d48,#be123c);color:#fff}
.sb-btn .icon{font-size:15px;width:20px;text-align:center}
.sb-badge{border-radius:20px;padding:1px 7px;font-size:10px;font-weight:700;margin-left:auto;background:#ef4444;color:#fff}
.sb-badge.warn{background:#f59e0b}
.sb-badge.green{background:#10b981}
.sb-badge.pink{background:#e11d48}
.sb-footer{padding:16px;border-top:1px solid #1e293b}
.sb-user{font-size:12px;color:#64748b;margin-bottom:10px;display:flex;align-items:center;gap:6px}
.sb-logout{display:block;text-align:center;background:#1e293b;color:#94a3b8;border-radius:8px;padding:8px;font-size:13px;font-weight:600;text-decoration:none;transition:all .15s}
.sb-logout:hover{background:#ef4444;color:#fff}

/* ── MAIN ── */
.main{margin-left:230px;flex:1;padding:24px}

/* ── PAGE HEADER ── */
.page-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:22px}
.page-title{font-size:24px;font-weight:900}
.page-sub{font-size:13px;color:#64748b;margin-top:3px}
.btn-add{background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;border:none;border-radius:10px;padding:11px 22px;font-size:14px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:8px;font-family:inherit;box-shadow:0 4px 14px rgba(225,29,72,.3);transition:all .15s;text-decoration:none}
.btn-add:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(225,29,72,.4)}

/* ── KPI GRID ── */
.kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:22px}
.kpi-card{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;padding:18px 20px;transition:all .15s}
.kpi-card:hover{border-color:#fda4af;transform:translateY(-2px);box-shadow:0 4px 16px rgba(225,29,72,.1)}
.kpi-icon{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px;margin-bottom:12px}
.kpi-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:5px}
.kpi-val{font-size:30px;font-weight:900;line-height:1}
.kpi-sub{font-size:12px;color:#64748b;margin-top:4px}

/* ── PENDING ALERT ── */
.pending-alert{background:linear-gradient(135deg,#fff7ed,#fef3c7);border:1.5px solid #fcd34d;
  border-radius:14px;padding:16px 20px;margin-bottom:18px;display:flex;align-items:center;gap:14px}
.pending-alert-icon{font-size:28px;flex-shrink:0}
.pending-alert-title{font-size:14px;font-weight:800;color:#92400e}
.pending-alert-sub{font-size:12px;color:#78350f;margin-top:2px}
.pending-alert-btn{margin-left:auto;background:#f59e0b;color:#fff;border:none;border-radius:8px;padding:8px 18px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;white-space:nowrap;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
.pending-alert-btn:hover{background:#d97706}

/* ── VIEW TABS ── */
.view-tabs{display:flex;gap:8px;margin-bottom:18px}
.vtab{padding:9px 20px;border-radius:10px;border:1.5px solid #e2e8f0;background:#fff;font-size:13px;font-weight:700;cursor:pointer;text-decoration:none;color:#64748b;transition:all .15s;display:flex;align-items:center;gap:7px}
.vtab:hover{border-color:#e11d48;color:#e11d48}
.vtab.on{background:#e11d48;color:#fff;border-color:#e11d48}
.vtab .badge{background:rgba(255,255,255,.3);color:#fff;border-radius:20px;padding:1px 7px;font-size:10px;font-weight:700}
.vtab:not(.on) .badge{background:#fce7f3;color:#e11d48}

/* ── FILTER BAR ── */
.filter-bar{background:#fff;border:1.5px solid #e2e8f0;border-radius:12px;padding:12px 16px;display:flex;gap:10px;align-items:center;margin-bottom:18px}
.search-wrap{flex:1;position:relative}
.search-wrap i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:13px}
.search-inp{width:100%;background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:8px;padding:9px 12px 9px 36px;font-size:13px;outline:none;font-family:inherit;transition:border .15s}
.search-inp:focus{border-color:#e11d48;background:#fff}
.filter-pill{padding:8px 16px;border-radius:8px;border:1.5px solid #e2e8f0;background:#f8fafc;font-size:12px;font-weight:700;cursor:pointer;text-decoration:none;color:#64748b;transition:all .15s;white-space:nowrap}
.filter-pill:hover,.filter-pill.on{border-color:#e11d48;color:#e11d48;background:#fff5f7}
.filter-pill.on{background:#e11d48;color:#fff}
.btn-search{background:#e11d48;color:#fff;border:none;border-radius:8px;padding:9px 18px;font-size:13px;font-weight:700;cursor:pointer}

/* ── TABLE ── */
.tbl-wrap{background:#fff;border:1.5px solid #e2e8f0;border-radius:16px;overflow:hidden}
.tbl-head{padding:16px 22px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center}
.tbl-head h3{font-size:15px;font-weight:800}
table{width:100%;border-collapse:collapse}
th{background:#f8fafc;padding:11px 16px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#64748b;border-bottom:1px solid #e2e8f0}
td{padding:14px 16px;border-top:1px solid #f1f5f9;font-size:13px;vertical-align:middle}
tr:hover td{background:#fdf2f4}
.empty-row{text-align:center;padding:60px 24px;color:#64748b}

/* ── PROVIDER AVATAR ── */
.prov-row{display:flex;align-items:center;gap:12px}
.prov-avatar{width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;flex-shrink:0}
.prov-name{font-weight:700;color:#0f172a;font-size:14px}
.prov-email{font-size:11px;color:#94a3b8;margin-top:2px}
.prov-phone{font-size:11px;color:#94a3b8}

/* ── PILLS ── */
.pill{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;display:inline-block}
.pill-active{background:#d1fae5;color:#065f46}
.pill-inactive{background:#fee2e2;color:#991b1b}
.pill-pending{background:#fef3c7;color:#92400e}
.pill-type{background:#e0f2fe;color:#0369a1}

/* ── ACTION BUTTONS ── */
.act-btn{border:none;border-radius:7px;padding:6px 11px;font-size:11px;font-weight:700;cursor:pointer;transition:all .15s;display:inline-flex;align-items:center;gap:4px;font-family:inherit}
.act-view{background:#fce7f3;color:#be185d}
.act-view:hover{background:#e11d48;color:#fff}
.act-approve{background:#d1fae5;color:#065f46}
.act-approve:hover{background:#10b981;color:#fff}
.act-reject{background:#fee2e2;color:#991b1b}
.act-reject:hover{background:#ef4444;color:#fff}
.act-edit{background:#e0f2fe;color:#0369a1}
.act-edit:hover{background:#0ea5e9;color:#fff}
.act-toggle{background:#fef3c7;color:#92400e}
.act-toggle:hover{background:#f59e0b;color:#fff}
.act-del{background:#fee2e2;color:#991b1b}
.act-del:hover{background:#ef4444;color:#fff}

/* ── PENDING ROW HIGHLIGHT ── */
.pending-row td{background:#fffbeb!important}
.pending-row:hover td{background:#fef3c7!important}

/* ── PORTAL INFO ── */
.portal-access{font-size:11px;font-weight:700}
.portal-yes{color:#10b981}
.portal-no{color:#ef4444}
.portal-pending{color:#f59e0b}

/* ── STAT ── */
.stat-badge{display:inline-flex;align-items:center;gap:4px;font-size:12px;font-weight:700}

/* ── TOAST ── */
.toast{position:fixed;bottom:24px;right:24px;background:#0f172a;color:#fff;padding:14px 20px;border-radius:12px;font-size:14px;font-weight:600;z-index:999;display:flex;align-items:center;gap:10px;box-shadow:0 8px 30px rgba(0,0,0,.2);transform:translateY(80px);opacity:0;transition:all .3s}
.toast.show{transform:translateY(0);opacity:1}
.toast-success{border-left:4px solid #10b981}
.toast-danger{border-left:4px solid #ef4444}

/* ── MODAL ── */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.6);z-index:300;align-items:center;justify-content:center;backdrop-filter:blur(5px)}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:20px;width:620px;max-height:92vh;overflow-y:auto;box-shadow:0 24px 60px rgba(0,0,0,.25);animation:slideUp .25s cubic-bezier(.175,.885,.32,1.275)}
@keyframes slideUp{from{transform:translateY(30px);opacity:0}to{transform:translateY(0);opacity:1}}

.modal-hero{padding:26px 28px 20px;border-radius:20px 20px 0 0;position:relative}
.modal-hero.pink{background:linear-gradient(135deg,#e11d48,#9f1239)}
.modal-hero.blue{background:linear-gradient(135deg,#0ea5e9,#0369a1)}
.modal-hero.purple{background:linear-gradient(135deg,#8b5cf6,#7c3aed)}
.modal-hero.amber{background:linear-gradient(135deg,#f59e0b,#d97706);text-align:center}
.modal-hero.red{background:linear-gradient(135deg,#ef4444,#b91c1c);text-align:center}
.modal-close{position:absolute;top:16px;right:16px;background:rgba(255,255,255,.2);border:none;width:34px;height:34px;border-radius:50%;cursor:pointer;font-size:15px;color:#fff;display:flex;align-items:center;justify-content:center;transition:background .15s}
.modal-close:hover{background:rgba(255,255,255,.35)}
.modal-title{font-size:20px;font-weight:900;color:#fff;margin-bottom:4px}
.modal-sub{font-size:13px;color:rgba(255,255,255,.75)}

.modal-body{padding:24px 28px 28px}
.section-sep{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin:18px 0 10px;padding-bottom:8px;border-bottom:1px solid #f1f5f9}
.section-sep:first-child{margin-top:0}

.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px}
.form-grid.full{grid-template-columns:1fr}
.fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:6px}
.fg input,.fg select{width:100%;padding:11px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:14px;font-family:inherit;color:#0f172a;outline:none;transition:border .15s;box-sizing:border-box;background:#fff}
.fg input:focus,.fg select:focus{border-color:#e11d48;box-shadow:0 0 0 3px rgba(225,29,72,.1)}
.fg-blue input:focus,.fg-blue select:focus{border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.1)}
.pass-hint{font-size:11px;color:#94a3b8;margin-top:4px}

/* Password strength */
.strength-bar{height:4px;border-radius:2px;background:#e2e8f0;margin-top:5px;overflow:hidden}
.strength-fill{height:100%;border-radius:2px;transition:all .3s;width:0}
.strength-label{font-size:11px;margin-top:3px;font-weight:600}

/* Access badges */
.access-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:8px}
.access-item{display:flex;align-items:center;gap:8px;background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:10px;padding:9px 12px;font-size:12px;font-weight:700;color:#15803d}
.access-item i{color:#10b981}

/* Submit button */
.btn-submit{width:100%;padding:14px;border:none;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;font-family:inherit;transition:all .2s;margin-top:18px}
.btn-submit.pink{background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;box-shadow:0 4px 16px rgba(225,29,72,.3)}
.btn-submit.blue{background:linear-gradient(135deg,#0ea5e9,#0284c7);color:#fff;box-shadow:0 4px 16px rgba(14,165,233,.3)}
.btn-submit:hover{transform:translateY(-1px)}

/* View modal info */
.view-grid{display:grid;grid-template-columns:1fr 1fr;gap:0}
.view-cell{padding:14px 22px;border-right:1px solid #f1f5f9;border-bottom:1px solid #f1f5f9}
.view-cell:nth-child(2n){border-right:none}
.view-cell-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:5px}
.view-cell-val{font-size:14px;font-weight:700;color:#0f172a}
.view-stat-row{display:flex;border-top:1px solid #f1f5f9}
.view-stat{flex:1;padding:16px;text-align:center;border-right:1px solid #f1f5f9}
.view-stat:last-child{border-right:none}
.view-stat-val{font-size:24px;font-weight:900}
.view-stat-lbl{font-size:11px;color:#64748b;margin-top:2px}
.view-access{padding:16px 22px;border-top:1px solid #f1f5f9}
.view-access-lbl{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#94a3b8;margin-bottom:10px}
.view-actions{padding:18px 22px;border-top:1px solid #f1f5f9;display:flex;gap:10px;background:#f8fafc;border-radius:0 0 20px 20px}
.vbtn{flex:1;padding:11px;border:none;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px;font-family:inherit;transition:all .15s;text-decoration:none}
.vbtn-edit{background:#e0f2fe;color:#0369a1}
.vbtn-edit:hover{background:#0ea5e9;color:#fff}
.vbtn-portal{background:linear-gradient(135deg,#8b5cf6,#7c3aed);color:#fff}
.vbtn-portal:hover{transform:translateY(-1px)}
.vbtn-close{background:#f1f5f9;color:#64748b;border:1.5px solid #e2e8f0}
.vbtn-close:hover{border-color:#94a3b8}

/* Confirm modal */
.confirm-btns{display:flex;gap:10px;margin-top:20px}
.cbtn-yes{flex:1;border:none;border-radius:10px;padding:12px;font-size:14px;font-weight:700;cursor:pointer;font-family:inherit;color:#fff}
.cbtn-no{flex:1;background:#f1f5f9;color:#64748b;border:1.5px solid #e2e8f0;border-radius:10px;padding:12px;font-size:14px;font-weight:600;cursor:pointer;font-family:inherit}
</style>
</head>
<body>

<!-- ── SIDEBAR ── -->
<div class="sidebar">
  <div class="sb-brand">
    <div class="sb-logo"><span class="pk">W</span>ego<span class="dot">.</span></div>
    <div class="sb-sub">Super Admin Panel</div>
  </div>
  <div class="sb-nav">
    <div class="sb-label">Main Menu</div>
    <a href="admin_view.php" class="sb-btn"><span class="icon">📋</span> All Bookings <span class="sb-badge warn"><?=$pend_bookings?></span></a>
    <a href="admin_view.php?view=insights" class="sb-btn"><span class="icon">📊</span> Insights</a>
    <a href="admin_providers.php" class="sb-btn active"><span class="icon">✈️</span> Travel Providers <?php if($pending_count>0): ?><span class="sb-badge pink"><?=$pending_count?></span><?php endif; ?></a>
    <a href="admin_profile.php" class="sb-btn"><span class="icon">👤</span> My Profile</a>
    <div class="sb-label">Quick Filter</div>
    <a href="admin_view.php?view=bookings&status=Confirmed" class="sb-btn"><span class="icon">✅</span> Confirmed <span class="sb-badge green"><?=$conf_bookings?></span></a>
    <a href="admin_view.php?view=bookings&status=Pending" class="sb-btn"><span class="icon">⏳</span> Pending <span class="sb-badge warn"><?=$pend_bookings?></span></a>
    <a href="admin_view.php?view=bookings&status=Cancelled" class="sb-btn"><span class="icon">❌</span> Cancelled <span class="sb-badge"><?=$canc_bookings?></span></a>
  </div>
  <div class="sb-footer">
    <div class="sb-user"><i class="fa-solid fa-shield-halved" style="color:#e11d48"></i> <?=htmlspecialchars($_SESSION['admin_user']??'Admin')?></div>
    <a href="logout.php" class="sb-logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
  </div>
</div>

<!-- ── MAIN ── -->
<div class="main">

  <?php if($msg): ?>
  <div id="toast-el" class="toast toast-<?=$msg_type?> show">
    <i class="fa-solid fa-<?=$msg_type==='success'?'circle-check':'triangle-exclamation'?>"></i> <?=$msg?>
  </div>
  <script>setTimeout(()=>document.getElementById('toast-el')?.classList.remove('show'),4500)</script>
  <?php endif; ?>

  <!-- PAGE HEADER -->
  <div class="page-header">
    <div>
      <div class="page-title">✈️ Travel Provider Management</div>
      <div class="page-sub">Super Admin · Approve, create and manage all airline & provider accounts</div>
    </div>
    <button class="btn-add" onclick="openCreate()">
      <i class="fa-solid fa-plus"></i> Add Provider
    </button>
  </div>

  <!-- KPI CARDS -->
  <div class="kpi-grid">
    <div class="kpi-card">
      <div class="kpi-icon" style="background:#fce7f3">✈️</div>
      <div class="kpi-label">Total Providers</div>
      <div class="kpi-val"><?=$total_prov?></div>
      <div class="kpi-sub">Registered airlines</div>
    </div>
    <div class="kpi-card">
      <div class="kpi-icon" style="background:#d1fae5">🟢</div>
      <div class="kpi-label">Active</div>
      <div class="kpi-val" style="color:#10b981"><?=$active_prov?></div>
      <div class="kpi-sub">Portal access granted</div>
    </div>
    <div class="kpi-card">
      <div class="kpi-icon" style="background:#fef3c7">⏳</div>
      <div class="kpi-label">Pending Approval</div>
      <div class="kpi-val" style="color:#f59e0b"><?=$pending_count?></div>
      <div class="kpi-sub">Awaiting your review</div>
    </div>
    <div class="kpi-card">
      <div class="kpi-icon" style="background:#e0f2fe">🛫</div>
      <div class="kpi-label">Total Flights</div>
      <div class="kpi-val" style="color:#0ea5e9"><?=$total_flights?></div>
      <div class="kpi-sub">Across all providers</div>
    </div>
  </div>

  <!-- PENDING ALERT BANNER -->
  <?php if($pending_count > 0 && $view !== 'pending'): ?>
  <div class="pending-alert">
    <div class="pending-alert-icon">🔔</div>
    <div>
      <div class="pending-alert-title"><?=$pending_count?> Provider Application<?=$pending_count>1?'s':''?> Awaiting Approval</div>
      <div class="pending-alert-sub">Review and approve or reject pending provider registrations.</div>
    </div>
    <a href="admin_providers.php?view=pending" class="pending-alert-btn">
      <i class="fa-solid fa-eye"></i> Review Now
    </a>
  </div>
  <?php endif; ?>

  <!-- VIEW TABS -->
  <div class="view-tabs">
    <a href="admin_providers.php?view=providers" class="vtab <?=$view==='providers'?'on':''?>">
      <i class="fa-solid fa-list"></i> All Providers
      <span class="badge"><?=$total_prov?></span>
    </a>
    <a href="admin_providers.php?view=pending" class="vtab <?=$view==='pending'?'on':''?>">
      <i class="fa-solid fa-clock"></i> Pending Approval
      <?php if($pending_count>0): ?><span class="badge"><?=$pending_count?></span><?php endif; ?>
    </a>
  </div>

  <?php if($view === 'pending'): ?>
  <!-- ════════════════════════════════════════
       PENDING APPROVALS TAB
  ════════════════════════════════════════ -->
  <div class="tbl-wrap">
    <div class="tbl-head">
      <h3>⏳ Pending Provider Applications</h3>
      <div style="font-size:12px;color:#64748b"><?=$pending_count?> awaiting review</div>
    </div>
    <table>
      <thead>
        <tr>
          <th>Applicant</th>
          <th>Type</th>
          <th>Country</th>
          <th>Phone</th>
          <th>Applied</th>
          <th style="text-align:center">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($pending)): ?>
        <tr><td colspan="6" class="empty-row">
          <div style="font-size:48px;margin-bottom:12px">🎉</div>
          <div style="font-weight:700;font-size:16px">No pending applications</div>
          <div style="font-size:13px;margin-top:6px;color:#94a3b8">All provider applications have been reviewed</div>
        </td></tr>
        <?php else: ?>
        <?php
        $colors=[['#fce7f3','#be185d'],['#e0f2fe','#0369a1'],['#d1fae5','#065f46'],['#ede9fe','#7c3aed'],['#fef3c7','#92400e']];
        foreach($pending as $i => $p):
          [$bg,$fc]=$colors[$i%count($colors)];
          $initials=strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$p['TProv_Name']),0,2))));
        ?>
        <tr class="pending-row">
          <td>
            <div class="prov-row">
              <div class="prov-avatar" style="background:<?=$bg?>;color:<?=$fc?>"><?=$initials?></div>
              <div>
                <div class="prov-name"><?=htmlspecialchars($p['TProv_Name'])?></div>
                <div class="prov-email"><?=htmlspecialchars($p['TProv_Email'])?></div>
                <?php if($p['TProv_Phone']): ?><div class="prov-phone"><i class="fa-solid fa-phone" style="font-size:9px"></i> <?=htmlspecialchars($p['TProv_Phone'])?></div><?php endif; ?>
              </div>
            </div>
          </td>
          <td><span class="pill pill-type"><?=htmlspecialchars($p['TProv_Type']??'Airline')?></span></td>
          <td style="color:#64748b;font-size:12px"><?=htmlspecialchars($p['TProv_Country']??'—')?></td>
          <td style="color:#64748b;font-size:12px"><?=htmlspecialchars($p['TProv_Phone']??'—')?></td>
          <td style="font-size:12px;color:#64748b"><span class="pill pill-pending">Pending</span></td>
          <td style="text-align:center;white-space:nowrap">
            <!-- APPROVE -->
            <button class="act-btn act-approve"
              onclick="confirmApprove(<?=$p['TProv_Id']?>,'<?=htmlspecialchars($p['TProv_Name'])?>')">
              <i class="fa-solid fa-check"></i> Approve
            </button>
            <!-- VIEW details before deciding -->
            <button class="act-btn act-view"
              onclick="openView(<?=htmlspecialchars(json_encode($p),ENT_QUOTES)?>)">
              <i class="fa-solid fa-eye"></i> View
            </button>
            <!-- REJECT -->
            <button class="act-btn act-reject"
              onclick="confirmReject(<?=$p['TProv_Id']?>,'<?=htmlspecialchars($p['TProv_Name'])?>')">
              <i class="fa-solid fa-xmark"></i> Reject
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php else: ?>
  <!-- ════════════════════════════════════════
       ALL PROVIDERS TAB
  ════════════════════════════════════════ -->

  <!-- FILTER BAR -->
  <div class="filter-bar">
    <div class="search-wrap">
      <i class="fa-solid fa-magnifying-glass"></i>
      <form method="GET" id="search-form" style="display:contents">
        <input type="hidden" name="view" value="providers">
        <input type="text" name="search" class="search-inp" placeholder="Search name, email, country, type..." value="<?=htmlspecialchars($search)?>">
        <?php if($filter): ?><input type="hidden" name="filter" value="<?=htmlspecialchars($filter)?>"> <?php endif; ?>
      </form>
    </div>
    <button class="btn-search" onclick="document.getElementById('search-form').submit()"><i class="fa-solid fa-magnifying-glass"></i></button>
    <a href="admin_providers.php?view=providers" class="filter-pill <?=!$filter?'on':''?>">All</a>
    <a href="admin_providers.php?view=providers&filter=active<?=$search?'&search='.urlencode($search):''?>" class="filter-pill <?=$filter==='active'?'on':''?>">Active</a>
    <a href="admin_providers.php?view=providers&filter=inactive<?=$search?'&search='.urlencode($search):''?>" class="filter-pill <?=$filter==='inactive'?'on':''?>">Inactive</a>
    <?php if($search||$filter): ?><a href="admin_providers.php?view=providers" class="filter-pill">✕ Clear</a><?php endif; ?>
    <span style="font-size:12px;color:#64748b;white-space:nowrap"><strong><?=count($providers)?></strong> records</span>
  </div>

  <div class="tbl-wrap">
    <div class="tbl-head">
      <h3>Provider Accounts <?php if($filter): ?><span class="pill <?=$filter==='active'?'pill-active':'pill-inactive'?>" style="margin-left:8px"><?=ucfirst($filter)?></span><?php endif; ?></h3>
      <div style="font-size:12px;color:#64748b"><?=count($providers)?> provider<?=count($providers)!=1?'s':''?></div>
    </div>
    <table>
      <thead>
        <tr>
          <th>Provider</th>
          <th>Type</th>
          <th>Country</th>
          <th>Flights</th>
          <th>Bookings</th>
          <th>Revenue</th>
          <th>Status</th>
          <th>Portal Access</th>
          <th style="text-align:center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($providers)): ?>
        <tr><td colspan="9" class="empty-row">
          <div style="font-size:48px;margin-bottom:12px">✈️</div>
          <div style="font-weight:700;font-size:16px">No providers found</div>
          <div style="font-size:13px;margin-top:6px;color:#94a3b8">Try a different filter or add a new provider</div>
        </td></tr>
        <?php else: ?>
        <?php
        $colors=[['#fce7f3','#be185d'],['#e0f2fe','#0369a1'],['#d1fae5','#065f46'],['#ede9fe','#7c3aed'],['#fef3c7','#92400e'],['#fee2e2','#991b1b']];
        foreach($providers as $i => $p):
          [$bg,$fc]=$colors[$i%count($colors)];
          $initials=strtoupper(implode('',array_map(fn($w)=>$w[0],array_slice(explode(' ',$p['TProv_Name']),0,2))));
        ?>
        <tr>
          <td>
            <div class="prov-row">
              <div class="prov-avatar" style="background:<?=$bg?>;color:<?=$fc?>"><?=$initials?></div>
              <div>
                <div class="prov-name"><?=htmlspecialchars($p['TProv_Name'])?></div>
                <div class="prov-email"><?=htmlspecialchars($p['TProv_Email'])?></div>
                <?php if($p['TProv_Phone']): ?><div class="prov-phone"><i class="fa-solid fa-phone" style="font-size:9px"></i> <?=htmlspecialchars($p['TProv_Phone'])?></div><?php endif; ?>
              </div>
            </div>
          </td>
          <td><span class="pill pill-type"><?=htmlspecialchars($p['TProv_Type']??'Airline')?></span></td>
          <td style="color:#64748b;font-size:12px"><?=htmlspecialchars($p['TProv_Country']??'—')?></td>
          <td><span class="stat-badge" style="color:#0ea5e9"><i class="fa-solid fa-plane"></i> <?=$p['flight_count']?></span></td>
          <td><span class="stat-badge" style="color:#8b5cf6"><i class="fa-solid fa-ticket"></i> <?=$p['booking_count']?></span></td>
          <td style="font-weight:700;color:#10b981">₱<?=number_format($p['total_revenue'])?></td>
          <td><span class="pill <?=$p['TProv_Status']==='active'?'pill-active':'pill-inactive'?>"><?=ucfirst($p['TProv_Status'])?></span></td>
          <td>
            <?php if($p['TProv_Status']==='active'): ?>
            <span class="portal-access portal-yes"><i class="fa-solid fa-circle-check"></i> Full Access</span>
            <?php else: ?>
            <span class="portal-access portal-no"><i class="fa-solid fa-ban"></i> Suspended</span>
            <?php endif; ?>
          </td>
          <td style="text-align:center;white-space:nowrap">
            <button class="act-btn act-view" onclick="openView(<?=htmlspecialchars(json_encode($p),ENT_QUOTES)?>)">
              <i class="fa-solid fa-eye"></i> View
            </button>
            <button class="act-btn act-edit" onclick="openEdit(<?=htmlspecialchars(json_encode($p),ENT_QUOTES)?>)">
              <i class="fa-solid fa-pen"></i> Edit
            </button>
            <button class="act-btn act-toggle"
              onclick="confirmToggle(<?=$p['TProv_Id']?>,'<?=htmlspecialchars($p['TProv_Name'])?>', '<?=$p['TProv_Status']?>')"
              title="<?=$p['TProv_Status']==='active'?'Suspend':'Activate'?>">
              <i class="fa-solid fa-power-off"></i>
            </button>
            <button class="act-btn act-del"
              onclick="confirmDel(<?=$p['TProv_Id']?>,'<?=htmlspecialchars($p['TProv_Name'])?>')">
              <i class="fa-solid fa-trash"></i>
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
    <?php if(!empty($providers)): ?>
    <div style="padding:10px 16px;border-top:1px solid #f1f5f9;font-size:12px;color:#64748b;display:flex;justify-content:space-between">
      <span><?=count($providers)?> records</span>
      <span>Total Revenue: <strong style="color:#10b981">₱<?=number_format(array_sum(array_column($providers,'total_revenue')))?></strong></span>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<!-- ══════════════════════════════════════════
     CREATE MODAL
══════════════════════════════════════════ -->
<div class="modal-bg" id="create-modal">
  <div class="modal-box">
    <div class="modal-hero pink">
      <button class="modal-close" onclick="closeModal('create-modal')">✕</button>
      <div style="font-size:36px;margin-bottom:8px">✈️</div>
      <div class="modal-title">Create Provider Account</div>
      <div class="modal-sub">Super Admin creates a pre-approved provider account with full portal access</div>
    </div>
    <div class="modal-body">
      <form method="POST" action="admin_providers.php">
        <input type="hidden" name="action" value="create">

        <div class="section-sep">Company Details</div>
        <div class="form-grid">
          <div class="fg">
            <label><i class="fa-solid fa-building"></i> Company Name *</label>
            <input type="text" name="name" placeholder="e.g. Philippine Airlines" required>
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-plane"></i> Provider Type</label>
            <select name="type">
              <option>Airline</option><option>Budget Carrier</option><option>Charter</option>
              <option>Cargo</option><option>Regional</option><option>Low-Cost Carrier</option>
            </select>
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-globe"></i> Country</label>
            <input type="text" name="country" placeholder="e.g. Philippines">
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-phone"></i> Phone</label>
            <input type="text" name="phone" placeholder="+63 2 8888 1111">
          </div>
        </div>

        <div class="section-sep">Login Credentials</div>
        <div style="background:#fef3c7;border:1.5px solid #fcd34d;border-radius:10px;padding:10px 14px;font-size:12px;color:#92400e;margin-bottom:12px;display:flex;align-items:flex-start;gap:8px">
          <i class="fa-solid fa-circle-info" style="flex-shrink:0;margin-top:1px"></i>
          <span>Accounts created by Super Admin are <strong>immediately active</strong>. Share the email and password with the provider admin so they can log in.</span>
        </div>
        <div class="form-grid">
          <div class="fg">
            <label><i class="fa-solid fa-envelope"></i> Business Email *</label>
            <input type="email" name="email" placeholder="provider@airline.com" required>
          </div>
          <div class="fg">
            <label><i class="fa-solid fa-lock"></i> Password *</label>
            <input type="password" name="pass" id="c-pass" placeholder="Set a strong password" required oninput="pw('c-pass','c-bar','c-lbl')">
            <div class="strength-bar"><div class="strength-fill" id="c-bar"></div></div>
            <div class="strength-label" id="c-lbl"></div>
          </div>
        </div>

        <div class="section-sep">Provider Portal Access Granted</div>
        <div class="access-grid">
          <div class="access-item"><i class="fa-solid fa-plane"></i> Manage Flights</div>
          <div class="access-item"><i class="fa-solid fa-ticket"></i> View Bookings</div>
          <div class="access-item"><i class="fa-solid fa-calendar"></i> Flight Schedules</div>
          <div class="access-item"><i class="fa-solid fa-tag"></i> Manage Pricing</div>
        </div>

        <button type="submit" class="btn-submit pink">
          <i class="fa-solid fa-user-check"></i> Create & Activate Provider Account
        </button>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════
     EDIT MODAL
══════════════════════════════════════════ -->
<div class="modal-bg" id="edit-modal">
  <div class="modal-box">
    <div class="modal-hero blue">
      <button class="modal-close" onclick="closeModal('edit-modal')">✕</button>
      <div style="font-size:36px;margin-bottom:8px">✏️</div>
      <div class="modal-title" id="edit-title">Edit Provider</div>
      <div class="modal-sub" id="edit-sub">Update provider information and access</div>
    </div>
    <div class="modal-body">
      <form method="POST" action="admin_providers.php">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="prov_id" id="edit-id">
        <input type="hidden" name="view" value="<?=$view?>">

        <div class="section-sep">Company Details</div>
        <div class="form-grid">
          <div class="fg fg-blue">
            <label>Company Name *</label>
            <input type="text" name="name" id="edit-name" required>
          </div>
          <div class="fg fg-blue">
            <label>Provider Type</label>
            <select name="type" id="edit-type">
              <option>Airline</option><option>Budget Carrier</option><option>Charter</option>
              <option>Cargo</option><option>Regional</option><option>Low-Cost Carrier</option>
            </select>
          </div>
          <div class="fg fg-blue">
            <label>Country</label>
            <input type="text" name="country" id="edit-country">
          </div>
          <div class="fg fg-blue">
            <label>Phone</label>
            <input type="text" name="phone" id="edit-phone">
          </div>
        </div>

        <div class="section-sep">Login & Status</div>
        <div class="form-grid">
          <div class="fg fg-blue">
            <label>Email Address *</label>
            <input type="email" name="email" id="edit-email" required>
          </div>
          <div class="fg fg-blue">
            <label>Account Status</label>
            <select name="status" id="edit-status">
              <option value="active">Active — Portal Access Granted</option>
              <option value="inactive">Inactive — Portal Suspended</option>
              <option value="pending">Pending — Awaiting Approval</option>
            </select>
          </div>
          <div class="fg fg-blue">
            <label>New Password</label>
            <input type="password" name="pass" id="edit-pass" placeholder="Leave blank to keep current" oninput="pw('edit-pass','e-bar','e-lbl')">
            <div class="strength-bar"><div class="strength-fill" id="e-bar"></div></div>
            <div class="strength-label" id="e-lbl"></div>
            <div class="pass-hint">Leave blank to keep the existing password</div>
          </div>
          <div class="fg fg-blue">
            <label>Confirm New Password</label>
            <input type="password" id="edit-confirm" placeholder="Repeat new password" oninput="matchPw('edit-pass','edit-confirm')">
          </div>
        </div>

        <button type="submit" class="btn-submit blue">
          <i class="fa-solid fa-save"></i> Save Changes
        </button>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════
     VIEW MODAL
══════════════════════════════════════════ -->
<div class="modal-bg" id="view-modal">
  <div class="modal-box" style="width:560px">
    <div class="modal-hero purple">
      <button class="modal-close" onclick="closeModal('view-modal')">✕</button>
      <div style="font-size:40px;margin-bottom:10px">✈️</div>
      <div class="modal-title" id="vm-name"></div>
      <div class="modal-sub" id="vm-email"></div>
    </div>
    <div class="view-grid">
      <div class="view-cell">
        <div class="view-cell-label">Type</div>
        <div class="view-cell-val" id="vm-type"></div>
      </div>
      <div class="view-cell">
        <div class="view-cell-label">Country</div>
        <div class="view-cell-val" id="vm-country"></div>
      </div>
      <div class="view-cell">
        <div class="view-cell-label">Phone</div>
        <div class="view-cell-val" id="vm-phone"></div>
      </div>
      <div class="view-cell">
        <div class="view-cell-label">Status</div>
        <div class="view-cell-val" id="vm-status"></div>
      </div>
    </div>
    <div class="view-stat-row">
      <div class="view-stat">
        <div class="view-stat-val" id="vm-flights" style="color:#0ea5e9">—</div>
        <div class="view-stat-lbl">Flights</div>
      </div>
      <div class="view-stat">
        <div class="view-stat-val" id="vm-bookings" style="color:#8b5cf6">—</div>
        <div class="view-stat-lbl">Bookings</div>
      </div>
      <div class="view-stat">
        <div class="view-stat-val" id="vm-revenue" style="color:#10b981">—</div>
        <div class="view-stat-lbl">Revenue</div>
      </div>
    </div>
    <div class="view-access">
      <div class="view-access-lbl">Provider Portal Access</div>
      <div class="access-grid">
        <div class="access-item"><i class="fa-solid fa-plane"></i> Manage Flights</div>
        <div class="access-item"><i class="fa-solid fa-ticket"></i> View Bookings</div>
        <div class="access-item"><i class="fa-solid fa-calendar"></i> Flight Schedules</div>
        <div class="access-item"><i class="fa-solid fa-tag"></i> Manage Pricing</div>
      </div>
    </div>
    <div class="view-actions">
      <button class="vbtn vbtn-edit" id="vm-edit-btn"><i class="fa-solid fa-pen"></i> Edit</button>
      <a href="provider_view.php" class="vbtn vbtn-portal" target="_blank"><i class="fa-solid fa-arrow-up-right-from-square"></i> Open Portal</a>
      <button class="vbtn vbtn-close" onclick="closeModal('view-modal')"><i class="fa-solid fa-xmark"></i> Close</button>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════
     APPROVE CONFIRM MODAL
══════════════════════════════════════════ -->
<div class="modal-bg" id="approve-modal">
  <div class="modal-box" style="width:420px">
    <div class="modal-hero" style="background:linear-gradient(135deg,#10b981,#059669);text-align:center;padding:28px">
      <button class="modal-close" onclick="closeModal('approve-modal')">✕</button>
      <div style="font-size:48px;margin-bottom:10px">✅</div>
      <div class="modal-title">Approve Provider?</div>
      <div class="modal-sub">Grant portal access to this airline</div>
    </div>
    <div style="padding:24px 28px;text-align:center">
      <p style="font-size:14px;color:#0f172a;font-weight:700;margin-bottom:6px" id="approve-name"></p>
      <p style="font-size:13px;color:#64748b;margin-bottom:20px;line-height:1.6">
        Approving will set their status to <strong style="color:#10b981">Active</strong> and grant them full access to the Provider Portal to manage flights, bookings and pricing.
      </p>
      <div class="confirm-btns">
        <button onclick="closeModal('approve-modal')" class="cbtn-no">Cancel</button>
        <a id="approve-link" href="#" class="cbtn-yes" style="background:#10b981;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px">
          <i class="fa-solid fa-check"></i> Yes, Approve
        </a>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════
     REJECT CONFIRM MODAL
══════════════════════════════════════════ -->
<div class="modal-bg" id="reject-modal">
  <div class="modal-box" style="width:420px">
    <div class="modal-hero red" style="padding:28px">
      <button class="modal-close" onclick="closeModal('reject-modal')">✕</button>
      <div style="font-size:48px;margin-bottom:10px">❌</div>
      <div class="modal-title">Reject Application?</div>
      <div class="modal-sub">This provider will be marked as inactive</div>
    </div>
    <div style="padding:24px 28px;text-align:center">
      <p style="font-size:14px;color:#0f172a;font-weight:700;margin-bottom:6px" id="reject-name"></p>
      <p style="font-size:13px;color:#64748b;margin-bottom:20px;line-height:1.6">
        Rejecting will set their account to <strong style="color:#ef4444">Inactive</strong>. They will not be able to log in. You can re-activate them later if needed.
      </p>
      <div class="confirm-btns">
        <button onclick="closeModal('reject-modal')" class="cbtn-no">Cancel</button>
        <a id="reject-link" href="#" class="cbtn-yes" style="background:#ef4444;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px">
          <i class="fa-solid fa-xmark"></i> Yes, Reject
        </a>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════
     TOGGLE CONFIRM MODAL
══════════════════════════════════════════ -->
<div class="modal-bg" id="toggle-modal">
  <div class="modal-box" style="width:400px">
    <div class="modal-hero amber" style="padding:28px">
      <button class="modal-close" onclick="closeModal('toggle-modal')">✕</button>
      <div style="font-size:44px;margin-bottom:8px" id="toggle-icon">⚡</div>
      <div class="modal-title" id="toggle-title">Toggle Status</div>
      <div class="modal-sub" id="toggle-sub"></div>
    </div>
    <div style="padding:24px 28px;text-align:center">
      <p style="font-size:13px;color:#64748b;margin-bottom:20px;line-height:1.6" id="toggle-msg"></p>
      <div class="confirm-btns">
        <button onclick="closeModal('toggle-modal')" class="cbtn-no">Cancel</button>
        <a id="toggle-link" href="#" class="cbtn-yes" style="text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px">Confirm</a>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════
     DELETE CONFIRM MODAL
══════════════════════════════════════════ -->
<div class="modal-bg" id="del-modal">
  <div class="modal-box" style="width:400px">
    <div class="modal-hero red" style="padding:28px">
      <button class="modal-close" onclick="closeModal('del-modal')">✕</button>
      <div style="font-size:48px;margin-bottom:10px">🗑️</div>
      <div class="modal-title">Deactivate Provider?</div>
      <div class="modal-sub">Account will be suspended</div>
    </div>
    <div style="padding:24px 28px;text-align:center">
      <p style="font-size:13px;font-weight:700;margin-bottom:8px">Provider: <strong id="del-name" style="color:#ef4444"></strong></p>
      <p style="font-size:13px;color:#64748b;margin-bottom:20px;line-height:1.6">
        Flights and booking history will be preserved.<br>
        <span style="color:#e11d48;font-weight:600">You can reactivate them at any time.</span>
      </p>
      <div class="confirm-btns">
        <button onclick="closeModal('del-modal')" class="cbtn-no">Cancel</button>
        <a id="del-link" href="#" class="cbtn-yes" style="background:#ef4444;text-decoration:none;display:flex;align-items:center;justify-content:center;gap:6px">
          <i class="fa-solid fa-ban"></i> Deactivate
        </a>
      </div>
    </div>
  </div>
</div>

<script>
// ── MODAL HELPERS ──────────────────────────────────────────────
function closeModal(id) { document.getElementById(id).classList.remove('show'); }
['create-modal','edit-modal','view-modal','approve-modal','reject-modal','toggle-modal','del-modal'].forEach(id => {
  document.getElementById(id).addEventListener('click', function(e) {
    if (e.target === this) closeModal(id);
  });
});

// ── CREATE ─────────────────────────────────────────────────────
function openCreate() { document.getElementById('create-modal').classList.add('show'); }

// ── VIEW ───────────────────────────────────────────────────────
function openView(p) {
  document.getElementById('vm-name').textContent    = p.TProv_Name;
  document.getElementById('vm-email').textContent   = p.TProv_Email;
  document.getElementById('vm-type').textContent    = p.TProv_Type || 'Airline';
  document.getElementById('vm-country').textContent = p.TProv_Country || '—';
  document.getElementById('vm-phone').textContent   = p.TProv_Phone  || '—';
  const smap = { active:'pill-active', inactive:'pill-inactive', pending:'pill-pending' };
  document.getElementById('vm-status').innerHTML    = `<span class="pill ${smap[p.TProv_Status]||'pill-pending'}">${p.TProv_Status}</span>`;
  document.getElementById('vm-flights').textContent = p.flight_count  ?? '—';
  document.getElementById('vm-bookings').textContent= p.booking_count ?? '—';
  document.getElementById('vm-revenue').textContent = '₱' + parseFloat(p.total_revenue||0).toLocaleString();
  document.getElementById('vm-edit-btn').onclick    = () => { closeModal('view-modal'); openEdit(p); };
  document.getElementById('view-modal').classList.add('show');
}

// ── EDIT ───────────────────────────────────────────────────────
function openEdit(p) {
  document.getElementById('edit-id').value      = p.TProv_Id;
  document.getElementById('edit-name').value    = p.TProv_Name;
  document.getElementById('edit-email').value   = p.TProv_Email;
  document.getElementById('edit-phone').value   = p.TProv_Phone  || '';
  document.getElementById('edit-country').value = p.TProv_Country|| '';
  document.getElementById('edit-title').textContent = 'Edit: ' + p.TProv_Name;
  document.getElementById('edit-sub').textContent   = p.TProv_Email;
  document.getElementById('edit-pass').value    = '';
  document.getElementById('edit-confirm').value = '';
  document.getElementById('e-bar').style.width  = '0';
  document.getElementById('e-lbl').textContent  = '';
  // Set selects
  setSelect('edit-type',   p.TProv_Type   || 'Airline');
  setSelect('edit-status', p.TProv_Status || 'active');
  document.getElementById('edit-modal').classList.add('show');
}
function setSelect(id, val) {
  const sel = document.getElementById(id);
  for (let i = 0; i < sel.options.length; i++) {
    if (sel.options[i].value === val) { sel.selectedIndex = i; break; }
  }
}

// ── APPROVE ────────────────────────────────────────────────────
function confirmApprove(id, name) {
  document.getElementById('approve-name').textContent = name;
  document.getElementById('approve-link').href = 'admin_providers.php?approve=' + id + '&view=pending';
  document.getElementById('approve-modal').classList.add('show');
}

// ── REJECT ─────────────────────────────────────────────────────
function confirmReject(id, name) {
  document.getElementById('reject-name').textContent = name;
  document.getElementById('reject-link').href = 'admin_providers.php?reject=' + id + '&view=pending';
  document.getElementById('reject-modal').classList.add('show');
}

// ── TOGGLE ─────────────────────────────────────────────────────
function confirmToggle(id, name, status) {
  const isActive = status === 'active';
  document.getElementById('toggle-icon').textContent  = isActive ? '⏸️' : '▶️';
  document.getElementById('toggle-title').textContent = isActive ? 'Suspend Provider?' : 'Activate Provider?';
  document.getElementById('toggle-sub').textContent   = name;
  document.getElementById('toggle-msg').innerHTML     = isActive
    ? `<strong>${name}</strong> will be <strong style="color:#ef4444">suspended</strong>. Their portal access will be disabled immediately.`
    : `<strong>${name}</strong> will be <strong style="color:#10b981">activated</strong>. They will regain full portal access.`;
  const link  = document.getElementById('toggle-link');
  link.href   = 'admin_providers.php?toggle=' + id + '&view=providers';
  link.style.background = isActive ? '#ef4444' : '#10b981';
  link.textContent = isActive ? 'Yes, Suspend' : 'Yes, Activate';
  document.getElementById('toggle-modal').classList.add('show');
}

// ── DELETE ─────────────────────────────────────────────────────
function confirmDel(id, name) {
  document.getElementById('del-name').textContent = name;
  document.getElementById('del-link').href = 'admin_providers.php?delete=' + id + '&view=providers';
  document.getElementById('del-modal').classList.add('show');
}

// ── PASSWORD STRENGTH ──────────────────────────────────────────
function pw(inputId, barId, labelId) {
  const val = document.getElementById(inputId).value;
  let s = 0;
  if (val.length >= 6)  s++;
  if (val.length >= 10) s++;
  if (/[A-Z]/.test(val) && /[0-9]/.test(val)) s++;
  if (/[^A-Za-z0-9]/.test(val)) s++;
  const ls = [{w:'0%',c:'transparent',t:''},{w:'25%',c:'#ef4444',t:'Weak'},{w:'50%',c:'#f59e0b',t:'Fair'},{w:'75%',c:'#0ea5e9',t:'Good'},{w:'100%',c:'#10b981',t:'Strong'}];
  const l = ls[Math.min(s,4)];
  const bar = document.getElementById(barId), lbl = document.getElementById(labelId);
  bar.style.width = l.w; bar.style.background = l.c;
  lbl.textContent = l.t; lbl.style.color = l.c;
}
function matchPw(passId, confirmId) {
  const p = document.getElementById(passId).value;
  const c = document.getElementById(confirmId);
  if (!c.value) return;
  c.style.borderColor = c.value === p ? '#10b981' : '#ef4444';
}
</script>
</body>
</html>