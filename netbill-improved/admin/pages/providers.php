<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['act'] ?? '';
    if ($id > 1) {
        if ($act === 'approve' || $act === 'reactivate') {
            $db->prepare("UPDATE tenants SET status='ACTIVE' WHERE id=?")->execute([$id]);
            if ($act === 'approve') Plans::startTrial($id);
            flash('success', 'Provider activated.');
        } elseif ($act === 'suspend') {
            $db->prepare("UPDATE tenants SET status='SUSPENDED' WHERE id=?")->execute([$id]);
            flash('success', 'Provider suspended. Their customers can no longer log in.');
        } elseif ($act === 'commission') {
            $raw = trim($_POST['rate'] ?? '');
            if ($raw === '') $rate = null;
            elseif (is_numeric($raw) && $raw >= 0 && $raw <= 100) $rate = (float)$raw;
            else { flash('error', 'Commission must be between 0 and 100.'); redirect('admin/?page=providers'); }
            $db->prepare("UPDATE tenants SET commission_rate=? WHERE id=?")->execute([$rate, $id]);
            flash('success', 'Commission updated (applies to future sales).');
        } elseif ($act === 'plan') {
            $plan = (int)$_POST['plan_id']; $months = max(1, min(24, (int)$_POST['months']));
            $db->beginTransaction();
            $db->prepare("UPDATE tenant_subscriptions SET status='CANCELLED' WHERE tenant_id=? AND status='ACTIVE'")->execute([$id]);
            $db->prepare("INSERT INTO tenant_subscriptions (tenant_id, plan_id, status, start_date, end_date) VALUES (?,?,'ACTIVE',CURDATE(),DATE_ADD(CURDATE(), INTERVAL ? MONTH))")->execute([$id, $plan, $months]);
            $db->commit();
            flash('success', 'Subscription set.');
        }
        Audit::log('admin_provider_' . $act, 'tenant', $id);
    }
    redirect('admin/?page=providers');
}
$rows = $db->query("SELECT t.*, (SELECT p.name FROM tenant_subscriptions s JOIN subscription_plans p ON p.id=s.plan_id WHERE s.tenant_id=t.id AND s.status='ACTIVE' ORDER BY s.end_date DESC LIMIT 1) AS plan,
  (SELECT MAX(s.end_date) FROM tenant_subscriptions s WHERE s.tenant_id=t.id AND s.status='ACTIVE') AS plan_end,
  (SELECT COALESCE(SUM(amount),0) FROM payments x WHERE x.tenant_id=t.id AND x.status='COMPLETED') AS sales FROM tenants t WHERE t.id<>1 ORDER BY FIELD(t.status,'PENDING_VERIFICATION','ACTIVE','SUSPENDED'), t.id DESC")->fetchAll();
$plans = $db->query("SELECT id, name FROM subscription_plans WHERE is_active=1")->fetchAll();
?>
<div class="nbcard"><table class="nb"><tr><th>Business</th><th>Contact</th><th>Status</th><th>Plan</th><th>Sales</th><th>Commission %</th><th>Actions</th></tr>
<?php foreach ($rows as $r): ?><tr><td><b><?= e($r['business_name']) ?></b><br><small><?= e($r['slug']) ?> (id <?= (int)$r['id'] ?>)</small></td><td><?= e($r['owner_name']) ?><br><small><?= e($r['email']) ?> / <?= e($r['phone']) ?></small></td>
<td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td><td><?= e($r['plan'] ?: 'none') ?><br><small><?= e($r['plan_end']) ?></small></td><td><?= money($r['sales']) ?></td>
<td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="commission"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input class="nb-in" name="rate" style="width:60px" placeholder="default" value="<?= e($r['commission_rate']) ?>"><button class="nb-btn grey">Set</button></form></td>
<td><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
<?php if ($r['status'] === 'PENDING_VERIFICATION'): ?><button class="nb-btn" name="act" value="approve">Approve</button><?php elseif ($r['status'] === 'ACTIVE'): ?><button class="nb-btn red" name="act" value="suspend" onclick="return confirm('Suspend this provider?')">Suspend</button><?php else: ?><button class="nb-btn" name="act" value="reactivate">Reactivate</button><?php endif; ?></form>
<form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="act" value="plan"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select class="nb-in" name="plan_id"><?php foreach ($plans as $p) echo '<option value="' . (int)$p['id'] . '">' . e($p['name']) . '</option>'; ?></select><input class="nb-in" type="number" name="months" value="1" min="1" max="24" style="width:55px"><button class="nb-btn grey">Set plan</button></form></td></tr><?php endforeach; ?></table></div>
