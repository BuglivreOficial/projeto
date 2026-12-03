-- VIP state of an account: NULL means there is no active subscription, a timestamp marks the end
-- of the paid VIP window (compared with the current time by the application, in its own timezone).
ALTER TABLE users ADD COLUMN vip_expires_at TIMESTAMP NULL DEFAULT NULL AFTER email_verified_at;
