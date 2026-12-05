-- NetBill Cloud schema (MySQL 8 / MariaDB 10.5+).  Import:  mysql -u root -p netbill_cloud < schema.sql
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tenants (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid          CHAR(32) NOT NULL UNIQUE,
  slug          VARCHAR(60) NULL UNIQUE,
  business_name VARCHAR(150) NOT NULL,
  owner_name    VARCHAR(150) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  phone         VARCHAR(30) NOT NULL,
  status        ENUM('PENDING_VERIFICATION','ACTIVE','SUSPENDED') NOT NULL DEFAULT 'PENDING_VERIFICATION',
  commission_rate DECIMAL(5,2) NULL COMMENT 'NULL = use system default',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tenant_users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id     INT UNSIGNED NOT NULL,
  role          ENUM('SuperAdmin','ProviderOwner','Staff') NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS system_settings (
  setting_key   VARCHAR(80) PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  description   VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subscription_plans (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(60) NOT NULL,
  price_monthly DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_routers   INT NOT NULL DEFAULT 1,
  max_locations INT NOT NULL DEFAULT 1,
  max_staff     INT NOT NULL DEFAULT 1,
  is_active     TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tenant_subscriptions (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id  INT UNSIGNED NOT NULL,
  plan_id    INT UNSIGNED NOT NULL,
  status     ENUM('ACTIVE','EXPIRED','CANCELLED') NOT NULL DEFAULT 'ACTIVE',
  start_date DATE NOT NULL,
  end_date   DATE NOT NULL,
  INDEX (tenant_id, status),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  FOREIGN KEY (plan_id) REFERENCES subscription_plans(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS locations (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id  INT UNSIGNED NOT NULL,
  name       VARCHAR(120) NOT NULL,
  address    VARCHAR(255) NULL,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (tenant_id),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS routers (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id      INT UNSIGNED NOT NULL,
  location_id    INT UNSIGNED NULL,
  name           VARCHAR(120) NOT NULL,
  ip_address     VARCHAR(100) NOT NULL,
  api_port       INT NOT NULL DEFAULT 8728,
  username       VARCHAR(80) NOT NULL,
  password_enc   TEXT NOT NULL COMMENT 'AES-256-GCM, see Security.php',
  nas_identifier VARCHAR(100) NULL COMMENT 'RADIUS NAS-IP/identifier as the router reports it',
  hotspot_host   VARCHAR(190) NULL COMMENT 'host in the hotspot login URL; portal only auto-logs-in to registered hosts',
  status         ENUM('UNKNOWN','ONLINE','OFFLINE') NOT NULL DEFAULT 'UNKNOWN',
  last_checked   DATETIME NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (tenant_id),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS internet_packages (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id        INT UNSIGNED NOT NULL,
  name             VARCHAR(120) NOT NULL,
  type             ENUM('TIME','DATA') NOT NULL DEFAULT 'TIME',
  duration_minutes INT NOT NULL DEFAULT 60 COMMENT 'TIME: airtime after first login. DATA: validity window',
  data_limit_mb    INT NULL,
  speed_up_kbps    INT NOT NULL,
  speed_down_kbps  INT NOT NULL,
  price            DECIMAL(10,2) NOT NULL,
  is_active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (tenant_id, is_active),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customers (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id   INT UNSIGNED NOT NULL,
  phone       VARCHAR(20) NOT NULL,
  email       VARCHAR(190) NULL,
  mac_address VARCHAR(17) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer (tenant_id, phone),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id             INT UNSIGNED NOT NULL,
  package_id            INT UNSIGNED NULL,
  customer_id           INT UNSIGNED NULL,
  public_token          CHAR(32) NOT NULL UNIQUE COMMENT 'unguessable id used in customer-facing URLs',
  phone                 VARCHAR(20) NOT NULL,
  amount                DECIMAL(10,2) NOT NULL,
  method                VARCHAR(20) NOT NULL DEFAULT 'MPESA_STK',
  transaction_ref       VARCHAR(40) NOT NULL UNIQUE,
  checkout_request_id   VARCHAR(80) NULL UNIQUE,
  merchant_request_id   VARCHAR(80) NULL,
  mpesa_receipt_number  VARCHAR(30) NULL UNIQUE,
  status                ENUM('PENDING','COMPLETED','FAILED','CANCELLED','EXPIRED','REVIEW') NOT NULL DEFAULT 'PENDING',
  result_desc           VARCHAR(255) NULL,
  mac_address           VARCHAR(17) NULL,
  created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at               DATETIME NULL,
  INDEX (tenant_id, status, created_at),
  INDEX (status, created_at),
  INDEX (phone),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS access_accounts (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id        INT UNSIGNED NOT NULL,
  package_id       INT UNSIGNED NOT NULL,
  source           ENUM('MPESA','VOUCHER') NOT NULL,
  payment_id       INT UNSIGNED NULL,
  batch_label      VARCHAR(60) NULL,
  username         VARCHAR(20) NOT NULL UNIQUE,
  password         VARCHAR(20) NOT NULL,
  status           ENUM('READY','ACTIVE','EXPIRED','DEPLETED','REVOKED') NOT NULL DEFAULT 'READY',
  phone            VARCHAR(20) NULL,
  mac_address      VARCHAR(17) NULL,
  duration_minutes INT NOT NULL,
  data_limit_bytes BIGINT UNSIGNED NULL,
  bytes_used       BIGINT UNSIGNED NOT NULL DEFAULT 0,
  redeem_by        DATETIME NULL COMMENT 'unused voucher shelf life',
  activated_at     DATETIME NULL,
  expires_at       DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (tenant_id, source, status),
  INDEX (payment_id),
  INDEX (status, expires_at),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  FOREIGN KEY (package_id) REFERENCES internet_packages(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS network_sessions (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id      BIGINT UNSIGNED NOT NULL,
  tenant_id       INT UNSIGNED NOT NULL,
  acct_session_id VARCHAR(64) NOT NULL,
  username        VARCHAR(20) NOT NULL,
  mac_address     VARCHAR(17) NULL,
  ip_address      VARCHAR(45) NULL,
  nas_ip          VARCHAR(100) NOT NULL DEFAULT '',
  start_time      DATETIME NOT NULL,
  last_update     DATETIME NOT NULL,
  end_time        DATETIME NULL,
  input_octets    BIGINT UNSIGNED NOT NULL DEFAULT 0,
  output_octets   BIGINT UNSIGNED NOT NULL DEFAULT 0,
  session_status  ENUM('ACTIVE','CLOSED') NOT NULL DEFAULT 'ACTIVE',
  UNIQUE KEY uq_session (nas_ip, acct_session_id),
  INDEX (tenant_id, session_status),
  INDEX (account_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ledger_accounts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id    INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = platform account',
  account_code INT NOT NULL,
  account_name VARCHAR(80) NOT NULL,
  account_type ENUM('ASSET','LIABILITY','REVENUE','EXPENSE') NOT NULL,
  balance      DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'debits minus credits',
  UNIQUE KEY uq_account (tenant_id, account_code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ledger_entries (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transaction_ref VARCHAR(40) NOT NULL,
  account_id      INT UNSIGNED NOT NULL,
  debit           DECIMAL(14,2) NOT NULL DEFAULT 0,
  credit          DECIMAL(14,2) NOT NULL DEFAULT 0,
  description     VARCHAR(255) NOT NULL DEFAULT '',
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (transaction_ref),
  INDEX (account_id, created_at),
  FOREIGN KEY (account_id) REFERENCES ledger_accounts(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payouts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id    INT UNSIGNED NOT NULL,
  amount       DECIMAL(12,2) NOT NULL,
  phone        VARCHAR(20) NOT NULL,
  status       ENUM('REQUESTED','PAID','REJECTED') NOT NULL DEFAULT 'REQUESTED',
  mpesa_ref    VARCHAR(40) NULL,
  note         VARCHAR(255) NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at DATETIME NULL,
  INDEX (tenant_id, status),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mpesa_callbacks (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  checkout_request_id VARCHAR(80) NULL,
  payload    MEDIUMTEXT NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (checkout_request_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rate_limits (
  rl_key       VARCHAR(120) PRIMARY KEY,
  hits         INT NOT NULL DEFAULT 1,
  window_start DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  tenant_id   INT UNSIGNED NULL,
  action      VARCHAR(80) NOT NULL,
  entity_type VARCHAR(40) NULL,
  entity_id   VARCHAR(40) NULL,
  ip_address  VARCHAR(45) NULL,
  user_agent  VARCHAR(255) NULL,
  details_json TEXT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (tenant_id, created_at)
) ENGINE=InnoDB;
