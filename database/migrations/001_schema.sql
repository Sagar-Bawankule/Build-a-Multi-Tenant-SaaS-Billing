-- billing_saas schema

CREATE DATABASE IF NOT EXISTS billing_saas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE billing_saas;

CREATE TABLE IF NOT EXISTS tenants (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120) NOT NULL,
    slug       VARCHAR(80)  NOT NULL UNIQUE,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS plans (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80)  NOT NULL,
    price_paise INT UNSIGNED NOT NULL COMMENT 'price in paise',
    user_limit  INT UNSIGNED NOT NULL DEFAULT 5
);

CREATE TABLE IF NOT EXISTS subscriptions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    plan_id     INT UNSIGNED NOT NULL,
    status      VARCHAR(20)  NOT NULL DEFAULT 'TRIAL',
    started_at  DATETIME     NOT NULL,
    renews_at   DATETIME     NOT NULL,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id),
    FOREIGN KEY (plan_id)   REFERENCES plans(id)
);

CREATE TABLE IF NOT EXISTS invoices (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id    INT UNSIGNED NOT NULL,
    total_paise  INT NOT NULL,
    status       VARCHAR(20)  NOT NULL DEFAULT 'UNPAID',
    generated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id)
);

CREATE TABLE IF NOT EXISTS invoice_items (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id  INT UNSIGNED NOT NULL,
    description VARCHAR(200) NOT NULL,
    amount_paise INT NOT NULL,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id)
);

CREATE TABLE IF NOT EXISTS usage_records (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id   INT UNSIGNED NOT NULL,
    user_count  INT UNSIGNED NOT NULL,
    recorded_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tenant_id) REFERENCES tenants(id)
);

-- Seed data
INSERT IGNORE INTO tenants (id, name, slug) VALUES (1, 'Acme Corp', 'acme');
INSERT IGNORE INTO plans   (id, name, price_paise, user_limit) VALUES
    (1, 'Starter', 99900,  5),
    (2, 'Growth',  299900, 20),
    (3, 'Pro',    499900, 100);
INSERT IGNORE INTO subscriptions (id, tenant_id, plan_id, status, started_at, renews_at)
    VALUES (1, 1, 1, 'TRIAL', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY));
