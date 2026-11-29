-- Token generation counter: incremented when a token must stop being accepted
-- (role change, ban or password change), invalidating every previously issued token.
ALTER TABLE users ADD COLUMN token_version INT NOT NULL DEFAULT 0 AFTER banned_at;
