<?php
/**
 * Hotspot access accounts (one per paid package or voucher). Username == password == the code the
 * customer types. FreeRADIUS asks api/radius.php to authorize and account for them.
 * Status: READY (issued, not used yet) -> ACTIVE (clock running) -> EXPIRED | DEPLETED | REVOKED
 */
class Access {
    public function package($id) {
        $s = db()->prepare("SELECT * FROM internet_packages WHERE id=?");
        $s->execute([$id]);
        return $s->fetch();
    }

    /** Insert an account; returns its code. Retries on the (very unlikely) code collision. */
    public function create($tenantId, array $pkg, $source, $paymentId, $phone, $mac, $redeemBy, $batch) {
        $limit = ($pkg['type'] === 'DATA' && (int)$pkg['data_limit_mb'] > 0) ? (int)$pkg['data_limit_mb'] * 1048576 : null;
        $minutes = (int)($pkg['duration_minutes'] ?: 1440);
        for ($i = 0; $i < 5; $i++) {
            $code = random_code(8);
            try {
                db()->prepare("INSERT INTO access_accounts (tenant_id, package_id, source, payment_id, batch_label, username, password, status, phone, mac_address, duration_minutes, data_limit_bytes, redeem_by)
                               VALUES (?,?,?,?,?,?,?,'READY',?,?,?,?,?)")
                    ->execute([$tenantId, $pkg['id'], $source, $paymentId, $batch, $code, $code, $phone, normalize_mac($mac), $minutes, $limit, $redeemBy]);
                return $code;
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') throw $e;
            }
        }
        throw new RuntimeException('Could not allocate access code');
    }

    /** Called by RADIUS authorize. @return array ok|reason|password|reply */
    public function authorize($username, $password, $mac) {
        $db = db();
        $mac = normalize_mac($mac);
        $db->beginTransaction();
        try {
            $s = $db->prepare("SELECT a.*, p.speed_up_kbps, p.speed_down_kbps, t.status AS tenant_status
                               FROM access_accounts a JOIN internet_packages p ON p.id=a.package_id JOIN tenants t ON t.id=a.tenant_id
                               WHERE a.username=? FOR UPDATE");
            $s->execute([$username]);
            $a = $s->fetch();
            $reject = function ($why) use ($db) { $db->commit(); return ['ok' => false, 'reason' => $why]; };

            if (!$a) return $reject('unknown');
            if ($password !== null && $password !== '' && !hash_equals($a['password'], $password)) return $reject('bad password');
            if ($a['tenant_status'] !== 'ACTIVE') return $reject('provider suspended');
            if (in_array($a['status'], ['REVOKED', 'EXPIRED', 'DEPLETED'], true)) return $reject(strtolower($a['status']));

            $now = time();
            if ($a['status'] === 'READY') {
                if ($a['redeem_by'] && strtotime($a['redeem_by']) < $now) {
                    $db->prepare("UPDATE access_accounts SET status='EXPIRED' WHERE id=?")->execute([$a['id']]);
                    return $reject('voucher expired');
                }
                $db->prepare("UPDATE access_accounts SET status='ACTIVE', activated_at=NOW(), expires_at=DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id=?")
                   ->execute([(int)$a['duration_minutes'], $a['id']]);
                $a['expires_at'] = date('Y-m-d H:i:s', $now + (int)$a['duration_minutes'] * 60);
            } else {
                if (strtotime($a['expires_at']) <= $now) {
                    $db->prepare("UPDATE access_accounts SET status='EXPIRED' WHERE id=?")->execute([$a['id']]);
                    return $reject('expired');
                }
                if ($a['data_limit_bytes'] && (int)$a['bytes_used'] >= (int)$a['data_limit_bytes']) {
                    $db->prepare("UPDATE access_accounts SET status='DEPLETED' WHERE id=?")->execute([$a['id']]);
                    return $reject('data finished');
                }
            }

            // One code, one device: first device wins (turn off with setting mac_lock=0).
            if ($mac && setting('mac_lock', '1') === '1') {
                if ($a['mac_address'] && $a['mac_address'] !== $mac) return $reject('code already used on another device');
                if (!$a['mac_address']) $db->prepare("UPDATE access_accounts SET mac_address=? WHERE id=?")->execute([$mac, $a['id']]);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        $reply = [
            'Session-Timeout' => max(60, strtotime($a['expires_at']) - time()),
            // MikroTik format is rx/tx from the router's side = UPLOAD/DOWNLOAD for the customer.
            'Mikrotik-Rate-Limit' => ((int)$a['speed_up_kbps']) . 'k/' . ((int)$a['speed_down_kbps']) . 'k',
            'Acct-Interim-Interval' => 60,
        ];
        if ($a['data_limit_bytes']) {
            $remaining = max(1, (int)$a['data_limit_bytes'] - (int)$a['bytes_used']);
            $reply['Mikrotik-Total-Limit'] = $remaining % 4294967296;
            if ($remaining >= 4294967296) $reply['Mikrotik-Total-Limit-Gigawords'] = intdiv($remaining, 4294967296);
        }
        return ['ok' => true, 'password' => $a['password'], 'reply' => $reply];
    }

    /** RADIUS accounting (Start / Interim-Update / Stop). */
    public function accounting(array $d) {
        $db = db();
        $sid = (string)($d['session_id'] ?? '');
        $username = (string)($d['username'] ?? '');
        if ($sid === '' || $username === '') return;
        $s = $db->prepare("SELECT id, tenant_id, data_limit_bytes, status FROM access_accounts WHERE username=?");
        $s->execute([$username]);
        $a = $s->fetch();
        if (!$a) return;

        $in = (int)($d['in'] ?? 0) + (int)($d['in_g'] ?? 0) * 4294967296;
        $out = (int)($d['out'] ?? 0) + (int)($d['out_g'] ?? 0) * 4294967296;
        $closed = ($d['status'] ?? '') === 'Stop' ? 'CLOSED' : 'ACTIVE';
        $db->prepare("INSERT INTO network_sessions (account_id, tenant_id, acct_session_id, username, mac_address, ip_address, nas_ip, start_time, last_update, input_octets, output_octets, session_status, end_time)
                      VALUES (?,?,?,?,?,?,?,NOW(),NOW(),?,?,?, IF(?='CLOSED', NOW(), NULL))
                      ON DUPLICATE KEY UPDATE last_update=NOW(), input_octets=VALUES(input_octets), output_octets=VALUES(output_octets),
                        ip_address=VALUES(ip_address), session_status=VALUES(session_status),
                        end_time=IF(VALUES(session_status)='CLOSED', NOW(), end_time)")
           ->execute([$a['id'], $a['tenant_id'], $sid, $username, normalize_mac($d['mac'] ?? ''), $d['ip'] ?? null, $d['nas'] ?? '', $in, $out, $closed, $closed]);

        $u = $db->prepare("SELECT COALESCE(SUM(input_octets + output_octets),0) FROM network_sessions WHERE account_id=?");
        $u->execute([$a['id']]);
        $used = (int)$u->fetchColumn();
        $db->prepare("UPDATE access_accounts SET bytes_used=? WHERE id=?")->execute([$used, $a['id']]);
        if ($a['data_limit_bytes'] && $used >= (int)$a['data_limit_bytes'] && $a['status'] === 'ACTIVE') {
            $db->prepare("UPDATE access_accounts SET status='DEPLETED' WHERE id=?")->execute([$a['id']]);
        }
    }

    /** Cron housekeeping. */
    public function expireDue() {
        $db = db();
        $db->exec("UPDATE access_accounts SET status='EXPIRED' WHERE status='ACTIVE' AND expires_at < NOW()");
        $db->exec("UPDATE access_accounts SET status='EXPIRED' WHERE status='READY' AND redeem_by IS NOT NULL AND redeem_by < NOW()");
        // Sessions that stopped reporting (router rebooted, link down) are closed after 10 min.
        $db->exec("UPDATE network_sessions SET session_status='CLOSED', end_time=last_update WHERE session_status='ACTIVE' AND last_update < NOW() - INTERVAL 10 MINUTE");
    }

    /** Disconnect live sessions whose account is no longer ACTIVE (revoked, depleted, expired). */
    public function kickInvalid() {
        $rows = db()->query("SELECT s.id, s.username, s.nas_ip, s.tenant_id FROM network_sessions s JOIN access_accounts a ON a.id=s.account_id
                             WHERE s.session_status='ACTIVE' AND a.status <> 'ACTIVE' LIMIT 100")->fetchAll();
        foreach ($rows as $r) {
            try { Routers::kick($r['tenant_id'], $r['nas_ip'], $r['username']); } catch (Throwable $e) { app_log('router', 'kick failed: ' . $e->getMessage()); }
            db()->prepare("UPDATE network_sessions SET session_status='CLOSED', end_time=NOW() WHERE id=?")->execute([$r['id']]);
        }
    }
}
