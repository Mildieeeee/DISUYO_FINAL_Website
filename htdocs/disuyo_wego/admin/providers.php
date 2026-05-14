<?php
// admin/providers.php
session_start();
require_once '../includes/db.php';
require_once 'includes/sidebar.php';

$msg = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $id    = intval($_POST['prov_id'] ?? 0);
    $name  = sanitize($conn, $_POST['name']);
    $type  = sanitize($conn, $_POST['type']);
    $email = sanitize($conn, $_POST['email']);
    $ctry  = sanitize($conn, $_POST['country']);
    if ($id) {
        $conn->query("UPDATE Travel_Provider SET TProv_Name='$name',TProv_Type='$type',TProv_Email='$email',TProv_Ctry='$ctry' WHERE TProv_Id=$id");
        $msg = 'Provider updated.';
    } else {
        $hash = password_hash($_POST['pass']??'password', PASSWORD_BCRYPT);
        $conn->query("INSERT INTO Travel_Provider (TProv_Name,TProv_Type,TProv_Email,TProv_Ctry,TProv_Pass) VALUES ('$name','$type','$email','$ctry','$hash')");
        $msg = 'Provider added.';
    }
}
if (isset($_GET['toggle'])) {
    $id = intval($_GET['toggle']);
    $r = $conn->query("SELECT TProv_Status FROM Travel_Provider WHERE TProv_Id=$id")->fetch_assoc();
    $new = $r['TProv_Status']==='active'?'inactive':'active';
    $conn->query("UPDATE Travel_Provider SET TProv_Status='$new' WHERE TProv_Id=$id");
}
if (isset($_GET['delete'])) {
    $conn->query("DELETE FROM Travel_Provider WHERE TProv_Id=".intval($_GET['delete']));
}

$providers = $conn->query("SELECT * FROM Travel_Provider ORDER BY TProv_Name");
$edit = null;
if (isset($_GET['edit'])) {
    $r = $conn->query("SELECT * FROM Travel_Provider WHERE TProv_Id=".intval($_GET['edit']));
    if ($r) $edit = $r->fetch_assoc();
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Providers – Admin</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body>
<div class="main-content">
  <div class="page-header">
    <h1>🏢 Travel Providers</h1>
    <button class="btn btn-primary" onclick="document.getElementById('pf').style.display=document.getElementById('pf').style.display==='none'?'block':'none'">+ Add Provider</button>
  </div>
  <?php if ($msg): ?><div class="alert alert-success"><?= $msg ?></div><?php endif; ?>
  <div id="pf" style="display:<?=$edit?'block':'none'?>;background:#fff;border:1.5px solid var(--border);border-radius:var(--radius-lg);padding:24px;margin-bottom:20px">
    <h3 style="font-size:16px;font-weight:700;margin-bottom:16px"><?=$edit?'Edit Provider':'Add Provider'?></h3>
    <form method="POST">
      <input type="hidden" name="prov_id" value="<?=$edit?$edit['TProv_Id']:0?>">
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px">
        <div class="form-group"><label>Company Name</label><input type="text" name="name" required value="<?=$edit?htmlspecialchars($edit['TProv_Name']):''?>"></div>
        <div class="form-group"><label>Type</label><select name="type"><option value="Airline" <?=$edit&&$edit['TProv_Type']==='Airline'?'selected':''?>>Airline</option><option value="Hotel" <?=$edit&&$edit['TProv_Type']==='Hotel'?'selected':''?>>Hotel</option></select></div>
        <div class="form-group"><label>Email</label><input type="email" name="email" required value="<?=$edit?htmlspecialchars($edit['TProv_Email']):''?>"></div>
        <div class="form-group"><label>Country</label><input type="text" name="country" required value="<?=$edit?htmlspecialchars($edit['TProv_Ctry']):''?>"></div>
        <?php if (!$edit): ?><div class="form-group"><label>Password</label><input type="password" name="pass" placeholder="Default: password"></div><?php endif; ?>
      </div>
      <button type="submit" class="btn btn-primary"><?=$edit?'Update':'Add Provider'?></button>
      <?php if($edit): ?><a href="providers.php" class="btn btn-outline" style="margin-left:8px">Cancel</a><?php endif; ?>
    </form>
  </div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>ID</th><th>Name</th><th>Type</th><th>Email</th><th>Country</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php while ($p=$providers->fetch_assoc()): ?>
        <tr>
          <td><?=$p['TProv_Id']?></td>
          <td style="font-weight:700"><?=htmlspecialchars($p['TProv_Name'])?></td>
          <td><span class="tag <?=$p['TProv_Type']==='Airline'?'tag-eco':'tag-biz'?>"><?=$p['TProv_Type']?></span></td>
          <td><?=htmlspecialchars($p['TProv_Email'])?></td>
          <td><?=htmlspecialchars($p['TProv_Ctry'])?></td>
          <td><span class="status-pill <?=$p['TProv_Status']==='active'?'s-confirmed':'s-cancelled'?>"><?=$p['TProv_Status']?></span></td>
          <td>
            <a href="providers.php?edit=<?=$p['TProv_Id']?>" class="btn btn-outline btn-sm">Edit</a>
            <a href="providers.php?toggle=<?=$p['TProv_Id']?>" class="btn btn-outline btn-sm" style="margin-left:4px"><?=$p['TProv_Status']==='active'?'Deactivate':'Activate'?></a>
            <a href="providers.php?delete=<?=$p['TProv_Id']?>" class="btn btn-danger btn-sm" style="margin-left:4px" onclick="return confirm('Delete?')">Del</a>
          </td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
</body></html>
