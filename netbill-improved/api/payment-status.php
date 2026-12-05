<?php
define('NB_NO_SESSION', true);
require __DIR__ . '/../config/app.php';
$token = (string)($_GET['p'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $token)) json_response(['status' => 'NOT_FOUND'], 404);

$s = db()->prepare("SELECT p.id, p.status, p.result_desc FROM payments p WHERE p.public_token=?");
$s->execute([$token]);
$p = $s->fetch();
if (!$p) json_response(['status' => 'NOT_FOUND'], 404);

$out = ['status' => $p['status'], 'message' => $p['result_desc']];
if ($p['status'] === 'COMPLETED') {
    $a = db()->prepare("SELECT username FROM access_accounts WHERE payment_id=?");
    $a->execute([$p['id']]);
    $out['code'] = $a->fetchColumn() ?: null;
}
header('Cache-Control: no-store');
json_response($out);
