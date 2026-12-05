-- Run after schema.sql. Creates the platform tenant (id 1) and defaults.
-- Create the super-admin login with:  php database/create-admin.php you@example.com
INSERT IGNORE INTO tenants (id, uuid, slug, business_name, owner_name, email, phone, status)
VALUES (1, REPLACE(UUID(),'-',''), 'platform', 'NetBill Platform', 'Platform Owner', 'platform@localhost', '254700000000', 'ACTIVE');

INSERT IGNORE INTO subscription_plans (id, name, price_monthly, max_routers, max_locations, max_staff) VALUES
 (1, 'Starter',  0,    1,  1,  2),
 (2, 'Growth',   1500, 5,  5,  10),
 (3, 'Business', 4500, 25, 25, 50);

INSERT IGNORE INTO system_settings (setting_key, setting_value, description) VALUES
 ('commission_rate_percent', '10',  'Platform commission on each sale (%). A provider can have its own override.'),
 ('min_payout_kes',          '500', 'Smallest payout a provider may request (KES)'),
 ('voucher_shelf_life_days', '30',  'Days an unused voucher stays valid'),
 ('payment_pending_ttl_minutes', '10', 'Minutes before an unanswered M-Pesa prompt is marked expired'),
 ('mac_lock',                '1',   '1 = a code works on the first device that uses it only; 0 = any device'),
 ('trial_days',              '14',  'Free trial days given to a newly approved provider');
