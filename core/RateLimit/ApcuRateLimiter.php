<?php
namespace Core\RateLimit;

/**
 * APCu-backed rate limiter used as an in-host fallback when Redis is unavailable.
 *
 * APCu is shared by every FastCGI worker of the same server, so it keeps the limit effective
 * during a Redis outage. A short spin lock makes the read-compute-write of the sliding window
 * atomic. Requires the apcu extension (and apc.enable_cli for CLI runs).
 */
final class ApcuRateLimiter extends SlidingWindowRateLimiter
{
    public function __construct(private string $prefix = 'rate-limit') {}

    public function isAvailable(): bool
    {
        return function_exists('apcu_fetch') && apcu_enabled();
    }

    protected function read(string $key, int $now): ?int
    {
        $entry = apcu_fetch($this->prefix . ':' . $key);

        if (!is_array($entry) || (int) ($entry['expires'] ?? 0) <= $now) {
            return null;
        }

        return (int) $entry['value'];
    }

    protected function increment(string $key, int $ttl, int $now): int
    {
        $value = ($this->read($key, $now) ?? 0) + 1;
        $this->write($key, $value, $ttl, $now);

        return $value;
    }

    protected function write(string $key, int $value, int $ttl, int $now): void
    {
        apcu_store($this->prefix . ':' . $key, ['value' => $value, 'expires' => $now + $ttl], $ttl);
    }

    protected function forget(string $key): void
    {
        apcu_delete($this->prefix . ':' . $key);
    }

    protected function withLock(string $key, callable $operation): mixed
    {
        $lock = $this->prefix . ':lock:' . $key;
        $acquired = false;

        for ($attempt = 0; $attempt < 100 && !$acquired; $attempt++) {
            $acquired = apcu_add($lock, 1, 5);

            if (!$acquired) {
                usleep(1000);
            }
        }

        try {
            return $operation();
        } finally {
            if ($acquired) {
                apcu_delete($lock);
            }
        }
    }
}
