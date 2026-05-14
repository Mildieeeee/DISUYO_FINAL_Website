<?php if (!isset($_SESSION['admin_id'])) { header('Location: login.php'); exit; } ?>
<div class="sidebar">
  <div class="sidebar-brand">
    <div class="logo"><span class="logo-d" style="color:#38bdf8">D</span><span class="logo-w" style="color:#fff">Wego</span></div>
    <div style="font-size:11px;color:#64748b;margin-top:4px">Admin Panel</div>
  </div>
  <div class="sidebar-nav">
    <a href="dashboard.php" class="<?= basename($_SERVER['PHP_SELF'])==='dashboard.php'?'active':'' ?>">
      <span class="icon">📊</span> Dashboard
    </a>
    <a href="flights.php" class="<?= basename($_SERVER['PHP_SELF'])==='flights.php'?'active':'' ?>">
      <span class="icon">✈️</span> Flights
    </a>
    <a href="bookings.php" class="<?= basename($_SERVER['PHP_SELF'])==='bookings.php'?'active':'' ?>">
      <span class="icon">📋</span> Bookings
    </a>
    <a href="users.php" class="<?= basename($_SERVER['PHP_SELF'])==='users.php'?'active':'' ?>">
      <span class="icon">👥</span> Users
    </a>
    <a href="providers.php" class="<?= basename($_SERVER['PHP_SELF'])==='providers.php'?'active':'' ?>">
      <span class="icon">🏢</span> Providers
    </a>
    <a href="airports.php" class="<?= basename($_SERVER['PHP_SELF'])==='airports.php'?'active':'' ?>">
      <span class="icon">🗺️</span> Airports
    </a>
    <div style="border-top:1px solid #1e293b;margin:12px 0;padding-top:12px">
      <a href="../user/index.php"><span class="icon">🌐</span> View Site</a>
      <a href="logout.php"><span class="icon">🚪</span> Logout</a>
    </div>
  </div>
</div>
