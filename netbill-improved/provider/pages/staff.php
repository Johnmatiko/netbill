<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    if ($act === 'add') {
        $email = trim($_POST['email'] ?? ''); $pw = (string)($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 10) flash('error', 'Valid email and a password of 10+ characters required.');
        elseif (!Plans::canAdd($tid, 'staff')) flash('error', 'Staff limit of your plan reached.');
        else {
            try {
                $db->prepare("INSERT INTO tenant_users (tenant_id, role, email, password_hash) VALUES (?,'Staff',?,?)")->execute([$tid, $email, password_hash($pw, PASSWORD_ARGON2ID)]);
                Audit::log('staff_added', 'user', $db->lastInsertId());
                flash('success', 'Staff member added. Share the password with them securely.');
            } catch (PDOException $e) { flash('error', 'That email is already in use.'); }
        }
    } elseif ($act === 'toggle') {
        $db->prepare("UPDATE tenant_users SET is_active = 1 - is_active WHERE id=? AND tenant_id=? AND role='Staff'")->execute([(int)$_POST['id'], $tid]);
    }
    redirect('provider/?page=staff');
}
$rows = $db->prepare("SELECT * FROM tenant_users WHERE tenant_id=? ORDER BY role, id");
$rows->execute([$tid]);
?>
<div class="nbcard"><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="add"><input class="nb-in" type="email" name="email" placeholder="Email" required>
<input class="nb-in" type="password" name="password" placeholder="Password (10+)" required autocomplete="new-password"><button class="nb-btn">Add staff</button></form>
<p style="color:#64748b">Staff can sell vouchers, see sessions, customers and payments. They cannot change packages, routers, staff or request payouts.</p>
<table class="nb"><tr><th>Email</th><th>Role</th><th>Last login</th><th>Active</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['email']) ?></td><td><?= e($r['role']) ?></td><td><?= e($r['last_login_at']) ?></td><td><?php if ($r['role'] === 'Staff'): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn <?= $r['is_active'] ? '' : 'grey' ?>"><?= $r['is_active'] ? 'On' : 'Off' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div>
