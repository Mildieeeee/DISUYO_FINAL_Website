<?php
session_start();
require_once '../includes/db.php';
$is_admin  = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
$logged_in = isset($_SESSION['user_id']) || $is_admin;
$user_name = $is_admin ? $_SESSION['admin_user'] : ($_SESSION['user_fname'] ?? '');
$airports  = getAirports($conn);

if ($is_admin) {
    header('Location: admin_view.php'); exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DWego – Find Cheap Flights</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* Fix navbar z-index so buttons are always clickable */
.navbar { position: sticky; top: 0; z-index: 9999 !important; }
.navbar .nav-links { position: relative; z-index: 9999 !important; }
.navbar a, .navbar .btn { position: relative; z-index: 9999 !important; pointer-events: auto !important; cursor: pointer !important; }
.hero { position: relative; z-index: 1 !important; }
</style>
</head>
<body>
<nav class="navbar">
  <a href="index.php" class="logo" style="position:relative;z-index:9999"><span class="logo-d">D</span><span class="logo-w">Wego</span><span class="logo-dot">.</span></a>
  <div class="nav-links" style="position:relative;z-index:9999;display:flex;align-items:center;gap:8px">
    <a href="index.php" class="nav-link active" style="position:relative;z-index:9999">Home</a>
    <?php if($logged_in): ?>
      <a href="bookings.php" class="nav-link" style="position:relative;z-index:9999">My Bookings</a>
      <a href="profile.php" class="nav-link" style="position:relative;z-index:9999">Profile</a>
      <span style="padding:8px 14px;font-size:14px;color:#0ea5e9;font-weight:600;position:relative;z-index:9999"><i class="fa-solid fa-circle-user"></i> <?=htmlspecialchars($user_name)?></span>
      <a href="logout.php" class="btn btn-outline btn-sm" style="position:relative;z-index:9999;cursor:pointer">Logout</a>
    <?php else: ?>
      <a href="login.php" class="btn btn-outline btn-sm" style="position:relative;z-index:9999;cursor:pointer;display:inline-flex;align-items:center">Login</a>
      <a href="register.php" class="btn btn-primary btn-sm" style="position:relative;z-index:9999;cursor:pointer;display:inline-flex;align-items:center">Sign Up</a>
    <?php endif; ?>
  </div>
</nav>

<section class="hero" style="position:relative;z-index:1">
  <div class="plane-float">✈</div>
  <div class="hero-content">
    <div class="hero-badge"><i class="fa-solid fa-star"></i> Philippines #1 Flight Booking</div>
    <h1 class="hero-title">Fly Smart,<br>Save <span class="hero-accent">More.</span></h1>
    <p class="hero-sub">Compare hundreds of flights from top airlines. Best fares guaranteed.</p>
  </div>

  <div class="search-box">
    <div class="search-tabs">
      <button class="s-tab active" id="tab-one" onclick="setTrip('one',this)"><i class="fa-solid fa-arrow-right"></i> One Way</button>
      <button class="s-tab" id="tab-round" onclick="setTrip('round',this)"><i class="fa-solid fa-right-left"></i> Round Trip</button>
      <button class="s-tab" id="tab-multi" onclick="setTrip('multi',this)"><i class="fa-solid fa-shuffle"></i> Multi-City</button>
    </div>

    <form method="GET" action="search.php">
      <input type="hidden" name="trip_type" id="trip_type_field" value="one">

      <!-- One Way / Round Trip Grid -->
      <div id="search-grid" style="display:grid;grid-template-columns:1fr auto 1fr 1fr;gap:10px;align-items:end;margin-bottom:12px;">
        <div class="sf">
          <label><i class="fa-solid fa-plane-departure"></i> From</label>
          <select name="origin" required>
            <option value="">Select Origin</option>
            <?php foreach($airports as $a): ?>
            <option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="display:flex;align-items:flex-end;justify-content:center;">
          <button type="button" class="swap-btn" onclick="swapAirports()"><i class="fa-solid fa-right-left"></i></button>
        </div>
        <div class="sf">
          <label><i class="fa-solid fa-plane-arrival"></i> To</label>
          <select name="destination" required>
            <option value="">Select Destination</option>
            <?php foreach($airports as $a): ?>
            <option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sf">
          <label><i class="fa-solid fa-calendar"></i> Departure</label>
          <input type="date" name="date" required min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+3 days'))?>">
        </div>
        <div class="sf" id="return-field" style="display:none;">
          <label><i class="fa-solid fa-calendar-check"></i> Return Date</label>
          <input type="date" name="return_date" id="return_date" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+7 days'))?>">
        </div>
      </div>

      <!-- Multi-City Box -->
      <div id="multi-city-box" style="display:none;margin-bottom:12px;">
        <div id="multi-legs">
          <!-- Leg 1 -->
          <div class="multi-leg" id="leg-1">
            <div style="display:grid;grid-template-columns:1fr auto 1fr 1fr auto;gap:10px;align-items:end;margin-bottom:10px;">
              <div class="sf">
                <label><i class="fa-solid fa-plane-departure"></i> From</label>
                <select name="mc_origin[]">
                  <option value="">Select Origin</option>
                  <?php foreach($airports as $a): ?>
                  <option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div style="display:flex;align-items:flex-end;justify-content:center;">
                <button type="button" class="swap-btn" onclick="swapLeg(1)"><i class="fa-solid fa-right-left"></i></button>
              </div>
              <div class="sf">
                <label><i class="fa-solid fa-plane-arrival"></i> To</label>
                <select name="mc_dest[]">
                  <option value="">Select Destination</option>
                  <?php foreach($airports as $a): ?>
                  <option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="sf">
                <label><i class="fa-solid fa-calendar"></i> Departure</label>
                <input type="date" name="mc_date[]" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+3 days'))?>">
              </div>
              <div style="display:flex;align-items:flex-end;">
                <span style="padding:10px 14px;color:#94a3b8;font-size:12px;font-weight:700;">Leg 1</span>
              </div>
            </div>
          </div>
          <!-- Leg 2 -->
          <div class="multi-leg" id="leg-2">
            <div style="display:grid;grid-template-columns:1fr auto 1fr 1fr auto;gap:10px;align-items:end;margin-bottom:10px;">
              <div class="sf">
                <label><i class="fa-solid fa-plane-departure"></i> From</label>
                <select name="mc_origin[]">
                  <option value="">Select Origin</option>
                  <?php foreach($airports as $a): ?>
                  <option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div style="display:flex;align-items:flex-end;justify-content:center;">
                <button type="button" class="swap-btn" onclick="swapLeg(2)"><i class="fa-solid fa-right-left"></i></button>
              </div>
              <div class="sf">
                <label><i class="fa-solid fa-plane-arrival"></i> To</label>
                <select name="mc_dest[]">
                  <option value="">Select Destination</option>
                  <?php foreach($airports as $a): ?>
                  <option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="sf">
                <label><i class="fa-solid fa-calendar"></i> Departure</label>
                <input type="date" name="mc_date[]" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+7 days'))?>">
              </div>
              <div style="display:flex;align-items:flex-end;">
                <button type="button" onclick="removeLeg(2)" style="background:none;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;color:#94a3b8;cursor:pointer;font-size:14px;"><i class="fa-solid fa-xmark"></i></button>
              </div>
            </div>
          </div>
        </div>
        <button type="button" onclick="addLeg()" style="background:none;border:1px dashed #0ea5e9;color:#0ea5e9;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:600;cursor:pointer;margin-bottom:12px;">
          <i class="fa-solid fa-plus"></i> Add Another Flight
        </button>
      </div>

      <!-- Passengers, Class, Search -->
      <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:end;">
        <div class="sf">
          <label><i class="fa-solid fa-users"></i> Passengers</label>
          <select name="passengers">
            <option value="1">1 Adult</option>
            <option value="2">2 Adults</option>
            <option value="3">3 Adults</option>
            <option value="4">4 Adults</option>
          </select>
        </div>
        <div class="sf">
          <label><i class="fa-solid fa-chair"></i> Class</label>
          <select name="class">
            <option value="economy">Economy</option>
            <option value="business">Business</option>
          </select>
        </div>
        <button type="submit" style="display:none"></button>
        <button type="submit" class="btn btn-primary" style="height:46px;padding:0 32px;font-size:15px;">
          <i class="fa-solid fa-magnifying-glass"></i> Search
        </button>
      </div>
    </form>
  </div>
</section>

<section class="section" style="padding-top:32px">
  <div class="container">
    <div class="feat-grid">
      <div class="feat-card"><div class="feat-icon sky">🏷️</div><h3>Lowest Fares</h3><p>Compare all airlines to get the best price every time.</p></div>
      <div class="feat-card"><div class="feat-icon gold">⚡</div><h3>Instant Booking</h3><p>Book in minutes. Get your e-ticket immediately.</p></div>
      <div class="feat-card"><div class="feat-icon green">🛡️</div><h3>Secure Payments</h3><p>Credit Card, GCash, and PayPal — all protected.</p></div>
      <div class="feat-card"><div class="feat-icon purple">🎧</div><h3>24/7 Support</h3><p>Our team is always ready to help you.</p></div>
    </div>
  </div>
</section>

<section class="section" style="padding-top:0">
  <div class="container">
    <p class="section-title">✈ Popular Destinations</p>
    <p class="section-sub">Top routes — updated daily</p>
    <div class="dest-grid">
      <?php $dests=[['CEB','Cebu','🏝️','Philippines','₱2,500'],['SIN','Singapore','🦁','Singapore','₱4,500'],['NRT','Tokyo','⛩️','Japan','₱8,000'],['BKK','Bangkok','🏯','Thailand','₱3,200'],['HKG','Hong Kong','🌃','China','₱5,000'],['DXB','Dubai','🌇','UAE','₱12,000']];
      foreach($dests as $d): ?>
      <a href="search.php?origin=MNL&destination=<?=$d[0]?>&date=<?=date('Y-m-d',strtotime('+5 days'))?>&passengers=1&class=economy" class="dest-card">
        <div class="dest-emoji"><?=$d[2]?></div>
        <div class="dest-info"><div class="city"><?=$d[1]?></div><div class="country"><?=$d[3]?></div><div class="price">From <?=$d[4]?></div></div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<footer class="footer">
  <div class="footer-grid">
    <div>
      <div class="logo" style="margin-bottom:12px"><span class="logo-d" style="color:#38bdf8">D</span><span class="logo-w" style="color:#fff">Wego</span><span class="logo-dot" style="color:#f59e0b">.</span></div>
      <p style="font-size:14px;line-height:1.7">Your trusted flight booking partner.<br>Connecting you to the world.</p>
    </div>
    <div><h4>Quick Links</h4><a href="search.php">Search Flights</a><a href="login.php">Login</a><a href="register.php">Sign Up</a><a href="bookings.php">My Bookings</a></div>
    <div><h4>Account</h4><a href="profile.php">My Profile</a><a href="bookings.php">My Bookings</a><a href="logout.php">Logout</a></div>
  </div>
  <div class="footer-bottom">© 2025 DWego by Disuyo. All rights reserved.</div>
</footer>

<script>
const airportOptions = `<?php foreach($airports as $a): ?><option value="<?=$a['Air_Code']?>"><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?>`;
const minDate = "<?=date('Y-m-d')?>";
let legCount = 2;

function setTrip(type, btn) {
  document.getElementById('trip_type_field').value = type;
  document.querySelectorAll('.s-tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');

  const rf   = document.getElementById('return-field');
  const rd   = document.getElementById('return_date');
  const grid = document.getElementById('search-grid');
  const mbox = document.getElementById('multi-city-box');

  if (type === 'one') {
    grid.style.display = 'grid';
    grid.style.gridTemplateColumns = '1fr auto 1fr 1fr';
    rf.style.display = 'none';
    rd.disabled = true; rd.required = false;
    mbox.style.display = 'none';
    document.querySelector('[name=origin]').required = true;
    document.querySelector('[name=destination]').required = true;
    document.querySelector('[name=date]').required = true;
  } else if (type === 'round') {
    grid.style.display = 'grid';
    grid.style.gridTemplateColumns = '1fr auto 1fr 1fr 1fr';
    rf.style.display = 'block';
    rd.disabled = false; rd.required = true;
    mbox.style.display = 'none';
    document.querySelector('[name=origin]').required = true;
    document.querySelector('[name=destination]').required = true;
    document.querySelector('[name=date]').required = true;
  } else if (type === 'multi') {
    grid.style.display = 'none';
    rf.style.display = 'none';
    rd.disabled = true; rd.required = false;
    mbox.style.display = 'block';
    document.querySelector('[name=origin]').required = false;
    document.querySelector('[name=destination]').required = false;
    document.querySelector('[name=date]').required = false;
  }
}

function swapAirports() {
  const o = document.querySelector('[name=origin]');
  const d = document.querySelector('[name=destination]');
  const tmp = o.value; o.value = d.value; d.value = tmp;
}

function swapLeg(id) {
  const leg = document.getElementById('leg-' + id);
  const selects = leg.querySelectorAll('select');
  const tmp = selects[0].value;
  selects[0].value = selects[1].value;
  selects[1].value = tmp;
}

function addLeg() {
  if (legCount >= 5) { alert('Maximum 5 flights allowed.'); return; }
  legCount++;
  const nextDate = new Date();
  nextDate.setDate(nextDate.getDate() + (legCount * 4));
  const dateStr = nextDate.toISOString().split('T')[0];
  const div = document.createElement('div');
  div.className = 'multi-leg';
  div.id = 'leg-' + legCount;
  div.innerHTML = `
    <div style="display:grid;grid-template-columns:1fr auto 1fr 1fr auto;gap:10px;align-items:end;margin-bottom:10px;">
      <div class="sf"><label><i class="fa-solid fa-plane-departure"></i> From</label>
        <select name="mc_origin[]"><option value="">Select Origin</option>${airportOptions}</select></div>
      <div style="display:flex;align-items:flex-end;justify-content:center;">
        <button type="button" class="swap-btn" onclick="swapLeg(${legCount})"><i class="fa-solid fa-right-left"></i></button></div>
      <div class="sf"><label><i class="fa-solid fa-plane-arrival"></i> To</label>
        <select name="mc_dest[]"><option value="">Select Destination</option>${airportOptions}</select></div>
      <div class="sf"><label><i class="fa-solid fa-calendar"></i> Departure</label>
        <input type="date" name="mc_date[]" min="${minDate}" value="${dateStr}"></div>
      <div style="display:flex;align-items:flex-end;">
        <button type="button" onclick="removeLeg(${legCount})" style="background:none;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;color:#94a3b8;cursor:pointer;font-size:14px;">
          <i class="fa-solid fa-xmark"></i></button></div>
    </div>`;
  document.getElementById('multi-legs').appendChild(div);
}

function removeLeg(id) {
  const el = document.getElementById('leg-' + id);
  if (el) el.remove();
}
</script>
</body>
</html>