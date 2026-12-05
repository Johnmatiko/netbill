<?php
class Layout {
    // ---------- Customer portal (mobile first) ----------
    public static function portalHead($title, $biz = null) {
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>' . e($title) . '</title><style>'
           . ':root{--b:#2563eb;--bg:#f1f5f9;--t:#0f172a;--m:#64748b}*{box-sizing:border-box}'
           . 'body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--t)}'
           . '.w{max-width:480px;margin:0 auto;padding:16px}h1{font-size:1.3rem;margin:.2rem 0}h2{font-size:1.05rem}.m{color:var(--m);font-size:.9rem}'
           . '.c{background:#fff;border-radius:14px;padding:16px;margin:12px 0;box-shadow:0 1px 3px rgba(0,0,0,.08)}'
           . '.pk{display:flex;justify-content:space-between;align-items:center;gap:12px;text-decoration:none;color:inherit}'
           . '.pr{font-weight:700;color:var(--b);white-space:nowrap}input{width:100%;padding:13px;border:1px solid #cbd5e1;border-radius:10px;font-size:1.05rem;margin:6px 0 10px}'
           . 'button,.btn{display:block;width:100%;text-align:center;background:var(--b);color:#fff;border:0;border-radius:10px;padding:14px;font-size:1.05rem;font-weight:600;cursor:pointer;text-decoration:none}'
           . '.alt{background:#e2e8f0;color:var(--t)}.err{background:#fee2e2;color:#991b1b;padding:10px;border-radius:10px;margin:10px 0}.ok{background:#dcfce7;color:#166534;padding:10px;border-radius:10px;margin:10px 0}'
           . '.code{font-size:2rem;letter-spacing:.2em;font-weight:800;text-align:center;background:#eff6ff;border-radius:12px;padding:14px;margin:10px 0}'
           . '</style></head><body><div class="w"><h1>' . e($biz ?: APP_NAME) . '</h1><div class="m">WiFi access</div>';
    }
    public static function portalFoot() { echo '<p class="m" style="text-align:center;margin-top:24px">Powered by ' . e(APP_NAME) . '</p></div></body></html>'; }

    // ---------- Dashboards ----------
    public static function adminHead($title, array $menu, $current, $area) {
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<title>' . e($title) . ' - ' . e(APP_NAME) . '</title><link rel="stylesheet" href="' . e(url('assets/css/style.css')) . '">'
           . '<style>.nbm a{display:block;padding:10px 14px;color:#cbd5e1;text-decoration:none;border-radius:8px}.nbm a.on,.nbm a:hover{background:#1e293b;color:#fff}'
           . '.nbwrap{display:flex;min-height:100vh}.nbside{width:220px;background:#0f172a;color:#fff;padding:16px;flex-shrink:0}.nbmain{flex:1;padding:24px;overflow-x:auto;background:#f8fafc}'
           . '.nbcard{background:#fff;border-radius:12px;padding:18px;margin-bottom:18px;box-shadow:0 1px 3px rgba(0,0,0,.08)}'
           . '.nbstats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin-bottom:18px}.nbstat b{display:block;font-size:1.5rem}.nbstat span{color:#64748b;font-size:.85rem}'
           . 'table.nb{width:100%;border-collapse:collapse;font-size:.92rem}table.nb th,table.nb td{padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:left}'
           . '.nb-in{padding:8px;border:1px solid #cbd5e1;border-radius:8px;margin:2px 4px 2px 0}.nb-btn{background:#2563eb;color:#fff;border:0;border-radius:8px;padding:8px 14px;cursor:pointer;text-decoration:none;display:inline-block}'
           . '.nb-btn.red{background:#dc2626}.nb-btn.grey{background:#64748b}.tag{padding:2px 8px;border-radius:99px;font-size:.78rem;background:#e2e8f0}'
           . '.tag.COMPLETED,.tag.ACTIVE,.tag.PAID,.tag.ONLINE{background:#dcfce7;color:#166534}.tag.FAILED,.tag.REVOKED,.tag.OFFLINE,.tag.REVIEW,.tag.SUSPENDED,.tag.REJECTED{background:#fee2e2;color:#991b1b}'
           . '.tag.PENDING,.tag.READY,.tag.REQUESTED{background:#fef3c7;color:#92400e}'
           . '.alert{padding:10px 14px;border-radius:8px;margin-bottom:14px}.alert-success{background:#dcfce7;color:#166534}.alert-error{background:#fee2e2;color:#991b1b}'
           . '@media print{.nbside,.noprint{display:none}.nbmain{padding:0}}@media(max-width:760px){.nbwrap{display:block}.nbside{width:auto}}'
           . '</style></head><body><div class="nbwrap"><aside class="nbside"><h3 style="margin-top:0">' . e(APP_NAME) . '</h3><nav class="nbm">';
        foreach ($menu as $k => $label) {
            echo '<a class="' . ($k === $current ? 'on' : '') . '" href="' . e(url($area . '/?page=' . $k)) . '">' . e($label) . '</a>';
        }
        echo '<a href="' . e(url('logout.php')) . '">Logout</a></nav></aside><main class="nbmain"><h1>' . e($title) . '</h1>';
        flash_render();
    }
    public static function adminFoot() { echo '</main></div></body></html>'; }

    public static function csv($filename, array $header, array $rows) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $o = fopen('php://output', 'w');
        fputcsv($o, $header);
        foreach ($rows as $r) fputcsv($o, array_map(function ($v) { return preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v; }, $r));
        exit;
    }
}
