<?php
class Auth {
    const ROLES_PROVIDER = ['ProviderOwner', 'Staff'];

    public static function login($email, $password) {
        $ip = client_ip();
        if (!rate_limit("login:ip:$ip", RATE_LIMIT_LOGIN, 600) || !rate_limit('login:em:' . sha1(strtolower($email)), RATE_LIMIT_LOGIN, 600)) {
            return ['success' => false, 'message' => 'Too many attempts. Try again in a few minutes.'];
        }
        $s = db()->prepare("SELECT u.*, t.status AS tenant_status FROM tenant_users u JOIN tenants t ON t.id = u.tenant_id WHERE u.email = ? LIMIT 1");
        $s->execute([$email]);
        $u = $s->fetch();

        // Always run a verify so response time does not reveal whether the email exists.
        $hash = $u['password_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$ZHVtbXlzYWx0ZHVtbXk$0000000000000000000000000000000000000000000';
        $ok = password_verify($password, $hash) && $u;

        if (!$ok) return ['success' => false, 'message' => 'Invalid credentials.'];
        if (!$u['is_active']) return ['success' => false, 'message' => 'This account is disabled.'];
        if ($u['tenant_status'] === 'PENDING_VERIFICATION') return ['success' => false, 'message' => 'Your account is awaiting approval.'];
        if ($u['tenant_status'] !== 'ACTIVE') return ['success' => false, 'message' => 'Your account is suspended. Contact support.'];

        if (password_needs_rehash($u['password_hash'], PASSWORD_ARGON2ID)) {
            db()->prepare("UPDATE tenant_users SET password_hash=? WHERE id=?")->execute([password_hash($password, PASSWORD_ARGON2ID), $u['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$u['id'];
        $_SESSION['tenant_id'] = (int)$u['tenant_id'];
        $_SESSION['role'] = $u['role'];
        $_SESSION['email'] = $u['email'];
        $_SESSION['logged_in'] = true;
        $_SESSION['last_activity'] = time();
        db()->prepare("UPDATE tenant_users SET last_login_at=NOW() WHERE id=?")->execute([$u['id']]);
        Audit::log('login', 'user', $u['id'], [], $u['tenant_id'], $u['id']);

        return ['success' => true, 'redirect' => $u['role'] === 'SuperAdmin' ? 'admin/' : 'provider/'];
    }

    /** Gate a page. $roles = allowed roles (null = any logged-in user). */
    public static function gate(?array $roles = null) {
        if (empty($_SESSION['logged_in'])) redirect('login.php');
        if (time() - ($_SESSION['last_activity'] ?? 0) > SESSION_LIFETIME) {
            session_unset(); session_destroy();
            redirect('login.php?timeout=1');
        }
        $_SESSION['last_activity'] = time();

        // Re-check on every request so suspended/disabled accounts are kicked out immediately.
        $s = db()->prepare("SELECT u.is_active, u.role, t.status FROM tenant_users u JOIN tenants t ON t.id=u.tenant_id WHERE u.id=?");
        $s->execute([$_SESSION['user_id']]);
        $r = $s->fetch();
        if (!$r || !$r['is_active'] || $r['status'] !== 'ACTIVE') {
            session_unset(); session_destroy();
            redirect('login.php');
        }
        $_SESSION['role'] = $r['role'];
        if ($roles !== null && !in_array($r['role'], $roles, true)) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    public static function requirePlatformAdmin() {
        self::gate(['SuperAdmin']);
        if ((int)$_SESSION['tenant_id'] !== 1) { http_response_code(403); exit('Access denied.'); }
    }

    public static function requireProvider() { self::gate(self::ROLES_PROVIDER); }
    public static function tenantId() { return (int)($_SESSION['tenant_id'] ?? 0); }
    public static function isOwner() { return ($_SESSION['role'] ?? '') === 'ProviderOwner'; }
}
