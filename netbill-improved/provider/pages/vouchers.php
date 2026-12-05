<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if ($act === 'generate') {
        $qty = (int)($_POST['qty'] ?? 0);
        $s = $db->prepare("SELECT * FROM internet_packages WHERE id=? AND tenant_id=?");   // package must belong to this provider
        $s->execute([(int)($_POST['package_id'] ?? 0), $tid]);
        $pkg = $s->fetch();
        if (!$pkg || $qty < 1 || $qty > 500) {
            flash('error', 'Choose one of your packages and a quantity between 1 and 500.');
        } else {
            $label = trim($_POST['label'] ?? '') ?: date('Ymd-His');
            $label = substr(preg_replace('/[^A-Za-z0-9 _.-]/', '', $label), 0, 60);
            $redeemBy = date('Y-m-d H:i:s', time() + (int)setting('voucher_shelf_life_days', 30) * 86400);
            $acc = new Access();
            $db->beginTransaction();
            try {
                for ($i = 0; $i < $qty; $i++) $acc->create($tid, $pkg, 'VOUCHER', null, null, null, $redeemBy, $label);
                $db->commit();
                Audit::log('vouchers_generated', 'package', $pkg['id'], ['qty' => $qty, 'batch' => $label]);
                flash('success', "$qty vouchers created in batch \"$label\".");
                redirect('provider/?page=vouchers&batch=' . urlencode($label));
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                flash('error', 'Could not generate vouchers.');
            }
        }
    } elseif ($act === 'revoke') {
        $db->prepare("UPDATE access_accounts SET status='REVOKED' WHERE id=? AND tenant_id=? AND source='VOUCHER' AND status IN ('READY','ACTIVE')")->execute([(int)$_POST['id'], $tid]);
        Audit::log('voucher_revoked', 'access', $_POST['id'] ?? null);
        flash('success', 'Voucher revoked. If it is online it will be disconnected within a minute.');
    }
    redirect('provider/?page=vouchers');
}

$batch = $_GET['batch'] ?? '';
$status = $_GET['status'] ?? '';
$sql = "SELECT a.*, p.name AS pkg, p.price FROM access_accounts a JOIN internet_packages p ON p.id=a.package_id WHERE a.tenant_id=? AND a.source='VOUCHER'";
$par = [$tid];
if ($batch !== '') { $sql .= " AND a.batch_label=?"; $par[] = $batch; }
if (in_array($status, ['READY', 'ACTIVE', 'EXPIRED', 'DEPLETED', 'REVOKED'], true)) { $sql .= " AND a.status=?"; $par[] = $status; }
$sql .= " ORDER BY a.id DESC LIMIT 500";
$st = $db->prepare($sql);
$st->execute($par);
$rows = $st->fetchAll();

if (isset($_GET['csv'])) Layout::csv('vouchers.csv', ['Code', 'Package', 'Price', 'Status', 'Batch', 'Redeem by'], array_map(function ($r) { return [$r['username'], $r['pkg'], $r['price'], $r['status'], $r['batch_label'], $r['redeem_by']]; }, $rows));

if (isset($_GET['print'])) {
    $noLayout = true;
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Vouchers</title><style>body{font-family:sans-serif}.g{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}'
       . '.v{border:1px dashed #333;padding:10px;text-align:center;break-inside:avoid}.v b{font-size:1.4rem;letter-spacing:.15em;display:block;margin:6px 0}</style></head><body onload="print()"><div class="g">';
    foreach ($rows as $r) if ($r['status'] === 'READY') echo '<div class="v">' . e($r['pkg']) . ' &middot; KES ' . e((int)$r['price']) . '<b>' . e($r['username']) . '</b><small>Valid until ' . e(date('d M Y', strtotime($r['redeem_by']))) . '</small></div>';
    echo '</div></body></html>';
    return;
}
$pk = $db->prepare("SELECT id, name, price FROM internet_packages WHERE tenant_id=? AND is_active=1 ORDER BY price");
$pk->execute([$tid]);
$packages = $pk->fetchAll();
?>
<div class="nbcard noprint"><h3>Generate vouchers</h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="generate">
<select class="nb-in" name="package_id"><?php foreach ($packages as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> - KES <?= (int)$p['price'] ?></option><?php endforeach; ?></select>
<input class="nb-in" type="number" name="qty" min="1" max="500" value="20" style="width:90px"><input class="nb-in" name="label" placeholder="Batch label (optional)">
<button class="nb-btn">Generate</button></form>
<p style="color:#64748b">Customers type the code on the WiFi login page. Unused vouchers stay valid for <?= (int)setting('voucher_shelf_life_days', 30) ?> days; the package clock starts on first login.</p></div>
<div class="nbcard"><form method="get" class="noprint"><input type="hidden" name="page" value="vouchers">
<input class="nb-in" name="batch" placeholder="Batch" value="<?= e($batch) ?>"><select class="nb-in" name="status"><option value="">Any status</option>
<?php foreach (['READY', 'ACTIVE', 'EXPIRED', 'DEPLETED', 'REVOKED'] as $x) echo '<option ' . ($status === $x ? 'selected' : '') . '>' . $x . '</option>'; ?></select>
<button class="nb-btn grey">Filter</button>
<a class="nb-btn" target="_blank" href="?page=vouchers&print=1&batch=<?= urlencode($batch) ?>">Print unused</a>
<a class="nb-btn" href="?page=vouchers&csv=1&batch=<?= urlencode($batch) ?>&status=<?= e($status) ?>">CSV</a></form>
<table class="nb"><tr><th>Code</th><th>Package</th><th>Status</th><th>Batch</th><th>Used by</th><th>Expires</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><b><?= e($r['username']) ?></b></td><td><?= e($r['pkg']) ?></td><td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
<td><?= e($r['batch_label']) ?></td><td><?= e($r['mac_address']) ?></td><td><?= e($r['expires_at'] ?: ('redeem by ' . substr($r['redeem_by'], 0, 10))) ?></td>
<td><?php if (in_array($r['status'], ['READY', 'ACTIVE'], true)): ?><form method="post" onsubmit="return confirm('Revoke this voucher?')"><?= csrf_field() ?><input type="hidden" name="act" value="revoke"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn red">Revoke</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div>
