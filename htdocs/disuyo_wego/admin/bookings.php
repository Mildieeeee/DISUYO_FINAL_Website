<?php
// admin/bookings.php
session_start();
require_once '../includes/db.php';
require_once 'includes/sidebar.php';

if (isset($_POST['cancel_id'])) {
    $bid = intval($_POST['cancel_id']);
    $conn->query("UPDATE Booking SET Book_Status='Cancelled' WHERE Book_Id=$bid");
}

$sql = "SELECT b.*, u.User_FName, u.User_LName, u.User_Email,
        p.Pymt_Method, p.Pymt_AmountPaid, p.Pymt_Status,
        f.Flght_No, f.Flght_DepAir, f.Flght_ArrAir, f.Flght_DepTime,
        tp.TProv_Name,
        pas.Pass_FName, pas.Pass_LName, pas.Pass_PassNo
        FROM Booking b
        JOIN User u ON b.User_Id=u.User_Id
        JOIN Payment p ON b.Pymt_Id=p.Pymt_Id
        JOIN Travel_Provider tp ON b.TProv_Id=tp.TProv_Id
        JOIN Flight f ON f.TProv_Id=b.TProv_Id
        LEFT JOIN Passenger pas ON pas.Book_Id=b.Book_Id
        GROUP BY b.Book_Id
        ORDER BY b.Book_Date DESC";
$result = $conn->query($sql);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Bookings – Admin</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body>
<div class="main-content">
  <div class="page-header"><h1>📋 All Bookings</h1></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Ref</th><th>User</th><th>Flight</th><th>Route</th><th>Date</th><th>Total</th><th>Payment</th><th>Passenger</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php while ($r=$result->fetch_assoc()):
          $smap = ['Confirmed'=>'s-confirmed','Cancelled'=>'s-cancelled','Pending'=>'s-pending'];
          $dep = new DateTime($r['Flght_DepTime']);
        ?>
        <tr>
          <td style="color:var(--primary);font-weight:700"><?= htmlspecialchars($r['Book_Ref']??'#'.$r['Book_Id']) ?></td>
          <td><?= htmlspecialchars($r['User_FName'].' '.$r['User_LName']) ?><br><span class="text-muted text-sm"><?= htmlspecialchars($r['User_Email']) ?></span></td>
          <td><?= htmlspecialchars($r['Flght_No']) ?></td>
          <td><?= $r['Flght_DepAir'] ?> → <?= $r['Flght_ArrAir'] ?></td>
          <td><?= $dep->format('M j, Y') ?></td>
          <td>₱<?= number_format($r['Pymt_AmountPaid']) ?></td>
          <td><?= $r['Pymt_Method'] ?><br><span class="status-pill <?= $r['Pymt_Status']==='Paid'?'s-confirmed':'s-cancelled' ?>" style="font-size:10px"><?= $r['Pymt_Status'] ?></span></td>
          <td><?= $r['Pass_FName']?htmlspecialchars($r['Pass_FName'].' '.$r['Pass_LName']):'–' ?></td>
          <td><span class="status-pill <?= $smap[$r['Book_Status']]??'s-pending' ?>"><?= $r['Book_Status'] ?></span></td>
          <td>
            <?php if ($r['Book_Status']==='Confirmed'): ?>
            <form method="POST" style="display:inline" onsubmit="return confirm('Cancel this booking?')">
              <input type="hidden" name="cancel_id" value="<?= $r['Book_Id'] ?>">
              <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
</body></html>
