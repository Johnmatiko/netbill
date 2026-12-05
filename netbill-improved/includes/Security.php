<?php
/** AES-256-GCM (authenticated) encryption for router passwords etc. */
class Security {
    private static function key() { return hash('sha256', ENCRYPTION_KEY, true); }

    public static function encrypt($plain) {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt((string)$plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) throw new RuntimeException('Encryption failed');
        return 'v2:' . base64_encode($iv . $tag . $ct);
    }

    public static function decrypt($blob) {
        if (strncmp((string)$blob, 'v2:', 3) !== 0) return null;
        $raw = base64_decode(substr($blob, 3), true);
        if ($raw === false || strlen($raw) < 28) return null;
        $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $p === false ? null : $p;
    }
}
