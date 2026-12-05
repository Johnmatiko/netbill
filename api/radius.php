<?php
/**
 * FreeRADIUS (rlm_rest) <-> NetBill.
 *   POST ?action=authorize   username, password?, mac, nas   -> 200 + JSON attrs | 401 reject
 *   POST ?action=accounting  status, username, session_id, mac, ip, nas, in, out, in_g, out_g
 * Protected by RADIUS_API_KEY (query "key" or header X-Radius-Key) and optional RADIUS_ALLOWED_IPS.
 */
define('NB_NO_SESSION', true);
require __DIR__ . '/../config/app.php';
header('Content-Type: application/json');

$key = (string)env('RADIUS_API_KEY', '');
$given = (string)($_GET['key'] ?? $_SERVER['HTTP_X_RADIUS_KEY'] ?? '');
if ($key === '' || !hash_equals($key, $given)) { http_response_code(403); exit('{}'); }
$allowed = array_filter(array_map('trim', explode(',', (string)env('RADIUS_ALLOWED_IPS', ''))));
if ($allowed && !in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowed, true)) { http_response_code(403); exit('{}'); }

$action = $_GET['action'] ?? '';
$access = new Access();

try {
    if ($action === 'authorize') {
        $r = $access->authorize((string)($_POST['username'] ?? ''), $_POST['password'] ?? null, $_POST['mac'] ?? '');
        if (!$r['ok']) {
            app_log('radius', 'reject ' . ($_POST['username'] ?? '?') . ': ' . $r['reason']);
            http_response_code(401);
            exit(json_encode(['reply:Reply-Message' => ['value' => [$r['reason']], 'op' => ':=']]));
        }
        $out = ['control:Cleartext-Password' => ['value' => [$r['password']], 'op' => ':=']];
        foreach ($r['reply'] as $attr => $val) $out['reply:' . $attr] = ['value' => [$val], 'op' => ':='];
        exit(json_encode($out));
    }
    if ($action === 'accounting') {
        $access->accounting($_POST);
        exit('{}');
    }
    http_response_code(400);
    echo '{}';
} catch (Throwable $e) {
    app_log('radius', 'error: ' . $e->getMessage());
    http_response_code(500);
    echo '{}';
}
