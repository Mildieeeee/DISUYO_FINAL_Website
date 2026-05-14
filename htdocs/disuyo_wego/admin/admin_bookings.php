<?php
session_start();
require_once '../includes/db.php';
if (!isset($_SESSION['admin_id'])) { header('Location: login.php'); exit; }

$msg = '';

// UPDATE booking status
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['book_id'])) {
    $bid    = intval($_POST['book_id']);
    $status = sanitize($conn, $_POST['status']);
    $conn->query("UPDATE Booking SET Book_Status='$status' WHERE Book_Id=$bid");
    // Also update payment status if cancelled
    if ($status === 'Cancelled') {
        $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Refunded' WHERE b.Book_Id=$bid");
    } elseif ($status === 'Confirmed') {
        $conn->query("UPDATE Payment p JOIN Booking b ON b.Pymt_Id=p.Pymt_Id SET p.Pymt_Status='Paid' WHERE b.Book_Id=$bid");
    }
    $msg = "Booking #$bid status updated to $status.";
}

// DELETE booking
if (isset($_GET['delete'])) {
    $bid = intval($_GET['delete']);
    $r = $conn->query("SELECT Pymt_Id FROM Booking WHERE Book_Id=$bid")->fetch_assoc();
    $conn->query("DELETE FROM Passenger WHERE Book_Id=$bid");
    $conn->query("DELETE FROM Booking WHERE Book_Id=$bid");
    if ($r) $conn->query("DELETE FROM Payment WHERE Pymt_Id=".$r['Pymt_Id']);
    $msg = "Booking deleted.";
}

// FILTER
$filter_status = sanitize($conn, $_GET['status'] ?? '');
$filter_user   = sanitize($conn, $_GET['search'] ?? '');
$where = "1=1";
if ($filter_status) $where .= " AND b.Book_Status='$filter_status'";
if ($filter_user)   $where .= " AND (u.User_FName LIKE '%$filter_user%' OR u.User_LName LIKE '%$filter_user%' OR b.Book_Ref LIKE '%$filter_user%')";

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
        WHERE $where
        GROUP BY b.Book_Id
        ORDER BY b.Book_Date DESC";
$result   = $conn->query($sql);
$bookings = [];
if ($result) while ($r = $result->fetch_assoc()) $bookings[] = $r;

$total_rev  = $conn->query("SELECT COALESCE(SUM(Pymt_AmountPaid),0) c FROM Payment WHERE Pymt_Status='Paid'")->fetch_assoc()['c'];
$total_book = $conn->query("SELECT COUNT(*) c FROM Booking")->fetch_assoc()['c'];
$confirmed  = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Confirmed'")->fetch_assoc()['c'];
$cancelled  = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Cancelled'")->fetch_assoc()['c'];
$pending    = $conn->query("SELECT COUNT(*) c FROM Booking WHERE Book_Status='Pending'")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bookings – Admin DWego</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:200;align-items:center;justify-content:center}
.modal-overlay.show{display:flex}
.edit-modal{background:#fff;border-radius:14px;padding:28px;width:380px;box-shadow:0 20px 60px rgba(0,0,0,.2)}
</style>
</head>
<body>
<?php require_once 'includes/sidebar.php'; ?>
<div class="main-content">
  <div class="page-header">
    <h1>📋 All Bookings</h1>
    <div style="font-size:13px;color:var(--muted)">Full CRUD — View, Update Status, Delete</div>
  </div>

  <?php if($msg): ?><div class="alert alert-success" style="margin-bottom:20px"><i class="fa-solid fa-check-circle"></i> <?=$msg?></div><?php endif; ?>

  <!-- STATS -->
  <div class="stats-grid" style="margin-bottom:24px">
    <div class="stat-card"><div class="stat-label">Total Bookings</div><div class="stat-val"><?=$total_book?></div></div>
    <div class="stat-card"><div class="stat-label">Confirmed</div><div class="stat-val" style="color:var(--success)"><?=$confirmed?></div></div>
    <div class="stat-card"><div class="stat-label">Cancelled</div><div class="stat-val" style="color:var(--danger)"><?=$cancelled?></div></div>
    <div class="stat-card"><div class="stat-label">Total Revenue</div><div class="stat-val" style="color:var(--primary)">₱<?=number_format($total_rev)?></div></div>
  </div>

  <!-- FILTERS -->
  <form method="GET" style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius);padding:16px 20px;margin-bottom:20px;display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
    <div class="sf" style="flex:1;min-width:200px">
      <label>Search by Name or Ref</label>
      <input type="text" name="search" value="<?=htmlspecialchars($filter_user)?>" placeholder="e.g. Juan or DW123..." style="background:var(--light);border:1.5px solid var(--border);border-radius:10px;padding:9px 14px;font-size:14px;outline:none;width:100%">
    </div>
    <div class="sf">
      <label>Status</label>
      <select name="status" style="background:var(--light);border:1.5px solid var(--border);border-radius:10px;padding:9px 14px;font-size:14px;outline:none">
        <option value="">All Status</option>
        <option value="Confirmed" <?=$filter_status==='Confirmed'?'selected':''?>>Confirmed</option>
        <option value="Pending" <?=$filter_status==='Pending'?'selected':''?>>Pending</option>
        <option value="Cancelled" <?=$filter_status==='Cancelled'?'selected':''?>>Cancelled</option>
      </select>
    </div>
    <button type="submit" class="btn btn-primary">🔍 Filter</button>
    <a href="bookings.php" class="btn btn-outline">Clear</a>
  </form>

  <!-- TABLE -->
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Ref</th>
          <th>User</th>
          <th>Flight</th>
          <th>Route</th>
          <th>Date</th>
          <th>Passenger</th>
          <th>Amount</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($bookings)): ?>
        <tr><td colspan="10" style="text-align:center;padding:40px;color:var(--muted)">No bookings found</td></tr>
        <?php endif; ?>
        <?php foreach($bookings as $b):
          $smap = ['Confirmed'=>'s-confirmed','Cancelled'=>'s-cancelled','Pending'=>'s-pending'];
          $dep  = new DateTime($b['Flght_DepTime']);
        ?>
        <tr>
          <td style="font-weight:700;color:var(--primary)"><?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?></td>
          <td>
            <div style="font-weight:600"><?=htmlspecialchars($b['User_FName'].' '.$b['User_LName'])?></div>
            <div style="font-size:11px;color:var(--muted)"><?=htmlspecialchars($b['User_Email'])?></div>
          </td>
          <td>
            <div style="font-weight:700"><?=htmlspecialchars($b['Flght_No'])?></div>
            <div style="font-size:11px;color:var(--muted)"><?=htmlspecialchars($b['TProv_Name'])?></div>
          </td>
          <td><?=$b['Flght_DepAir']?> → <?=$b['Flght_ArrAir']?></td>
          <td><?=$dep->format('M j, Y')?></td>
          <td>
            <?php if($b['Pass_FName']): ?>
            <div style="font-size:13px"><?=htmlspecialchars($b['Pass_FName'].' '.$b['Pass_LName'])?></div>
            <div style="font-size:11px;color:var(--muted)"><?=htmlspecialchars($b['Pass_PassNo'])?></div>
            <?php else: ?>
            <span style="color:var(--muted);font-size:12px">—</span>
            <?php endif; ?>
          </td>
          <td style="font-weight:700">₱<?=number_format($b['Pymt_AmountPaid'])?></td>
          <td>
            <div style="font-size:13px"><?=$b['Pymt_Method']?></div>
            <span class="status-pill <?=$b['Pymt_Status']==='Paid'?'s-confirmed':($b['Pymt_Status']==='Refunded'?'s-pending':'s-cancelled')?>" style="font-size:10px"><?=$b['Pymt_Status']?></span>
          </td>
          <td><span class="status-pill <?=$smap[$b['Book_Status']]??'s-pending'?>"><?=$b['Book_Status']?></span></td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
              <!-- EDIT STATUS -->
              <button onclick="openEdit(<?=$b['Book_Id']?>,'<?=$b['Book_Status']?>','<?=htmlspecialchars($b['Book_Ref']??'#'.$b['Book_Id'])?>')" class="btn btn-outline btn-sm">✏️ Edit</button>
              <!-- DELETE -->
              <a href="bookings.php?delete=<?=$b['Book_Id']?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete this booking permanently?')">🗑️ Del</a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- SUMMARY -->
  <div style="margin-top:16px;font-size:13px;color:var(--muted)">
    Showing <?=count($bookings)?> booking<?=count($bookings)!=1?'s':''?>
    <?php if($filter_status||$filter_user): ?> (filtered)<?php endif; ?>
  </div>
</div>

<!-- EDIT MODAL -->
<div class="modal-overlay" id="edit-modal">
  <div class="edit-modal">
    <h3 style="font-size:18px;font-weight:700;margin-bottom:6px">Update Booking Status</h3>
    <p style="font-size:13px;color:var(--muted);margin-bottom:20px">Ref: <strong id="modal-ref" style="color:var(--primary)"></strong></p>
    <form method="POST" id="edit-form">
      <input type="hidden" name="book_id" id="modal-book-id">
      <div class="form-group">
        <label>New Status</label>
        <select name="status" id="modal-status" style="width:100%;background:var(--light);border:1.5px solid var(--border);border-radius:10px;padding:12px 14px;font-size:14px;outline:none">
          <option value="Pending">Pending</option>
          <option value="Confirmed">Confirmed</option>
          <option value="Cancelled">Cancelled</option>
        </select>
      </div>
      <div style="display:flex;gap:10px;margin-top:20px">
        <button type="submit" class="btn btn-primary" style="flex:1;justify-content:center">Save Changes</button>
        <button type="button" onclick="closeEdit()" class="btn btn-outline" style="flex:1;justify-content:center">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEdit(id, status, ref) {
  document.getElementById('modal-book-id').value = id;
  document.getElementById('modal-status').value = status;
  document.getElementById('modal-ref').textContent = ref;
  document.getElementById('edit-modal').classList.add('show');
}
function closeEdit() {
  document.getElementById('edit-modal').classList.remove('show');
}
document.getElementById('edit-modal').addEventListener('click', function(e) {
  if (e.target === this) closeEdit();
});
</script>
</body>
</html>
