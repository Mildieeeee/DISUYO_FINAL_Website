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
$sort   = sanitize($conn, $_GET['sort']        ?? 'price');

$price_col   = $class === 'business' ? 'f.Flight_PriceBusiness' : 'f.Flight_Price';
$seats_avail = $class === 'business' ? '(f.Flight_SeatsBiz - f.Flight_BookedBiz)' : '(f.Flight_SeatsEco - f.Flight_BookedEco)';

$order = match($sort) {
    'departure' => "f.Flght_DepTime ASC",
    'duration'  => "TIMESTAMPDIFF(MINUTE,f.Flght_DepTime,f.Flght_ArrTime) ASC",
    default     => "$price_col ASC"
};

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

// Get min/max prices for slider
$min_price = 0;
$max_price = 100000;
if (!empty($flights)) {
    $prices = array_column($flights, 'display_price');
    $min_price = (int)min($prices);
    $max_price = (int)max($prices);
}

function airlineLogo($name) {
    if (str_contains($name,'Philippine')) return ['PAL','#1e40af','#dbeafe'];
    if (str_contains($name,'Cebu'))       return ['5J','#065f46','#d1fae5'];
    if (str_contains($name,'AirAsia'))    return ['AK','#7f1d1d','#fee2e2'];
    if (str_contains($name,'Singapore'))  return ['SQ','#7c3aed','#ede9fe'];
    if (str_contains($name,'Emirates'))   return ['EK','#92400e','#fef3c7'];
    if (str_contains($name,'Qatar'))      return ['QR','#701a75','#fdf4ff'];
    if (str_contains($name,'Cathay'))     return ['CX','#0c4a6e','#e0f2fe'];
    if (str_contains($name,'Japan'))      return ['JL','#881337','#ffe4e6'];
    if (str_contains($name,'Korean'))     return ['KE','#1e3a5f','#dbeafe'];
    if (str_contains($name,'Thai'))       return ['TG','#4a1942','#f5d0fe'];
    return ['AIR','#374151','#f3f4f6'];
}
function dur($d,$a){$m=round((strtotime($a)-strtotime($d))/60);return floor($m/60).'h '.($m%60).'m';}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Search Flights – DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
.stop{background:#0f172a;padding:14px 24px}
.stop select,.stop input{background:#1e293b;border:1px solid #334155;border-radius:8px;color:#e2e8f0;padding:9px 12px;font-size:13px;outline:none;font-family:inherit;width:100%}
.stop select:focus,.stop input:focus{border-color:#0ea5e9}
.layout{display:grid;grid-template-columns:240px 1fr;gap:20px;max-width:1200px;margin:24px auto;padding:0 24px}
.fpanel{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;padding:18px;height:fit-content}
.fpanel h3{font-size:14px;font-weight:700;margin-bottom:14px}
.fsec{margin-bottom:16px;padding-bottom:16px;border-bottom:1px solid #e2e8f0}
.fsec:last-child{border:none;margin:0;padding:0}
.fsec h4{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;margin-bottom:10px}
.fcheck{display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:13px;cursor:pointer}
.fcheck input{accent-color:#0ea5e9}

/* Price Slider */
.price-range-labels{display:flex;justify-content:space-between;font-size:12px;font-weight:700;color:#0f172a;margin-bottom:6px}
.price-slider{width:100%;accent-color:#0ea5e9;cursor:pointer}

/* Time Slots */
.time-grid{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-top:4px}
.time-slot{border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 6px;text-align:center;cursor:pointer;transition:all .15s;background:#fff}
.time-slot:hover{border-color:#0ea5e9}
.time-slot.active{border-color:#0ea5e9;background:#e0f2fe}
.time-slot .ts-icon{font-size:18px;display:block;margin-bottom:2px}
.time-slot .ts-label{font-size:10px;font-weight:700;color:#64748b;display:block}

/* Collapse toggle */
.fsec-header{display:flex;justify-content:space-between;align-items:center;cursor:pointer;margin-bottom:10px}
.fsec-header h4{margin-bottom:0}
.fsec-header .toggle-icon{font-size:11px;color:#64748b;transition:transform .2s}
.fsec-header.collapsed .toggle-icon{transform:rotate(-90deg)}
.fsec-body{transition:all .2s}

.rcnt{font-family:'Outfit',sans-serif;font-size:20px;font-weight:800}
.stabs{display:flex;border:1.5px solid #e2e8f0;border-radius:10px;overflow:hidden}
.stab{padding:8px 16px;font-size:13px;font-weight:600;color:#64748b;background:#fff;border:none;cursor:pointer;border-right:1px solid #e2e8f0;text-decoration:none;display:block;transition:all .15s}
.stab:last-child{border-right:none}
.stab.on{background:#0ea5e9;color:#fff}
.fcard{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;margin-bottom:12px;overflow:hidden;transition:all .2s}
.fcard:hover{border-color:#0ea5e9;box-shadow:0 4px 20px rgba(14,165,233,.12);transform:translateY(-1px)}
.fbody{padding:20px 22px;display:grid;grid-template-columns:90px 1fr 160px;gap:16px;align-items:center}
.al{text-align:center}
.albadge{width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px;margin:0 auto 5px}
.alname{font-size:11px;color:#64748b;line-height:1.3}
.alno{font-size:10px;font-weight:700;padding:2px 8px;border-radius:6px;background:#e0f2fe;color:#0369a1;display:inline-block;margin-top:3px}
.route{display:flex;align-items:center;gap:14px}
.tm{font-family:'Outfit',sans-serif;font-size:30px;font-weight:900;color:#0f172a;line-height:1}
.tc{font-size:13px;font-weight:700;color:#64748b}
.tci{font-size:11px;color:#94a3b8}
.rmid{flex:1;display:flex;flex-direction:column;align-items:center;gap:5px;min-width:90px}
.rdur{font-size:11px;font-weight:700;color:#64748b;background:#f1f5f9;padding:3px 10px;border-radius:20px}
.rln{width:100%;display:flex;align-items:center}
.rlns{flex:1;height:2px;background:#e2e8f0}
.rpl{color:#0ea5e9;font-size:13px;margin:0 3px}
.rdir{font-size:11px;font-weight:700;color:#10b981}
.pr{text-align:right}
.pmain{font-family:'Outfit',sans-serif;font-size:30px;font-weight:900;color:#0ea5e9;line-height:1}
.psub{font-size:11px;color:#64748b;margin-top:2px}
.ptot{font-size:12px;color:#334155;margin-top:2px}
.seats{font-size:11px;font-weight:700;margin-top:4px}
.sok{color:#10b981}
.sfw{color:#f59e0b}
.bkbtn{background:#0ea5e9;color:#fff;border:none;border-radius:10px;padding:10px 0;font-size:14px;font-weight:700;cursor:pointer;width:100%;margin-top:8px;display:block;text-align:center;text-decoration:none;transition:all .15s}
.bkbtn:hover{background:#0284c7}
.ffoot{background:#f8fafc;border-top:1px solid #e2e8f0;padding:10px 22px;display:flex;justify-content:space-between;align-items:center}
.pill{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700}
.empty{background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;text-align:center;padding:60px 24px}
.no-results-msg{display:none;background:#fff;border:1.5px solid #e2e8f0;border-radius:14px;text-align:center;padding:40px 24px;color:#64748b;font-size:14px;}
</style>
</head>
<body>

<nav class="navbar">
  <a href="index.php" class="logo"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links">
    <a href="index.php" class="nav-link">Home</a>
    <a href="search.php" class="nav-link active">Flights</a>
    <?php if($logged_in): ?>
      <a href="bookings.php" class="nav-link">My Bookings</a>
      <span style="padding:8px 14px;font-size:14px;color:#0ea5e9;font-weight:600;"><i class="fa-solid fa-circle-user"></i> <?=htmlspecialchars($user_name)?></span>
      <a href="logout.php" class="btn btn-outline btn-sm">Logout</a>
    <?php else: ?>
      <a href="login.php" class="btn btn-outline btn-sm">Login</a>
      <a href="register.php" class="btn btn-primary btn-sm">Sign Up</a>
    <?php endif; ?>
  </div>
</nav>

<div class="stop">
  <form method="GET" style="max-width:1200px;margin:0 auto">
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto auto auto;gap:10px;align-items:end">
      <div>
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px">FROM</div>
        <select name="origin">
          <option value="">Any Origin</option>
          <?php foreach($airports as $a): ?><option value="<?=$a['Air_Code']?>" <?=$a['Air_Code']===$origin?'selected':''?>><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px">TO</div>
        <select name="destination">
          <option value="">Any Destination</option>
          <?php foreach($airports as $a): ?><option value="<?=$a['Air_Code']?>" <?=$a['Air_Code']===$dest?'selected':''?>><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px">DATE</div>
        <input type="date" name="date" value="<?=$date?>" min="<?=date('Y-m-d')?>">
      </div>
      <div>
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px">PAX</div>
        <select name="passengers" style="width:70px"><?php for($i=1;$i<=4;$i++): ?><option value="<?=$i?>" <?=$i==$pax?'selected':''?>><?=$i?></option><?php endfor; ?></select>
      </div>
      <div>
        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px">CLASS</div>
        <select name="class" style="width:110px"><option value="economy" <?=$class==='economy'?'selected':''?>>Economy</option><option value="business" <?=$class==='business'?'selected':''?>>Business</option></select>
      </div>
      <button type="submit" class="btn btn-primary" style="height:40px;padding:0 20px;align-self:flex-end"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </div>
  </form>
</div>

<div class="layout">
  <!-- Filter Panel -->
  <div class="fpanel">
    <h3>🔍 Filters</h3>

    <!-- Airlines -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSection('airlines')">
        <h4>Airlines</h4>
        <span class="toggle-icon">▼</span>
      </div>
      <div class="fsec-body" id="sec-airlines">
        <?php
          $als = array_unique(array_column($flights, 'TProv_Name'));
          if (!empty($als)):
            foreach($als as $al):
        ?>
        <label class="fcheck">
          <input type="checkbox" class="airline-cb" value="<?=htmlspecialchars($al)?>" checked onchange="filterFlights()">
          <?=htmlspecialchars($al)?>
        </label>
        <?php endforeach; else: ?>
          <p style="font-size:13px;color:#64748b">No airlines</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Price Range -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSection('price')">
        <h4>Price</h4>
        <span class="toggle-icon">▼</span>
      </div>
      <div class="fsec-body" id="sec-price">
        <div class="price-range-labels">
          <span id="price-min-label">₱<?=number_format($min_price)?></span>
          <span id="price-max-label">₱<?=number_format($max_price)?></span>
        </div>
        <input type="range" class="price-slider" id="price-slider"
          min="<?=$min_price?>" max="<?=$max_price?>"
          value="<?=$max_price?>"
          oninput="updatePriceFilter(this.value)">
        <div style="font-size:11px;color:#64748b;margin-top:4px;text-align:center">
          Up to <strong id="price-current">₱<?=number_format($max_price)?></strong>
        </div>
      </div>
    </div>

    <!-- Flight Experience -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSection('experience')">
        <h4>Flight Experience</h4>
        <span class="toggle-icon">▼</span>
      </div>
      <div class="fsec-body" id="sec-experience">
        <label class="fcheck">
          <input type="checkbox" id="no-overnight" onchange="filterFlights()"> No overnight flights
        </label>
        <label class="fcheck">
          <input type="checkbox" id="no-long-stop"> No long stop-overs (up to 4hrs)
        </label>
        <label class="fcheck">
          <input type="checkbox" id="no-self-transfer"> No self-transfer
        </label>
      </div>
    </div>

    <!-- Flight Times -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSection('times')">
        <h4>Flight Times</h4>
        <span class="toggle-icon">▼</span>
      </div>
      <div class="fsec-body" id="sec-times">
        <div style="font-size:11px;font-weight:700;color:#0f172a;margin-bottom:6px">
          <?=htmlspecialchars($dep_city)?> Departure
        </div>
        <div class="time-grid">
          <div class="time-slot active" data-start="0" data-end="6" onclick="toggleTimeSlot(this)">
            <span class="ts-icon">🌙</span>
            <span class="ts-label">00:00 - 06:00</span>
          </div>
          <div class="time-slot active" data-start="6" data-end="12" onclick="toggleTimeSlot(this)">
            <span class="ts-icon">🌅</span>
            <span class="ts-label">06:00 - 12:00</span>
          </div>
          <div class="time-slot active" data-start="12" data-end="18" onclick="toggleTimeSlot(this)">
            <span class="ts-icon">☀️</span>
            <span class="ts-label">12:00 - 18:00</span>
          </div>
          <div class="time-slot active" data-start="18" data-end="24" onclick="toggleTimeSlot(this)">
            <span class="ts-icon">🌆</span>
            <span class="ts-label">18:00 - 24:00</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Stops -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSection('stops')">
        <h4>Stops</h4>
        <span class="toggle-icon">▼</span>
      </div>
      <div class="fsec-body" id="sec-stops">
        <label class="fcheck"><input type="checkbox" checked> Direct only</label>
      </div>
    </div>

    <!-- Class -->
    <div class="fsec">
      <div class="fsec-header" onclick="toggleSection('class')">
        <h4>Class</h4>
        <span class="toggle-icon">▼</span>
      </div>
      <div class="fsec-body" id="sec-class">
        <label class="fcheck">
          <input type="radio" name="fc" value="economy" <?=$class==='economy'?'checked':''?>
            onchange="location.href='?origin=<?=$origin?>&destination=<?=$dest?>&date=<?=$date?>&passengers=<?=$pax?>&class=economy&sort=<?=$sort?>'">
          Economy
        </label>
        <label class="fcheck">
          <input type="radio" name="fc" value="business" <?=$class==='business'?'checked':''?>
            onchange="location.href='?origin=<?=$origin?>&destination=<?=$dest?>&date=<?=$date?>&passengers=<?=$pax?>&class=business&sort=<?=$sort?>'">
          Business
        </label>
      </div>
    </div>
  </div>

  <!-- Flight Results -->
  <div>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:12px">
      <div>
        <div class="rcnt" id="result-count"><?=count($flights)?> flight<?=count($flights)!=1?'s':''?> found · <span style="color:#0ea5e9"><?=$dep_city?> → <?=$arr_city?></span></div>
        <div style="font-size:13px;color:#64748b;margin-top:2px"><?=$pax?> pax · <?=ucfirst($class)?> · Showing all available flights</div>
      </div>
      <div class="stabs">
        <a href="?origin=<?=$origin?>&destination=<?=$dest?>&date=<?=$date?>&passengers=<?=$pax?>&class=<?=$class?>&sort=price" class="stab <?=$sort==='price'?'on':''?>">Cheapest</a>
        <a href="?origin=<?=$origin?>&destination=<?=$dest?>&date=<?=$date?>&passengers=<?=$pax?>&class=<?=$class?>&sort=departure" class="stab <?=$sort==='departure'?'on':''?>">Departure</a>
        <a href="?origin=<?=$origin?>&destination=<?=$dest?>&date=<?=$date?>&passengers=<?=$pax?>&class=<?=$class?>&sort=duration" class="stab <?=$sort==='duration'?'on':''?>">Fastest</a>
      </div>
    </div>

    <?php if(empty($flights)): ?>
    <div class="empty">
      <div style="font-size:56px;margin-bottom:16px">✈️</div>
      <h3 style="font-size:18px;font-weight:700;margin-bottom:8px">No flights found</h3>
      <p style="color:#64748b;margin-bottom:20px">Try a different class or route</p>
      <a href="index.php" class="bkbtn" style="display:inline-block;width:auto;padding:12px 28px">Go Back</a>
    </div>
    <?php else: ?>

    <div id="no-results-msg" class="no-results-msg">
      <div style="font-size:40px;margin-bottom:12px">🔍</div>
      <p>No flights match the selected filters.<br>Try adjusting your filters.</p>
    </div>

    <div id="flights-list">
    <?php foreach($flights as $f):
      [$sh,$fc,$bg]=airlineLogo($f['TProv_Name']);
      $price=floatval($f['display_price']);
      $total=$price*$pax;
      $grand=$total+round($total*.12);
      $avail=intval($f['avail_seats']);
      $few=$avail<=10;
      $dep=new DateTime($f['Flght_DepTime']);
      $arr=new DateTime($f['Flght_ArrTime']);
      $dep_hour = intval($dep->format('G'));
    ?>
    <div class="fcard"
      data-airline="<?=htmlspecialchars($f['TProv_Name'])?>"
      data-price="<?=$price?>"
      data-dep-hour="<?=$dep_hour?>">
      <div class="fbody">
        <div class="al">
          <div class="albadge" style="background:<?=$bg?>;color:<?=$fc?>"><?=$sh?></div>
          <div class="alname"><?=htmlspecialchars($f['TProv_Name'])?></div>
          <div class="alno"><?=htmlspecialchars($f['Flght_No'])?></div>
        </div>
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
          <div style="margin-left:16px;font-size:12px;color:#64748b;text-align:center">
            <div style="font-weight:700;color:#0f172a"><?=$dep->format('M j')?></div>
            <div><?=$dep->format('Y')?></div>
          </div>
        </div>
        <div class="pr">
          <div class="pmain">₱<?=number_format($price)?></div>
          <div class="psub">per person</div>
          <?php if($pax>1): ?><div class="ptot">Total ₱<?=number_format($total)?></div><?php endif; ?>
          <div class="seats <?=$few?'sfw':'sok'?>"><i class="fa-solid fa-circle" style="font-size:7px"></i> <?=$avail?> seats left</div>
          <?php if($logged_in): ?>
          <a href="book.php?flight_id=<?=$f['Flght_Id']?>&passengers=<?=$pax?>&class=<?=$class?>" class="bkbtn">Book Now</a>
          <?php else: ?>
          <a href="login.php" class="bkbtn">Login to Book</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="ffoot">
        <div style="display:flex;gap:8px">
          <span class="pill" style="background:<?=$class==='business'?'#dbeafe':'#d1fae5'?>;color:<?=$class==='business'?'#1d4ed8':'#065f46'?>"><?=ucfirst($class)?></span>
          <span class="pill" style="background:#e0f2fe;color:#0369a1">Direct</span>
          <span class="pill" style="background:#f1f5f9;color:#334155"><?=htmlspecialchars($f['TProv_Name'])?></span>
        </div>
        <div style="font-size:12px;color:#64748b">incl. taxes ₱<?=number_format($grand)?></div>
      </div>
    </div>
    <?php endforeach; ?>
    </div>

    <?php endif; ?>
  </div>
</div>

<footer class="footer"><div class="footer-bottom">© 2025 DWego by Disuyo. All rights reserved.</div></footer>

<script>
const TOTAL_FLIGHTS = <?=count($flights)?>;
const DEP_CITY = '<?=$dep_city?>';
const ARR_CITY = '<?=$arr_city?>';

// ── Section collapse toggle ──
function toggleSection(id) {
  const body = document.getElementById('sec-' + id);
  const header = body.previousElementSibling;
  const isHidden = body.style.display === 'none';
  body.style.display = isHidden ? 'block' : 'none';
  header.classList.toggle('collapsed', !isHidden);
}

// ── Price slider ──
function updatePriceFilter(val) {
  document.getElementById('price-current').textContent = '₱' + parseInt(val).toLocaleString();
  filterFlights();
}

// ── Time slot toggle ──
function toggleTimeSlot(el) {
  el.classList.toggle('active');
  filterFlights();
}

// ── Main filter function ──
function filterFlights() {
  // Airlines
  const checkedAirlines = [...document.querySelectorAll('.airline-cb:checked')]
    .map(cb => cb.value.trim());

  // Price
  const maxPrice = parseFloat(document.getElementById('price-slider').value);

  // No overnight (dep 22:00-06:00)
  const noOvernight = document.getElementById('no-overnight').checked;

  // Active time slots
  const activeSlots = [...document.querySelectorAll('.time-slot.active')].map(s => ({
    start: parseInt(s.dataset.start),
    end: parseInt(s.dataset.end)
  }));

  let visibleCount = 0;

  document.querySelectorAll('.fcard').forEach(card => {
    const airline   = card.getAttribute('data-airline').trim();
    const price     = parseFloat(card.getAttribute('data-price'));
    const depHour   = parseInt(card.getAttribute('data-dep-hour'));

    // Check airline filter
    const airlineOk = checkedAirlines.includes(airline);

    // Check price filter
    const priceOk = price <= maxPrice;

    // Check overnight filter
    const overnightOk = noOvernight ? !(depHour >= 22 || depHour < 6) : true;

    // Check time slot filter
    const timeOk = activeSlots.length === 0 ? false :
      activeSlots.some(s => depHour >= s.start && depHour < s.end);

    const visible = airlineOk && priceOk && overnightOk && timeOk;
    card.style.display = visible ? 'block' : 'none';
    if (visible) visibleCount++;
  });

  // No results message
  const noMsg = document.getElementById('no-results-msg');
  if (noMsg) noMsg.style.display = visibleCount === 0 ? 'block' : 'none';

  // Update count
  const countEl = document.getElementById('result-count');
  if (countEl) {
    countEl.innerHTML = `${visibleCount} flight${visibleCount !== 1 ? 's' : ''} found · <span style="color:#0ea5e9">${DEP_CITY} → ${ARR_CITY}</span>`;
  }
}
</script>
</body>
</html>