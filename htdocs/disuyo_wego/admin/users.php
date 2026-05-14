<?php
session_start();
require_once '../includes/db.php';
require_once 'includes/sidebar.php';

if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $conn->query("DELETE FROM User WHERE User_Id=$id");
}

$users = $conn->query("SELECT u.*, COUNT(b.Book_Id) AS total_bookings
                        FROM User u LEFT JOIN Booking b ON u.User_Id=b.User_Id
                        GROUP BY u.User_Id ORDER BY u.User_CreDate DESC");
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Users – Admin</title>
<link rel="stylesheet" href="../assets/css/style.css">
</head><body>
<div class="main-content">
  <div class="page-header"><h1>👥 Users</h1></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Country</th><th>Joined</th><th>Bookings</th><th>Action</th></tr></thead>
      <tbody>
        <?php while ($u=$users->fetch_assoc()): ?>
        <tr>
          <td><?= $u['User_Id'] ?></td>
          <td><?= htmlspecialchars($u['User_FName'].' '.$u['User_LName']) ?></td>
          <td><?= htmlspecialchars($u['User_Email']) ?></td>
          <td><?= htmlspecialchars($u['User_Phone']) ?></td>
          <td><?= htmlspecialchars($u['User_Country']) ?></td>
          <td><?= $u['User_CreDate'] ?></td>
          <td style="text-align:center;font-weight:700;color:var(--primary)"><?= $u['total_bookings'] ?></td>
          <td><a href="users.php?delete=<?= $u['User_Id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete user?')">Delete</a></td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>
</body></html>
