<?php
session_start();
require_once '../includes/db.php';
$logged_in = isset($_SESSION['user_id']);
$user_name = $logged_in ? $_SESSION['user_fname'] : '';
$airports  = getAirports($conn);

$origin = sanitize($conn, $_GET['origin']      ?? '');
$dest   = sanitize($conn, $_GET['destination'] ?? '');
$date   = sanitize($conn, $_GET['date']        ?? date('Y-m-d'));
$pax    = max(1, intval($_GET['passengers']    ?? 1));
$class  = sanitize($conn, $_GET['class']       ?? 'economy');
$sort   = sanitize($conn, $_GET['sort']        ?? 'recommended');

$price_col   = $class === 'business' ? 'f.Flight_PriceBusiness' : 'f.Flight_Price';
$seats_avail = $class === 'business' ? '(f.Flight_SeatsBiz - f.Flight_BookedBiz)' : '(f.Flight_SeatsEco - f.Flight_BookedEco)';

if ($sort === 'cheapest')        $order = "$price_col ASC";
elseif ($sort === 'fastest')     $order = "TIMESTAMPDIFF(MINUTE,f.Flght_DepTime,f.Flght_ArrTime) ASC";
elseif ($sort === 'departure')   $order = "f.Flght_DepTime ASC";
else                             $order = "($price_col * 0.6 + TIMESTAMPDIFF(MINUTE,f.Flght_DepTime,f.Flght_ArrTime) * 0.4) ASC";

$base = "f.Flight_Status='active' AND tp.TProv_Status='active'";
if ($class === 'business') $base .= " AND f.Flight_PriceBusiness IS NOT NULL";
$base .= " AND $seats_avail >= $pax";
$route = "";
if ($origin) $route .= " AND f.Flght_DepAir='$origin'";
if ($dest)   $route .= " AND f.Flght_ArrAir='$dest'";

$sql = "SELECT f.*, tp.TProv_Name, $price_col AS display_price, $seats_avail AS avail_seats,
        a1.Air_City AS dep_city, a2.Air_City AS arr_city
        FROM Flight f
        JOIN travel_provider tp ON f.TProv_Id = tp.TProv_Id
        JOIN airport a1 ON f.Flght_DepAir = a1.Air_Code
        JOIN airport a2 ON f.Flght_ArrAir = a2.Air_Code
        WHERE $base $route ORDER BY $order";

$r = $conn->query($sql);
$flights = [];
if ($r) while ($row = $r->fetch_assoc()) $flights[] = $row;

$dep_city = $origin ? getCityByCode($conn, $origin) : 'Any';
$arr_city = $dest   ? getCityByCode($conn, $dest)   : 'Any';

$min_price = 0; $max_price = 100000;
if (!empty($flights)) {
    $prices    = array_column($flights, 'display_price');
    $min_price = (int)min($prices);
    $max_price = (int)max($prices);
}

$cheapest_price = $min_price;
$fastest_dur    = PHP_INT_MAX;
$rec_price      = null;
foreach ($flights as $f) {
    $dur_min = round((strtotime($f['Flght_ArrTime']) - strtotime($f['Flght_DepTime'])) / 60);
    if ($dur_min < $fastest_dur) $fastest_dur = $dur_min;
    if ($rec_price === null) $rec_price = floatval($f['display_price']);
}
$fastest_label = $fastest_dur < PHP_INT_MAX ? floor($fastest_dur/60).'h '.($fastest_dur%60).'m' : '—';

function airlineLogo($name) {
    if (strpos($name,'Philippine') !== false) return ['PAL','#9f1239','#ffe4e6'];
    if (strpos($name,'Cebu')       !== false) return ['5J', '#065f46','#d1fae5'];
    if (strpos($name,'AirAsia')    !== false) return ['AK', '#be123c','#fce7f3'];
    if (strpos($name,'Singapore')  !== false) return ['SQ', '#7c3aed','#ede9fe'];
    if (strpos($name,'Emirates')   !== false) return ['EK', '#92400e','#fef3c7'];
    if (strpos($name,'Qatar')      !== false) return ['QR', '#701a75','#fdf4ff'];
    if (strpos($name,'Cathay')     !== false) return ['CX', '#0c4a6e','#e0f2fe'];
    if (strpos($name,'Japan')      !== false) return ['JL', '#881337','#ffe4e6'];
    if (strpos($name,'Korean')     !== false) return ['KE', '#1e3a5f','#dbeafe'];
    if (strpos($name,'Thai')       !== false) return ['TG', '#4a1942','#f5d0fe'];
    return ['AIR','#be123c','#fce7f3'];
}
function dur($d,$a){$m=round((strtotime($a)-strtotime($d))/60);return floor($m/60).'h '.($m%60).'m';}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Search Flights – Wego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
/* ════════════════════════════════════════
   SAKURA VARIABLES
════════════════════════════════════════ */
:root{
  --sk-primary:#e11d48;
  --sk-primary-dark:#be123c;
  --sk-primary-deeper:#9f1239;
  --sk-light:#fce7f3;
  --sk-lighter:#fdf2f8;
  --sk-pink:#fda4af;
  --sk-pink2:#fecdd3;
  --sk-dark:#1a0208;
  --sk-dark2:#3d0818;
}

*{box-sizing:border-box;margin:0;padding:0}
body{background:#fdf2f8;font-family:'Outfit',sans-serif;color:#0f172a;min-height:100vh}

/* ── PETALS ── */
.petal{position:fixed;pointer-events:none;width:10px;height:10px;background:radial-gradient(circle,#fda4af 0%,#fb7185 60%,transparent 100%);border-radius:50% 0 50% 0;opacity:.5;z-index:0;animation:fall linear infinite}
@keyframes fall{0%{transform:translateY(-40px) rotate(0deg);opacity:.6}100%{transform:translateY(110vh) rotate(360deg);opacity:0}}

/* ── NAVBAR ── */
.navbar{background:rgba(26,2,8,.85);backdrop-filter:blur(12px);padding:0 32px;height:60px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid rgba(225,29,72,.2);position:sticky;top:0;z-index:100}
.wego-logo{font-family:'Outfit',sans-serif;font-size:22px;font-weight:900;text-decoration:none}
.wego-logo .pk{color:#fda4af}.wego-logo .wh{color:#fff}.wego-logo .dot{color:#fda4af;font-size:26px}
.nav-links{display:flex;align-items:center;gap:6px}
.nav-link{color:rgba(255,255,255,.7);text-decoration:none;font-size:14px;font-weight:600;padding:8px 14px;border-radius:8px;transition:all .15s}
.nav-link:hover,.nav-link.active{color:#fff;background:rgba(255,255,255,.1)}
.nav-link.active{color:#fda4af}
.btn-nav{border-radius:8px;padding:8px 16px;font-size:14px;font-weight:700;cursor:pointer;text-decoration:none;transition:all .15s;display:inline-flex;align-items:center;gap:6px;font-family:inherit}
.btn-nav-outline{background:transparent;color:rgba(255,255,255,.8);border:1.5px solid rgba(255,255,255,.25)}
.btn-nav-outline:hover{border-color:#fda4af;color:#fda4af}
.btn-nav-primary{background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;border:none;box-shadow:0 3px 12px rgba(225,29,72,.35)}
.btn-nav-primary:hover{transform:translateY(-1px);box-shadow:0 5px 16px rgba(225,29,72,.45)}
.user-chip{display:flex;align-items:center;gap:6px;background:rgba(253,164,175,.15);border:1px solid rgba(253,164,175,.3);padding:6px 14px;border-radius:20px;color:#fda4af;font-size:13px;font-weight:700}

/* ── SEARCH BAR ── */
.searchbar{background:linear-gradient(135deg,#1a0208 0%,#3d0818 100%);padding:18px 32px;border-bottom:1px solid rgba(225,29,72,.2);position:relative;z-index:5}
.searchbar-inner{max-width:1200px;margin:0 auto;display:grid;grid-template-columns:1fr 1fr 1fr auto auto auto auto;gap:10px;align-items:end}
.sb-field-label{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:rgba(253,164,175,.7);margin-bottom:5px}
.sb-field select,.sb-field input{width:100%;background:rgba(255,255,255,.08);border:1.5px solid rgba(225,29,72,.25);border-radius:10px;color:#fff;padding:10px 14px;font-size:13px;font-family:inherit;font-weight:600;outline:none;transition:all .15s;appearance:none;-webkit-appearance:none}
.sb-field select:focus,.sb-field input:focus{border-color:#e11d48;background:rgba(225,29,72,.1);box-shadow:0 0 0 3px rgba(225,29,72,.15)}
.sb-field select option{background:#1a0208;color:#fff}
.sb-btn{background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;border:none;border-radius:10px;padding:10px 24px;font-size:14px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:8px;font-family:inherit;white-space:nowrap;align-self:flex-end;box-shadow:0 4px 14px rgba(225,29,72,.35);transition:all .15s}
.sb-btn:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(225,29,72,.45)}

/* ── LAYOUT ── */
.layout{display:grid;grid-template-columns:256px 1fr;gap:20px;max-width:1200px;margin:24px auto;padding:0 24px;position:relative;z-index:1}

/* ── FILTER PANEL ── */
.fpanel{background:#fff;border:1.5px solid #fecdd3;border-radius:16px;padding:18px;height:fit-content;position:sticky;top:80px;box-shadow:0 4px 20px rgba(225,29,72,.06)}
.fpanel-title{font-size:14px;font-weight:800;color:#1a0208;margin-bottom:16px;display:flex;align-items:center;gap:8px}
.fsec{margin-bottom:14px;padding-bottom:14px;border-bottom:1px solid #fce7f3}
.fsec:last-child{border:none;margin:0;padding:0}
.fsec-header{display:flex;justify-content:space-between;align-items:center;cursor:pointer;margin-bottom:8px}
.fsec-title{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#64748b}
.fsec-arrow{font-size:10px;color:#94a3b8;transition:transform .2s}
.fsec-arrow.collapsed{transform:rotate(-90deg)}
.fcheck{display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:13px;cursor:pointer;color:#334155}
.fcheck input[type=checkbox]{accent-color:#e11d48;width:14px;height:14px;flex-shrink:0}
.fcheck input[type=radio]{accent-color:#e11d48;width:14px;height:14px;flex-shrink:0}
.price-labels{display:flex;justify-content:space-between;font-size:12px;font-weight:700;color:#0f172a;margin-bottom:6px}
.price-slider{width:100%;accent-color:#e11d48;cursor:pointer}
.price-up-to{font-size:11px;color:#64748b;margin-top:4px;text-align:center}
.time-grid{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:6px}
.time-slot{border:1.5px solid #fecdd3;border-radius:10px;padding:8px 6px;text-align:center;cursor:pointer;transition:all .15s;background:#fff}
.time-slot:hover{border-color:#e11d48;background:#fff5f7}
.time-slot.active{border-color:#e11d48;background:linear-gradient(135deg,#fff5f7,#fce7f3)}
.time-slot .ts-ico{font-size:18px;display:block;margin-bottom:3px}
.time-slot .ts-lbl{font-size:10px;font-weight:700;color:#64748b;display:block}
.time-slot.active .ts-lbl{color:#be123c}

/* ── RESULTS HEADER ── */
.results-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:18px;flex-wrap:wrap;gap:12px}
.results-count{font-family:'Outfit',sans-serif;font-size:20px;font-weight:800;color:#1a0208}
.results-count .route-highlight{color:#e11d48}
.results-sub{font-size:13px;color:#64748b;margin-top:3px;font-weight:500}

/* ── SORT TABS ── */
.stabs{display:flex;gap:8px;flex-wrap:wrap}
.stab{display:flex;flex-direction:column;align-items:center;padding:10px 18px;border:1.5px solid #fecdd3;border-radius:12px;background:#fff;cursor:pointer;text-decoration:none;transition:all .15s;min-width:110px}
.stab:hover{border-color:#e11d48;background:#fff5f7}
.stab.on{border-color:#e11d48;background:linear-gradient(135deg,#e11d48,#be123c);box-shadow:0 4px 14px rgba(225,29,72,.3)}
.stab-label{font-size:13px;font-weight:700;color:#334155}
.stab.on .stab-label{color:#fff}
.stab-sub{font-size:11px;color:#94a3b8;margin-top:2px}
.stab.on .stab-sub{color:rgba(255,255,255,.8)}

/* ── FLIGHT CARD ── */
.fcard{background:#fff;border:1.5px solid #fecdd3;border-radius:16px;margin-bottom:12px;overflow:hidden;transition:all .2s;position:relative}
.fcard:hover{border-color:#e11d48;box-shadow:0 6px 24px rgba(225,29,72,.12);transform:translateY(-2px)}
.fcard-featured{border-color:#e11d48;box-shadow:0 4px 16px rgba(225,29,72,.12)}
.best-badge{position:absolute;top:14px;left:14px;font-size:10px;font-weight:800;padding:3px 10px;border-radius:20px;text-transform:uppercase;letter-spacing:.06em;display:flex;align-items:center;gap:4px}
.badge-rec{background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;box-shadow:0 2px 8px rgba(225,29,72,.3)}
.badge-cheap{background:linear-gradient(135deg,#10b981,#059669);color:#fff}
.badge-fast{background:linear-gradient(135deg,#8b5cf6,#7c3aed);color:#fff}

.fbody{padding:20px 22px;display:grid;grid-template-columns:90px 1fr 170px;gap:16px;align-items:center}
.al{text-align:center}
.albadge{width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px;margin:0 auto 5px}
.alname{font-size:11px;color:#64748b;line-height:1.3;font-weight:600}
.alno{font-size:10px;font-weight:700;padding:2px 8px;border-radius:6px;background:#fce7f3;color:#be123c;display:inline-block;margin-top:3px}

.route{display:flex;align-items:center;gap:14px}
.tm{font-family:'Outfit',sans-serif;font-size:30px;font-weight:900;color:#0f172a;line-height:1}
.tc{font-size:13px;font-weight:700;color:#64748b}
.tci{font-size:11px;color:#94a3b8}
.rmid{flex:1;display:flex;flex-direction:column;align-items:center;gap:5px;min-width:90px}
.rdur{font-size:11px;font-weight:700;color:#be123c;background:#fce7f3;padding:3px 10px;border-radius:20px}
.rln{width:100%;display:flex;align-items:center}
.rlns{flex:1;height:2px;background:#fecdd3;border-radius:1px}
.rpl{color:#e11d48;font-size:13px;margin:0 3px}
.rdir{font-size:11px;font-weight:700;color:#10b981}
.date-aside{margin-left:16px;font-size:12px;color:#64748b;text-align:center}
.date-aside-day{font-weight:800;color:#0f172a;font-size:13px}

.pr{text-align:right}
.pmain{font-family:'Outfit',sans-serif;font-size:30px;font-weight:900;color:#e11d48;line-height:1}
.psub{font-size:11px;color:#64748b;margin-top:2px}
.ptot{font-size:12px;color:#334155;margin-top:2px;font-weight:600}
.seats{font-size:11px;font-weight:700;margin-top:5px;display:flex;align-items:center;gap:4px;justify-content:flex-end}
.sok{color:#10b981}.sfw{color:#f59e0b}
.bkbtn{background:linear-gradient(135deg,#e11d48,#be123c);color:#fff;border:none;border-radius:10px;padding:10px 0;font-size:14px;font-weight:700;cursor:pointer;width:100%;margin-top:10px;display:block;text-align:center;text-decoration:none;transition:all .15s;box-shadow:0 3px 12px rgba(225,29,72,.25)}
.bkbtn:hover{transform:translateY(-1px);box-shadow:0 5px 16px rgba(225,29,72,.4)}
.bkbtn-outline{background:#fff;color:#e11d48;border:1.5px solid #e11d48;box-shadow:none}
.bkbtn-outline:hover{background:#fff5f7}

.ffoot{background:linear-gradient(135deg,#fff5f7,#fce7f3);border-top:1px solid #fecdd3;padding:10px 22px;display:flex;justify-content:space-between;align-items:center}
.pill{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}
.pill-eco{background:#d1fae5;color:#065f46}
.pill-biz{background:#dbeafe;color:#1d4ed8}
.pill-dir{background:#fce7f3;color:#be123c}
.pill-al{background:#f1f5f9;color:#334155}
.taxes{font-size:12px;color:#94a3b8}

/* ── EMPTY ── */
.empty-state{background:#fff;border:1.5px solid #fecdd3;border-radius:16px;text-align:center;padding:64px 24px}
.no-results-msg{display:none;background:#fff;border:1.5px solid #fecdd3;border-radius:16px;text-align:center;padding:40px 24px;color:#64748b;font-size:14px}

/* ── FOOTER ── */
footer{background:#1a0208;color:rgba(255,255,255,.4);text-align:center;padding:20px;font-size:12px;margin-top:40px;border-top:1px solid rgba(225,29,72,.15);position:relative;z-index:1}
</style>
</head>
<body>

<!-- Sakura petals -->
<div class="petal" style="left:3%;animation-duration:9s;animation-delay:0s"></div>
<div class="petal" style="left:12%;animation-duration:11s;animation-delay:1.5s;width:8px;height:8px"></div>
<div class="petal" style="left:25%;animation-duration:8s;animation-delay:3s;width:12px;height:12px"></div>
<div class="petal" style="left:40%;animation-duration:12s;animation-delay:.8s"></div>
<div class="petal" style="left:60%;animation-duration:10s;animation-delay:2s;width:9px;height:9px"></div>
<div class="petal" style="left:75%;animation-duration:8.5s;animation-delay:4s"></div>
<div class="petal" style="left:88%;animation-duration:11s;animation-delay:1s;width:11px;height:11px"></div>
<div class="petal" style="left:95%;animation-duration:9.5s;animation-delay:3.5s;width:8px;height:8px"></div>

<!-- ── NAVBAR ── -->
<nav class="navbar">
  <a href="index.php" class="wego-logo">
    <span class="pk">W</span><span class="wh">ego</span><span class="dot">.</span>
  </a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Home</a>
    <a href="search.php" class="nav-link active">Flights</a>
    <?php if ($logged_in): ?>
      <a href="bookings.php" class="nav-link">My Bookings</a>
      <div class="user-chip"><i class="fa-solid fa-circle-user"></i> <?=htmlspecialchars($user_name)?></div>
      <a href="logout.php" class="btn-nav btn-nav-outline">Logout</a>
    <?php else: ?>
      <a href="login.php" class="btn-nav btn-nav-outline">Login</a>
      <a href="register.php" class="btn-nav btn-nav-primary"><i class="fa-solid fa-user-plus"></i> Sign Up</a>
    <?php endif; ?>
  </div>
</nav>

<!-- ── SEARCH BAR ── -->
<div class="searchbar">
  <form method="GET">
    <input type="hidden" name="sort" value="<?=$sort?>">
    <div class="searchbar-inner">
      <div class="sb-field">
        <div class="sb-field-label">From</div>
        <select name="origin">
          <option value="">Any Origin</option>
          <?php foreach ($airports as $a): ?>
          <option value="<?=$a['Air_Code']?>" <?=$a['Air_Code']===$origin?'selected':''?>><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="sb-field">
        <div class="sb-field-label">To</div>
        <select name="destination">
          <option value="">Any Destination</option>
          <?php foreach ($airports as $a): ?>
          <option value="<?=$a['Air_Code']?>" <?=$a['Air_Code']===$dest?'selected':''?>><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="sb-field">
        <div class="sb-field-label">Date</div>
        <input type="date" name="date" value="<?=$date?>" min="<?=date('Y-m-d')?>">
      </div>
      <div class="sb-field">
        <div class="sb-field-label">Pax</div>
        <select name="passengers" style="width:70px">
          <?php for ($i=1;$i<=4;$i++): ?>
          <option value="<?=$i?>" <?=$i==$pax?'selected':''?>><?=$i?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="sb-field">
        <div class="sb-field-label">Class</div>
        <select name="class" style="width:120px">
          <option value="economy"  <?=$class==='economy'?'selected':''?>>Economy</option>
          <option value="business" <?=$class==='business'?'selected':''?>>Business</option>
        </select>
      </div>
      <button type="submit" class="sb-btn">
        <i class="fa-solid fa-magnifying-glass"></i> Search
      </button>
    </div>
  </form>
</div>

<!-- ── LAYOUT ── -->
<div class="layout">

  <!-- FILTER PANEL -->
  <div class="fpanel">
    <div class="fpanel-title">🌸 Filters</div>

    <!-- Airlines -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSec('airlines',this)">
        <span class="fsec-title">Airlines</span>
        <span class="fsec-arrow">▼</span>
      </div>
      <div id="sec-airlines">
        <?php $als = array_unique(array_column($flights, 'TProv_Name'));
        if (!empty($als)): foreach ($als as $al): ?>
        <label class="fcheck">
          <input type="checkbox" class="airline-cb" value="<?=htmlspecialchars($al)?>" checked onchange="filterFlights()">
          <?=htmlspecialchars($al)?>
        </label>
        <?php endforeach; else: ?><p style="font-size:13px;color:#94a3b8">No airlines</p><?php endif; ?>
      </div>
    </div>

    <!-- Price -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSec('price',this)">
        <span class="fsec-title">Price</span>
        <span class="fsec-arrow">▼</span>
      </div>
      <div id="sec-price">
        <div class="price-labels">
          <span>₱<?=number_format($min_price)?></span>
          <span id="price-max-label">₱<?=number_format($max_price)?></span>
        </div>
        <input type="range" class="price-slider" id="price-slider"
          min="<?=$min_price?>" max="<?=$max_price?>" value="<?=$max_price?>"
          oninput="updatePrice(this.value)">
        <div class="price-up-to">Up to <strong id="price-cur">₱<?=number_format($max_price)?></strong></div>
      </div>
    </div>

    <!-- Flight Experience -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSec('exp',this)">
        <span class="fsec-title">Flight Experience</span>
        <span class="fsec-arrow">▼</span>
      </div>
      <div id="sec-exp">
        <label class="fcheck"><input type="checkbox" id="no-overnight" onchange="filterFlights()"> No overnight flights</label>
        <label class="fcheck"><input type="checkbox" id="no-long-stop"> No long stop-overs (4hrs+)</label>
        <label class="fcheck"><input type="checkbox" id="no-self-tx"> No self-transfer</label>
      </div>
    </div>

    <!-- Flight Times -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSec('times',this)">
        <span class="fsec-title">Departure Time</span>
        <span class="fsec-arrow">▼</span>
      </div>
      <div id="sec-times">
        <div style="font-size:11px;font-weight:700;color:#0f172a;margin-bottom:8px"><?=htmlspecialchars($dep_city)?> Departure</div>
        <div class="time-grid">
          <div class="time-slot active" data-start="0"  data-end="6"  onclick="toggleTime(this)"><span class="ts-ico">🌙</span><span class="ts-lbl">00:00–06:00</span></div>
          <div class="time-slot active" data-start="6"  data-end="12" onclick="toggleTime(this)"><span class="ts-ico">🌅</span><span class="ts-lbl">06:00–12:00</span></div>
          <div class="time-slot active" data-start="12" data-end="18" onclick="toggleTime(this)"><span class="ts-ico">☀️</span><span class="ts-lbl">12:00–18:00</span></div>
          <div class="time-slot active" data-start="18" data-end="24" onclick="toggleTime(this)"><span class="ts-ico">🌆</span><span class="ts-lbl">18:00–24:00</span></div>
        </div>
      </div>
    </div>

    <!-- Stops -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSec('stops',this)">
        <span class="fsec-title">Stops</span>
        <span class="fsec-arrow">▼</span>
      </div>
      <div id="sec-stops">
        <label class="fcheck"><input type="checkbox" checked> Direct only</label>
      </div>
    </div>

    <!-- Class -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSec('class',this)">
        <span class="fsec-title">Class</span>
        <span class="fsec-arrow">▼</span>
      </div>
      <div id="sec-class">
        <?php $burl="?origin=$origin&destination=$dest&date=$date&passengers=$pax&sort=$sort"; ?>
        <label class="fcheck">
          <input type="radio" name="fc" value="economy" <?=$class==='economy'?'checked':''?> onchange="location.href='<?=$burl?>&class=economy'"> Economy
        </label>
        <label class="fcheck">
          <input type="radio" name="fc" value="business" <?=$class==='business'?'checked':''?> onchange="location.href='<?=$burl?>&class=business'"> Business
        </label>
      </div>
    </div>
  </div>

  <!-- FLIGHT RESULTS -->
  <div>
    <div class="results-header">
      <div>
        <div class="results-count" id="result-count">
          <?=count($flights)?> flight<?=count($flights)!=1?'s':''?> found ·
          <span class="route-highlight"><?=htmlspecialchars($dep_city)?> → <?=htmlspecialchars($arr_city)?></span>
        </div>
        <div class="results-sub"><?=$pax?> pax · <?=ucfirst($class)?> · Showing all available flights</div>
      </div>

      <!-- Sort tabs -->
      <?php
      $base_url = "?origin=$origin&destination=$dest&date=$date&passengers=$pax&class=$class&sort=";
      $tabs = [
        ['key'=>'recommended', 'label'=>'Recommended',   'sub'=> $rec_price      ? '₱'.number_format($rec_price)      : '—'],
        ['key'=>'cheapest',    'label'=>'Cheapest',      'sub'=> $cheapest_price ? '₱'.number_format($cheapest_price) : '—'],
        ['key'=>'fastest',     'label'=>'Fastest',       'sub'=> $fastest_label],
        ['key'=>'departure',   'label'=>'Departure Time', 'sub'=>'Earliest first'],
      ];
      ?>
      <div class="stabs">
        <?php foreach ($tabs as $t): ?>
        <a href="<?=$base_url.$t['key']?>" class="stab <?=$sort===$t['key']?'on':''?>">
          <span class="stab-label"><?=$t['label']?></span>
          <span class="stab-sub"><?=$t['sub']?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Empty state -->
    <?php if (empty($flights)): ?>
    <div class="empty-state">
      <div style="font-size:60px;margin-bottom:16px">🌸</div>
      <h3 style="font-size:18px;font-weight:800;margin-bottom:8px;color:#1a0208">No flights found</h3>
      <p style="color:#64748b;margin-bottom:24px">Try a different route, date or class</p>
      <a href="index.php" class="bkbtn" style="display:inline-block;width:auto;padding:12px 32px">← Back to Search</a>
    </div>

    <?php else: ?>
    <div id="no-results-msg" class="no-results-msg">
      <div style="font-size:40px;margin-bottom:12px">🔍</div>
      <p>No flights match your filters.<br>Try adjusting the filters on the left.</p>
    </div>

    <div id="flights-list">
    <?php
    // Find cheapest flight
    $min_p = PHP_INT_MAX; $cheapest_id = null;
    foreach ($flights as $f) {
        if (floatval($f['display_price']) < $min_p) {
            $min_p = floatval($f['display_price']);
            $cheapest_id = $f['Flght_Id'];
        }
    }
    foreach ($flights as $idx => $f):
      [$sh,$fc,$bg] = airlineLogo($f['TProv_Name']);
      $price = floatval($f['display_price']);
      $total = $price * $pax;
      $grand = $total + round($total * .12);
      $avail = intval($f['avail_seats']);
      $few   = $avail <= 10;
      $dep   = new DateTime($f['Flght_DepTime']);
      $arr   = new DateTime($f['Flght_ArrTime']);
      $dep_hour  = intval($dep->format('G'));
      $dur_min   = round((strtotime($f['Flght_ArrTime']) - strtotime($f['Flght_DepTime'])) / 60);
      $is_rec    = ($sort === 'recommended' && $idx === 0);
      $is_cheap  = ($sort === 'cheapest'    && $f['Flght_Id'] === $cheapest_id);
      $is_fast   = ($sort === 'fastest'     && $idx === 0);
    ?>
    <div class="fcard <?=$is_rec?'fcard-featured':''?>"
      data-airline="<?=htmlspecialchars($f['TProv_Name'])?>"
      data-price="<?=$price?>"
      data-dep-hour="<?=$dep_hour?>"
      data-dur="<?=$dur_min?>">

      <?php if ($is_rec): ?>
        <div class="best-badge badge-rec">⭐ Recommended</div>
      <?php elseif ($is_cheap): ?>
        <div class="best-badge badge-cheap">💰 Best Price</div>
      <?php elseif ($is_fast): ?>
        <div class="best-badge badge-fast">⚡ Fastest</div>
      <?php endif; ?>

      <div class="fbody" style="<?=($is_rec||$is_cheap||$is_fast)?'padding-top:38px':''?>">
        <!-- Airline -->
        <div class="al">
          <div class="albadge" style="background:<?=$bg?>;color:<?=$fc?>"><?=$sh?></div>
          <div class="alname"><?=htmlspecialchars($f['TProv_Name'])?></div>
          <div class="alno"><?=htmlspecialchars($f['Flght_No'])?></div>
        </div>

        <!-- Route -->
        <div class="route">
          <div style="text-align:center">
            <div class="tm"><?=$dep->format('H:i')?></div>
            <div class="tc"><?=$f['Flght_DepAir']?></div>
            <div class="tci"><?=htmlspecialchars($f['dep_city'])?></div>
          </div>
          <div class="rmid">
            <div class="rdur"><?=dur($f['Flght_DepTime'],$f['Flght_ArrTime'])?></div>
            <div class="rln"><div class="rlns"></div><span class="rpl">✈</span><div class="rlns"></div></div>
            <div class="rdir">Direct</div>
          </div>
          <div style="text-align:center">
            <div class="tm"><?=$arr->format('H:i')?></div>
            <div class="tc"><?=$f['Flght_ArrAir']?></div>
            <div class="tci"><?=htmlspecialchars($f['arr_city'])?></div>
          </div>
          <div class="date-aside">
            <div class="date-aside-day"><?=$dep->format('M j')?></div>
            <div><?=$dep->format('Y')?></div>
          </div>
        </div>

        <!-- Price + Book -->
        <div class="pr">
          <div class="pmain">₱<?=number_format($price)?></div>
          <div class="psub">per person</div>
          <?php if ($pax > 1): ?><div class="ptot">Total ₱<?=number_format($total)?></div><?php endif; ?>
          <div class="seats <?=$few?'sfw':'sok'?>">
            <i class="fa-solid fa-circle" style="font-size:7px"></i> <?=$avail?> seats left
          </div>
          <?php if ($logged_in): ?>
          <a href="book.php?flight_id=<?=$f['Flght_Id']?>&passengers=<?=$pax?>&class=<?=$class?>" class="bkbtn">
            Book Now
          </a>
          <?php else: ?>
          <a href="login.php" class="bkbtn bkbtn-outline">
            Login to Book
          </a>
          <?php endif; ?>
        </div>
      </div>

      <!-- Footer -->
      <div class="ffoot">
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <span class="pill <?=$class==='business'?'pill-biz':'pill-eco'?>"><?=ucfirst($class)?></span>
          <span class="pill pill-dir">Direct</span>
          <span class="pill pill-al"><?=htmlspecialchars($f['TProv_Name'])?></span>
        </div>
        <div class="taxes">incl. taxes ₱<?=number_format($grand)?></div>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<footer>© 2025 Wego by Disuyo · All rights reserved.</footer>

<script>
const DEP_CITY = '<?=htmlspecialchars($dep_city)?>';
const ARR_CITY = '<?=htmlspecialchars($arr_city)?>';

function toggleSec(id, header) {
  const body = document.getElementById('sec-' + id);
  const arr  = header.querySelector('.fsec-arrow');
  const open = body.style.display !== 'none';
  body.style.display = open ? 'none' : 'block';
  arr.classList.toggle('collapsed', open);
}
function updatePrice(val) {
  document.getElementById('price-cur').textContent = '₱' + parseInt(val).toLocaleString();
  filterFlights();
}
function toggleTime(el) {
  el.classList.toggle('active');
  filterFlights();
}
function filterFlights() {
  const checked   = [...document.querySelectorAll('.airline-cb:checked')].map(c => c.value.trim());
  const maxPrice  = parseFloat(document.getElementById('price-slider').value);
  const noNight   = document.getElementById('no-overnight').checked;
  const slots     = [...document.querySelectorAll('.time-slot.active')].map(s => ({
    start: parseInt(s.dataset.start), end: parseInt(s.dataset.end)
  }));
  let visible = 0;
  document.querySelectorAll('.fcard').forEach(card => {
    const airline  = card.getAttribute('data-airline').trim();
    const price    = parseFloat(card.getAttribute('data-price'));
    const depHour  = parseInt(card.getAttribute('data-dep-hour'));
    const ok = checked.includes(airline)
            && price <= maxPrice
            && (noNight ? !(depHour >= 22 || depHour < 6) : true)
            && (slots.length === 0 ? false : slots.some(s => depHour >= s.start && depHour < s.end));
    card.style.display = ok ? 'block' : 'none';
    if (ok) visible++;
  });
  const msg = document.getElementById('no-results-msg');
  if (msg) msg.style.display = visible === 0 ? 'block' : 'none';
  const cnt = document.getElementById('result-count');
  if (cnt) cnt.innerHTML = `${visible} flight${visible !== 1 ? 's' : ''} found · <span class="route-highlight">${DEP_CITY} → ${ARR_CITY}</span>`;
}
</script>
</body>
</html>