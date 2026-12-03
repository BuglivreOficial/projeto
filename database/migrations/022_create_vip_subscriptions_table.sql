-- VIP subscription: one row per checkout. It stores the pending PIX charge and, once the provider
-- webhook confirms the payment, the paid state together with the VIP window it unlocked.
-- Removing a user drops the matching subscriptions automatically.
CREATE TABLE IF NOT EXISTS vip_subscriptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    provider VARCHAR(30) NOT NULL DEFAULT 'stripe',
    provider_id VARCHAR(120) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    amount INT UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'BRL',
    qr_code TEXT NULL,
    qr_code_png VARCHAR(512) NULL,
    qr_code_svg VARCHAR(512) NULL,
    qr_expires_at TIMESTAMP NULL DEFAULT NULL,
    paid_at TIMESTAMP NULL DEFAULT NULL,
    vip_expires_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY vip_subscriptions_provider_id_unique (provider_id),
    CONSTRAINT vip_subscriptions_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
