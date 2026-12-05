# NetBill Cloud (improved) — multi-tenant WiFi billing for MikroTik hotspots

Customers connect to a hotspot, pay with **M-Pesa STK Push** (or type a **voucher code**), and the router lets them online for the time/data they bought. Providers (hotspot owners) manage packages, vouchers, routers and see their sales; the platform takes a commission and pays providers out.

```
Phone ──▶ MikroTik hotspot ──redirect──▶ portal/ (pick package, pay)
                │                              │ STK Push            ▲ callback
                │ login (code)                 ▼                     │
                ▼                          Safaricom Daraja ───────▶ api/mpesa.php ──▶ ledger + access code
          FreeRADIUS ──rlm_rest──▶ api/radius.php  (authorize / accounting)
```

## Requirements
PHP 8.1+ (`pdo_mysql`, `curl`, `openssl`, Argon2), MySQL 8 / MariaDB 10.5+, Apache with `mod_rewrite` (or equivalent rules), FreeRADIUS 3.x with `rlm_rest`, HTTPS domain (Safaricom only calls HTTPS callbacks).

## Install
1. Upload; point the web root at this folder. Make `storage/` writable by the web user.
2. `mysql -u root -p -e "CREATE DATABASE netbill_cloud CHARACTER SET utf8mb4"` then import `database/schema.sql` and `database/seed.sql`.
3. `cp config/.env.example config/.env` and fill it in. Generate secrets with `php -r "echo bin2hex(random_bytes(32));"` for `APP_KEY`, `MPESA_CALLBACK_SECRET`, `RADIUS_API_KEY`. **Never change `APP_KEY` after go-live** (router passwords are encrypted with it).
4. `php database/create-admin.php you@example.com` to create the platform admin, then sign in at `/login.php` → `/admin/`.
5. Cron, every minute: `* * * * * php /path/to/netbill/cron/run.php`
6. Register a test provider at `/register.php`, approve it under Admin → Providers (starts a free trial), sign in as the provider, add a **package** and a **router**.

## M-Pesa
Daraja app with STK Push. In `.env`: consumer key/secret, shortcode, passkey. Paybill → `MPESA_TXN_TYPE=CustomerPayBillOnline`; Till → `CustomerBuyGoodsOnline`. The callback URL is built automatically as `APP_URL/api/mpesa.php?k=MPESA_CALLBACK_SECRET`. Test in `sandbox` first, then set `MPESA_ENV=production`. Payments whose callback never arrives are settled by the cron job through the STK Query API.

## FreeRADIUS (`rlm_rest`)
`mods-available/rest` (adjust domain/key; verify option names against your FreeRADIUS version):
```
rest {
    connect_uri = "https://portal.example.com/api/radius.php"
    authorize {
        uri    = "${..connect_uri}?action=authorize&key=YOUR_RADIUS_API_KEY"
        method = 'post'
        body   = 'post'
        data   = 'username=%{urlencode:%{User-Name}}&password=%{urlencode:%{User-Password}}&mac=%{urlencode:%{Calling-Station-Id}}&nas=%{urlencode:%{NAS-IP-Address}}'
    }
    accounting {
        uri    = "${..connect_uri}?action=accounting&key=YOUR_RADIUS_API_KEY"
        method = 'post'
        body   = 'post'
        data   = 'status=%{Acct-Status-Type}&username=%{urlencode:%{User-Name}}&session_id=%{Acct-Session-Id}&mac=%{urlencode:%{Calling-Station-Id}}&ip=%{Framed-IP-Address}&nas=%{NAS-IP-Address}&in=%{Acct-Input-Octets}&out=%{Acct-Output-Octets}&in_g=%{Acct-Input-Gigawords}&out_g=%{Acct-Output-Gigawords}'
    }
}
```
Enable the module (`ln -s ../mods-available/rest mods-enabled/rest`), add `rest` to the `authorize { }` and `accounting { }` sections of `sites-enabled/default` (before `pap`/`chap`), remove `sql`, and add the MikroTik router as a client in `clients.conf`. HTTP 401 from the API = reject. The API returns `Cleartext-Password`, so both PAP and CHAP work.
Reply attributes sent: `Session-Timeout`, `Mikrotik-Rate-Limit` (upload/download), `Acct-Interim-Interval`, and for data packages `Mikrotik-Total-Limit(-Gigawords)`. If your FreeRADIUS dictionary lacks the Total-Limit attributes, remove those lines from `Access::authorize`; the cron job still disconnects customers whose data is finished.

## MikroTik
```
/radius add service=hotspot address=<FREERADIUS_IP> secret=<shared-secret> timeout=3s
/ip hotspot profile set [find] use-radius=yes radius-accounting=yes radius-interim-update=received login-by=http-chap,http-pap
/ip hotspot user profile set default shared-users=1
# let unauthenticated phones reach the portal (and Safaricom needs nothing - the prompt is on the phone)
/ip hotspot walled-garden add dst-host=portal.example.com
```
Replace the hotspot's `login.html` with a redirect to the portal (use the URL-encoded `-esc` variables your RouterOS version provides):
```html
<html><head><meta http-equiv="refresh" content="0; url=https://portal.example.com/portal/?t=PROVIDER_SLUG&mac=$(mac)&ip=$(ip)&link-login=$(link-login-esc)"></head></html>
```
`PROVIDER_SLUG` is shown in Admin → Providers. In Provider → Routers, set **Hotspot login host** to the host in the router's login URL (e.g. `192.168.88.1` or `login.wifi`). The portal only auto-logs-in customers to registered hosts. Use a dedicated read/API-only user for the NetBill API connection, reachable over VPN.

## How access works
* A paid package or a voucher becomes an **access code** (8 chars, e.g. `K7M2QX9A`). Username = password = code.
* **Time** packages: the clock starts at first login. **Data** packages: allowance + validity window. Unused vouchers expire after `voucher_shelf_life_days`.
* One code = one device (first device wins; toggle `mac_lock` in Admin → Settings).
* Customers who lose connection can recover their code with phone + M-Pesa code on the portal ("Paid already?").

## Money flow (double-entry ledger)
Sale: Dr Platform Cash / Cr Provider Payable; commission: Dr Provider Payable / Cr Commission Revenue. Provider requests a payout; admin sends the money and records the M-Pesa reference, which posts Dr Provider Payable / Cr Platform Cash. Admin → Ledger shows a live trial-balance check.

See `docs/ANALYSIS.md` for what was wrong in the original and what changed.
