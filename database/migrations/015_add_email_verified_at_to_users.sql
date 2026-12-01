-- Email confirmation state: NULL means the address is still unverified,
-- a timestamp means it was confirmed through the verification flow.
ALTER TABLE users ADD COLUMN email_verified_at TIMESTAMP NULL DEFAULT NULL AFTER token_version;
