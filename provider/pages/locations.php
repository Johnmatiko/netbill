<?php if (!defined('NB_PAGE')) exit;
$db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['act'] ?? '') === 'add') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') flash('error', 'Name is required.');
        elseif (!Plans::canAdd($tid, 'locations')) flash('error', 'Location limit of your plan reached.');
        else { $db->prepare("INSERT INTO locations (tenant_id,name,address) VALUES (?,?,?)")->execute([$tid, $name, trim($_POST['address'] ?? '')]); flash('success', 'Location added.'); }
    } elseif (($_POST['act'] ?? '') === 'toggle') {
        $db->prepare("UPDATE locations SET is_active = 1 - is_active WHERE id=? AND tenant_id=?")->execute([(int)$_POST['id'], $tid]);
    }
    redirect('provider/?page=locations');
}
$rows = $db->prepare("SELECT * FROM locations WHERE tenant_id=? ORDER BY id");
$rows->execute([$tid]);
?>
<div class="nbcard"><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="add"><input class="nb-in" name="name" placeholder="Location name" required><input class="nb-in" name="address" placeholder="Address"><button class="nb-btn">Add</button></form>
<table class="nb"><tr><th>Name</th><th>Address</th><th>Active</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['address']) ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="nb-btn <?= $r['is_active'] ? '' : 'grey' ?>"><?= $r['is_active'] ? 'On' : 'Off' ?></button></form></td></tr><?php endforeach; ?></table></div>
