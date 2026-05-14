<?php
session_start();
require_once '../includes/db.php';

$is_admin    = isset($_SESSION['is_admin'])    && $_SESSION['is_admin']    === true;
$is_provider = isset($_SESSION['is_provider']) && $_SESSION['is_provider'] === true;
$logged_in   = isset($_SESSION['user_id'])     || $is_admin || $is_provider;
$user_name   = $_SESSION['user_fname'] ?? '';

if ($is_admin)    { header('Location: admin_view.php');    exit; }
if ($is_provider) { header('Location: provider_view.php'); exit; }

$airports = getAirports($conn);

// Pull cheapest flights from DB for trending deals
$trending = [];
$tq = $conn->query("SELECT f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir, f.Flight_Price,
                    a1.Air_City dep_city, a2.Air_City arr_city, tp.TProv_Name airline
                    FROM Flight f
                    JOIN airport a1 ON f.Flght_DepAir = a1.Air_Code
                    JOIN airport a2 ON f.Flght_ArrAir = a2.Air_Code
                    JOIN travel_provider tp ON f.TProv_Id = tp.TProv_Id
                    WHERE f.Flight_Status = 'active'
                    ORDER BY f.Flight_Price ASC LIMIT 6");
if ($tq) while ($r = $tq->fetch_assoc()) $trending[] = $r;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Wego – Find Cheap Flights</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
*{ box-sizing:border-box; margin:0; padding:0; }
body { font-family:'Outfit',sans-serif; background:#fff; color:#1a0a0e; }

/* ── WEGO LOGO ── */
.wego-logo { display:inline-flex;align-items:center;text-decoration:none;font-family:'Outfit',sans-serif;font-size:26px;font-weight:900;letter-spacing:-.5px;line-height:1; }
.wego-logo .w-pink { color:#e11d48; }
.wego-logo .w-dark { color:#1a0a0e; }
.wego-logo .w-dot  { color:#f43f5e;font-size:32px;line-height:.9; }

/* ── NAVBAR ── */
.navbar {
  position:fixed; top:0; left:0; right:0; z-index:200;
  background:transparent;
  padding:0 32px; height:68px;
  display:flex; align-items:center; justify-content:space-between;
  transition:all .3s;
}
.navbar.scrolled {
  background:rgba(255,255,255,.95);
  backdrop-filter:blur(12px);
  box-shadow:0 2px 16px rgba(0,0,0,.08);
  border-bottom:1px solid rgba(244,63,94,.15);
}
.navbar.scrolled .wego-logo .w-dark { color:#1a0a0e; }
.navbar .wego-logo .w-dark { color:#fff; }
.navbar .wego-logo .w-pink { color:#fda4af; }
.navbar.scrolled .wego-logo .w-pink { color:#e11d48; }
.navbar .wego-logo .w-dot  { color:#fda4af; }
.navbar.scrolled .wego-logo .w-dot  { color:#f43f5e; }

.nav-links { display:flex;align-items:center;gap:8px; }
.nav-link  { font-size:14px;font-weight:600;color:rgba(255,255,255,.9);text-decoration:none;padding:8px 14px;border-radius:8px;transition:all .15s; }
.nav-link:hover { color:#fff;background:rgba(255,255,255,.15); }
.navbar.scrolled .nav-link { color:#64748b; }
.navbar.scrolled .nav-link:hover { color:#e11d48;background:#fff1f2; }
.btn-sm  { padding:9px 20px;border-radius:9px;font-size:14px;font-weight:700;text-decoration:none;transition:all .15s;display:inline-flex;align-items:center;gap:6px; }
.btn-login  { border:1.5px solid rgba(255,255,255,.4);color:#fff;background:rgba(255,255,255,.1); }
.btn-login:hover  { background:rgba(255,255,255,.25); }
.navbar.scrolled .btn-login  { border-color:#fecdd3;color:#e11d48;background:#fff; }
.navbar.scrolled .btn-login:hover  { background:#fff1f2; }
.btn-signup { background:#e11d48;color:#fff;border:none;box-shadow:0 4px 14px rgba(225,29,72,.3); }
.btn-signup:hover { background:#be123c;transform:translateY(-1px); }

/* ── HERO — SAKURA ── */
.hero-section {
  min-height:100vh;
  background:
    linear-gradient(135deg, rgba(15,5,10,.55) 0%, rgba(80,10,30,.45) 40%, rgba(120,20,50,.3) 70%, rgba(15,5,10,.2) 100%),
    url('https://images.unsplash.com/photo-1522383225653-ed111181a951?w=1600&q=85') center/cover no-repeat;
  display:flex; flex-direction:column;
  align-items:center; justify-content:center;
  padding:100px 32px 60px;
  text-align:center;
  position:relative; overflow:hidden;
}

/* Floating sakura petals */
.petal {
  position:absolute; pointer-events:none;
  width:14px; height:14px;
  background:radial-gradient(circle, #fda4af 0%, #fb7185 60%, transparent 100%);
  border-radius:50% 0 50% 0;
  opacity:.7;
  animation:fall linear infinite;
}
@keyframes fall {
  0%   { transform:translateY(-40px) rotate(0deg);   opacity:.8; }
  100% { transform:translateY(110vh) rotate(360deg); opacity:0; }
}

.hero-eyebrow {
  display:inline-flex;align-items:center;gap:6px;
  background:rgba(255,255,255,.15);
  border:1.5px solid rgba(255,255,255,.3);
  backdrop-filter:blur(8px);
  border-radius:20px;padding:6px 18px;
  font-size:12px;font-weight:700;color:#fff;
  margin-bottom:20px;
  position:relative;z-index:1;
}
.hero-title {
  font-size:56px;font-weight:900;letter-spacing:-.5px;
  color:#fff;line-height:1.1;margin-bottom:14px;
  text-shadow:0 2px 20px rgba(0,0,0,.3);
  position:relative;z-index:1;
}
.hero-title .accent { color:#fda4af; }
.hero-sub {
  font-size:17px;color:rgba(255,255,255,.85);
  margin-bottom:36px;font-weight:500;
  position:relative;z-index:1;
}

/* ── SEARCH BOX ── */
.search-wrap {
  background:rgba(255,255,255,.97);
  border-radius:20px;
  box-shadow:0 16px 60px rgba(0,0,0,.25),0 4px 16px rgba(225,29,72,.1);
  border:1.5px solid rgba(255,255,255,.8);
  padding:20px 24px 24px;
  max-width:960px;width:100%;
  position:relative;z-index:1;
}
.search-tabs {
  display:flex;gap:4px;margin-bottom:18px;
  background:#f8fafc;border-radius:10px;padding:4px;width:fit-content;
}
.s-tab {
  padding:8px 18px;border-radius:8px;border:none;background:transparent;
  font-size:13px;font-weight:600;color:#64748b;cursor:pointer;
  transition:all .15s;font-family:'Outfit',sans-serif;
  display:flex;align-items:center;gap:6px;
}
.s-tab.active { background:#fff;color:#e11d48;box-shadow:0 2px 8px rgba(0,0,0,.08); }
.search-fields { display:grid;grid-template-columns:1fr 40px 1fr 1fr;gap:8px;align-items:end;margin-bottom:12px; }
.sf label {
  display:block;font-size:10px;font-weight:800;text-transform:uppercase;
  letter-spacing:.08em;color:#94a3b8;margin-bottom:6px;
  display:flex;align-items:center;gap:5px;
}
.sf select, .sf input {
  width:100%;padding:12px 14px;
  border:1.5px solid #e2e8f0;border-radius:10px;
  font-size:14px;font-family:'Outfit',sans-serif;
  font-weight:600;color:#1a0a0e;outline:none;
  transition:all .15s;background:#fff;
}
.sf select:focus,.sf input:focus { border-color:#e11d48;box-shadow:0 0 0 3px rgba(225,29,72,.1); }
.swap-btn {
  width:40px;height:40px;border-radius:50%;
  border:1.5px solid #fecdd3;background:#fff1f2;
  display:flex;align-items:center;justify-content:center;
  cursor:pointer;color:#e11d48;font-size:14px;
  transition:all .15s;margin-bottom:2px;
}
.swap-btn:hover { background:#e11d48;color:#fff;border-color:#e11d48; }
.search-row2 { display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end; }
.btn-search {
  height:46px;padding:0 32px;
  background:linear-gradient(135deg,#e11d48,#be123c);
  color:#fff;border:none;border-radius:10px;
  font-size:15px;font-weight:700;cursor:pointer;
  display:flex;align-items:center;gap:8px;
  font-family:'Outfit',sans-serif;transition:all .15s;white-space:nowrap;
  box-shadow:0 4px 14px rgba(225,29,72,.3);
}
.btn-search:hover { background:linear-gradient(135deg,#be123c,#9f1239);transform:translateY(-1px);box-shadow:0 6px 20px rgba(225,29,72,.4); }

/* ── TRUST STRIP ── */
.trust-strip { background:#fff;padding:20px 32px;border-bottom:1px solid #fee2e2; }
.trust-inner {
  max-width:1100px;margin:0 auto;
  display:flex;align-items:center;justify-content:center;gap:0;flex-wrap:wrap;
}
.trust-item { display:flex;align-items:center;gap:8px;padding:8px 28px;font-size:13px;font-weight:600;color:#475569; }
.trust-item:not(:last-child) { border-right:1px solid #fecdd3; }
.trust-item i { color:#e11d48;font-size:15px; }
.trust-num { font-weight:900;color:#1a0a0e; }

/* ── SECTIONS ── */
.section-wrap { max-width:1100px;margin:0 auto;padding:0 24px; }
.section-head { display:flex;justify-content:space-between;align-items:center;margin-bottom:20px; }
.section-title { font-size:22px;font-weight:900;color:#1a0a0e; }
.section-sub   { font-size:13px;color:#64748b;margin-top:3px; }
.see-all { font-size:13px;font-weight:700;color:#e11d48;text-decoration:none; }
.see-all:hover { text-decoration:underline; }

/* ── TRENDING DEALS ── */
.trending-section { padding:48px 0 0;background:#fff; }
.deal-grid { display:grid;grid-template-columns:repeat(3,1fr);gap:14px; }
.deal-card {
  border:1.5px solid #fecdd3;border-radius:14px;padding:18px;
  transition:all .2s;text-decoration:none;background:#fff;display:block;
  position:relative;overflow:hidden;
}
.deal-card::before { content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#e11d48,#fb7185);opacity:0;transition:opacity .2s; }
.deal-card:hover { border-color:#e11d48;transform:translateY(-3px);box-shadow:0 8px 24px rgba(225,29,72,.12); }
.deal-card:hover::before { opacity:1; }
.deal-route { display:flex;align-items:center;gap:8px;margin-bottom:10px; }
.deal-city  { font-size:16px;font-weight:800;color:#1a0a0e; }
.deal-arrow { color:#e11d48;font-size:12px; }
.deal-city-sub { font-size:11px;color:#94a3b8;font-weight:500; }
.deal-meta { display:flex;justify-content:space-between;align-items:flex-end; }
.deal-airline { font-size:12px;color:#64748b;font-weight:600;display:flex;align-items:center;gap:5px; }
.deal-price-wrap { text-align:right; }
.deal-from { font-size:10px;color:#94a3b8;font-weight:600;text-transform:uppercase; }
.deal-price { font-size:20px;font-weight:900;color:#e11d48; }
.deal-badge { position:absolute;top:12px;right:12px;background:#fce7f3;color:#be185d;border-radius:20px;padding:2px 8px;font-size:10px;font-weight:700; }

/* ── POPULAR DESTINATIONS ── */
.dest-section { padding:40px 0 48px;background:#fff; }
.dest-slider-wrap { position:relative;overflow:hidden; }
.dest-slider-track { display:flex;gap:14px;transition:transform .45s cubic-bezier(.25,.46,.45,.94);will-change:transform; }
.dest-slide {
  flex:0 0 calc(25% - 10.5px);
  border-radius:16px;overflow:hidden;
  position:relative;cursor:pointer;height:380px;
  box-shadow:0 4px 16px rgba(0,0,0,.12);
  transition:transform .25s,box-shadow .25s;
  text-decoration:none;display:block;
}
.dest-slide:hover { transform:translateY(-6px);box-shadow:0 12px 32px rgba(225,29,72,.2); }
.dest-slide img { width:100%;height:100%;object-fit:cover;display:block;transition:transform .5s; }
.dest-slide:hover img { transform:scale(1.06); }
.dest-overlay { position:absolute;inset:0;background:linear-gradient(to top,rgba(80,5,30,.85) 0%,rgba(80,5,30,.35) 50%,transparent 100%); }
.dest-info { position:absolute;bottom:0;left:0;right:0;padding:20px 18px 18px; }
.dest-city    { font-size:20px;font-weight:900;color:#fff;margin-bottom:2px;text-shadow:0 2px 6px rgba(0,0,0,.4); }
.dest-country { font-size:11px;color:rgba(255,255,255,.7);margin-bottom:8px;font-weight:500; }
.dest-price {
  display:inline-flex;align-items:center;gap:5px;
  background:rgba(225,29,72,.3);backdrop-filter:blur(8px);
  border:1px solid rgba(255,150,150,.4);border-radius:20px;
  padding:4px 12px;font-size:12px;font-weight:700;color:#fff;
}
.dest-nav-btn {
  width:38px;height:38px;border-radius:50%;border:1.5px solid #fecdd3;
  background:#fff;display:flex;align-items:center;justify-content:center;
  cursor:pointer;font-size:13px;color:#e11d48;transition:all .15s;
}
.dest-nav-btn:hover { background:#e11d48;color:#fff;border-color:#e11d48; }
.dest-dots { display:flex;justify-content:center;gap:6px;margin-top:18px; }
.dest-dot { width:7px;height:7px;border-radius:50%;background:#fecdd3;cursor:pointer;transition:all .2s; }
.dest-dot.active { background:#e11d48;width:22px;border-radius:4px; }

/* ── HOW IT WORKS ── */
.how-section { padding:48px 0;background:#fff5f7; }
.how-grid { display:grid;grid-template-columns:repeat(3,1fr);gap:24px; }
.how-card { background:#fff;border:1.5px solid #fecdd3;border-radius:16px;padding:28px 24px;text-align:center;transition:all .2s; }
.how-card:hover { border-color:#e11d48;transform:translateY(-3px);box-shadow:0 8px 24px rgba(225,29,72,.1); }
.how-icon { font-size:36px;margin-bottom:12px; }
.how-num { width:44px;height:44px;border-radius:50%;background:#fce7f3;color:#be185d;display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:900;margin:0 auto 14px; }
.how-title { font-size:15px;font-weight:800;color:#1a0a0e;margin-bottom:6px; }
.how-desc  { font-size:13px;color:#64748b;line-height:1.6; }

/* ── SAKURA PROMO STRIP ── */
.promo-strip {
  background:
    linear-gradient(135deg, rgba(15,5,10,.7) 0%, rgba(80,10,30,.6) 60%, rgba(15,5,10,.5) 100%),
    url('https://images.unsplash.com/photo-1522383225653-ed111181a951?w=1600&q=80') center/cover no-repeat;
  padding:56px 32px;
}
.promo-inner { max-width:1100px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:24px; }
.promo-text .eyebrow { font-size:12px;font-weight:700;color:#fda4af;text-transform:uppercase;letter-spacing:.08em;margin-bottom:8px; }
.promo-text h2 { font-size:30px;font-weight:900;color:#fff;margin-bottom:8px;line-height:1.2; }
.promo-text p  { font-size:14px;color:rgba(255,255,255,.65);max-width:420px;line-height:1.6; }
.promo-stats { display:flex;gap:36px; }
.promo-stat-val { font-size:32px;font-weight:900;color:#fff; }
.promo-stat-lbl { font-size:12px;color:rgba(255,255,255,.5);margin-top:2px; }

/* ── WHY WEGO ── */
.why-section { padding:48px 0;background:#fff; }
.why-grid { display:grid;grid-template-columns:repeat(4,1fr);gap:16px; }
.why-card { text-align:center;padding:24px 16px;border-radius:14px;border:1.5px solid #fce7f3;transition:all .2s;cursor:pointer; }
.why-card:hover { border-color:#fda4af;background:#fff5f7; }
.why-icon  { font-size:36px;margin-bottom:12px; }
.why-title { font-size:14px;font-weight:800;color:#1a0a0e;margin-bottom:6px; }
.why-desc  { font-size:12px;color:#64748b;line-height:1.6; }

/* ── NEWSLETTER ── */
.newsletter-section {
  background:linear-gradient(135deg,#fff1f2,#fce7f3);
  padding:48px 32px;border-top:1px solid #fecdd3;border-bottom:1px solid #fecdd3;
}
.newsletter-inner { max-width:560px;margin:0 auto;text-align:center; }
.newsletter-inner h2 { font-size:22px;font-weight:900;color:#1a0a0e;margin-bottom:6px; }
.newsletter-inner p  { font-size:14px;color:#64748b;margin-bottom:20px; }
.newsletter-form { display:flex;gap:8px; }
.newsletter-form input { flex:1;padding:12px 16px;border:1.5px solid #fecdd3;border-radius:10px;font-size:14px;font-family:'Outfit',sans-serif;outline:none; }
.newsletter-form input:focus { border-color:#e11d48; }
.newsletter-form button { padding:12px 24px;background:#e11d48;color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;font-family:'Outfit',sans-serif;white-space:nowrap;transition:all .15s; }
.newsletter-form button:hover { background:#be123c; }

/* ── FOOTER ── */
.footer { background:#1a0208;padding:40px 32px 24px; }
.footer-inner { max-width:1100px;margin:0 auto; }
.footer-grid { display:grid;grid-template-columns:2fr 1fr 1fr 1fr;gap:32px;margin-bottom:32px; }
.footer-brand .wego-logo .w-pink { color:#fda4af; }
.footer-brand .wego-logo .w-dark { color:#fff; }
.footer-brand .wego-logo .w-dot  { color:#fda4af; }
.footer-brand p { font-size:13px;color:rgba(255,255,255,.4);margin-top:12px;line-height:1.7; }
.footer-col h4 { font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:rgba(255,255,255,.3);margin-bottom:14px; }
.footer-col a  { display:block;font-size:13px;color:rgba(255,255,255,.55);text-decoration:none;margin-bottom:8px;transition:color .15s; }
.footer-col a:hover { color:#fda4af; }
.footer-bottom { border-top:1px solid rgba(255,255,255,.07);padding-top:20px;display:flex;justify-content:space-between;align-items:center;font-size:12px;color:rgba(255,255,255,.25); }

/* ── MODALS ── */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(26,2,8,.5);z-index:400;align-items:center;justify-content:center;backdrop-filter:blur(6px)}
.modal-bg.show{display:flex}
.modal-box{background:#fff;border-radius:18px;width:460px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(225,29,72,.2);animation:slideUp .25s cubic-bezier(.175,.885,.32,1.275)}
@keyframes slideUp{from{transform:translateY(30px);opacity:0}to{transform:translateY(0);opacity:1}}
.modal-hero{padding:28px 28px 20px;border-radius:18px 18px 0 0;text-align:center;position:relative}
.modal-hero.sakura{background:linear-gradient(135deg,#e11d48,#9f1239)}
.modal-hero.purple{background:linear-gradient(135deg,#8b5cf6,#7c3aed)}
.modal-close{position:absolute;top:16px;right:16px;background:rgba(255,255,255,.2);border:none;width:32px;height:32px;border-radius:50%;cursor:pointer;font-size:15px;color:#fff;display:flex;align-items:center;justify-content:center}
.modal-close:hover{background:rgba(255,255,255,.35)}
.modal-icon{font-size:44px;margin-bottom:12px}
.modal-title{font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;color:#fff;margin-bottom:6px}
.modal-sub{font-size:13px;color:rgba(255,255,255,.8)}
.modal-body{padding:24px 28px 28px}
.modal-section-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:10px}
.pay-methods{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px}
.pay-method{display:flex;align-items:center;gap:7px;background:#fff5f7;border:1.5px solid #fecdd3;border-radius:10px;padding:8px 14px;font-size:13px;font-weight:600;color:#334155}
.feat-list{list-style:none;padding:0;margin:0 0 18px}
.feat-list li{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid #fff1f2;font-size:14px;color:#334155}
.feat-list li:last-child{border-bottom:none}
.feat-list li i{color:#e11d48;width:16px}
.support-item{display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-bottom:1px solid #fff1f2}
.support-item:last-child{border-bottom:none;margin-bottom:18px}
.support-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}
.support-label{font-size:12px;font-weight:700;color:#64748b;margin-bottom:3px}
.support-val{font-size:14px;font-weight:700;color:#1a0a0e}
.modal-cta{display:flex;align-items:center;justify-content:center;gap:8px;color:#fff;border:none;border-radius:10px;padding:12px 24px;font-size:14px;font-weight:700;cursor:pointer;text-decoration:none;width:100%;transition:background .15s;font-family:inherit}
.modal-cta.sakura{background:#e11d48}.modal-cta.sakura:hover{background:#be123c}
.modal-cta.purple{background:#8b5cf6}.modal-cta.purple:hover{background:#7c3aed}
</style>
</head>
<body>

<!-- Sakura petals -->
<div class="petal" style="left:5%;animation-duration:8s;animation-delay:0s;width:10px;height:10px"></div>
<div class="petal" style="left:15%;animation-duration:10s;animation-delay:1s;width:8px;height:8px"></div>
<div class="petal" style="left:25%;animation-duration:7s;animation-delay:2s"></div>
<div class="petal" style="left:40%;animation-duration:11s;animation-delay:.5s;width:12px;height:12px"></div>
<div class="petal" style="left:55%;animation-duration:9s;animation-delay:3s;width:9px;height:9px"></div>
<div class="petal" style="left:65%;animation-duration:8s;animation-delay:1.5s"></div>
<div class="petal" style="left:75%;animation-duration:12s;animation-delay:4s;width:11px;height:11px"></div>
<div class="petal" style="left:85%;animation-duration:7s;animation-delay:2.5s;width:8px;height:8px"></div>
<div class="petal" style="left:92%;animation-duration:10s;animation-delay:.8s"></div>

<!-- ── NAVBAR ── -->
<nav class="navbar" id="navbar">
  <a href="index.php" class="wego-logo">
    <span class="w-pink">W</span><span class="w-dark">ego</span><span class="w-dot">.</span>
  </a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Flights</a>
    <?php if ($logged_in): ?>
      <a href="bookings.php" class="nav-link">My Bookings</a>
      <a href="profile.php"  class="nav-link">Profile</a>
      <a href="logout.php"   class="btn-sm btn-login">Logout</a>
    <?php else: ?>
      <a href="login.php"    class="btn-sm btn-login">Login</a>
      <a href="register.php" class="btn-sm btn-signup">Sign Up</a>
    <?php endif; ?>
  </div>
</nav>

<!-- ── HERO ── -->
<section class="hero-section">
  <div class="hero-eyebrow"><i class="fa-solid fa-star" style="color:#fda4af"></i> Philippines #1 Flight Booking</div>
  <h1 class="hero-title">Find <span class="accent">Cheap Flights</span><br>to Anywhere</h1>
  <p class="hero-sub">Compare hundreds of flights from top airlines. Best fares guaranteed.</p>

  <!-- SEARCH BOX -->
  <div class="search-wrap">
    <div class="search-tabs">
      <button class="s-tab active" onclick="setTrip('one',this)"><i class="fa-solid fa-arrow-right"></i> One Way</button>
      <button class="s-tab" onclick="setTrip('round',this)"><i class="fa-solid fa-right-left"></i> Round Trip</button>
      <button class="s-tab" onclick="setTrip('multi',this)"><i class="fa-solid fa-shuffle"></i> Multi-City</button>
    </div>
    <form method="GET" action="search.php">
      <input type="hidden" name="trip_type" id="trip_type_field" value="one">
      <div class="search-fields" id="search-grid">
        <div class="sf">
          <label><i class="fa-solid fa-plane-departure"></i> From</label>
          <select name="origin" required>
            <option value="">Select Origin</option>
            <?php foreach ($airports as $a): ?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div style="display:flex;align-items:flex-end;justify-content:center;padding-bottom:2px">
          <button type="button" class="swap-btn" onclick="swapAirports()"><i class="fa-solid fa-right-left"></i></button>
        </div>
        <div class="sf">
          <label><i class="fa-solid fa-plane-arrival"></i> To</label>
          <select name="destination" required>
            <option value="">Select Destination</option>
            <?php foreach ($airports as $a): ?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="sf">
          <label><i class="fa-solid fa-calendar"></i> Departure</label>
          <input type="date" name="date" required min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+3 days'))?>">
        </div>
        <div class="sf" id="return-field" style="display:none">
          <label><i class="fa-solid fa-calendar-check"></i> Return</label>
          <input type="date" name="return_date" id="return_date" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+7 days'))?>">
        </div>
      </div>

      <div id="multi-city-box" style="display:none;margin-bottom:12px">
        <div id="multi-legs">
          <div class="multi-leg" id="leg-1">
            <div style="display:grid;grid-template-columns:1fr 40px 1fr 1fr auto;gap:8px;align-items:end;margin-bottom:10px">
              <div class="sf"><label><i class="fa-solid fa-plane-departure"></i> From</label><select name="mc_origin[]"><option value="">Origin</option><?php foreach($airports as $a):?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach;?></select></div>
              <div style="display:flex;align-items:flex-end;padding-bottom:2px"><button type="button" class="swap-btn" onclick="swapLeg(1)"><i class="fa-solid fa-right-left"></i></button></div>
              <div class="sf"><label><i class="fa-solid fa-plane-arrival"></i> To</label><select name="mc_dest[]"><option value="">Destination</option><?php foreach($airports as $a):?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach;?></select></div>
              <div class="sf"><label><i class="fa-solid fa-calendar"></i> Date</label><input type="date" name="mc_date[]" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+3 days'))?>"></div>
              <div style="display:flex;align-items:flex-end"><span style="padding:12px;color:#94a3b8;font-size:12px;font-weight:700">Leg 1</span></div>
            </div>
          </div>
          <div class="multi-leg" id="leg-2">
            <div style="display:grid;grid-template-columns:1fr 40px 1fr 1fr auto;gap:8px;align-items:end;margin-bottom:10px">
              <div class="sf"><label><i class="fa-solid fa-plane-departure"></i> From</label><select name="mc_origin[]"><option value="">Origin</option><?php foreach($airports as $a):?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach;?></select></div>
              <div style="display:flex;align-items:flex-end;padding-bottom:2px"><button type="button" class="swap-btn" onclick="swapLeg(2)"><i class="fa-solid fa-right-left"></i></button></div>
              <div class="sf"><label><i class="fa-solid fa-plane-arrival"></i> To</label><select name="mc_dest[]"><option value="">Destination</option><?php foreach($airports as $a):?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach;?></select></div>
              <div class="sf"><label><i class="fa-solid fa-calendar"></i> Date</label><input type="date" name="mc_date[]" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+7 days'))?>"></div>
              <div style="display:flex;align-items:flex-end"><button type="button" onclick="removeLeg(2)" style="background:none;border:1.5px solid #fecdd3;border-radius:8px;padding:10px 12px;color:#e11d48;cursor:pointer;font-size:14px"><i class="fa-solid fa-xmark"></i></button></div>
            </div>
          </div>
        </div>
        <button type="button" onclick="addLeg()" style="background:none;border:1px dashed #fda4af;color:#e11d48;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;cursor:pointer;margin-bottom:12px">
          <i class="fa-solid fa-plus"></i> Add Another Flight
        </button>
      </div>

      <div class="search-row2">
        <div class="sf">
          <label><i class="fa-solid fa-users"></i> Passengers</label>
          <select name="passengers">
            <option value="1">1 Adult</option><option value="2">2 Adults</option>
            <option value="3">3 Adults</option><option value="4">4 Adults</option>
          </select>
        </div>
        <div class="sf">
          <label><i class="fa-solid fa-chair"></i> Class</label>
          <select name="class">
            <option value="economy">Economy</option>
            <option value="business">Business</option>
          </select>
        </div>
        <button type="submit" class="btn-search">
          <i class="fa-solid fa-magnifying-glass"></i> Search Flights
        </button>
      </div>
    </form>
  </div>
</section>

<!-- ── TRUST STRIP ── -->
<div class="trust-strip">
  <div class="trust-inner">
    <div class="trust-item"><i class="fa-solid fa-plane"></i><span><span class="trust-num">500+</span> Airlines</span></div>
    <div class="trust-item"><i class="fa-solid fa-users"></i><span><span class="trust-num">10M+</span> Travelers</span></div>
    <div class="trust-item"><i class="fa-solid fa-shield-halved"></i><span><span class="trust-num">100%</span> Secure Booking</span></div>
    <div class="trust-item"><i class="fa-solid fa-headset"></i><span><span class="trust-num">24/7</span> Support</span></div>
    <div class="trust-item"><i class="fa-solid fa-tag"></i><span>Best Price Guarantee</span></div>
  </div>
</div>

<!-- ── TRENDING DEALS ── -->
<?php if (!empty($trending)): ?>
<section class="trending-section">
  <div class="section-wrap">
    <div class="section-head">
      <div>
        <div class="section-title">🌸 Trending Flight Deals</div>
        <div class="section-sub">Lowest fares available right now</div>
      </div>
      <a href="search.php" class="see-all">See all flights →</a>
    </div>
    <div class="deal-grid">
      <?php foreach ($trending as $i => $t): ?>
      <a href="search.php?origin=<?=$t['Flght_DepAir']?>&destination=<?=$t['Flght_ArrAir']?>&date=<?=date('Y-m-d',strtotime('+5 days'))?>&passengers=1&class=economy" class="deal-card">
        <?php if ($i === 0): ?><div class="deal-badge">🌸 Best Deal</div><?php endif; ?>
        <div class="deal-route">
          <div>
            <div class="deal-city"><?=htmlspecialchars($t['dep_city'])?></div>
            <div class="deal-city-sub"><?=htmlspecialchars($t['Flght_DepAir'])?></div>
          </div>
          <div class="deal-arrow"><i class="fa-solid fa-arrow-right"></i></div>
          <div>
            <div class="deal-city"><?=htmlspecialchars($t['arr_city'])?></div>
            <div class="deal-city-sub"><?=htmlspecialchars($t['Flght_ArrAir'])?></div>
          </div>
        </div>
        <div class="deal-meta">
          <div class="deal-airline"><i class="fa-solid fa-plane" style="color:#e11d48"></i> <?=htmlspecialchars($t['airline'])?></div>
          <div class="deal-price-wrap">
            <div class="deal-from">From</div>
            <div class="deal-price">₱<?=number_format($t['Flight_Price'])?></div>
          </div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ── POPULAR DESTINATIONS ── -->
<section class="dest-section" style="padding-top:40px">
  <div class="section-wrap">
    <div class="section-head">
      <div>
        <div class="section-title">🌸 Popular Destinations</div>
        <div class="section-sub">Top routes from Manila — updated daily</div>
      </div>
      <div style="display:flex;gap:8px">
        <button class="dest-nav-btn" onclick="slideDestinations(-1)"><i class="fa-solid fa-chevron-left"></i></button>
        <button class="dest-nav-btn" onclick="slideDestinations(1)"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
    <div class="dest-slider-wrap">
      <div class="dest-slider-track" id="dest-track">
        <?php
        $dests = [
          ['CEB','Cebu',         'Philippines', '₱2,500',  'https://images.unsplash.com/photo-1518509562904-e7ef99cdcc86?w=600&q=80'],
          ['SIN','Singapore',    'Singapore',   '₱4,500',  'https://images.unsplash.com/photo-1525625293386-3f8f99389edd?w=600&q=80'],
          ['NRT','Tokyo',        'Japan',        '₱8,000',  'https://images.unsplash.com/photo-1540959733332-eab4deabeeaf?w=600&q=80'],
          ['BKK','Bangkok',      'Thailand',     '₱3,200',  'https://images.unsplash.com/photo-1563492065599-3520f775eeed?w=600&q=80'],
          ['HKG','Hong Kong',    'China',        '₱5,000',  'https://images.unsplash.com/photo-1536599018102-9f803c140fc1?w=600&q=80'],
          ['DXB','Dubai',        'UAE',          '₱12,000', 'https://images.unsplash.com/photo-1512453979798-5ea266f8880c?w=600&q=80'],
          ['KUL','Kuala Lumpur', 'Malaysia',     '₱2,800',  'https://images.unsplash.com/photo-1596422846543-75c6fc197f07?w=600&q=80'],
          ['ICN','Seoul',        'South Korea',  '₱6,500',  'https://images.unsplash.com/photo-1534274988757-a28bf1a57c17?w=600&q=80'],
          ['SYD','Sydney',       'Australia',    '₱14,000', 'https://images.unsplash.com/photo-1506905925346-21bda4d32df4?w=600&q=80'],
          ['LHR','London',       'UK',           '₱28,000', 'https://images.unsplash.com/photo-1513635269975-59663e0ac1ad?w=600&q=80'],
        ];
        foreach ($dests as $d): ?>
        <a href="search.php?origin=MNL&destination=<?=$d[0]?>&date=<?=date('Y-m-d',strtotime('+5 days'))?>&passengers=1&class=economy" class="dest-slide">
          <img src="<?=$d[4]?>" alt="<?=$d[1]?>" loading="lazy">
          <div class="dest-overlay"></div>
          <div class="dest-info">
            <div class="dest-city"><?=$d[1]?></div>
            <div class="dest-country"><?=$d[2]?></div>
            <div class="dest-price"><i class="fa-solid fa-tag" style="font-size:10px"></i> From <?=$d[3]?></div>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="dest-dots" id="dest-dots"></div>
  </div>
</section>

<!-- ── HOW IT WORKS ── -->
<section class="how-section">
  <div class="section-wrap">
    <div class="section-head" style="margin-bottom:24px">
      <div>
        <div class="section-title">How it works</div>
        <div class="section-sub">Book your flight in 3 easy steps</div>
      </div>
    </div>
    <div class="how-grid">
      <div class="how-card">
        <div class="how-icon">🔍</div>
        <div class="how-num">1</div>
        <div class="how-title">Search Flights</div>
        <div class="how-desc">Enter your route, travel dates and number of passengers to compare hundreds of flights instantly.</div>
      </div>
      <div class="how-card">
        <div class="how-icon">✈️</div>
        <div class="how-num">2</div>
        <div class="how-title">Choose Your Flight</div>
        <div class="how-desc">Filter by price, duration or airline. Pick the best deal that fits your schedule and budget.</div>
      </div>
      <div class="how-card">
        <div class="how-icon">🎫</div>
        <div class="how-num">3</div>
        <div class="how-title">Book & Fly</div>
        <div class="how-desc">Complete your booking securely in minutes. Get instant e-ticket confirmation to your email.</div>
      </div>
    </div>
  </div>
</section>

<!-- ── SAKURA PROMO STRIP ── -->
<div class="promo-strip">
  <div class="promo-inner">
    <div class="promo-text">
      <div class="eyebrow">🌸 Wego Philippines</div>
      <h2>The Smarter Way to<br>Book Flights</h2>
      <p>Compare fares from top airlines, get the best deals and travel with confidence — all in one place.</p>
    </div>
    <div class="promo-stats">
      <div><div class="promo-stat-val">10M+</div><div class="promo-stat-lbl">Happy Travelers</div></div>
      <div><div class="promo-stat-val">500+</div><div class="promo-stat-lbl">Airlines</div></div>
      <div><div class="promo-stat-val">₱0</div><div class="promo-stat-lbl">Booking Fees</div></div>
    </div>
  </div>
</div>

<!-- ── WHY WEGO ── -->
<section class="why-section">
  <div class="section-wrap">
    <div class="section-head" style="margin-bottom:24px">
      <div>
        <div class="section-title">Why book with Wego?</div>
        <div class="section-sub">Everything you need for a seamless trip</div>
      </div>
    </div>
    <div class="why-grid">
      <div class="why-card" onclick="window.location='search.php'"><div class="why-icon">🏷️</div><div class="why-title">Lowest Fares</div><div class="why-desc">Compare all airlines to get the best price every time.</div></div>
      <div class="why-card" onclick="window.location='search.php'"><div class="why-icon">⚡</div><div class="why-title">Instant Booking</div><div class="why-desc">Book in minutes. Get your e-ticket immediately.</div></div>
      <div class="why-card" onclick="openModal('pay-modal')"><div class="why-icon">🛡️</div><div class="why-title">Secure Payments</div><div class="why-desc">GCash, Maya, PayPal, Credit Card — all protected.</div></div>
      <div class="why-card" onclick="openModal('support-modal')"><div class="why-icon">🎧</div><div class="why-title">24/7 Support</div><div class="why-desc">Our team is always ready to help you anytime.</div></div>
    </div>
  </div>
</section>

<!-- ── NEWSLETTER ── -->
<section class="newsletter-section">
  <div class="newsletter-inner">
    <h2>🌸 Get Exclusive Flight Deals</h2>
    <p>Subscribe and be the first to know about promo fares and limited-time offers.</p>
    <div class="newsletter-form">
      <input type="email" placeholder="your@email.com">
      <button type="button">Subscribe</button>
    </div>
  </div>
</section>

<!-- ── FOOTER ── -->
<footer class="footer">
  <div class="footer-inner">
    <div class="footer-grid">
      <div class="footer-brand">
        <a href="index.php" class="wego-logo">
          <span class="w-pink">W</span><span class="w-dark">ego</span><span class="w-dot">.</span>
        </a>
        <p>Your trusted flight booking partner.<br>Connecting you to the world since 2025.</p>
      </div>
      <div class="footer-col">
        <h4>Flights</h4>
        <a href="search.php">Search Flights</a>
        <a href="search.php?class=business">Business Class</a>
        <a href="search.php">Cheap Flights</a>
      </div>
      <div class="footer-col">
        <h4>Account</h4>
        <a href="<?=$logged_in?'bookings.php':'login.php'?>">My Bookings</a>
        <a href="<?=$logged_in?'profile.php':'login.php'?>">My Profile</a>
        <a href="<?=$logged_in?'logout.php':'register.php'?>"><?=$logged_in?'Logout':'Sign Up'?></a>
      </div>
      <div class="footer-col">
        <h4>Support</h4>
        <a href="#" onclick="openModal('support-modal');return false">Contact Us</a>
        <a href="register_provider.php">Join as Provider</a>
        <a href="#" onclick="openModal('pay-modal');return false">Payment Info</a>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© 2025 Wego by Disuyo. All rights reserved.</span>
      <span>🇵🇭 Philippines · English · PHP</span>
    </div>
  </div>
</footer>

<!-- MODALS -->
<div class="modal-bg" id="pay-modal">
  <div class="modal-box">
    <div class="modal-hero sakura">
      <button class="modal-close" onclick="closeModal('pay-modal')">✕</button>
      <div class="modal-icon">🛡️</div>
      <div class="modal-title">Secure Payments</div>
      <div class="modal-sub">Your transactions are always protected</div>
    </div>
    <div class="modal-body">
      <div class="modal-section-label">Accepted Payment Methods</div>
      <div class="pay-methods">
        <div class="pay-method"><i class="fa-solid fa-credit-card" style="color:#1d4ed8"></i> Credit Card</div>
        <div class="pay-method"><i class="fa-solid fa-credit-card" style="color:#0369a1"></i> Debit Card</div>
        <div class="pay-method"><i class="fa-solid fa-mobile-screen" style="color:#007DFF"></i> GCash</div>
        <div class="pay-method"><i class="fa-solid fa-heart" style="color:#00A651"></i> Maya</div>
        <div class="pay-method"><i class="fa-brands fa-paypal" style="color:#003087"></i> PayPal</div>
        <div class="pay-method"><i class="fa-solid fa-building-columns" style="color:#334155"></i> Bank Transfer</div>
      </div>
      <div class="modal-section-label">Security Features</div>
      <ul class="feat-list">
        <li><i class="fa-solid fa-lock"></i> SSL 256-bit encryption on all transactions</li>
        <li><i class="fa-solid fa-shield-halved"></i> PCI-DSS compliant payment processing</li>
        <li><i class="fa-solid fa-rotate-left"></i> Full refund on cancelled bookings</li>
        <li><i class="fa-solid fa-eye-slash"></i> Card details never stored on our servers</li>
      </ul>
      <a href="search.php" class="modal-cta sakura"><i class="fa-solid fa-plane"></i> Book a Secure Flight</a>
    </div>
  </div>
</div>

<div class="modal-bg" id="support-modal">
  <div class="modal-box">
    <div class="modal-hero purple">
      <button class="modal-close" onclick="closeModal('support-modal')">✕</button>
      <div class="modal-icon">🎧</div>
      <div class="modal-title">24/7 Support</div>
      <div class="modal-sub">We're always here to help you</div>
    </div>
    <div class="modal-body">
      <div class="modal-section-label">Contact Us</div>
      <div class="support-item">
        <div class="support-icon" style="background:#ede9fe"><i class="fa-solid fa-envelope" style="color:#7c3aed"></i></div>
        <div><div class="support-label">Email Support</div><div class="support-val">support@wego.com</div></div>
      </div>
      <div class="support-item">
        <div class="support-icon" style="background:#ede9fe"><i class="fa-solid fa-phone" style="color:#7c3aed"></i></div>
        <div><div class="support-label">Phone Support</div><div class="support-val">+63 (2) 8888-WEGO</div></div>
      </div>
      <ul class="feat-list" style="margin-top:12px">
        <li><i class="fa-solid fa-ticket"></i> Booking changes & cancellations</li>
        <li><i class="fa-solid fa-rotate-left"></i> Refund status & processing</li>
        <li><i class="fa-solid fa-plane-circle-exclamation"></i> Flight delays & disruptions</li>
      </ul>
      <a href="mailto:support@wego.com" class="modal-cta purple"><i class="fa-solid fa-envelope"></i> Email Us Now</a>
    </div>
  </div>
</div>

<script>
// Navbar scroll effect
window.addEventListener('scroll', () => {
  document.getElementById('navbar').classList.toggle('scrolled', window.scrollY > 80);
});

// MODALS
function openModal(id)  { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }
['pay-modal','support-modal'].forEach(id => {
  document.getElementById(id).addEventListener('click', function(e) { if(e.target===this) closeModal(id); });
});

// SLIDESHOW
const track    = document.getElementById('dest-track');
const dotsWrap = document.getElementById('dest-dots');
const slides   = track.querySelectorAll('.dest-slide');
const visible  = 4, total = slides.length, maxIndex = total - visible;
let currentIdx = 0, autoTimer;

for (let i = 0; i < Math.ceil(total/visible); i++) {
  const dot = document.createElement('div');
  dot.className = 'dest-dot' + (i===0?' active':'');
  dot.onclick = () => goTo(i * visible);
  dotsWrap.appendChild(dot);
}
function updateDots() {
  const di = Math.round(currentIdx/visible);
  dotsWrap.querySelectorAll('.dest-dot').forEach((d,i) => d.classList.toggle('active', i===di));
}
function goTo(idx) {
  currentIdx = Math.max(0, Math.min(idx, maxIndex));
  track.style.transform = `translateX(-${currentIdx * (slides[0].offsetWidth + 14)}px)`;
  updateDots();
}
function slideDestinations(dir) { goTo(currentIdx + dir * visible); resetAuto(); }
function startAuto() { autoTimer = setInterval(() => goTo(currentIdx + visible > maxIndex ? 0 : currentIdx + visible), 4000); }
function resetAuto()  { clearInterval(autoTimer); startAuto(); }
startAuto();
window.addEventListener('resize', () => goTo(currentIdx));

// SEARCH FORM
const airportOptions = `<?php foreach($airports as $a):?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach;?>`;
const minDate = "<?=date('Y-m-d')?>";
let legCount = 2;

function setTrip(type, btn) {
  document.querySelectorAll('.s-tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById('trip_type_field').value = type;
  const rf=document.getElementById('return-field'), rd=document.getElementById('return_date');
  const grid=document.getElementById('search-grid'), mbox=document.getElementById('multi-city-box');
  if (type==='one') {
    grid.style.display='grid'; grid.style.gridTemplateColumns='1fr 40px 1fr 1fr';
    rf.style.display='none'; rd.disabled=true; rd.required=false; mbox.style.display='none';
    document.querySelector('[name=origin]').required=true;
    document.querySelector('[name=destination]').required=true;
    document.querySelector('[name=date]').required=true;
  } else if (type==='round') {
    grid.style.display='grid'; grid.style.gridTemplateColumns='1fr 40px 1fr 1fr 1fr';
    rf.style.display='block'; rd.disabled=false; rd.required=true; mbox.style.display='none';
    document.querySelector('[name=origin]').required=true;
    document.querySelector('[name=destination]').required=true;
    document.querySelector('[name=date]').required=true;
  } else {
    grid.style.display='none'; rd.disabled=true; rd.required=false; mbox.style.display='block';
    document.querySelector('[name=origin]').required=false;
    document.querySelector('[name=destination]').required=false;
    document.querySelector('[name=date]').required=false;
  }
}
function swapAirports() {
  const o=document.querySelector('[name=origin]'), d=document.querySelector('[name=destination]');
  const tmp=o.value; o.value=d.value; d.value=tmp;
}
function swapLeg(id) {
  const leg=document.getElementById('leg-'+id), s=leg.querySelectorAll('select');
  const tmp=s[0].value; s[0].value=s[1].value; s[1].value=tmp;
}
function addLeg() {
  if(legCount>=5){alert('Maximum 5 flights.');return;}
  legCount++;
  const d=new Date(); d.setDate(d.getDate()+(legCount*4));
  const dateStr=d.toISOString().split('T')[0];
  const div=document.createElement('div');
  div.className='multi-leg'; div.id='leg-'+legCount;
  div.innerHTML=`<div style="display:grid;grid-template-columns:1fr 40px 1fr 1fr auto;gap:8px;align-items:end;margin-bottom:10px">
    <div class="sf"><label><i class="fa-solid fa-plane-departure"></i> From</label><select name="mc_origin[]"><option value="">Origin</option>${airportOptions}</select></div>
    <div style="display:flex;align-items:flex-end;padding-bottom:2px"><button type="button" class="swap-btn" onclick="swapLeg(${legCount})"><i class="fa-solid fa-right-left"></i></button></div>
    <div class="sf"><label><i class="fa-solid fa-plane-arrival"></i> To</label><select name="mc_dest[]"><option value="">Destination</option>${airportOptions}</select></div>
    <div class="sf"><label><i class="fa-solid fa-calendar"></i> Date</label><input type="date" name="mc_date[]" min="${minDate}" value="${dateStr}"></div>
    <div style="display:flex;align-items:flex-end"><button type="button" onclick="removeLeg(${legCount})" style="background:none;border:1.5px solid #fecdd3;border-radius:8px;padding:10px 12px;color:#e11d48;cursor:pointer;font-size:14px"><i class="fa-solid fa-xmark"></i></button></div>
  </div>`;
  document.getElementById('multi-legs').appendChild(div);
}
function removeLeg(id) { const el=document.getElementById('leg-'+id); if(el) el.remove(); }
</script>
</body>
</html>