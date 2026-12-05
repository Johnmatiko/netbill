<?php
// Security constants. Loaded by config/app.php (do not include directly).

define('SESSION_LIFETIME', (int)env('SESSION_LIFETIME', 3600));
define('SESSION_NAME', 'netbill_sid');

$appKey = (string)env('APP_KEY', '');
if (strlen($appKey) < 32) {
    if (APP_ENV === 'production') {
        http_response_code(500);
        error_log('NetBill: APP_KEY missing or shorter than 32 chars.');
        exit('Server misconfigured.');
    }
    $appKey = 'dev-only-insecure-key-do-not-use-in-production';
}
define('ENCRYPTION_KEY', $appKey);

define('RATE_LIMIT_LOGIN', 8);      // attempts / 10 min / IP
define('RATE_LIMIT_REGISTER', 5);   // / hour / IP
define('RATE_LIMIT_STK_IP', 6);     // STK pushes / 10 min / IP
define('RATE_LIMIT_STK_PHONE', 4);  // STK pushes / 10 min / phone
define('RATE_LIMIT_RECOVER', 8);    // receipt lookups / 10 min / IP
