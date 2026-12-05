<?php
/**
 * NetBill Cloud - bootstrap. Every page does: require __DIR__.'/../config/app.php';
 * Define NB_NO_SESSION before including it for API endpoints that must not start a session.
 */

// ---- .env loader --------------------------------------------------------------
(function () {
    $file = __DIR__ . '/.env';
    if (!is_readable($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if (preg_match('/^(["\'])(.*)\1$/', $v, $m)) {
            $v = $m[2];
        } else {
            $v = trim(preg_replace('/\s+#.*$/', '', $v));
        }
        $_ENV[$k] = $v;
        putenv("$k=$v");
    }
})();

function env($key, $default = null) {
    $v = $_ENV[$key] ?? getenv($key);
    return ($v === false || $v === null || $v === '') ? $default : $v;
}

define('APP_NAME', env('APP_NAME', 'NetBill Cloud'));
define('APP_URL', rtrim(env('APP_URL', 'http://localhost/netbill'), '/'));
define('APP_BASE', rtrim((string)parse_url(APP_URL, PHP_URL_PATH), '/'));
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_DEBUG', filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN));
define('APP_TIMEZONE', env('APP_TIMEZONE', 'Africa/Nairobi'));
define('BASE_PATH', dirname(__DIR__));
define('STORAGE_PATH', BASE_PATH . '/storage');
define('LOG_PATH', STORAGE_PATH . '/logs');

date_default_timezone_set(APP_TIMEZONE);

error_reporting(APP_DEBUG ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_NOTICE));
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', LOG_PATH . '/php_errors.log');

require __DIR__ . '/security.php';
require __DIR__ . '/database.php';

spl_autoload_register(function ($class) {
    $file = BASE_PATH . '/includes/' . $class . '.php';
    if (is_file($file)) require_once $file;
});
require_once BASE_PATH . '/includes/Helpers.php';

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
    }
    if (!defined('NB_NO_SESSION') && session_status() === PHP_SESSION_NONE) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || (filter_var(env('TRUSTED_PROXY', 'false'), FILTER_VALIDATE_BOOLEAN)
                  && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => $https,
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        session_start();
    }
}
