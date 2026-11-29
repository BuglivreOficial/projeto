-- Ban state used by the administration endpoints: NULL means active, a timestamp means banned.
ALTER TABLE users ADD COLUMN banned_at TIMESTAMP NULL DEFAULT NULL AFTER role;
