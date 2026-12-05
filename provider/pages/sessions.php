<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = $db->prepare("SELECT s.* FROM network_sessions s WHERE s.id=? AND s.tenant_id=?");   // tenant-scoped
    $s->execute([(int)$_POST['id'], $tid]);
    if ($r = $s->fetch()) {
        try { Routers::kick($tid, $r['nas_ip'], $r['username']); flash('success', 'User disconnected.'); }
        catch (Throwable $e) { flash('error', 'Could not reach the router: ' . $e->getMessage()); }
        $db->prepare("UPDATE network_sessions SET session_status='CLOSED', end_time=NOW() WHERE id=?")->execute([$r['id']]);
        Audit::log('session_kicked', 'session', $r['id']);
    }
    redirect('provider/?page=sessions');
}
$rows = $db->prepare("SELECT s.*, a.phone, p.name AS pkg, a.expires_at FROM network_sessions s JOIN access_accounts a ON a.id=s.account_id JOIN internet_packages p ON p.id=a.package_id
                      WHERE s.tenant_id=? AND s.session_status='ACTIVE' AND s.last_update > NOW() - INTERVAL 10 MINUTE ORDER BY s.start_time DESC LIMIT 300");
$rows->execute([$tid]);
?>
<div class="nbcard"><table class="nb"><tr><th>Code</th><th>Phone</th><th>Package</th><th>IP / MAC</th><th>Since</th><th>Used</th><th>Expires</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['username']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($r['pkg']) ?></td><td><?= e($r['ip_address'] . ' / ' . $r['mac_address']) ?></td>
<td><?= e($r['start_time']) ?></td><td><?= e(round(($r['input_octets'] + $r['output_octets']) / 1048576, 1)) ?> MB</td><td><?= e($r['expires_at']) ?></td>
<td><form method="post" onsubmit="return confirm('Disconnect this user?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn red">Disconnect</button></form></td></tr><?php endforeach; ?></table></div>
