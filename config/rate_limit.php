<?php

/**
 * Rate limiting.
 *
 * The limiter uses a sliding window counter: the whole decision runs atomically in a single
 * Redis Lua script (one round trip), which removes the burst-at-the-boundary flaw of a fixed
 * window. Redis is the primary store; APCu can act as an in-host fallback during a Redis
 * outage. When no store answers, fail_open decides whether the request is allowed.
 *
 * Every option can be overridden through the environment.
 */

/** Split a comma separated environment value into a trimmed, non-empty list. */
$list = static function (?string $value): array {
    return array_values(array_filter(
        array_map('trim', explode(',', (string) $value)),
        static fn (string $item): bool => $item !== ''
    ));
};

return [
    // Master switch; when off every #[RateLimit] becomes a no-op.
    'enabled' => filter_var($_ENV['RATE_LIMIT_ENABLED'] ?? true, FILTER_VALIDATE_BOOL),

    // Primary store: redis (default), apcu or memory (single-process only, for tests).
    'driver' => $_ENV['RATE_LIMIT_DRIVER'] ?? 'redis',

    // Secondary store used when the primary is unreachable: apcu (default), memory or '' (none).
    'fallback' => $_ENV['RATE_LIMIT_FALLBACK'] ?? 'apcu',

    // Allow the request when no store can answer (fail-open). Set false to fail-closed.
    'fail_open' => filter_var($_ENV['RATE_LIMIT_FAIL_OPEN'] ?? true, FILTER_VALIDATE_BOOL),

    // Prefix of every counter key.
    'prefix' => $_ENV['RATE_LIMIT_PREFIX'] ?? 'rate-limit',

    // Header carrying the caller API key, used as identity when there is no authenticated user.
    'api_key_header' => $_ENV['RATE_LIMIT_API_KEY_HEADER'] ?? 'X-Api-Key',

    // Per-plan attempt overrides, keyed by plan name. They only apply to routes that declare
    // "plans:" in their #[RateLimit] (or that list a plan here). Plans come from the token role
    // (user ⇒ free, vip ⇒ pro, admin/moderador ⇒ admin) and guests are "guest".
    'plans' => [],

    // Progressive blocking: the Nth consecutive violation blocks the client for steps[N-1]
    // seconds (the last step repeats). Only meaningful on routes that opt into the backoff.
    'backoff' => [
        'enabled' => filter_var($_ENV['RATE_LIMIT_BACKOFF_ENABLED'] ?? false, FILTER_VALIDATE_BOOL),
        'steps' => array_map(
            'intval',
            $list($_ENV['RATE_LIMIT_BACKOFF_STEPS'] ?? '30,120,600')
        ),
        'window' => (int) ($_ENV['RATE_LIMIT_BACKOFF_TTL'] ?? 3600),
    ],

    // Brute-force counters added by routes marked with bruteForce: true: one per client IP and,
    // when present, one per account identifier (the first matching body field below).
    'brute_force' => [
        'max' => (int) ($_ENV['RATE_LIMIT_BRUTE_FORCE_MAX'] ?? 10),
        'window' => (int) ($_ENV['RATE_LIMIT_BRUTE_FORCE_WINDOW'] ?? 300),
        'identifier_fields' => ['identifier', 'email', 'username'],
    ],

    // Callers that skip the limit entirely, or are always blocked, by IP or by identity value.
    'ip_whitelist' => $list($_ENV['RATE_LIMIT_IP_WHITELIST'] ?? ''),
    'key_whitelist' => $list($_ENV['RATE_LIMIT_KEY_WHITELIST'] ?? ''),
    'ip_blacklist' => $list($_ENV['RATE_LIMIT_IP_BLACKLIST'] ?? ''),
    'key_blacklist' => $list($_ENV['RATE_LIMIT_KEY_BLACKLIST'] ?? ''),

    // Count throttled requests in Redis (a global total plus a per-route total).
    'metrics' => filter_var($_ENV['RATE_LIMIT_METRICS'] ?? false, FILTER_VALIDATE_BOOL),
];
