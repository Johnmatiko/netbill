<?php
require __DIR__ . '/../config/app.php';
$tenant = Portal::tenant();
if (!$tenant) { http_response_code(404); Layout::portalHead('WiFi'); echo '<div class="c">This hotspot is not configured. Please contact the venue.</div>'; Layout::portalFoot(); exit; }
Portal::remember($tenant);

$recovered = null; $error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'recover') {
    csrf_check();
    if (!rate_limit('recover:' . client_ip(), RATE_LIMIT_RECOVER, 600)) {
        $error = 'Too many attempts. Please wait a few minutes.';
    } else {
        $phone = normalize_phone($_POST['phone'] ?? '');
        $rcpt = strtoupper(trim($_POST['receipt'] ?? ''));
        $s = db()->prepare("SELECT a.username, a.status FROM payments p JOIN access_accounts a ON a.payment_id=p.id
                            WHERE p.tenant_id=? AND p.phone=? AND p.mpesa_receipt_number=? AND p.status='COMPLETED'");
        $s->execute([$tenant['id'], $phone, $rcpt]);
        $recovered = $s->fetch();
        if (!$recovered) $error = 'No payment found for that phone number and M-Pesa code.';
    }
}

$s = db()->prepare("SELECT * FROM internet_packages WHERE tenant_id=? AND is_active=1 ORDER BY price");
$s->execute([$tenant['id']]);
$packages = $s->fetchAll();

function pkg_label(array $p) {
    $m = (int)$p['duration_minutes'];
    $t = $m >= 1440 ? round($m / 1440, 1) . ' day' . ($m >= 2880 ? 's' : '') : ($m >= 60 ? round($m / 60, 1) . ' hr' : $m . ' min');
    return $p['type'] === 'DATA' ? ($p['data_limit_mb'] >= 1024 ? round($p['data_limit_mb'] / 1024, 1) . ' GB' : $p['data_limit_mb'] . ' MB') . ' / ' . $t : $t;
}

Layout::portalHead('Buy WiFi', $tenant['business_name']);
if ($error) echo '<div class="err">' . e($error) . '</div>';
if ($recovered) {
    echo '<div class="c"><h2>Your access code</h2><div class="code">' . e($recovered['username']) . '</div><div class="m">Status: ' . e($recovered['status']) . '</div>';
    if ($recovered['status'] === 'ACTIVE' || $recovered['status'] === 'READY') echo hotspot_form($recovered['username']);
    echo '</div>';
}

echo '<h2>Choose a package</h2>';
foreach ($packages as $p) {
    echo '<a class="c pk" href="' . e(Portal::link('checkout.php', ['pkg' => $p['id']], $tenant)) . '"><div><b>' . e($p['name']) . '</b><div class="m">'
       . e(pkg_label($p)) . ' &middot; up to ' . e(round($p['speed_down_kbps'] / 1000, 1)) . ' Mbps</div></div><div class="pr">KES ' . e(number_format($p['price'])) . '</div></a>';
}
if (!$packages) echo '<div class="c">No packages available right now.</div>';

echo '<div class="c"><h2>Have a voucher or code?</h2>' . hotspot_form(null, true) . '</div>';

echo '<div class="c"><h2>Paid already?</h2><div class="m">Lost connection? Enter your phone and M-Pesa message code to get your access code back.</div>'
   . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="recover"><input type="hidden" name="t" value="' . e($tenant['slug'] ?: $tenant['id']) . '">'
   . '<input name="phone" inputmode="tel" placeholder="Phone 0712345678" required><input name="receipt" placeholder="M-Pesa code e.g. SLK1ABC2DE" required>'
   . '<button class="alt">Find my code</button></form></div>';
Layout::portalFoot();

function hotspot_form($code, $ask = false) {
    $login = Portal::loginUrl();
    if (!$login) {
        return $ask ? '<div class="m">Open this page from the WiFi login screen to sign in with a code.</div>'
                    : '<div class="m">Enter this code on the WiFi login page to connect.</div>';
    }
    $h = '<form method="post" action="' . e($login) . '">';
    $h .= $ask ? '<input name="username" placeholder="Enter code" autocapitalize="characters" required oninput="this.form.password.value=this.value">'
               : '<input type="hidden" name="username" value="' . e($code) . '">';
    $h .= '<input type="hidden" name="password" value="' . e($code ?? '') . '"><input type="hidden" name="dst" value="http://neverssl.com/"><button>Connect</button></form>';
    return $h;
}
