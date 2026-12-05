<?php if (!defined('NB_PAGE')) exit;
$db = db();
$s = $db->prepare("SELECT DATE(paid_at) d, SUM(amount) s, COUNT(*) n FROM payments WHERE tenant_id=? AND status='COMPLETED' AND paid_at >= CURDATE() - INTERVAL 29 DAY GROUP BY DATE(paid_at) ORDER BY d");
$s->execute([$tid]);
$days = [];
foreach ($s as $r) $days[$r['d']] = $r;
$max = max(array_merge([1.0], array_values(array_map(function ($r) { return (float)$r['s']; }, $days))));
$bp = $db->prepare("SELECT k.name, COUNT(*) n, SUM(p.amount) s FROM payments p JOIN internet_packages k ON k.id=p.package_id WHERE p.tenant_id=? AND p.status='COMPLETED' AND p.paid_at >= CURDATE() - INTERVAL 29 DAY GROUP BY k.id ORDER BY s DESC");
$bp->execute([$tid]);
$hr = $db->prepare("SELECT HOUR(paid_at) h, COUNT(*) n FROM payments WHERE tenant_id=? AND status='COMPLETED' AND paid_at >= CURDATE() - INTERVAL 29 DAY GROUP BY h ORDER BY n DESC LIMIT 3");
$hr->execute([$tid]);
$peak = array_map(function ($r) { return sprintf('%02d:00', $r['h']); }, $hr->fetchAll());
$sum = array_sum(array_map(function ($r) { return $r['s']; }, $days));
?>
<div class="nbcard"><h3>Last 30 days: <?= money($sum) ?></h3><?php if ($peak) echo '<p>Busiest hours: ' . e(implode(', ', $peak)) . '</p>'; ?>
<?php foreach ($days as $d => $r): ?><div style="display:flex;align-items:center;gap:8px;margin:3px 0"><span style="width:80px;font-size:.8rem"><?= e(substr($d, 5)) ?></span>
<div style="background:#2563eb;height:14px;border-radius:4px;width:<?= max(1, round($r['s'] / $max * 100)) ?>%"></div><span style="font-size:.8rem"><?= money($r['s']) ?> (<?= (int)$r['n'] ?>)</span></div><?php endforeach; ?>
<?php if (!$days) echo '<p>No sales yet.</p>'; ?></div>
<div class="nbcard"><h3>By package</h3><table class="nb"><tr><th>Package</th><th>Sold</th><th>Revenue</th></tr>
<?php foreach ($bp as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= (int)$r['n'] ?></td><td><?= money($r['s']) ?></td></tr><?php endforeach; ?></table></div>