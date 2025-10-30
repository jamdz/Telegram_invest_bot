<?php
require __DIR__ . '/config.php';
// simple auth by secret key in URL
$key = $_GET['key'] ?? '';
if ($key !== $ADMIN_SECRET) {
    http_response_code(403);
    echo 'Access denied';
    exit;
}
// connect sqlite
$db = new SQLite3($DB_FILE);
// export CSV
if (isset($_GET['export']) && $_GET['export'] === 'users') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename=users.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id','tg_id','username','balance','created_at']);
    $res = $db->query('SELECT id,tg_id,username,balance,created_at FROM users');
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) fputcsv($out, $row);
    exit;
}
$users = [];
$res = $db->query('SELECT id,tg_id,username,balance,created_at FROM users ORDER BY id DESC LIMIT 500');
while ($r = $res->fetchArray(SQLITE3_ASSOC)) $users[] = $r;
$withdrawals = [];
$res = $db->query('SELECT w.*, u.tg_id as user_tg FROM withdrawals w LEFT JOIN users u ON u.id = w.user_id ORDER BY w.id DESC LIMIT 200');
while ($r = $res->fetchArray(SQLITE3_ASSOC)) $withdrawals[] = $r;
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Admin Panel</title>
  <style>
    body{font-family:Arial,Helvetica,sans-serif;background:#f6f8fb;margin:0;padding:20px}
    .wrap{max-width:1100px;margin:0 auto}
    header{display:flex;justify-content:space-between;align-items:center;background:#0b5cff;color:#fff;padding:12px 20px;border-radius:8px}
    table{width:100%;border-collapse:collapse;margin-top:16px;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 6px rgba(0,0,0,0.05)}
    th,td{padding:10px;border-bottom:1px solid #eee;text-align:left}
    th{background:#f3f6ff}
    .btn{display:inline-block;padding:6px 10px;background:#0b5cff;color:#fff;border-radius:6px;text-decoration:none}
    .btn.red{background:#e63946}
  </style>
</head>
<body>
  <div class="wrap">
    <header>
      <div>📊 Investment Bot - Admin</div>
      <div><a class="btn" href="?key=<?php echo htmlspecialchars($ADMIN_SECRET); ?>&export=users">Export Users CSV</a></div>
    </header>
    <h3>Users</h3>
    <table>
      <tr><th>ID</th><th>TG ID</th><th>Username</th><th>Balance</th><th>Joined</th></tr>
      <?php foreach($users as $u): ?>
      <tr>
        <td><?php echo $u['id']; ?></td>
        <td><?php echo $u['tg_id']; ?></td>
        <td><?php echo htmlspecialchars($u['username']); ?></td>
        <td><?php echo $u['balance']; ?></td>
        <td><?php echo $u['created_at']; ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <h3>Withdrawals</h3>
    <table>
      <tr><th>ID</th><th>User TG</th><th>Coin</th><th>Amount</th><th>Address</th><th>Status</th><th>Action</th></tr>
      <?php foreach($withdrawals as $w): ?>
      <tr>
        <td><?php echo $w['id']; ?></td>
        <td><?php echo $w['user_tg']; ?></td>
        <td><?php echo $w['coin']; ?></td>
        <td><?php echo $w['amount']; ?></td>
        <td><?php echo htmlspecialchars($w['address']); ?></td>
        <td><?php echo $w['status']; ?></td>
        <td>
          <?php if ($w['status'] === 'pending'): ?>
            <a class="btn" href="javascript:fetch('ajax_approve.php?key=<?php echo $ADMIN_SECRET; ?>&id=<?php echo $w['id']; ?>').then(()=>location.reload())">Approve</a>
            <a class="btn red" href="javascript:fetch('ajax_reject.php?key=<?php echo $ADMIN_SECRET; ?>&id=<?php echo $w['id']; ?>').then(()=>location.reload())">Reject</a>
          <?php else: ?>
            <span style="color:green">Processed</span>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
</body>
</html>