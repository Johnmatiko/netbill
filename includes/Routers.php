<?php
/** Tenant-aware router helpers: credential encryption, connect, test, kick. */
class Routers {
    public static function connect(array $r) {
        $pass = Security::decrypt($r['password_enc']);
        if ($pass === null) throw new RuntimeException('Cannot decrypt router password (APP_KEY changed?)');
        $ros = new RouterOS();
        $ros->connect($r['ip_address'], (int)$r['api_port'], $r['username'], $pass);
        return $ros;
    }

    public static function test($tenantId, $routerId) {
        $s = db()->prepare("SELECT * FROM routers WHERE id=? AND tenant_id=?");
        $s->execute([$routerId, $tenantId]);
        $r = $s->fetch();
        if (!$r) return [false, 'Router not found'];
        try {
            $ros = self::connect($r);
            $name = $ros->identity();
            $ros->disconnect();
            db()->prepare("UPDATE routers SET status='ONLINE', last_checked=NOW() WHERE id=?")->execute([$routerId]);
            return [true, "Connected to \"$name\""];
        } catch (Throwable $e) {
            db()->prepare("UPDATE routers SET status='OFFLINE', last_checked=NOW() WHERE id=?")->execute([$routerId]);
            return [false, $e->getMessage()];
        }
    }

    /** Disconnect $username on the router that owns $nasIp (falls back to every router of the tenant). */
    public static function kick($tenantId, $nasIp, $username) {
        $s = db()->prepare("SELECT * FROM routers WHERE tenant_id=? AND (ip_address=? OR nas_identifier=?)");
        $s->execute([$tenantId, $nasIp, $nasIp]);
        $routers = $s->fetchAll();
        if (!$routers) {
            $s = db()->prepare("SELECT * FROM routers WHERE tenant_id=?");
            $s->execute([$tenantId]);
            $routers = $s->fetchAll();
        }
        foreach ($routers as $r) {
            $ros = self::connect($r);
            $ros->disconnectUser($username);
            $ros->disconnect();
        }
    }
}
