<?php
define('NB_PAGE', true);
require __DIR__ . '/../config/app.php';
Auth::requireProvider();
$tid = Auth::tenantId();
$isOwner = Auth::isOwner();

$menu = ['dashboard' => 'Dashboard', 'vouchers' => 'Vouchers', 'sessions' => 'Live sessions', 'customers' => 'Customers', 'payments' => 'Payments'];
if ($isOwner) $menu += ['packages' => 'Packages', 'routers' => 'Routers', 'reports' => 'Reports', 'locations' => 'Locations', 'staff' => 'Staff'];

$page = $_GET['page'] ?? 'dashboard';
if (!isset($menu[$page])) $page = 'dashboard';
if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();

ob_start();                       // let pages redirect / stream CSV before any HTML is sent
require __DIR__ . '/pages/' . $page . '.php';
$body = ob_get_clean();

if (empty($noLayout)) {
    Layout::adminHead($menu[$page], $menu, $page, 'provider');
    echo $body;
    Layout::adminFoot();
} else {
    echo $body;
}
