<?php
namespace Core\RateLimit;

/**
 * Process-local rate limiter backed by an array. Intended for tests and for single-process
 * setups; it is not shared across workers, so it must not be the primary store in production.
 */
final class InMemoryRateLimiter extends SlidingWindowRateLimiter
{
    /** @var array<string, array{value: int, expires: int}> */
    private array $store = [];

    public function isAvailable(): bool
    {
        return true;
    }

    protected function read(string $key, int $now): ?int
    {
        $entry = $this->store[$key] ?? null;

        if ($entry === null || $entry['expires'] <= $now) {
            unset($this->store[$key]);

            return null;
        }

        return $entry['value'];
    }

    protected function increment(string $key, int $ttl, int $now): int
    {
        $value = ($this->read($key, $now) ?? 0) + 1;
        $this->store[$key] = ['value' => $value, 'expires' => $now + $ttl];

        return $value;
    }

    protected function write(string $key, int $value, int $ttl, int $now): void
    {
        $this->store[$key] = ['value' => $value, 'expires' => $now + $ttl];
    }

    protected function forget(string $key): void
    {
        unset($this->store[$key]);
    }

    protected function withLock(string $key, callable $operation): mixed
    {
        return $operation();
    }
}
