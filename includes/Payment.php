<?php
/** Safaricom Daraja client (STK Push + STK Query). Credentials come from config/.env only. */
class Payment {
    private $base;

    public function __construct() {
        $this->base = env('MPESA_ENV', 'sandbox') === 'production' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
    }

    public static function callbackUrl() {
        $u = env('MPESA_CALLBACK_URL') ?: APP_URL . '/api/mpesa.php';
        $secret = env('MPESA_CALLBACK_SECRET', '');
        return $secret !== '' ? $u . (strpos($u, '?') === false ? '?' : '&') . 'k=' . rawurlencode($secret) : $u;
    }

    private function http($method, $path, array $headers, $body = null) {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) app_log('mpesa', 'curl error: ' . curl_error($ch));
        curl_close($ch);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        return [$code, is_array($json) ? $json : null];
    }

    private function token() {
        $key = (string)env('MPESA_CONSUMER_KEY');
        $secret = (string)env('MPESA_CONSUMER_SECRET');
        if ($key === '' || $secret === '') return null;
        $cache = STORAGE_PATH . '/private/mpesa_token_' . md5($this->base . $key) . '.json';
        if (is_file($cache)) {
            $c = json_decode((string)file_get_contents($cache), true);
            if (!empty($c['token']) && ($c['exp'] ?? 0) > time() + 60) return $c['token'];
        }
        [, $j] = $this->http('GET', '/oauth/v1/generate?grant_type=client_credentials', ['Authorization: Basic ' . base64_encode("$key:$secret")]);
        if (empty($j['access_token'])) { app_log('mpesa', 'token request failed'); return null; }
        @file_put_contents($cache, json_encode(['token' => $j['access_token'], 'exp' => time() + (int)($j['expires_in'] ?? 3000)]), LOCK_EX);
        return $j['access_token'];
    }

    private function auth() {
        $shortcode = (string)env('MPESA_SHORTCODE');
        $passkey = (string)env('MPESA_PASSKEY');
        $ts = date('YmdHis');
        return [$shortcode, $ts, base64_encode($shortcode . $passkey . $ts)];
    }

    /** @return array ['ok'=>bool,'checkout_id'=>?string,'merchant_id'=>?string,'error'=>?string] */
    public function stkPush($phone, $amount, $ref, $callbackUrl) {
        $token = $this->token();
        if (!$token) return ['ok' => false, 'error' => 'Payment provider unavailable'];
        [$shortcode, $ts, $pwd] = $this->auth();
        $payload = [
            'BusinessShortCode' => $shortcode,
            'Password' => $pwd,
            'Timestamp' => $ts,
            'TransactionType' => env('MPESA_TXN_TYPE', 'CustomerPayBillOnline'),
            'Amount' => (int)ceil($amount),
            'PartyA' => $phone,
            'PartyB' => $shortcode,
            'PhoneNumber' => $phone,
            'CallBackURL' => $callbackUrl,
            'AccountReference' => substr($ref, 0, 12),
            'TransactionDesc' => 'WiFi access',
        ];
        [, $j] = $this->http('POST', '/mpesa/stkpush/v1/processrequest', ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], $payload);
        if (is_array($j) && ($j['ResponseCode'] ?? '') === '0' && !empty($j['CheckoutRequestID'])) {
            return ['ok' => true, 'checkout_id' => $j['CheckoutRequestID'], 'merchant_id' => $j['MerchantRequestID'] ?? null];
        }
        app_log('mpesa', 'stkpush rejected: ' . json_encode($j));
        return ['ok' => false, 'error' => $j['errorMessage'] ?? $j['ResponseDescription'] ?? 'STK push failed'];
    }

    /** @return array ['known'=>bool,'code'=>?int,'desc'=>string]  known=false => still processing / unreachable */
    public function stkQuery($checkoutId) {
        $token = $this->token();
        if (!$token) return ['known' => false, 'code' => null, 'desc' => 'no token'];
        [$shortcode, $ts, $pwd] = $this->auth();
        [, $j] = $this->http('POST', '/mpesa/stkpushquery/v1/query', ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            ['BusinessShortCode' => $shortcode, 'Password' => $pwd, 'Timestamp' => $ts, 'CheckoutRequestID' => $checkoutId]);
        if (is_array($j) && isset($j['ResultCode'])) {
            return ['known' => true, 'code' => (int)$j['ResultCode'], 'desc' => (string)($j['ResultDesc'] ?? '')];
        }
        return ['known' => false, 'code' => null, 'desc' => json_encode($j)];
    }
}
