<?php
require __DIR__ . '/../config/app.php';
$tenant = Portal::tenant();
if (!$tenant) { http_response_code(404); exit('Not found'); }
Portal::remember($tenant);
$pkgId = (int)($_GET['pkg'] ?? $_POST['pkg'] ?? 0);
$s = db()->prepare("SELECT * FROM internet_packages WHERE id=? AND tenant_id=? AND is_active=1");
$s->execute([$pkgId, $tenant['id']]);
$pkg = $s->fetch();
if (!$pkg) redirect(Portal::link('index.php', [], $tenant));

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $r = (new Billing())->startMpesaPayment((int)$tenant['id'], $pkgId, $_POST['phone'] ?? '', Portal::mac());
    if ($r['success']) redirect(Portal::link('status.php', ['p' => $r['token']], $tenant));
    $error = $r['message'];
}

Layout::portalHead('Checkout', $tenant['business_name']);
echo '<div class="c"><h2>' . e($pkg['name']) . '</h2><div class="pr" style="font-size:1.4rem">KES ' . e(number_format($pkg['price'])) . '</div></div>';
if ($error) echo '<div class="err">' . e($error) . '</div>';
echo '<div class="c"><form method="post">' . csrf_field() . '<input type="hidden" name="pkg" value="' . $pkgId . '"><input type="hidden" name="t" value="' . e($tenant['slug'] ?: $tenant['id']) . '">'
   . '<label>M-Pesa phone number</label><input id="ph" name="phone" inputmode="tel" placeholder="0712345678" required value="' . e($_POST['phone'] ?? '') . '">'
   . '<button>Pay with M-Pesa</button><p class="m">You will get a prompt on your phone to enter your M-Pesa PIN.</p></form>'
   . '<a class="btn alt" href="' . e(Portal::link('index.php', [], $tenant)) . '">Back</a></div>'
   . '<script>try{var p=localStorage.getItem("nb_phone");if(p&&!ph.value)ph.value=p;document.forms[0].addEventListener("submit",function(){localStorage.setItem("nb_phone",ph.value)})}catch(e){}</script>';
Layout::portalFoot();
