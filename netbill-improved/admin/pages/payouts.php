<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $db->beginTransaction();
    $s = $db->prepare("SELECT * FROM payouts WHERE id=? AND status='REQUESTED' FOR UPDATE");
    $s->execute([$id]);
    $p = $s->fetch();
    if (!$p) { $db->rollBack(); flash('error', 'Payout already processed.'); }
    elseif (($_POST['act'] ?? '') === 'paid') {
        $ref = strtoupper(trim($_POST['mpesa_ref'] ?? ''));
        $ledger = new Ledger();
        if ($ref === '') { $db->rollBack(); flash('error', 'Enter the M-Pesa reference you used to send the money.'); }
        elseif ($ledger->providerBalance((int)$p['tenant_id']) + 0.001 < (float)$p['amount']) { $db->rollBack(); flash('error', 'Provider balance is lower than this payout.'); }
        else {
            $ledger->recordPayout((int)$p['tenant_id'], $id, (float)$p['amount']);
            $db->prepare("UPDATE payouts SET status='PAID', mpesa_ref=?, processed_at=NOW() WHERE id=?")->execute([$ref, $id]);
            $db->commit();
            Audit::log('payout_paid', 'payout', $id, ['ref' => $ref]);
            flash('success', 'Payout recorded.');
        }
    } else {
        $db->prepare("UPDATE payouts SET status='REJECTED', note=?, processed_at=NOW() WHERE id=?")->execute([substr(trim($_POST['note'] ?? ''), 0, 250), $id]);
        $db->commit();
        flash('success', 'Payout rejected.');
    }
    redirect('admin/?page=payouts');
}
$rows = $db->query("SELECT o.*, t.business_name FROM payouts o JOIN tenants t ON t.id=o.tenant_id ORDER BY FIELD(o.status,'REQUESTED','PAID','REJECTED'), o.id DESC LIMIT 200")->fetchAll();
?>
<div class="nbcard"><p style="color:#64748b">Send the money from your M-Pesa (B2C or manually), then record the M-Pesa reference here. The ledger is updated only when you press Paid.</p>
<table class="nb"><tr><th>Requested</th><th>Provider</th><th>Pay to</th><th>Amount</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['business_name']) ?></td><td><?= e($r['phone']) ?></td><td><?= money($r['amount']) ?></td><td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span> <?= e($r['mpesa_ref']) ?></td>
<td><?php if ($r['status'] === 'REQUESTED'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input class="nb-in" name="mpesa_ref" placeholder="M-Pesa ref" size="12">
<button class="nb-btn" name="act" value="paid">Paid</button><button class="nb-btn red" name="act" value="reject">Reject</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div>
