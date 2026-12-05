<?php
/** Daraja STK callback. Always answers 200 so Safaricom does not retry; real errors go to the log. */
define('NB_NO_SESSION', true);
require __DIR__ . '/../config/app.php';
header('Content-Type: application/json');

$secret = (string)env('MPESA_CALLBACK_SECRET', '');
if ($secret === '' && APP_ENV === 'production') { http_response_code(503); exit('{"ResultCode":1,"ResultDesc":"Not configured"}'); }
if ($secret !== '' && !hash_equals($secret, (string)($_GET['k'] ?? ''))) { http_response_code(403); exit('{"ResultCode":1,"ResultDesc":"Forbidden"}'); }

$raw = (string)file_get_contents('php://input', false, null, 0, 65536);
$data = json_decode($raw, true);
$stk = is_array($data) ? ($data['Body']['stkCallback'] ?? null) : null;

try {
    db()->prepare("INSERT INTO mpesa_callbacks (checkout_request_id, payload, ip_address) VALUES (?,?,?)")
        ->execute([$stk['CheckoutRequestID'] ?? null, $raw, client_ip()]);
    if (is_array($stk)) (new Billing())->handleCallback($stk);
} catch (Throwable $e) {
    app_log('mpesa', 'callback error: ' . $e->getMessage());
}
echo '{"ResultCode":0,"ResultDesc":"Accepted"}';
