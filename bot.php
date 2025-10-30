<?php
// bot.php - Telegram webhook endpoint for Render (SQLite)
require __DIR__ . '/config.php';

// Initialize DB (create tables if missing)
if (!file_exists($DB_FILE)) {
    $db = new SQLite3($DB_FILE);
    $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, tg_id TEXT UNIQUE, username TEXT, balance REAL DEFAULT 0, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    $db->exec('CREATE TABLE deposits (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, coin TEXT, amount REAL, wallet TEXT, status TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    $db->exec('CREATE TABLE withdrawals (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, amount REAL, coin TEXT, address TEXT, status TEXT DEFAULT "pending", created_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    $db->close();
}

$raw = file_get_contents('php://input');
$update = json_decode($raw, true);

function api_request($method, $params) {
    global $BOT_TOKEN;
    if (!$BOT_TOKEN || $BOT_TOKEN === 'YOUR_TELEGRAM_BOT_TOKEN') return false;
    $url = 'https://api.telegram.org/bot' . $BOT_TOKEN . '/' . $method;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

if (!$update) exit('ok');

$message = $update['message'] ?? null;
$chat_id = $message['chat']['id'] ?? null;
$text = trim($message['text'] ?? '');

function ensure_user($tg_id, $username='') {
    global $DB_FILE;
    $db = new SQLite3($DB_FILE);
    $stmt = $db->prepare('SELECT id, balance FROM users WHERE tg_id = :tg');
    $stmt->bindValue(':tg', $tg_id, SQLITE3_TEXT);
    $res = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if ($res) { $db->close(); return $res; }
    $ins = $db->prepare('INSERT INTO users (tg_id, username) VALUES (:tg, :un)');
    $ins->bindValue(':tg', $tg_id, SQLITE3_TEXT);
    $ins->bindValue(':un', $username, SQLITE3_TEXT);
    $ins->execute();
    $id = $db->lastInsertRowID();
    $db->close();
    return array('id'=>$id, 'balance'=>0);
}

// Reply keyboard
$keyboard = array(
    'keyboard' => array(
        array(array('text'=>'💰 Deposit'), array('text'=>'💸 Withdraw')),
        array(array('text'=>'📊 Balance'), array('text'=>'📈 Investment Plans')),
        array(array('text'=>'📜 History'), array('text'=>'🆘 Support'))
    ),
    'resize_keyboard' => true,
    'one_time_keyboard' => false
);

// Handle commands
if ($text === '/start') {
    ensure_user($chat_id, $message['from']['username'] ?? '');
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'👋 Welcome! Choose an option below:', 'reply_markup'=>json_encode($keyboard)));
    exit;
}

if ($text === '💰 Deposit') {
    // Show coin choices and placeholder wallets
    $msg = "🔽 Deposit - choose a coin:\n";
    global $WALLETS;
    foreach ($WALLETS as $c=>$addr) $msg .= "{$c}: {$addr}\n";
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>$msg));
    exit;
}

if ($text === '💸 Withdraw') {
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'To withdraw, use: /withdraw <coin> <amount> <address>\nExample: /withdraw LTC 1.5 ltc1...'));
    exit;
}

// Withdraw command parser
if (preg_match('/^\/withdraw\s+(BTC|ETH|LTC)\s+([0-9\.]+)\s+([A-Za-z0-9x]+)/i', $text, $m)) {
    $coin = strtoupper($m[1]);
    $amount = floatval($m[2]);
    $address = $m[3];
    $user = ensure_user($chat_id, $message['from']['username'] ?? '');
    // check balance
    $db = new SQLite3($DB_FILE);
    $stmt = $db->prepare('SELECT balance FROM users WHERE id = :id');
    $stmt->bindValue(':id', $user['id'], SQLITE3_INTEGER);
    $bal = $stmt->execute()->fetchArray(SQLITE3_ASSOC)['balance'];
    if ($amount <= 0 || $amount > $bal) {
        api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Invalid amount or insufficient balance.'));
        $db->close();
        exit;
    }
    // create withdrawal request
    $ins = $db->prepare('INSERT INTO withdrawals (user_id, amount, coin, address, status) VALUES (:uid, :amt, :coin, :addr, "pending")');
    $ins->bindValue(':uid', $user['id'], SQLITE3_INTEGER);
    $ins->bindValue(':amt', $amount);
    $ins->bindValue(':coin', $coin);
    $ins->bindValue(':addr', $address, SQLITE3_TEXT);
    $ins->execute();
    // reduce balance (reserve)
    $upd = $db->prepare('UPDATE users SET balance = balance - :amt WHERE id = :id');
    $upd->bindValue(':amt', $amount);
    $upd->bindValue(':id', $user['id'], SQLITE3_INTEGER);
    $upd->execute();
    $db->close();
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Withdrawal request created and sent to admin for approval.'));
    // notify admin (if token set)
    global $ADMIN_ID;
    if (getenv('TELEGRAM_BOT_TOKEN')) {
        api_request('sendMessage', array('chat_id'=>$ADMIN_ID, 'text'=>'New withdrawal request: user '.$chat_id.' - '.$amount.' '.$coin.'. Approve with: /approve '.$db->lastInsertRowID()));
    }
    exit;
}

if ($text === '📊 Balance') {
    $user = ensure_user($chat_id, $message['from']['username'] ?? '');
    $db = new SQLite3($DB_FILE);
    $stmt = $db->prepare('SELECT balance FROM users WHERE id = :id');
    $stmt->bindValue(':id', $user['id'], SQLITE3_INTEGER);
    $bal = $stmt->execute()->fetchArray(SQLITE3_ASSOC)['balance'];
    $db->close();
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Your balance: '.$bal.' LTC (demo)'));
    exit;
}

if ($text === '📈 Investment Plans') {
    global $PLANS;
    $msg = "Investment Plans:\n";
    foreach ($PLANS as $p) $msg .= $p['name']." - Daily ROI: ".round($p['daily_roi'],4)."% - Duration: ".$p['duration_days']." days\n";
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>$msg));
    exit;
}

if ($text === '📜 History') {
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Your transaction history will appear here (demo).'));
    exit;
}

if ($text === '🆘 Support') {
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Contact support: @Freebitss2025'));
    exit;
}

// Admin commands (approve/reject)
if (preg_match('/^\/approve\s+(\d+)/', $text, $m) && ($chat_id == getenv('ADMIN_ID') || strval($chat_id) == strval(getenv('ADMIN_ID')))) {
    $wid = intval($m[1]);
    $db = new SQLite3($DB_FILE);
    $stmt = $db->prepare('SELECT * FROM withdrawals WHERE id = :id');
    $stmt->bindValue(':id', $wid, SQLITE3_INTEGER);
    $w = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$w) { api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Withdrawal not found.')); $db->close(); exit; }

    // mark approved
    $u = $db->prepare('UPDATE withdrawals SET status = "approved" WHERE id = :id');
    $u->bindValue(':id', $wid, SQLITE3_INTEGER);
    $u->execute();
    $db->close();
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Withdrawal #'.$wid.' approved.'));
    api_request('sendMessage', array('chat_id'=>$w['user_id'], 'text'=>'Your withdrawal request #'.$wid.' has been approved by admin.'));
    exit;
}

if (preg_match('/^\/reject\s+(\d+)/', $text, $m) && ($chat_id == getenv('ADMIN_ID') || strval($chat_id) == strval(getenv('ADMIN_ID')))) {
    $wid = intval($m[1]);
    $db = new SQLite3($DB_FILE);
    $stmt = $db->prepare('SELECT * FROM withdrawals WHERE id = :id');
    $stmt->bindValue(':id', $wid, SQLITE3_INTEGER);
    $w = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$w) { api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Withdrawal not found.')); $db->close(); exit; }
    // refund
    $r = $db->prepare('UPDATE users SET balance = balance + :amt WHERE id = :uid');
    $r->bindValue(':amt', $w['amount']);
    $r->bindValue(':uid', $w['user_id'], SQLITE3_INTEGER);
    $r->execute();
    $db->exec('UPDATE withdrawals SET status = "rejected" WHERE id = ' . $wid);
    $db->close();
    api_request('sendMessage', array('chat_id'=>$chat_id, 'text'=>'Withdrawal #'.$wid.' rejected and refunded.'));
    api_request('sendMessage', array('chat_id'=>$w['user_id'], 'text'=>'Your withdrawal request #'.$wid.' was rejected by admin.'));
    exit;
}

http_response_code(200);
echo 'ok';
?>