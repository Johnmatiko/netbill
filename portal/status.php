<?php
require __DIR__ . '/../config/app.php';
$tenant = Portal::tenant();
$token = (string)($_GET['p'] ?? '');
if (!$tenant || !preg_match('/^[a-f0-9]{32}$/', $token)) { http_response_code(404); exit('Not found'); }
Portal::remember($tenant);

$s = db()->prepare("SELECT p.id, p.status, p.result_desc, p.package_id FROM payments p WHERE p.public_token=? AND p.tenant_id=?");
$s->execute([$token, $tenant['id']]);
$p = $s->fetch();
if (!$p) { http_response_code(404); exit('Not found'); }

$code = null;
if ($p['status'] === 'COMPLETED') {
    $a = db()->prepare("SELECT username FROM access_accounts WHERE payment_id=?");
    $a->execute([$p['id']]);
    $code = $a->fetchColumn();
}

Layout::portalHead('Payment', $tenant['business_name']);
if ($p['status'] === 'COMPLETED' && $code) {
    echo '<div class="ok"><b>Payment received. Thank you!</b></div><div class="c"><div class="m">Your access code</div><div class="code">' . e($code) . '</div>';
    $login = Portal::loginUrl();
    if ($login) {
        echo '<form id="f" method="post" action="' . e($login) . '"><input type="hidden" name="username" value="' . e($code) . '"><input type="hidden" name="password" value="' . e($code) . '">'
           . '<input type="hidden" name="dst" value="http://neverssl.com/"><button>Connect now</button></form><script>setTimeout(function(){document.getElementById("f").submit()},1500)</script>';
    } else {
        echo '<p class="m">Go back to the WiFi login page and enter this code. Save it - a copy was also sent by SMS.</p>';
    }
    echo '</div>';
} elseif ($p['status'] === 'PENDING') {
    echo '<div class="c"><h2>Check your phone</h2><p>Enter your M-Pesa PIN on the prompt to complete payment.</p><p class="m" id="s">Waiting for confirmation...</p></div>'
       . '<script>var n=0;(function poll(){fetch(' . json_encode(url('api/payment-status.php') . '?p=' . $token) . ',{cache:"no-store"}).then(function(r){return r.json()}).then(function(j){'
       . 'if(j.status!=="PENDING"){location.reload();return}if(++n<100)setTimeout(poll,3000);else document.getElementById("s").textContent="Taking longer than usual. If money was deducted, use \"Paid already?\" on the home page."}).catch(function(){setTimeout(poll,5000)})})()</script>';
} elseif ($p['status'] === 'COMPLETED') {
    echo '<div class="c">Payment received - preparing your code. <a href="">Refresh</a></div><script>setTimeout(function(){location.reload()},3000)</script>';
} else {
    $msg = ['CANCELLED' => 'You cancelled the M-Pesa prompt.', 'EXPIRED' => 'The payment request timed out.', 'REVIEW' => 'We need to review this payment. Please contact the venue with your M-Pesa message.'][$p['status']] ?? 'The payment did not go through.';
    echo '<div class="err">' . e($msg) . '</div><div class="c"><a class="btn" href="' . e(Portal::link('checkout.php', ['pkg' => $p['package_id']], $tenant)) . '">Try again</a></div>';
}
echo '<div class="c"><a class="btn alt" href="' . e(Portal::link('index.php', [], $tenant)) . '">Home</a></div>';
Layout::portalFoot();
