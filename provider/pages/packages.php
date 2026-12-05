<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if ($act === 'toggle') {
        $db->prepare("UPDATE internet_packages SET is_active = 1 - is_active WHERE id=? AND tenant_id=?")->execute([(int)$_POST['id'], $tid]);
        redirect('provider/?page=packages');
    }
    $d = [
        'name' => trim($_POST['name'] ?? ''), 'type' => ($_POST['type'] ?? '') === 'DATA' ? 'DATA' : 'TIME',
        'dur' => (int)($_POST['duration_minutes'] ?? 0), 'mb' => (int)($_POST['data_limit_mb'] ?? 0),
        'up' => (int)($_POST['speed_up_kbps'] ?? 0), 'down' => (int)($_POST['speed_down_kbps'] ?? 0), 'price' => (float)($_POST['price'] ?? 0),
    ];
    if ($d['name'] === '' || $d['dur'] < 1 || $d['up'] < 64 || $d['down'] < 64 || $d['price'] < 1 || ($d['type'] === 'DATA' && $d['mb'] < 1)) {
        flash('error', 'Check the form: name, duration, speeds (min 64 kbps) and a price of at least KES 1 are required; data packages need a data limit.');
    } else {
        $mb = $d['type'] === 'DATA' ? $d['mb'] : null;
        if ($act === 'add') {
            $db->prepare("INSERT INTO internet_packages (tenant_id,name,type,duration_minutes,data_limit_mb,speed_up_kbps,speed_down_kbps,price) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$tid, $d['name'], $d['type'], $d['dur'], $mb, $d['up'], $d['down'], $d['price']]);
            flash('success', 'Package added.');
        } elseif ($act === 'save') {
            $db->prepare("UPDATE internet_packages SET name=?,type=?,duration_minutes=?,data_limit_mb=?,speed_up_kbps=?,speed_down_kbps=?,price=? WHERE id=? AND tenant_id=?")
               ->execute([$d['name'], $d['type'], $d['dur'], $mb, $d['up'], $d['down'], $d['price'], (int)$_POST['id'], $tid]);
            flash('success', 'Package updated. Codes already sold keep their original terms.');
        }
        Audit::log('package_' . $act, 'package', $_POST['id'] ?? null);
    }
    redirect('provider/?page=packages');
}
$rows = $db->prepare("SELECT * FROM internet_packages WHERE tenant_id=? ORDER BY is_active DESC, price");
$rows->execute([$tid]);
function pkg_form($p, $act) { $f = 'pf' . ($p['id'] ?? 'new'); ?>
<td><form id="<?= $f ?>" method="post"><?= csrf_field() ?><input type="hidden" name="act" value="<?= $act ?>"><?php if ($p): ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><?php endif; ?></form>
<input form="<?= $f ?>" class="nb-in" name="name" placeholder="1 Hour" value="<?= e($p['name'] ?? '') ?>" size="12" required></td>
<td><select form="<?= $f ?>" class="nb-in" name="type"><option value="TIME">Time</option><option value="DATA" <?= ($p['type'] ?? '') === 'DATA' ? 'selected' : '' ?>>Data</option></select></td>
<td><input form="<?= $f ?>" class="nb-in" type="number" name="duration_minutes" value="<?= e($p['duration_minutes'] ?? 60) ?>" style="width:80px"></td>
<td><input form="<?= $f ?>" class="nb-in" type="number" name="data_limit_mb" value="<?= e($p['data_limit_mb'] ?? '') ?>" style="width:80px" placeholder="MB"></td>
<td><input form="<?= $f ?>" class="nb-in" type="number" name="speed_up_kbps" value="<?= e($p['speed_up_kbps'] ?? 2000) ?>" style="width:80px"></td>
<td><input form="<?= $f ?>" class="nb-in" type="number" name="speed_down_kbps" value="<?= e($p['speed_down_kbps'] ?? 5000) ?>" style="width:80px"></td>
<td><input form="<?= $f ?>" class="nb-in" type="number" name="price" value="<?= e($p ? (int)$p['price'] : '') ?>" style="width:80px" required></td>
<td><button form="<?= $f ?>" class="nb-btn"><?= $act === 'add' ? 'Add' : 'Save' ?></button></td>
<?php } ?>
<div class="nbcard"><p>Time packages: the clock starts at first login and the customer gets that many minutes. Data packages: the customer gets the data allowance, valid for the duration (minutes) shown. 1440 min = 1 day.</p>
<table class="nb"><tr><th>Name</th><th>Type</th><th>Minutes</th><th>Data MB</th><th>Up kbps</th><th>Down kbps</th><th>Price KES</th><th></th><th>Active</th></tr>
<tr><?php pkg_form(null, 'add'); ?><td></td></tr>
<?php foreach ($rows as $p): ?><tr><?php pkg_form($p, 'save'); ?><td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
<button class="nb-btn <?= $p['is_active'] ? '' : 'grey' ?>"><?= $p['is_active'] ? 'On' : 'Off' ?></button></form></td></tr><?php endforeach; ?></table></div>
