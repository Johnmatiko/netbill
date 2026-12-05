<?php
class Audit {
    public static function log($action, $entityType = null, $entityId = null, array $details = [], $tenantId = null, $userId = null) {
        try {
            $tenantId = $tenantId ?? ($_SESSION['tenant_id'] ?? null);
            $userId = $userId ?? ($_SESSION['user_id'] ?? null);
            db()->prepare("INSERT INTO audit_logs (user_id, tenant_id, action, entity_type, entity_id, ip_address, user_agent, details_json) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([$userId, $tenantId, $action, $entityType, $entityId, client_ip(), substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255), json_encode($details)]);
        } catch (Throwable $e) {
            error_log('Audit failed: ' . $e->getMessage());
        }
    }
}
