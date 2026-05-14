<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$ref = htmlspecialchars($_GET['ref'] ?? '');
$uid = intval($_SESSION['user_id']);

// Fetch booking details for the confirmation card
$booking = null;
if ($ref) {
    $sql = "SELECT b.*, p.Pymt_Method, p.Pymt_AmountPaid, p.Pymt_Status,
            f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir, f.Flght_DepTime, f.Flght_ArrTime,
            a1.Air_City AS dep_city, a2.Air_City AS arr_city,
            tp.TProv_Name,
            pas.Pass_FName, pas.Pass_LName, pas.Pass_PassNo
            FROM Booking b
            JOIN Payment p ON b.Pymt_Id = p.Pymt_Id
            JOIN Travel_Provider tp ON b.TProv_Id = tp.TProv_Id
            JOIN Flight f ON f.TProv_Id = b.TProv_Id
            JOIN Airport a1 ON f.Flght_DepAir = a1.Air_Code
            JOIN Airport a2 ON f.Flght_ArrAir = a2.Air_Code
            LEFT JOIN Passenger pas ON pas.Book_Id = b.Book_Id
            WHERE b.Book_Ref = '$ref' AND b.User_Id = $uid
            GROUP BY b.Book_Id LIMIT 1";
    $booking = $conn->query($sql)->fetch_assoc();
}

$dep = $arr = $dur = null;
if ($booking) {
    $dep = new DateTime($booking['Flght_DepTime']);
    $arr = new DateTime($booking['Flght_ArrTime']);
    $dur_min = ($arr->getTimestamp() - $dep->getTimestamp()) / 60;
    $dur = floor($dur_min/60).'h '.($dur_min%60).'m';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Booking Confirmed – Wego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>

/* ── SAKURA PALETTE ──────────────────────────────────────────────────────── */
:root {
  --sakura-1: #fff0f5;
  --sakura-2: #ffd6e7;
  --sakura-3: #ffb3cd;
  --sakura-4: #f472a8;
  --sakura-5: #d63384;
  --sakura-6: #a0195a;
  --petal-white: rgba(255,255,255,0.85);
  --text-dark:  #3b0a23;
  --text-mid:   #7c3a55;
  --text-soft:  #b07090;
  --border:     rgba(244,114,168,0.18);
}

/* ── BASE ────────────────────────────────────────────────────────────────── */
* { margin:0; padding:0; box-sizing:border-box; }

body {
  font-family: 'DM Sans', sans-serif;
  background: linear-gradient(160deg, #fff0f5 0%, #fde8ef 55%, #fce4ee 100%);
  min-height: 100vh;
  position: relative;
  overflow-x: hidden;
}

/* ── FALLING PETALS ──────────────────────────────────────────────────────── */
.petal {
  position: fixed;
  top: -20px;
  border-radius: 0 80% 0 80%;
  opacity: 0;
  pointer-events: none;
  animation: sakura-fall linear infinite;
  z-index: 0;
}
@keyframes sakura-fall {
  0%   { transform: translateY(0) rotate(0deg) scale(1);   opacity: 0; }
  10%  { opacity: 0.65; }
  90%  { opacity: 0.4; }
  100% { transform: translateY(110vh) rotate(900deg) scale(.6); opacity: 0; }
}

/* ── NAVBAR ──────────────────────────────────────────────────────────────── */
.navbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 32px;
  background: rgba(255,255,255,0.72);
  backdrop-filter: blur(10px);
  border-bottom: 1px solid var(--border);
  position: sticky; top: 0; z-index: 100;
}

.logo {
  font-family: 'Playfair Display', serif;
  font-size: 22px;
  font-weight: 900;
  color: var(--sakura-5);
  text-decoration: none;
  display: flex;
  align-items: center;
  gap: 2px;
  letter-spacing: -0.5px;
}
.logo-dot {
  display: inline-block;
  width: 7px; height: 7px;
  background: var(--sakura-4);
  border-radius: 50%;
  margin-left: 1px;
  margin-bottom: 1px;
}

.nav-links .btn {
  background: linear-gradient(135deg, var(--sakura-4), var(--sakura-5));
  color: #fff;
  border: none;
  border-radius: 24px;
  padding: 9px 20px;
  font-family: 'DM Sans', sans-serif;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  transition: opacity .15s, transform .15s;
  box-shadow: 0 4px 16px rgba(214,51,132,0.28);
}
.nav-links .btn:hover { opacity:.9; transform:translateY(-1px); }

/* ── WRAP ────────────────────────────────────────────────────────────────── */
.success-wrap {
  max-width: 600px;
  margin: 0 auto;
  padding: 36px 20px 64px;
  position: relative; z-index: 1;
}

/* ── HERO ────────────────────────────────────────────────────────────────── */
.success-hero {
  background: linear-gradient(135deg, #f9a8cc 0%, #e879a8 40%, #c2185b 100%);
  border-radius: 20px 20px 0 0;
  padding: 44px 32px 36px;
  text-align: center;
  position: relative;
  overflow: hidden;
}

/* decorative blobs */
.success-hero::before {
  content: '';
  position: absolute; top: -50px; right: -50px;
  width: 180px; height: 180px; border-radius: 50%;
  background: rgba(255,255,255,.12);
}
.success-hero::after {
  content: '';
  position: absolute; bottom: -60px; left: -30px;
  width: 200px; height: 200px; border-radius: 50%;
  background: rgba(255,255,255,.08);
}

/* blossom SVG deco in hero */
.hero-blossom {
  position: absolute;
  opacity: 0.15;
  pointer-events: none;
}
.hero-blossom.tl { top: 10px; left: 14px; width: 64px; }
.hero-blossom.br { bottom: 10px; right: 14px; width: 80px; transform: rotate(30deg); }

/* check circle */
.check-circle {
  width: 84px; height: 84px;
  border-radius: 50%;
  background: rgba(255,255,255,0.22);
  border: 2px solid rgba(255,255,255,0.4);
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 22px;
  position: relative; z-index: 1;
  animation: popIn .55s cubic-bezier(.175,.885,.32,1.275) both;
}
.check-circle i { font-size: 38px; color: #fff; }
@keyframes popIn {
  0%   { transform: scale(0); opacity: 0; }
  100% { transform: scale(1); opacity: 1; }
}

.success-title {
  font-family: 'Playfair Display', serif;
  font-size: 30px; font-weight: 900;
  color: #fff; margin-bottom: 8px;
  position: relative; z-index: 1;
  text-shadow: 0 2px 12px rgba(160,25,90,0.25);
}
.success-sub {
  font-size: 14px; color: rgba(255,255,255,.85);
  margin-bottom: 24px; position: relative; z-index: 1;
  line-height: 1.6;
}

/* ref badge */
.ref-badge {
  display: inline-flex; align-items: center; gap: 12px;
  background: rgba(255,255,255,.18);
  border: 1.5px solid rgba(255,255,255,.35);
  border-radius: 14px; padding: 12px 22px;
  position: relative; z-index: 1;
  backdrop-filter: blur(10px);
}
.ref-label {
  font-size: 10px; font-weight: 700;
  color: rgba(255,255,255,.75);
  text-transform: uppercase; letter-spacing: .1em;
}
.ref-code {
  font-family: 'Playfair Display', serif;
  font-size: 22px; font-weight: 900;
  color: #fff; letter-spacing: .06em;
}
.ref-copy {
  background: rgba(255,255,255,.22);
  border: 1px solid rgba(255,255,255,.3);
  border-radius: 8px;
  padding: 7px 11px; color: #fff;
  cursor: pointer; font-size: 13px;
  transition: background .15s;
}
.ref-copy:hover { background: rgba(255,255,255,.4); }

/* ── BODY CARD ───────────────────────────────────────────────────────────── */
.success-body {
  background: rgba(255,255,255,0.88);
  backdrop-filter: blur(6px);
  border: 1.5px solid var(--border);
  border-top: none;
  border-radius: 0 0 20px 20px;
  overflow: hidden;
}

/* ── FLIGHT STRIP ────────────────────────────────────────────────────────── */
.flight-strip {
  padding: 26px 28px;
  border-bottom: 1px solid var(--sakura-1);
  display: flex; align-items: center;
}
.fs-point { text-align: center; flex: 0 0 auto; }
.fs-point .time {
  font-family: 'Playfair Display', serif;
  font-size: 30px; font-weight: 900;
  color: var(--text-dark); line-height: 1;
}
.fs-point .code { font-size: 13px; font-weight: 700; color: var(--text-mid); margin-top: 3px; }
.fs-point .city { font-size: 11px; color: var(--text-soft); margin-top: 1px; }

.fs-mid-strip {
  flex: 1; display: flex; flex-direction: column;
  align-items: center; gap: 5px; padding: 0 16px;
}
.fs-dur-pill {
  background: var(--sakura-1);
  border: 1px solid var(--sakura-2);
  border-radius: 20px; padding: 4px 13px;
  font-size: 11px; font-weight: 700; color: var(--sakura-5);
}
.fs-line-wrap { width: 100%; display: flex; align-items: center; }
.fs-line-seg  { flex: 1; height: 2px; background: var(--sakura-2); }
.fs-plane     { color: var(--sakura-4); font-size: 14px; margin: 0 8px; }
.fs-direct    { font-size: 10px; font-weight: 700; color: var(--sakura-5); }

/* ── INFO GRID ───────────────────────────────────────────────────────────── */
.info-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
}
.info-cell {
  padding: 18px 28px;
  border-right: 1px solid var(--sakura-1);
  border-bottom: 1px solid var(--sakura-1);
}
.info-cell:nth-child(2n)       { border-right: none; }
.info-cell:nth-last-child(-n+2){ border-bottom: none; }

.info-label {
  font-size: 10px; font-weight: 700;
  text-transform: uppercase; letter-spacing: .08em;
  color: var(--text-soft); margin-bottom: 5px;
}
.info-value { font-size: 14px; font-weight: 700; color: var(--text-dark); }
.info-sub   { font-size: 11px; color: var(--text-mid); margin-top: 2px; }

/* status & pay badges */
.status-confirmed {
  display: inline-flex; align-items: center; gap: 5px;
  background: #fce7f3; color: #9d174d;
  border-radius: 20px; padding: 4px 11px;
  font-size: 11px; font-weight: 700;
}
.pay-pill {
  display: inline-flex; align-items: center; gap: 5px;
  background: var(--sakura-1); color: var(--sakura-5);
  border-radius: 20px; padding: 4px 11px;
  font-size: 11px; font-weight: 700;
}

/* total paid */
.total-amount {
  font-family: 'Playfair Display', serif;
  font-size: 30px; font-weight: 900;
  color: var(--sakura-5); margin-top: 3px;
}

/* ── ACTIONS ─────────────────────────────────────────────────────────────── */
.action-row {
  padding: 24px 28px;
  display: flex; gap: 10px;
  border-top: 1.5px solid var(--sakura-1);
}
.btn-primary-full {
  flex: 1;
  background: linear-gradient(135deg, var(--sakura-4), var(--sakura-5));
  color: #fff; border: none; border-radius: 12px;
  padding: 13px; font-size: 14px; font-weight: 700;
  cursor: pointer; text-decoration: none; text-align: center;
  display: flex; align-items: center; justify-content: center; gap: 8px;
  transition: all .15s; font-family: inherit;
  box-shadow: 0 4px 16px rgba(214,51,132,0.3);
}
.btn-primary-full:hover { opacity: .9; transform: translateY(-1px); }

.btn-outline-full {
  flex: 1;
  background: rgba(255,255,255,0.7); color: var(--text-mid);
  border: 1.5px solid var(--sakura-3); border-radius: 12px;
  padding: 13px; font-size: 14px; font-weight: 700;
  cursor: pointer; text-decoration: none; text-align: center;
  display: flex; align-items: center; justify-content: center; gap: 8px;
  transition: all .15s; font-family: inherit;
}
.btn-outline-full:hover { border-color: var(--sakura-5); color: var(--sakura-5); }

/* ── FOOTER NOTE ─────────────────────────────────────────────────────────── */
.success-note {
  text-align: center; margin-top: 18px;
  font-size: 12px; color: var(--text-soft);
  display: flex; align-items: center; justify-content: center; gap: 18px;
  flex-wrap: wrap;
}
.success-note span {
  display: flex; align-items: center; gap: 5px;
}

/* ── TOAST ───────────────────────────────────────────────────────────────── */
.toast-copy {
  position: fixed; bottom: 24px; left: 50%;
  transform: translateX(-50%) translateY(60px);
  background: var(--text-dark); color: #fff;
  padding: 10px 20px; border-radius: 12px;
  font-size: 13px; font-weight: 600;
  opacity: 0; transition: all .3s; z-index: 999;
  display: flex; align-items: center; gap: 8px;
}
.toast-copy.show { transform: translateX(-50%) translateY(0); opacity: 1; }

</style>
</head>
<body>

<!-- ── FALLING PETALS (JS-generated) ──────────────────────────────────────── -->
<script>
(function(){
  var colors = ['#ffb3cd','#f9a8cc','#fce4ee','#f472a8','#ffd6e7'];
  for(var i=0;i<18;i++){
    var p=document.createElement('div');
    p.className='petal';
    var size=8+Math.random()*10;
    p.style.cssText=[
      'width:'+size+'px','height:'+size+'px',
      'left:'+Math.random()*100+'vw',
      'background:'+colors[Math.floor(Math.random()*colors.length)],
      'animation-duration:'+(6+Math.random()*10)+'s',
      'animation-delay:'+(Math.random()*8)+'s',
      'transform:rotate('+Math.random()*360+'deg)'
    ].join(';');
    document.body.appendChild(p);
  }
})();
</script>

<!-- ── NAVBAR ─────────────────────────────────────────────────────────────── -->
<nav class="navbar">
  <a href="index.php" class="logo">
    <span class="logo-w">Wego</span><span class="logo-dot"></span>
  </a>
  <div class="nav-links">
    <a href="bookings.php" class="btn">
      <i class="fa-solid fa-list"></i> My Bookings
    </a>
  </div>
</nav>

<div class="success-wrap">

  <!-- ── HERO ───────────────────────────────────────────────────────────── -->
  <div class="success-hero">

    <!-- blossom SVG decorations -->
    <svg class="hero-blossom tl" viewBox="0 0 80 80" fill="white" xmlns="http://www.w3.org/2000/svg">
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(0 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(72 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(144 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(216 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(288 40 40)"/>
      <circle cx="40" cy="40" r="7" fill="white"/>
    </svg>
    <svg class="hero-blossom br" viewBox="0 0 80 80" fill="white" xmlns="http://www.w3.org/2000/svg">
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(0 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(72 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(144 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(216 40 40)"/>
      <ellipse cx="40" cy="20" rx="12" ry="20" transform="rotate(288 40 40)"/>
      <circle cx="40" cy="40" r="7" fill="white"/>
    </svg>

    <div class="check-circle">
      <i class="fa-solid fa-check"></i>
    </div>
    <div class="success-title">Booking Confirmed! 🌸</div>
    <div class="success-sub">Your flight has been booked successfully.<br>A confirmation will be sent to your email.</div>
    <div class="ref-badge">
      <div>
        <div class="ref-label">Booking Reference</div>
        <div class="ref-code"><?= $ref ?></div>
      </div>
      <button class="ref-copy" onclick="copyRef('<?= $ref ?>')" title="Copy reference">
        <i class="fa-regular fa-copy"></i>
      </button>
    </div>
  </div>

  <!-- ── BODY ───────────────────────────────────────────────────────────── -->
  <div class="success-body">

    <?php if ($booking && $dep && $arr): ?>

    <!-- FLIGHT STRIP -->
    <div class="flight-strip">
      <div class="fs-point">
        <div class="time"><?= $dep->format('H:i') ?></div>
        <div class="code"><?= $booking['Flght_DepAir'] ?></div>
        <div class="city"><?= htmlspecialchars($booking['dep_city']) ?></div>
      </div>
      <div class="fs-mid-strip">
        <div class="fs-dur-pill"><?= $dur ?></div>
        <div class="fs-line-wrap">
          <div class="fs-line-seg"></div>
          <span class="fs-plane">✈</span>
          <div class="fs-line-seg"></div>
        </div>
        <div class="fs-direct">Direct Flight</div>
      </div>
      <div class="fs-point">
        <div class="time"><?= $arr->format('H:i') ?></div>
        <div class="code"><?= $booking['Flght_ArrAir'] ?></div>
        <div class="city"><?= htmlspecialchars($booking['arr_city']) ?></div>
      </div>
    </div>

    <!-- INFO GRID -->
    <div class="info-grid">
      <div class="info-cell">
        <div class="info-label"><i class="fa-regular fa-calendar" style="margin-right:4px"></i>Date</div>
        <div class="info-value"><?= $dep->format('D, M j, Y') ?></div>
        <div class="info-sub"><?= $dep->format('H:i') ?> — <?= $arr->format('H:i') ?></div>
      </div>
      <div class="info-cell">
        <div class="info-label"><i class="fa-solid fa-plane" style="margin-right:4px"></i>Flight</div>
        <div class="info-value"><?= htmlspecialchars($booking['Flght_No']) ?></div>
        <div class="info-sub"><?= htmlspecialchars($booking['TProv_Name']) ?></div>
      </div>
      <div class="info-cell">
        <div class="info-label"><i class="fa-solid fa-user" style="margin-right:4px"></i>Passenger</div>
        <div class="info-value"><?= $booking['Pass_FName'] ? htmlspecialchars($booking['Pass_FName'].' '.$booking['Pass_LName']) : '—' ?></div>
        <div class="info-sub"><?= $booking['Pass_PassNo'] ? 'Passport: '.htmlspecialchars($booking['Pass_PassNo']) : '' ?></div>
      </div>
      <div class="info-cell">
        <div class="info-label"><i class="fa-solid fa-circle-check" style="margin-right:4px"></i>Status</div>
        <div class="info-value">
          <span class="status-confirmed"><i class="fa-solid fa-circle-check"></i> Confirmed</span>
        </div>
        <div class="info-sub" style="margin-top:5px">
          <span class="pay-pill"><i class="fa-solid fa-credit-card"></i> <?= htmlspecialchars($booking['Pymt_Method']) ?></span>
        </div>
      </div>
      <div class="info-cell" style="grid-column:1/-1;border-bottom:none">
        <div class="info-label"><i class="fa-solid fa-receipt" style="margin-right:4px"></i>Total Paid</div>
        <div class="total-amount">₱<?= number_format($booking['Pymt_AmountPaid']) ?></div>
        <div class="info-sub">Payment confirmed · <?= date('M j, Y') ?></div>
      </div>
    </div>

    <?php else: ?>
    <div style="padding:32px;text-align:center;color:var(--text-mid);font-size:14px">
      <i class="fa-solid fa-circle-check" style="font-size:32px;color:var(--sakura-4);margin-bottom:12px;display:block"></i>
      Your booking <strong style="color:var(--sakura-5)"><?= $ref ?></strong> is confirmed.<br>
      Check My Bookings for full details.
    </div>
    <?php endif; ?>

    <!-- ACTIONS -->
    <div class="action-row">
      <a href="bookings.php" class="btn-primary-full">
        <i class="fa-solid fa-list"></i> View My Bookings
      </a>
      <a href="index.php" class="btn-outline-full">
        <i class="fa-solid fa-plus"></i> Book Another
      </a>
    </div>
  </div>

  <!-- FOOTER NOTE -->
  <div class="success-note">
    <span><i class="fa-solid fa-shield-halved" style="color:var(--sakura-4)"></i> Secure booking</span>
    <span><i class="fa-solid fa-headset" style="color:var(--sakura-5)"></i> 24/7 Support</span>
    <span><i class="fa-solid fa-rotate-left" style="color:var(--sakura-3)"></i> Free cancellation within 24h</span>
  </div>

</div>

<!-- Copy toast -->
<div class="toast-copy" id="copy-toast">
  <i class="fa-solid fa-check"></i> Booking reference copied!
</div>

<script>
function copyRef(ref) {
  navigator.clipboard.writeText(ref).then(() => {
    const t = document.getElementById('copy-toast');
    t.classList.add('show');
    setTimeout(() => t.classList.remove('show'), 2500);
  });
}
</script>
</body>
</html>