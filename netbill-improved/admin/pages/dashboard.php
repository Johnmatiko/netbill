<?php if (!defined('NB_PAGE')) exit;
$db = db();
$v = function ($sql) use ($db) { return $db->query($sql)->fetchColumn(); };
$gross = $v("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='COMPLETED' AND paid_at >= NOW() - INTERVAL 30 DAY");
$commission = -1 * (float)$v("SELECT COALESCE(SUM(balance),0) FROM ledger_accounts WHERE account_code=" . Ledger::COMMISSION);
$owed = -1 * (float)$v("SELECT COALESCE(SUM(balance),0) FROM ledger_accounts WHERE account_code=" . Ledger::PAYABLE);
$cash = (float)$v("SELECT COALESCE(SUM(balance),0) FROM ledger_accounts WHERE account_code=" . Ledger::CASH);
?>
<div class="nbstats">
<div class="nbcard nbstat"><b><?= money($gross) ?></b><span>Gross sales (30 days)</span></div>
<div class="nbcard nbstat"><b><?= money($commission) ?></b><span>Commission earned (all time)</span></div>
<div class="nbcard nbstat"><b><?= money($owed) ?></b><span>Owed to providers</span></div>
<div class="nbcard nbstat"><b><?= money($cash) ?></b><span>Platform cash (ledger)</span></div>
<div class="nbcard nbstat"><b><?= (int)$v("SELECT COUNT(*) FROM tenants WHERE status='PENDING_VERIFICATION'") ?></b><span>Providers awaiting approval</span></div>
<div class="nbcard nbstat"><b><?= (int)$v("SELECT COUNT(*) FROM payouts WHERE status='REQUESTED'") ?></b><span>Payout requests</span></div>
<div class="nbcard nbstat"><b><?= (int)$v("SELECT COUNT(*) FROM payments WHERE status='REVIEW'") ?></b><span>Payments needing review</span></div>
<div class="nbcard nbstat"><b><?= (int)$v("SELECT COUNT(*) FROM network_sessions WHERE session_status='ACTIVE' AND last_update > NOW() - INTERVAL 5 MINUTE") ?></b><span>Users online</span></div>
</div>
