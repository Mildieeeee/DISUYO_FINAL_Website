<?php
session_start();
require_once '../includes/db.php';
require_once 'includes/sidebar.php';

$msg = '';

// DELETE
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $conn->query("DELETE FROM Flight WHERE Flght_Id=$id");
    $msg = 'Flight deleted.';
}

// ADD / EDIT
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $id      = intval($_POST['flight_id'] ?? 0);
    $tprov   = intval($_POST['tprov_id']);
    $fno     = sanitize($conn, $_POST['flight_no']);
    $dep_air = sanitize($conn, $_POST['dep_air']);
    $arr_air = sanitize($conn, $_POST['arr_air']);
    $dep_t   = sanitize($conn, $_POST['dep_time']);
    $arr_t   = sanitize($conn, $_POST['arr_time']);
    $price   = floatval($_POST['price']);
    $price_b = $_POST['price_biz'] ? floatval($_POST['price_biz']) : 'NULL';
    $s_eco   = intval($_POST['seats_eco']);
    $s_biz   = intval($_POST['seats_biz']);

    if ($id) {
        $conn->query("UPDATE Flight SET TProv_Id=$tprov,Flght_No='$fno',Flght_DepAir='$dep_air',Flght_ArrAir='$arr_air',
                      Flght_DepTime='$dep_t',Flght_ArrTime='$arr_t',Flight_Price=$price,
                      Flight_PriceBusiness=".($price_b==='NULL'?'NULL':$price_b).",
                      Flight_SeatsEco=$s_eco,Flight_SeatsBiz=$s_biz WHERE Flght_Id=$id");
        $msg = 'Flight updated.';
    } else {
        $conn->query("INSERT INTO Flight (TProv_Id,Flght_No,Flght_DepAir,Flght_ArrAir,Flght_DepTime,Flght_ArrTime,
                      Flight_Price,Flight_PriceBusiness,Flight_SeatsEco,Flight_SeatsBiz)
                      VALUES ($tprov,'$fno','$dep_air','$arr_air','$dep_t','$arr_t',$price,
                      ".($price_b==='NULL'?'NULL':$price_b).",$s_eco,$s_biz)");
        $msg = 'Flight added.';
    }
}

$flights   = $conn->query("SELECT f.*,tp.TProv_Name FROM Flight f JOIN Travel_Provider tp ON f.TProv_Id=tp.TProv_Id ORDER BY f.Flght_DepTime DESC");
$providers = $conn->query("SELECT * FROM Travel_Provider WHERE TProv_Type='Airline' AND TProv_Status='active'");
$airports  = getAirports($conn);
$edit = null;
if (isset($_GET['edit'])) {
    $eid = intval($_GET['edit']);
    $r = $conn->query("SELECT * FROM Flight WHERE Flght_Id=$eid");
    if ($r) $edit = $r->fetch_assoc();
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Flights – Admin</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body>
<?php ?>
<div class="main-content">
  <div class="page-header">
    <h1>✈️ Manage Flights</h1>
    <button class="btn btn-primary" onclick="document.getElementById('add-form').style.display=document.getElementById('add-form').style.display==='none'?'block':'none'">+ Add Flight</button>
  </div>

  <?php if ($msg): ?><div class="alert alert-success"><?= $msg ?></div><?php endif; ?>

  <!-- ADD/EDIT FORM -->
  <div id="add-form" style="display:<?= $edit?'block':'none' ?>;background:#fff;border:1.5px solid var(--border);border-radius:var(--radius-lg);padding:24px;margin-bottom:24px">
    <h3 style="font-size:16px;font-weight:700;margin-bottom:18px"><?= $edit?'Edit Flight':'Add New Flight' ?></h3>
    <form method="POST">
      <input type="hidden" name="flight_id" value="<?= $edit?$edit['Flght_Id']:0 ?>">
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px">
        <div class="form-group"><label>Airline Provider</label>
          <select name="tprov_id" required>
            <?php $providers->data_seek(0); while($p=$providers->fetch_assoc()): ?>
            <option value="<?=$p['TProv_Id']?>" <?= $edit&&$edit['TProv_Id']==$p['TProv_Id']?'selected':'' ?>><?= htmlspecialchars($p['TProv_Name']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>
        <div class="form-group"><label>Flight Number</label><input type="text" name="flight_no" placeholder="PR101" required value="<?= $edit?htmlspecialchars($edit['Flght_No']):'' ?>"></div>
        <div class="form-group"><label>Economy Price (₱)</label><input type="number" name="price" step="0.01" required value="<?= $edit?$edit['Flight_Price']:'' ?>"></div>
        <div class="form-group"><label>Departure Airport</label>
          <select name="dep_air" required><?php foreach($airports as $a): ?><option value="<?=$a['Air_Code']?>" <?= $edit&&$edit['Flght_DepAir']===$a['Air_Code']?'selected':'' ?>><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?></select>
        </div>
        <div class="form-group"><label>Arrival Airport</label>
          <select name="arr_air" required><?php foreach($airports as $a): ?><option value="<?=$a['Air_Code']?>" <?= $edit&&$edit['Flght_ArrAir']===$a['Air_Code']?'selected':'' ?>><?=$a['Air_City']?> (<?=$a['Air_Code']?>)</option><?php endforeach; ?></select>
        </div>
        <div class="form-group"><label>Business Price (₱, optional)</label><input type="number" name="price_biz" step="0.01" value="<?= $edit?$edit['Flight_PriceBusiness']:'' ?>"></div>
        <div class="form-group"><label>Departure Time</label><input type="datetime-local" name="dep_time" required value="<?= $edit?str_replace(' ','T',substr($edit['Flght_DepTime'],0,16)):'' ?>"></div>
        <div class="form-group"><label>Arrival Time</label><input type="datetime-local" name="arr_time" required value="<?= $edit?str_replace(' ','T',substr($edit['Flght_ArrTime'],0,16)):'' ?>"></div>
        <div class="form-group"><label>Economy Seats</label><input type="number" name="seats_eco" value="<?= $edit?$edit['Flight_SeatsEco']:150 ?>" required></div>
        <div class="form-group"><label>Business Seats</label><input type="number" name="seats_biz" value="<?= $edit?$edit['Flight_SeatsBiz']:0 ?>"></div>
      </div>
      <button type="submit" class="btn btn-primary"><?= $edit?'Update Flight':'Add Flight' ?></button>
      <?php if($edit): ?><a href="flights.php" class="btn btn-outline" style="margin-left:8px">Cancel</a><?php endif; ?>
    </form>
  </div>

  <!-- TABLE -->
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Flight No</th><th>Airline</th><th>Route</th><th>Departure</th><th>Economy</th><th>Business</th><th>Seats</th><th>Actions</th></tr></thead>
      <tbody>
        <?php while ($f=$flights->fetch_assoc()):
          $dep=new DateTime($f['Flght_DepTime']);
          $eco_avail=$f['Flight_SeatsEco']-$f['Flight_BookedEco'];
        ?>
        <tr>
          <td style="font-weight:700;color:var(--primary)"><?= htmlspecialchars($f['Flght_No']) ?></td>
          <td><?= htmlspecialchars($f['TProv_Name']) ?></td>
          <td><?= $f['Flght_DepAir'] ?> → <?= $f['Flght_ArrAir'] ?></td>
          <td><?= $dep->format('M j, Y H:i') ?></td>
          <td>₱<?= number_format($f['Flight_Price']) ?></td>
          <td><?= $f['Flight_PriceBusiness']?'₱'.number_format($f['Flight_PriceBusiness']):'–' ?></td>
          <td><?= $eco_avail ?>/<?= $f['Flight_SeatsEco'] ?></td>
          <td>
            <a href="flights.php?edit=<?= $f['Flght_Id'] ?>" class="btn btn-outline btn-sm">Edit</a>
            <a href="flights.php?delete=<?= $f['Flght_Id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this flight?')" style="margin-left:4px">Del</a>
          </td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
</body></html>
