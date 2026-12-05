<?php if (!defined('NB_PAGE')) exit;
$db = db();
$tb = $db->query("SELECT COALESCE(SUM(debit),0) d, COALESCE(SUM(credit),0) c FROM ledger_entries")->fetch();
$bal = abs($tb['d'] - $tb['c']) < 0.01;
$acc = $db->query("SELECT a.*, t.business_name FROM ledger_accounts a LEFT JOIN tenants t ON t.id=a.tenant_id ORDER BY a.account_code, a.tenant_id")->fetchAll();
$ent = $db->query("SELECT e.*, a.account_code, a.tenant_id FROM ledger_entries e JOIN ledger_accounts a ON a.id=e.account_id ORDER BY e.id DESC LIMIT 100")->fetchAll();
?>
<div class="alert <?= $bal ? 'alert-success' : 'alert-error' ?>">Trial balance: debits <?= money($tb['d']) ?> / credits <?= money($tb['c']) ?> - <?= $bal ? 'balanced' : 'OUT OF BALANCE, investigate' ?></div>
<div class="nbcard"><h3>Accounts</h3><table class="nb"><tr><th>Code</th><th>Name</th><th>Owner</th><th>Balance (Dr - Cr)</th></tr>
<?php foreach ($acc as $a): ?><tr><td><?= (int)$a['account_code'] ?></td><td><?= e($a['account_name']) ?></td><td><?= $a['tenant_id'] ? e($a['business_name']) : 'Platform' ?></td><td><?= money($a['balance']) ?></td></tr><?php endforeach; ?></table></div>
<div class="nbcard"><h3>Latest entries</h3><table class="nb"><tr><th>Time</th><th>Ref</th><th>Account</th><th>Debit</th><th>Credit</th><th>Description</th></tr>
<?php foreach ($ent as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['transaction_ref']) ?></td><td><?= (int)$r['account_code'] ?>/<?= (int)$r['tenant_id'] ?></td><td><?= $r['debit'] > 0 ? money($r['debit']) : '' ?></td><td><?= $r['credit'] > 0 ? money($r['credit']) : '' ?></td><td><?= e($r['description']) ?></td></tr><?php endforeach; ?></table></div>
