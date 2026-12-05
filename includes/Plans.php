<?php
class Plans {
    public static function limits($tenantId) {
        $s = db()->prepare("SELECT p.* FROM tenant_subscriptions ts JOIN subscription_plans p ON p.id=ts.plan_id
                            WHERE ts.tenant_id=? AND ts.status='ACTIVE' AND ts.end_date >= CURDATE() ORDER BY ts.end_date DESC LIMIT 1");
        $s->execute([$tenantId]);
        return $s->fetch() ?: ['name' => 'None', 'max_routers' => 0, 'max_locations' => 0, 'max_staff' => 0];
    }

    /** True if the tenant may add one more of routers|locations|staff. */
    public static function canAdd($tenantId, $what) {
        $map = ['routers' => ['routers', 'max_routers', ''], 'locations' => ['locations', 'max_locations', ''], 'staff' => ['tenant_users', 'max_staff', " AND role='Staff'"]];
        [$table, $col, $extra] = $map[$what];
        $c = db()->prepare("SELECT COUNT(*) FROM $table WHERE tenant_id=?$extra");
        $c->execute([$tenantId]);
        return (int)$c->fetchColumn() < (int)self::limits($tenantId)[$col];
    }

    public static function startTrial($tenantId) {
        $days = (int)setting('trial_days', 14);
        db()->prepare("INSERT INTO tenant_subscriptions (tenant_id, plan_id, status, start_date, end_date)
                       SELECT ?, 1, 'ACTIVE', CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? DAY)
                       WHERE NOT EXISTS (SELECT 1 FROM tenant_subscriptions WHERE tenant_id=?)")
           ->execute([$tenantId, $days, $tenantId]);
    }
}
