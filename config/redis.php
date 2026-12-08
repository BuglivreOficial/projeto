<?php

/**
 * Redis connection (used by the rate limit and caches).
 * Override it through the REDIS_URL environment variable.
 *
 * The "persistent=1" query flag keeps the socket open across requests of the same
 * worker, so the TCP handshake is not paid on every request (Predis reads it back
 * from the URI query string).
 */
$url = $_ENV['REDIS_URL'] ?? 'redis://127.0.0.1:6379';

if (!str_contains($url, 'persistent=')) {
    $url .= (str_contains($url, '?') ? '&' : '?') . 'persistent=1';
}

return $url;
