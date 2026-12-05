<?php
require __DIR__ . '/config/app.php';
if (!empty($_SESSION['logged_in'])) redirect(($_SESSION['role'] ?? '') === 'SuperAdmin' ? 'admin/' : 'provider/');
$error = !empty($_GET['timeout']) ? 'Your session expired. Please sign in again.' : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $r = Auth::login(trim($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
    if ($r['success']) redirect($r['redirect']);
    $error = $r['message'];
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in - <?= e(APP_NAME) ?></title>
<style>body{font-family:system-ui,sans-serif;background:#0f172a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}
form{background:#fff;padding:28px;border-radius:14px;width:340px;max-width:92vw}input{width:100%;padding:12px;margin:6px 0 14px;border:1px solid #cbd5e1;border-radius:8px;box-sizing:border-box}
button{width:100%;padding:12px;background:#2563eb;color:#fff;border:0;border-radius:8px;font-size:1rem;cursor:pointer}.e{background:#fee2e2;color:#991b1b;padding:10px;border-radius:8px;margin-bottom:12px}a{color:#2563eb}</style></head>
<body><form method="post"><h2 style="margin-top:0"><?= e(APP_NAME) ?></h2><?php if ($error) echo '<div class="e">' . e($error) . '</div>'; ?>
<?= csrf_field() ?><label>Email</label><input type="email" name="email" required autofocus><label>Password</label><input type="password" name="password" required>
<button>Sign in</button><p style="text-align:center"><a href="register.php">Become a provider</a></p></form></body></html>
