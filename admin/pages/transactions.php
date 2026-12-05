<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $s = $db->prepare("SELECT * FROM payments WHERE id=?");
    $s->execute([$id]);
    $p = $s->fetch();
    if ($p && ($_POST['act'] ?? '') === 'recheck' && $p['checkout_request_id']) {
        $q = (new Payment())->stkQuery($p['checkout_request_id']);
        if ($q['known'] && $q['code'] === 0) { (new Billing())->complete($id, $p['mpesa_receipt_number'], null); flash('success', 'Safaricom confirms payment. Access code issued.'); }
        else flash('error', 'Safaricom says: ' . ($q['known'] ? $q['desc'] : 'no final answer yet'));
    } elseif ($p && ($_POST['act'] ?? '') === 'force' && $p['status'] === 'REVIEW') {
        (new Billing())->complete($id, $p['mpesa_receipt_number'], null);
        Audit::log('payment_force_completed', 'payment', $id);
        flash('success', 'Payment approved and access issued.');
    }
    redirect('admin/?page=transactions');
}
$q = trim($_GET['q'] ?? ''); $st = $_GET['status'] ?? '';
$sql = "SELECT p.*, t.business_name FROM payments p JOIN tenants t ON t.id=p.tenant_id WHERE 1=1"; $par = [];
if ($q !== '') { $sql .= " AND (p.phone LIKE ? OR p.mpesa_receipt_number LIKE ? OR p.transaction_ref LIKE ?)"; array_push($par, "%$q%", "%$q%", "%$q%"); }
if (in_array($st, ['PENDING', 'COMPLETED', 'FAILED', 'CANCELLED', 'EXPIRED', 'REVIEW'], true)) { $sql .= " AND p.status=?"; $par[] = $st; }
$s = $db->prepare($sql . " ORDER BY p.id DESC LIMIT 300"); $s->execute($par);
?>
<div class="nbcard"><form method="get"><input type="hidden" name="page" value="transactions"><input class="nb-in" name="q" placeholder="Phone / M-Pesa code / ref" value="<?= e($q) ?>">
<select class="nb-in" name="status"><option value="">Any status</option><?php foreach (['COMPLETED', 'PENDING', 'FAILED', 'CANCELLED', 'EXPIRED', 'REVIEW'] as $x) echo '<option ' . ($st === $x ? 'selected' : '') . '>' . $x . '</option>'; ?></select><button class="nb-btn grey">Filter</button></form>
<table class="nb"><tr><th>Time</th><th>Provider</th><th>Phone</th><th>Amount</th><th>M-Pesa code</th><th>Status</th><th>Note</th><th></th></tr>
<?php foreach ($s as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['phone']) ?></td><td><?= money($r['amount']) ?></td><td><?= e($r['mpesa_receipt_number']) ?></td>
<td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td><td><small><?= e($r['result_desc']) ?></small></td>
<td><?php if (in_array($r['status'], ['PENDING', 'EXPIRED', 'FAILED'], true) && $r['checkout_request_id']): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="act" value="recheck"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn grey">Re-check</button></form><?php endif; ?>
<?php if ($r['status'] === 'REVIEW'): ?><form method="post" style="display:inline" onsubmit="return confirm('Approve this payment despite the mismatch?')"><?= csrf_field() ?><input type="hidden" name="act" value="force"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn">Approve</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div>
