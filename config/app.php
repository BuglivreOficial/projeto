<?php

/**
 * General application settings.
 */
$debug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL);

return [
    'debug' => $debug,

    // Reverse proxies whose X-Forwarded-For header may be trusted for the client IP
    // (comma separated list). Empty means only REMOTE_ADDR is used.
    'trusted_proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) ($_ENV['TRUSTED_PROXIES'] ?? ''))),
        static fn (string $ip): bool => $ip !== ''
    )),

    // Production: trust cache/routes.php as-is instead of scanning the controllers on
    // every request. Off in development so controller edits apply immediately. After a
    // deploy, delete cache/routes.php to rebuild it.
    'route_cache' => filter_var($_ENV['ROUTE_CACHE'] ?? !$debug, FILTER_VALIDATE_BOOL),
];
