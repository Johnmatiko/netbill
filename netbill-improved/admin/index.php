<?php
define('NB_PAGE', true);
require __DIR__ . '/../config/app.php';
Auth::requirePlatformAdmin();

$menu = ['dashboard' => 'Dashboard', 'providers' => 'Providers', 'transactions' => 'Transactions', 'payouts' => 'Payouts', 'ledger' => 'Ledger', 'settings' => 'Settings'];
$page = $_GET['page'] ?? 'dashboard';
if (!isset($menu[$page])) $page = 'dashboard';
if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();

ob_start();
require __DIR__ . '/pages/' . $page . '.php';
$body = ob_get_clean();
Layout::adminHead($menu[$page], $menu, $page, 'admin');
echo $body;
Layout::adminFoot();
