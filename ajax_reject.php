<?php
require __DIR__ . '/config.php';
$key = $_GET['key'] ?? '';
if ($key !== $ADMIN_SECRET) { http_response_code(403); echo 'denied'; exit; }
$id = intval($_GET['id'] ?? 0);
$db = new SQLite3($DB_FILE);
$stmt = $db->prepare('SELECT * FROM withdrawals WHERE id = :id');
$stmt->bindValue(':id', $id, SQLITE3_INTEGER);
$w = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
if (!$w) { echo 'notfound'; exit; }
// refund
$db->exec('UPDATE users SET balance = balance + ' . floatval($w['amount']) . ' WHERE id = ' . intval($w['user_id']));
$db->exec('UPDATE withdrawals SET status="rejected" WHERE id=' . $id);
// notify user
if (getenv('TELEGRAM_BOT_TOKEN')) {
  $msg = 'Your withdrawal #'.$id.' was rejected by admin and refunded.';
  $url = 'https://api.telegram.org/bot'.getenv('TELEGRAM_BOT_TOKEN').'/sendMessage';
  $ch = curl_init($url);
  curl_setopt($ch, CURLOPT_POST, true);
  curl_setopt($ch, CURLOPT_POSTFIELDS, array('chat_id'=>$w['user_id'],'text'=>$msg));
  curl_exec($ch);
  curl_close($ch);
}
echo 'ok';
?>