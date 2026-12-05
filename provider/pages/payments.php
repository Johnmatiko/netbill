<?php if (!defined('NB_PAGE')) exit;
$db = db();
$ledger = new Ledger();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isOwner && ($_POST['act'] ?? '') === 'payout') {
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $phone = normalize_phone($_POST['phone'] ?? '');
    $min = (float)setting('min_payout_kes', 500);
    $db->beginTransaction();
    $db->prepare("SELECT id FROM tenants WHERE id=? FOR UPDATE")->execute([$tid]);           // serialise payout requests per provider
    $pending = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payouts WHERE tenant_id=? AND status='REQUESTED'");
    $pending->execute([$tid]);
    $available = $ledger->providerBalance($tid) - (float)$pending->fetchColumn();
    if (!$phone) { $db->rollBack(); flash('error', 'Enter a valid M-Pesa number to receive the payout.'); }
    elseif ($amount < $min || $amount > $available) { $db->rollBack(); flash('error', 'Amount must be between ' . money($min) . ' and ' . money($available) . '.'); }
    else {
        $db->prepare("INSERT INTO payouts (tenant_id, amount, phone) VALUES (?,?,?)")->execute([$tid, $amount, $phone]);
        $db->commit();
        Audit::log('payout_requested', 'payout', $db->lastInsertId(), ['amount' => $amount]);
        flash('success', 'Payout requested. It will be paid to ' . $phone . ' after review.');
    }
    redirect('provider/?page=payments');
}

$from = preg_match('/^\d{4}-\d\d-\d\d$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-30 days'));
$to = preg_match('/^\d{4}-\d\d-\d\d$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$status = $_GET['status'] ?? '';
$sql = "SELECT p.*, k.name AS pkg FROM payments p LEFT JOIN internet_packages k ON k.id=p.package_id WHERE p.tenant_id=? AND DATE(p.created_at) BETWEEN ? AND ?";
$par = [$tid, $from, $to];
if (in_array($status, ['PENDING', 'COMPLETED', 'FAILED', 'CANCELLED', 'EXPIRED', 'REVIEW'], true)) { $sql .= " AND p.status=?"; $par[] = $status; }
if (($q = trim($_GET['q'] ?? '')) !== '') { $sql .= " AND (p.phone LIKE ? OR p.mpesa_receipt_number LIKE ?)"; $par[] = "%$q%"; $par[] = "%$q%"; }
$sql .= " ORDER BY p.id DESC LIMIT 1000";
$st = $db->prepare($sql);
$st->execute($par);
$rows = $st->fetchAll();
if (isset($_GET['csv'])) Layout::csv('payments.csv', ['Time', 'Phone', 'Package', 'Amount', 'M-Pesa code', 'Status'], array_map(function ($r) { return [$r['created_at'], $r['phone'], $r['pkg'], $r['amount'], $r['mpesa_receipt_number'], $r['status']]; }, $rows));
$total = array_sum(array_map(function ($r) { return $r['status'] === 'COMPLETED' ? $r['amount'] : 0; }, $rows));
$balance = $ledger->providerBalance($tid);
$po = $db->prepare("SELECT * FROM payouts WHERE tenant_id=? ORDER BY id DESC LIMIT 10");
$po->execute([$tid]);
?>
<?php if ($isOwner): ?><div class="nbcard"><h3>Your balance: <?= money($balance) ?></h3><p style="color:#64748b">Sales minus the platform commission (<?= e(Ledger::commissionRate($tid)) ?>%). Minimum payout <?= money(setting('min_payout_kes', 500)) ?>.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="payout"><input class="nb-in" type="number" step="1" name="amount" placeholder="Amount" required>
<input class="nb-in" name="phone" placeholder="M-Pesa number" required><button class="nb-btn">Request payout</button></form>
<?php if ($po->rowCount() || true): ?><table class="nb" style="margin-top:12px"><tr><th>Requested</th><th>Amount</th><th>Status</th><th>M-Pesa ref</th></tr>
<?php foreach ($po as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= money($r['amount']) ?></td><td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td><td><?= e($r['mpesa_ref']) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div><?php endif; ?>
<div class="nbcard"><form method="get"><input type="hidden" name="page" value="payments">
<input class="nb-in" type="date" name="from" value="<?= e($from) ?>"><input class="nb-in" type="date" name="to" value="<?= e($to) ?>"><select class="nb-in" name="status"><option value="">Any status</option>
<?php foreach (['COMPLETED', 'PENDING', 'FAILED', 'CANCELLED', 'EXPIRED', 'REVIEW'] as $x) echo '<option ' . ($status === $x ? 'selected' : '') . '>' . $x . '</option>'; ?></select>
<input class="nb-in" name="q" placeholder="Phone or M-Pesa code" value="<?= e($q) ?>"><button class="nb-btn grey">Filter</button>
<a class="nb-btn" href="?<?= e(http_build_query(array_merge($_GET, ['csv' => 1]))) ?>">CSV</a></form>
<p><b>Completed in range: <?= money($total) ?></b></p>
<table class="nb"><tr><th>Time</th><th>Phone</th><th>Package</th><th>Amount</th><th>M-Pesa code</th><th>Status</th><th>Note</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($r['pkg']) ?></td><td><?= money($r['amount']) ?></td><td><?= e($r['mpesa_receipt_number']) ?></td>
<td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td><td><?= e($r['status'] === 'COMPLETED' ? '' : $r['result_desc']) ?></td></tr><?php endforeach; ?></table></div>
