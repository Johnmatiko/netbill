<?php
class Billing {
    /** Start an STK push for a package. @return array success|message|token */
    public function startMpesaPayment($tenantId, $packageId, $rawPhone, $mac = null) {
        $phone = normalize_phone($rawPhone);
        if (!$phone) return ['success' => false, 'message' => 'Enter a valid Safaricom number, e.g. 0712345678.'];

        $ip = client_ip();
        if (!rate_limit("stk:ip:$ip", RATE_LIMIT_STK_IP, 600) || !rate_limit("stk:ph:$phone", RATE_LIMIT_STK_PHONE, 600)) {
            return ['success' => false, 'message' => 'Too many attempts. Please wait a few minutes.'];
        }

        $db = db();
        $s = $db->prepare("SELECT p.* FROM internet_packages p JOIN tenants t ON t.id=p.tenant_id WHERE p.id=? AND p.tenant_id=? AND p.is_active=1 AND t.status='ACTIVE'");
        $s->execute([$packageId, $tenantId]);
        $pkg = $s->fetch();
        if (!$pkg) return ['success' => false, 'message' => 'That package is not available.'];

        // Reuse a very recent pending request instead of firing a second prompt at the customer.
        $s = $db->prepare("SELECT public_token FROM payments WHERE tenant_id=? AND package_id=? AND phone=? AND status='PENDING' AND created_at > NOW() - INTERVAL 90 SECOND ORDER BY id DESC LIMIT 1");
        $s->execute([$tenantId, $packageId, $phone]);
        if ($tok = $s->fetchColumn()) return ['success' => true, 'token' => $tok];

        $token = bin2hex(random_bytes(16));
        $ref = 'NB' . strtoupper(bin2hex(random_bytes(5)));
        $mac = normalize_mac($mac);
        $db->prepare("INSERT INTO payments (tenant_id, package_id, public_token, phone, amount, method, transaction_ref, status, mac_address) VALUES (?,?,?,?,?,'MPESA_STK',?,'PENDING',?)")
           ->execute([$tenantId, $packageId, $token, $phone, $pkg['price'], $ref, $mac]);
        $paymentId = (int)$db->lastInsertId();

        $r = (new Payment())->stkPush($phone, (float)$pkg['price'], $ref, Payment::callbackUrl());
        if (!$r['ok']) {
            $db->prepare("UPDATE payments SET status='FAILED', result_desc=? WHERE id=?")->execute([substr($r['error'], 0, 250), $paymentId]);
            return ['success' => false, 'message' => 'Could not send the M-Pesa prompt. Please try again.'];
        }
        $db->prepare("UPDATE payments SET checkout_request_id=?, merchant_request_id=? WHERE id=?")->execute([$r['checkout_id'], $r['merchant_id'], $paymentId]);
        return ['success' => true, 'token' => $token];
    }

    /** Handle Daraja's STK callback body. Safe to call repeatedly with the same callback. */
    public function handleCallback(array $stk) {
        $checkout = $stk['CheckoutRequestID'] ?? '';
        $code = (int)($stk['ResultCode'] ?? -1);
        if ($checkout === '') return;

        $s = db()->prepare("SELECT id, status FROM payments WHERE checkout_request_id=?");
        $s->execute([$checkout]);
        $p = $s->fetch();
        if (!$p) { app_log('mpesa', "callback for unknown checkout $checkout"); return; }

        if ($code !== 0) {
            // 1032 = cancelled by user; others = failed/timeout. Late success can still arrive only with code 0.
            $status = $code === 1032 ? 'CANCELLED' : 'FAILED';
            db()->prepare("UPDATE payments SET status=?, result_desc=? WHERE id=? AND status='PENDING'")
                ->execute([$status, substr((string)($stk['ResultDesc'] ?? ''), 0, 250), $p['id']]);
            return;
        }

        $items = [];
        foreach ($stk['CallbackMetadata']['Item'] ?? [] as $it) $items[$it['Name'] ?? ''] = $it['Value'] ?? null;
        $receipt = isset($items['MpesaReceiptNumber']) ? (string)$items['MpesaReceiptNumber'] : null;
        $amount = isset($items['Amount']) ? (float)$items['Amount'] : null;

        if (filter_var(env('MPESA_VERIFY_CALLBACK', 'false'), FILTER_VALIDATE_BOOLEAN)) {
            $q = (new Payment())->stkQuery($checkout);
            if (!$q['known'] || $q['code'] !== 0) return; // leave PENDING; cron reconcile will settle it
        }
        $this->complete((int)$p['id'], $receipt, $amount);
    }

    /** Mark paid, post the ledger and issue the access code - all in one DB transaction. */
    public function complete($paymentId, $receipt, $paidAmount) {
        $db = db();
        $db->beginTransaction();
        try {
            $s = $db->prepare("SELECT * FROM payments WHERE id=? FOR UPDATE");
            $s->execute([$paymentId]);
            $p = $s->fetch();
            // EXPIRED is allowed: money was taken even if our timer gave up first.
            if (!$p || !in_array($p['status'], ['PENDING', 'EXPIRED', 'REVIEW'], true)) { $db->rollBack(); return false; }

            if ($paidAmount !== null && abs($paidAmount - (float)$p['amount']) > 0.5) {
                $db->prepare("UPDATE payments SET status='REVIEW', result_desc=?, mpesa_receipt_number=? WHERE id=?")
                   ->execute(["Amount mismatch: paid $paidAmount, expected {$p['amount']}", $receipt, $paymentId]);
                $db->commit();
                app_log('mpesa', "amount mismatch payment $paymentId");
                return false;
            }
            if ($receipt) {
                $d = $db->prepare("SELECT 1 FROM payments WHERE mpesa_receipt_number=? AND id<>?");
                $d->execute([$receipt, $paymentId]);
                if ($d->fetchColumn()) { $db->rollBack(); app_log('mpesa', "duplicate receipt $receipt"); return false; }
            }

            $db->prepare("UPDATE payments SET status='COMPLETED', mpesa_receipt_number=?, paid_at=NOW(), result_desc='OK' WHERE id=?")->execute([$receipt, $paymentId]);

            $db->prepare("INSERT INTO customers (tenant_id, phone, mac_address) VALUES (?,?,?) ON DUPLICATE KEY UPDATE mac_address=COALESCE(VALUES(mac_address), mac_address), id=LAST_INSERT_ID(id)")
               ->execute([$p['tenant_id'], $p['phone'], $p['mac_address']]);
            $customerId = (int)$db->lastInsertId();
            $db->prepare("UPDATE payments SET customer_id=? WHERE id=?")->execute([$customerId, $paymentId]);

            $commission = round((float)$p['amount'] * Ledger::commissionRate($p['tenant_id']) / 100, 2);
            (new Ledger())->recordSale((int)$p['tenant_id'], $paymentId, (float)$p['amount'], $commission);

            $access = new Access();
            $pkg = $access->package($p['package_id']);
            $code = $access->create((int)$p['tenant_id'], $pkg, 'MPESA', $paymentId, $p['phone'], $p['mac_address'], null, null);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            app_log('billing', "complete($paymentId) failed: " . $e->getMessage());
            throw $e;
        }
        Notifications::sendSMS($p['phone'], "WiFi access code: $code (" . $pkg['name'] . ")");
        return true;
    }

    /** Cron: settle PENDING payments whose callback never arrived. */
    public function reconcile() {
        $db = db();
        $ttl = max(3, (int)setting('payment_pending_ttl_minutes', 10));
        $rows = $db->query("SELECT id, checkout_request_id, created_at FROM payments WHERE status='PENDING' AND checkout_request_id IS NOT NULL AND created_at < NOW() - INTERVAL 75 SECOND ORDER BY id LIMIT 50")->fetchAll();
        $pay = new Payment();
        $n = 0;
        foreach ($rows as $r) {
            $q = $pay->stkQuery($r['checkout_request_id']);
            if ($q['known'] && $q['code'] === 0) {
                $this->complete((int)$r['id'], null, null); $n++;
            } elseif ($q['known']) {
                $st = $q['code'] === 1032 ? 'CANCELLED' : 'FAILED';
                $db->prepare("UPDATE payments SET status=?, result_desc=? WHERE id=? AND status='PENDING'")->execute([$st, substr($q['desc'], 0, 250), $r['id']]);
            }
        }
        // Give up on anything still unresolved after the TTL (a late callback can still complete it).
        $db->prepare("UPDATE payments SET status='EXPIRED' WHERE status='PENDING' AND created_at < NOW() - INTERVAL ? MINUTE")->execute([$ttl]);
        return $n;
    }
}
