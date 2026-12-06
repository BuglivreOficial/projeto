<?php

/**
 * General application settings.
 */
return [
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL),

    // Reverse proxies whose X-Forwarded-For header may be trusted for the client IP
    // (comma separated list). Empty means only REMOTE_ADDR is used.
    'trusted_proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) ($_ENV['TRUSTED_PROXIES'] ?? ''))),
        static fn (string $ip): bool => $ip !== ''
    )),
];
