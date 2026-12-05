<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if ($act === 'add') {
        $ip = trim($_POST['ip_address'] ?? '');
        $port = (int)($_POST['api_port'] ?? 8728);
        $name = trim($_POST['name'] ?? '');
        $user = trim($_POST['username'] ?? '');
        $pass = (string)($_POST['password'] ?? '');
        if ($name === '' || $user === '' || $pass === '' || !preg_match('/^[A-Za-z0-9.\-]{3,100}$/', $ip) || $port < 1 || $port > 65535) {
            flash('error', 'Fill in name, address (IP or hostname), API port, username and password.');
        } elseif (!Plans::canAdd($tid, 'routers')) {
            flash('error', 'Your plan\'s router limit is reached. Ask the platform admin to upgrade you.');
        } else {
            $host = trim($_POST['hotspot_host'] ?? '');
            $db->prepare("INSERT INTO routers (tenant_id,name,ip_address,api_port,username,password_enc,nas_identifier,hotspot_host) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$tid, $name, $ip, $port, $user, Security::encrypt($pass), trim($_POST['nas_identifier'] ?? '') ?: $ip, $host ?: null]);
            Audit::log('router_added', 'router', $db->lastInsertId());
            flash('success', 'Router added. Press Test to check the connection.');
        }
    } elseif ($act === 'test') {
        [$ok, $msg] = Routers::test($tid, (int)$_POST['id']);
        flash($ok ? 'success' : 'error', $msg);
    } elseif ($act === 'delete') {
        $db->prepare("DELETE FROM routers WHERE id=? AND tenant_id=?")->execute([(int)$_POST['id'], $tid]);
        Audit::log('router_deleted', 'router', $_POST['id'] ?? null);
        flash('success', 'Router removed.');
    }
    redirect('provider/?page=routers');
}
$rows = $db->prepare("SELECT * FROM routers WHERE tenant_id=? ORDER BY id");
$rows->execute([$tid]);
?>
<div class="nbcard"><h3>Add MikroTik router</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="add">
<input class="nb-in" name="name" placeholder="Name (e.g. Main hotspot)" required><input class="nb-in" name="ip_address" placeholder="API address (IP/host)" required>
<input class="nb-in" type="number" name="api_port" value="8728" style="width:90px"><input class="nb-in" name="username" placeholder="API user" required>
<input class="nb-in" type="password" name="password" placeholder="API password" required autocomplete="new-password">
<input class="nb-in" name="hotspot_host" placeholder="Hotspot login host (e.g. 192.168.88.1 or login.wifi)"><input class="nb-in" name="nas_identifier" placeholder="RADIUS NAS IP (optional)">
<button class="nb-btn">Add</button></form>
<p style="color:#64748b">Create a dedicated API user on the router with only the rights it needs (read, test, api). The password is stored encrypted. Use the router's WireGuard/VPN address as API address - never expose port 8728 to the internet.</p></div>
<div class="nbcard"><table class="nb"><tr><th>Name</th><th>Address</th><th>Hotspot host</th><th>Status</th><th>Checked</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['ip_address'] . ':' . $r['api_port']) ?></td><td><?= e($r['hotspot_host']) ?></td>
<td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td><td><?= e($r['last_checked']) ?></td>
<td><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="act" value="test"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn">Test</button></form>
<form method="post" style="display:inline" onsubmit="return confirm('Remove this router?')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn red">Delete</button></form></td></tr><?php endforeach; ?></table></div>
