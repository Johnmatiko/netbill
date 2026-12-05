<?php if (!defined('NB_PAGE')) exit;
$q = trim($_GET['q'] ?? '');
$sql = "SELECT c.phone, c.created_at, COUNT(p.id) AS n, COALESCE(SUM(p.amount),0) AS spent, MAX(p.paid_at) AS last_paid
        FROM customers c LEFT JOIN payments p ON p.tenant_id=c.tenant_id AND p.phone=c.phone AND p.status='COMPLETED' WHERE c.tenant_id=?";
$par = [$tid];
if ($q !== '') { $sql .= " AND c.phone LIKE ?"; $par[] = '%' . preg_replace('/\D/', '', $q) . '%'; }
$sql .= " GROUP BY c.id ORDER BY last_paid DESC LIMIT 300";
$s = db()->prepare($sql);
$s->execute($par);
?>
<div class="nbcard"><form method="get"><input type="hidden" name="page" value="customers"><input class="nb-in" name="q" placeholder="Search phone" value="<?= e($q) ?>"><button class="nb-btn grey">Search</button></form>
<table class="nb"><tr><th>Phone</th><th>Purchases</th><th>Total spent</th><th>Last purchase</th><th>Since</th></tr>
<?php foreach ($s as $r): ?><tr><td><?= e($r['phone']) ?></td><td><?= (int)$r['n'] ?></td><td><?= money($r['spent']) ?></td><td><?= e($r['last_paid']) ?></td><td><?= e(substr($r['created_at'], 0, 10)) ?></td></tr><?php endforeach; ?></table></div>
