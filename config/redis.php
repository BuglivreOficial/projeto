<?php

/**
 * Redis connection (used by the rate limit and caches).
 * Override it through the REDIS_URL environment variable.
 */
return $_ENV['REDIS_URL'] ?? 'redis://127.0.0.1:6379';
