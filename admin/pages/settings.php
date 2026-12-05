<?php if (!defined('NB_PAGE')) exit;
$db = db();
$rules = [
 'commission_rate_percent' => [0, 100], 'min_payout_kes' => [1, 1000000], 'voucher_shelf_life_days' => [1, 3650],
 'payment_pending_ttl_minutes' => [3, 120], 'mac_lock' => [0, 1], 'trial_days' => [0, 365],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bad = false;
    foreach ($rules as $k => [$lo, $hi]) {
        $v = $_POST[$k] ?? '';
        if (!is_numeric($v) || $v < $lo || $v > $hi) { flash('error', "$k must be between $lo and $hi."); $bad = true; }
    }
    if (!$bad) {
        foreach ($rules as $k => $_) $db->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key=?")->execute([(string)(0 + $_POST[$k]), $k]);
        Audit::log('settings_updated', 'settings', null);
        flash('success', 'Settings saved.');
    }
    redirect('admin/?page=settings');
}
$rows = $db->query("SELECT * FROM system_settings")->fetchAll();
?>
<div class="nbcard"><form method="post"><?= csrf_field() ?><table class="nb"><?php foreach ($rows as $r) if (isset($rules[$r['setting_key']])): ?>
<tr><td><code><?= e($r['setting_key']) ?></code><br><small><?= e($r['description']) ?></small></td><td><input class="nb-in" name="<?= e($r['setting_key']) ?>" value="<?= e($r['setting_value']) ?>"></td></tr><?php endif; ?></table>
<button class="nb-btn">Save</button></form>
<p style="color:#64748b">M-Pesa and RADIUS credentials live in <code>config/.env</code>, not in the database.</p></div>
