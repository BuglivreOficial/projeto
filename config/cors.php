<?php

/**
 * Cross-Origin Resource Sharing settings.
 *
 * The browser only applies the CORS rules to requests coming from another origin, so this is what
 * lets a frontend hosted on a different domain consume the API. Origins are a comma separated list
 * ("*" allows any origin) and can be overridden through the CORS_* environment variables.
 */
return [
    'allowed_origins' => array_values(array_filter(
        array_map('trim', explode(',', $_ENV['CORS_ALLOWED_ORIGINS'] ?? '*'))
    )),
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_headers' => ['Content-Type', 'Authorization', 'Accept'],
    'allow_credentials' => filter_var($_ENV['CORS_ALLOW_CREDENTIALS'] ?? false, FILTER_VALIDATE_BOOL),
    'max_age' => (int) ($_ENV['CORS_MAX_AGE'] ?? 86400),
];
