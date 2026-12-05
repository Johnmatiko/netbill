<?php
/** Run every minute:  * * * * * php /path/to/netbill/cron/run.php */
if (PHP_SAPI !== 'cli') exit('CLI only');
define('NB_NO_SESSION', true);
require __DIR__ . '/../config/app.php';

$lock = fopen(STORAGE_PATH . '/private/cron.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) exit("already running\n");

$run = function ($name, callable $fn) {
    try { $r = $fn(); echo "[ok] $name" . ($r !== null ? " ($r)" : '') . "\n"; }
    catch (Throwable $e) { echo "[fail] $name: " . $e->getMessage() . "\n"; app_log('cron', "$name failed: " . $e->getMessage()); }
};

$run('reconcile payments', function () { return (new Billing())->reconcile(); });
$run('expire accounts + stale sessions', function () { (new Access())->expireDue(); });
$run('disconnect invalid sessions', function () { (new Access())->kickInvalid(); });

// Hourly housekeeping
if ((int)date('i') === 0) {
    $run('suspend providers with lapsed plans', function () {
        $db = db();
        $db->exec("UPDATE tenant_subscriptions SET status='EXPIRED' WHERE status='ACTIVE' AND end_date < CURDATE()");
        return $db->exec("UPDATE tenants t SET status='SUSPENDED' WHERE t.id<>1 AND t.status='ACTIVE'
                          AND NOT EXISTS (SELECT 1 FROM tenant_subscriptions s WHERE s.tenant_id=t.id AND s.status='ACTIVE')
                          AND EXISTS (SELECT 1 FROM tenant_subscriptions s2 WHERE s2.tenant_id=t.id)");
    });
    $run('purge old rows', function () {
        $db = db();
        $db->exec("DELETE FROM rate_limits WHERE window_start < NOW() - INTERVAL 1 DAY");
        $db->exec("DELETE FROM mpesa_callbacks WHERE created_at < NOW() - INTERVAL 90 DAY");
        $db->exec("DELETE FROM network_sessions WHERE session_status='CLOSED' AND end_time < NOW() - INTERVAL 180 DAY");
    });
}
