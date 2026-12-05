<?php
/** Customer captive-portal context: which provider, and (safely) where to log the device in. */
class Portal {
    public static function tenant() {
        $t = $_GET['t'] ?? $_POST['t'] ?? ($_SESSION['portal']['t'] ?? '');
        if ($t === '') return null;
        $s = db()->prepare("SELECT id, business_name, slug FROM tenants WHERE status='ACTIVE' AND id<>1 AND (slug=? OR id=?)");
        $s->execute([$t, ctype_digit((string)$t) ? (int)$t : 0]);
        $r = $s->fetch();
        if ($r) $_SESSION['portal']['t'] = $r['slug'] ?: (string)$r['id'];
        return $r ?: null;
    }

    /** Remember what the MikroTik redirect told us (mac, link-login). */
    public static function remember(array $tenant) {
        if (!empty($_GET['mac']) && normalize_mac($_GET['mac'])) $_SESSION['portal']['mac'] = normalize_mac($_GET['mac']);
        $ll = $_GET['link-login'] ?? $_GET['link-login-only'] ?? '';
        if ($ll !== '' && self::safeLoginUrl($tenant['id'], $ll)) $_SESSION['portal']['login'] = $ll;
    }

    public static function mac() { return $_SESSION['portal']['mac'] ?? null; }
    public static function loginUrl() { return $_SESSION['portal']['login'] ?? null; }

    /** Only auto-submit credentials to a hotspot host the provider registered (prevents credential leaks via crafted links). */
    public static function safeLoginUrl($tenantId, $u) {
        $p = parse_url($u);
        if (!$p || !in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host'])) return false;
        $s = db()->prepare("SELECT 1 FROM routers WHERE tenant_id=? AND (hotspot_host=? OR ip_address=?) LIMIT 1");
        $s->execute([$tenantId, $p['host'], $p['host']]);
        return (bool)$s->fetchColumn();
    }

    public static function link($page, array $params, $tenant) {
        $params['t'] = $tenant['slug'] ?: $tenant['id'];
        return url('portal/' . $page) . '?' . http_build_query($params);
    }
}
