<?php
/**
 * Double-entry ledger. Platform accounts use tenant_id = 0.
 *   1000 Platform Cash (asset)   2000 Provider Payable (liability, per tenant)   4100 Commission Revenue
 * Callers wrap calls in their own DB transaction. Postings are idempotent per reference.
 */
class Ledger {
    const CASH = 1000, PAYABLE = 2000, COMMISSION = 4100;
    private static $names = [1000 => 'Platform Cash', 2000 => 'Provider Payable', 4100 => 'Commission Revenue'];
    private static $types = [1000 => 'ASSET', 2000 => 'LIABILITY', 4100 => 'REVENUE'];

    private function account($code, $tenantId) {
        $db = db();
        $db->prepare("INSERT IGNORE INTO ledger_accounts (tenant_id, account_code, account_name, account_type) VALUES (?,?,?,?)")
           ->execute([$tenantId, $code, self::$names[$code], self::$types[$code]]);
        $s = $db->prepare("SELECT id FROM ledger_accounts WHERE tenant_id=? AND account_code=?");
        $s->execute([$tenantId, $code]);
        return (int)$s->fetchColumn();
    }

    public function exists($ref) {
        $s = db()->prepare("SELECT 1 FROM ledger_entries WHERE transaction_ref=? LIMIT 1");
        $s->execute([$ref]);
        return (bool)$s->fetchColumn();
    }

    /** $lines: [code, tenantId, debit, credit, description] */
    private function post($ref, array $lines) {
        $d = $c = 0;
        foreach ($lines as $l) { $d += round($l[2], 2); $c += round($l[3], 2); }
        if (abs($d - $c) > 0.001) throw new RuntimeException("Unbalanced ledger posting $ref");
        if ($this->exists($ref)) return false;
        $db = db();
        foreach ($lines as [$code, $tenant, $debit, $credit, $desc]) {
            $acc = $this->account($code, $tenant);
            $db->prepare("INSERT INTO ledger_entries (transaction_ref, account_id, debit, credit, description) VALUES (?,?,?,?,?)")
               ->execute([$ref, $acc, round($debit, 2), round($credit, 2), $desc]);
            $db->prepare("UPDATE ledger_accounts SET balance = balance + ? WHERE id=?")->execute([round($debit - $credit, 2), $acc]);
        }
        return true;
    }

    public function recordSale($tenantId, $paymentId, $amount, $commission) {
        $ref = 'PAY-' . $paymentId;
        $lines = [
            [self::CASH, 0, $amount, 0, 'Customer payment'],
            [self::PAYABLE, $tenantId, 0, $amount, 'Customer payment'],
        ];
        if ($commission > 0) {
            $lines[] = [self::PAYABLE, $tenantId, $commission, 0, 'Platform commission'];
            $lines[] = [self::COMMISSION, 0, 0, $commission, 'Platform commission'];
        }
        return $this->post($ref, $lines);
    }

    public function recordPayout($tenantId, $payoutId, $amount) {
        return $this->post('OUT-' . $payoutId, [
            [self::PAYABLE, $tenantId, $amount, 0, 'Payout to provider'],
            [self::CASH, 0, 0, $amount, 'Payout to provider'],
        ]);
    }

    /** What the platform owes the provider (credits - debits on the payable account). */
    public function providerBalance($tenantId) {
        $s = db()->prepare("SELECT COALESCE(-balance,0) FROM ledger_accounts WHERE tenant_id=? AND account_code=?");
        $s->execute([$tenantId, self::PAYABLE]);
        return (float)$s->fetchColumn();
    }

    public static function commissionRate($tenantId) {
        $s = db()->prepare("SELECT commission_rate FROM tenants WHERE id=?");
        $s->execute([$tenantId]);
        $r = $s->fetchColumn();
        $rate = ($r !== false && $r !== null) ? (float)$r : (float)setting('commission_rate_percent', 10);
        return max(0, min(100, $rate));
    }
}
