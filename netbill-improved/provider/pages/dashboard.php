<?php if (!defined('NB_PAGE')) exit;
$db = db();
$q = function ($sql, $p = []) use ($db) { $s = $db->prepare($sql); $s->execute($p); return $s->fetchColumn(); };
$today = $q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE tenant_id=? AND status='COMPLETED' AND DATE(paid_at)=CURDATE()", [$tid]);
$week = $q("SELECT COALESCE(SUM(amount),0) FROM payments WHERE tenant_id=? AND status='COMPLETED' AND paid_at >= NOW() - INTERVAL 7 DAY", [$tid]);
$online = $q("SELECT COUNT(*) FROM network_sessions WHERE tenant_id=? AND session_status='ACTIVE' AND last_update > NOW() - INTERVAL 5 MINUTE", [$tid]);
$unused = $q("SELECT COUNT(*) FROM access_accounts WHERE tenant_id=? AND source='VOUCHER' AND status='READY'", [$tid]);
$balance = (new Ledger())->providerBalance($tid);
$routersDown = $q("SELECT COUNT(*) FROM routers WHERE tenant_id=? AND status='OFFLINE'", [$tid]);
$recent = $db->prepare("SELECT p.*, k.name AS pkg FROM payments p LEFT JOIN internet_packages k ON k.id=p.package_id WHERE p.tenant_id=? ORDER BY p.id DESC LIMIT 10");
$recent->execute([$tid]);
?>
<div class="nbstats">
 <div class="nbcard nbstat"><b><?= money($today) ?></b><span>Sales today</span></div>
 <div class="nbcard nbstat"><b><?= money($week) ?></b><span>Last 7 days</span></div>
 <div class="nbcard nbstat"><b><?= (int)$online ?></b><span>Online now</span></div>
 <div class="nbcard nbstat"><b><?= (int)$unused ?></b><span>Unused vouchers</span></div>
 <?php if ($isOwner): ?><div class="nbcard nbstat"><b><?= money($balance) ?></b><span>Available for payout</span></div><?php endif; ?>
</div>
<?php if ($routersDown): ?><div class="alert alert-error"><?= (int)$routersDown ?> router(s) were unreachable at the last check. Open Routers and press Test.</div><?php endif; ?>
<div class="nbcard"><h3>Recent payments</h3><table class="nb"><tr><th>Time</th><th>Phone</th><th>Package</th><th>Amount</th><th>Status</th></tr>
<?php foreach ($recent as $r): ?><tr><td><?= e($r['created_at']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($r['pkg']) ?></td><td><?= money($r['amount']) ?></td><td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td></tr><?php endforeach; ?></table></div>
