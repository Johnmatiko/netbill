<?php
function db() { return Database::getInstance()->getConnection(); }

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function url($path = '') { return APP_BASE . '/' . ltrim($path, '/'); }

function redirect($path) {
    $to = preg_match('#^https?://#', $path) ? $path : url($path);
    header('Location: ' . $to);
    exit;
}

function json_response($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function client_ip() {
    if (filter_var(env('TRUSTED_PROXY', 'false'), FILTER_VALIDATE_BOOLEAN) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function money($n) { return 'KES ' . number_format((float)$n, 2); }

// ---- CSRF -------------------------------------------------------------------------
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function csrf_field() { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check() {
    $t = $_POST['_csrf'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$t)) {
        http_response_code(403);
        exit('Invalid or expired form. Go back, refresh the page and try again.');
    }
}

// ---- Flash messages ---------------------------------------------------------------
function flash($type, $msg) { $_SESSION['flash'][] = [$type, $msg]; }
function flash_render() {
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) {
        echo '<div class="alert alert-' . e($t) . '">' . e($m) . '</div>';
    }
    unset($_SESSION['flash']);
}

// ---- Settings (cached per request) --------------------------------------------------
function setting($key, $default = null) {
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (db()->query("SELECT setting_key, setting_value FROM system_settings") as $r) {
            $all[$r['setting_key']] = $r['setting_value'];
        }
    }
    return $all[$key] ?? $default;
}
function get_setting($key) { return setting($key); } // backwards compatible name

// ---- Phone / codes ----------------------------------------------------------------
/** Accepts 07xx, 01xx, 7xx, 1xx, 254..., +254...  Returns 2547XXXXXXXX / 2541XXXXXXXX or null. */
function normalize_phone($raw) {
    $d = preg_replace('/\D/', '', (string)$raw);
    if (preg_match('/^0([17]\d{8})$/', $d, $m)) return '254' . $m[1];
    if (preg_match('/^254([17]\d{8})$/', $d, $m)) return '254' . $m[1];
    if (preg_match('/^([17]\d{8})$/', $d, $m)) return '254' . $m[1];
    return null;
}

/** Unambiguous access code (no 0/O/1/I/L). */
function random_code($len = 8) {
    $chars = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
    return $out;
}

function normalize_mac($mac) {
    $m = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string)$mac));
    return strlen($m) === 12 ? implode(':', str_split($m, 2)) : null;
}

// ---- Rate limiting (DB backed, atomic) --------------------------------------------
/** Returns true while the caller is within the limit. */
function rate_limit($key, $max, $windowSec) {
    $key = substr($key, 0, 120);
    $db = db();
    $db->prepare(
        "INSERT INTO rate_limits (rl_key, hits, window_start) VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE
           hits = IF(window_start < (NOW() - INTERVAL ? SECOND), 1, hits + 1),
           window_start = IF(window_start < (NOW() - INTERVAL ? SECOND), NOW(), window_start)"
    )->execute([$key, (int)$windowSec, (int)$windowSec]);
    $s = $db->prepare("SELECT hits FROM rate_limits WHERE rl_key = ?");
    $s->execute([$key]);
    return (int)$s->fetchColumn() <= $max;
}

function app_log($channel, $msg) {
    @file_put_contents(LOG_PATH . '/' . $channel . '.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
}
