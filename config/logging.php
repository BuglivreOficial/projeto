<?php

/**
 * Logging settings.
 *
 * Records are written as daily JSON files. The environment decides how verbose
 * the application is: debug in development, only the essential levels in
 * production. Every value can be overridden through the LOG_* environment
 * variables; an empty value falls back to the default.
 */
$debug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL);

return [
    'level' => ($_ENV['LOG_LEVEL'] ?? '') ?: ($debug ? 'debug' : 'warning'),
    'channel' => ($_ENV['LOG_CHANNEL'] ?? '') ?: 'app',
    'directory' => ($_ENV['LOG_DIRECTORY'] ?? '') ?: dirname(__DIR__) . '/storage/logs',
    'redis_buffer' => filter_var($_ENV['LOG_REDIS_BUFFER'] ?? false, FILTER_VALIDATE_BOOL),
    'redis_key' => ($_ENV['LOG_REDIS_KEY'] ?? '') ?: 'logs:buffer',
    'redis_max' => (int) ($_ENV['LOG_REDIS_MAX'] ?? 10000),
];
