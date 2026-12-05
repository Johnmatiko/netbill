<?php
require __DIR__ . '/config/app.php';
$error = null; $done = false; $v = ['business_name' => '', 'owner_name' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = trim($_POST[$k] ?? '');
    $pw = (string)($_POST['password'] ?? '');
    $phone = normalize_phone($v['phone']);
    if (!rate_limit('reg:' . client_ip(), RATE_LIMIT_REGISTER, 3600)) $error = 'Too many sign-ups from this network. Try later.';
    elseif ($v['business_name'] === '' || $v['owner_name'] === '') $error = 'Business and owner name are required.';
    elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
    elseif (!$phone) $error = 'Enter a valid Kenyan phone number.';
    elseif (strlen($pw) < 10) $error = 'Password must be at least 10 characters.';
    else {
        $db = db();
        try {
            $db->beginTransaction();
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($v['business_name'])), '-');
            $slug = substr($slug ?: 'wifi', 0, 40) . '-' . bin2hex(random_bytes(2));
            $db->prepare("INSERT INTO tenants (uuid, slug, business_name, owner_name, email, phone, status) VALUES (?,?,?,?,?,?,'PENDING_VERIFICATION')")
               ->execute([bin2hex(random_bytes(16)), $slug, $v['business_name'], $v['owner_name'], $v['email'], $phone]);
            $tid = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO tenant_users (tenant_id, role, email, password_hash) VALUES (?,'ProviderOwner',?,?)")
               ->execute([$tid, $v['email'], password_hash($pw, PASSWORD_ARGON2ID)]);
            $db->commit();
            Audit::log('register', 'tenant', $tid, [], $tid, null);
            $done = true;
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = $e->getCode() === '23000' ? 'That email is already registered.' : 'Could not create the account. Please try again.';
        }
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Register - <?= e(APP_NAME) ?></title>
<style>body{font-family:system-ui,sans-serif;background:#0f172a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:16px;box-sizing:border-box}
form,.box{background:#fff;padding:28px;border-radius:14px;width:380px;max-width:100%;box-sizing:border-box}input{width:100%;padding:12px;margin:4px 0 12px;border:1px solid #cbd5e1;border-radius:8px;box-sizing:border-box}
button{width:100%;padding:12px;background:#2563eb;color:#fff;border:0;border-radius:8px;font-size:1rem;cursor:pointer}.e{background:#fee2e2;color:#991b1b;padding:10px;border-radius:8px;margin-bottom:12px}a{color:#2563eb}</style></head><body>
<?php if ($done): ?><div class="box"><h2>Thanks!</h2><p>Your account was created and is awaiting approval. You will be able to sign in once it is approved.</p><a href="login.php">Back to sign in</a></div>
<?php else: ?><form method="post"><h2 style="margin-top:0">Become a provider</h2><?php if ($error) echo '<div class="e">' . e($error) . '</div>'; ?><?= csrf_field() ?>
<label>Business name</label><input name="business_name" required value="<?= e($v['business_name']) ?>"><label>Your name</label><input name="owner_name" required value="<?= e($v['owner_name']) ?>">
<label>Email</label><input type="email" name="email" required value="<?= e($v['email']) ?>"><label>Phone (M-Pesa)</label><input name="phone" required value="<?= e($v['phone']) ?>">
<label>Password (10+ characters)</label><input type="password" name="password" required><button>Create account</button><p style="text-align:center"><a href="login.php">Already registered?</a></p></form><?php endif; ?></body></html>
