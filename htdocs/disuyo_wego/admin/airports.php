<?php
// admin/airports.php
session_start();
require_once '../includes/db.php';
require_once 'includes/sidebar.php';

$msg = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $id   = intval($_POST['air_id']??0);
    $code = strtoupper(sanitize($conn, $_POST['code']));
    $name = sanitize($conn, $_POST['name']);
    $city = sanitize($conn, $_POST['city']);
    $ctry = sanitize($conn, $_POST['country']);
    if ($id) {
        $conn->query("UPDATE Airport SET Air_Code='$code',Air_Name='$name',Air_City='$city',Air_Country='$ctry' WHERE Air_Id=$id");
        $msg = 'Airport updated.';
    } else {
        $conn->query("INSERT INTO Airport (Air_Code,Air_Name,Air_City,Air_Country) VALUES ('$code','$name','$city','$ctry')");
        $msg = 'Airport added.';
    }
}
if (isset($_GET['delete'])) $conn->query("DELETE FROM Airport WHERE Air_Id=".intval($_GET['delete']));

$airports = $conn->query("SELECT * FROM Airport ORDER BY Air_City");
$edit = null;
if (isset($_GET['edit'])) {
    $r = $conn->query("SELECT * FROM Airport WHERE Air_Id=".intval($_GET['edit']));
    if ($r) $edit = $r->fetch_assoc();
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Airports – Admin</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body>
<div class="main-content">
  <div class="page-header">
    <h1>🗺️ Airports</h1>
    <button class="btn btn-primary" onclick="document.getElementById('af').style.display=document.getElementById('af').style.display==='none'?'block':'none'">+ Add Airport</button>
  </div>
  <?php if ($msg): ?><div class="alert alert-success"><?= $msg ?></div><?php endif; ?>
  <div id="af" style="display:<?=$edit?'block':'none'?>;background:#fff;border:1.5px solid var(--border);border-radius:var(--radius-lg);padding:24px;margin-bottom:20px">
    <form method="POST">
      <input type="hidden" name="air_id" value="<?=$edit?$edit['Air_Id']:0?>">
      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:14px">
        <div class="form-group"><label>IATA Code</label><input type="text" name="code" maxlength="5" placeholder="MNL" required value="<?=$edit?htmlspecialchars($edit['Air_Code']):''?>"></div>
        <div class="form-group"><label>Airport Name</label><input type="text" name="name" required value="<?=$edit?htmlspecialchars($edit['Air_Name']):''?>"></div>
        <div class="form-group"><label>City</label><input type="text" name="city" required value="<?=$edit?htmlspecialchars($edit['Air_City']):''?>"></div>
        <div class="form-group"><label>Country</label><input type="text" name="country" required value="<?=$edit?htmlspecialchars($edit['Air_Country']):''?>"></div>
      </div>
      <button type="submit" class="btn btn-primary"><?=$edit?'Update':'Add Airport'?></button>
      <?php if($edit): ?><a href="airports.php" class="btn btn-outline" style="margin-left:8px">Cancel</a><?php endif; ?>
    </form>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Code</th><th>Name</th><th>City</th><th>Country</th><th>Actions</th></tr></thead>
      <tbody>
        <?php while ($a=$airports->fetch_assoc()): ?>
        <tr>
          <td style="font-weight:800;color:var(--primary)"><?=htmlspecialchars($a['Air_Code'])?></td>
          <td><?=htmlspecialchars($a['Air_Name'])?></td>
          <td><?=htmlspecialchars($a['Air_City'])?></td>
          <td><?=htmlspecialchars($a['Air_Country'])?></td>
          <td>
            <a href="airports.php?edit=<?=$a['Air_Id']?>" class="btn btn-outline btn-sm">Edit</a>
            <a href="airports.php?delete=<?=$a['Air_Id']?>" class="btn btn-danger btn-sm" style="margin-left:4px" onclick="return confirm('Delete airport?')">Del</a>
          </td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
</body></html>
