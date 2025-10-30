<?php
// config.php - Edit via Render environment variables or directly (placeholders recommended)

// Use environment variables when available (Render: Environment -> Variables)
$BOT_TOKEN = getenv('TELEGRAM_BOT_TOKEN') ?: 'YOUR_TELEGRAM_BOT_TOKEN';
$NOWPAY_API_KEY = getenv('NOWPAY_API_KEY') ?: 'YOUR_NOWPAY_API_KEY';
$ADMIN_ID = getenv('ADMIN_ID') ?: '7091878425';
$ADMIN_SECRET = getenv('ADMIN_SECRET') ?: 'Gattenmysecret45468';
$DB_FILE = __DIR__ . '/database.sqlite';

// Placeholder wallet addresses (replace with real ones if you want)
$WALLETS = array(
  'BTC' => 'bc1qexampleaddress0000000000000000000000000',
  'ETH' => '0xExampleEthWallet000000000000000000000000',
  'LTC' => 'ltc1qExampleAddress000000000000000000000000'
);

// ROI plans (you requested):
// 5% per day (applied daily), 7.5% per week (for weekly plan), 12.5% per month (monthly plan)
$PLANS = array(
  array('id'=>1,'name'=>'Daily 5%','min'=>0.001,'max'=>999999,'daily_roi'=>5.0,'duration_days'=>7),
  array('id'=>2,'name'=>'Weekly 7.5%','min'=>0.01,'max'=>999999,'daily_roi'=>floatval(7.5/7),'duration_days'=>7),
  array('id'=>3,'name'=>'Monthly 12.5%','min'=>0.1,'max'=>999999,'daily_roi'=>floatval(12.5/30),'duration_days'=>30)
);
?>