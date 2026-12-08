<?php
namespace Core\RateLimit;

use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use Throwable;

/**
 * Tries the primary store, then an optional fallback, and finally honours the fail-open policy.
 *
 * A Redis outage must never take the API down: the failure is logged, the optional fallback
 * (APCu) keeps enforcing the limit while it can, and when no store answers the request is
 * allowed or denied according to config.rate_limit.fail_open.
 */
final class FallbackRateLimiter implements RateLimiterInterface
{
    private LoggerInterface $logger;

    public function __construct(
        private RateLimiterInterface $primary,
        private ?RateLimiterInterface $fallback = null,
        private bool $failOpen = true,
        ?LoggerInterface $logger = null
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function consume(string $key, RateLimitRule $rule, int $now, ?BackoffPolicy $backoff = null): RateLimitResult
    {
        $result = $this->attempt($this->primary, 'primary', $key, $rule, $now, $backoff);

        if ($result !== null) {
            return $result;
        }

        $result = $this->attempt($this->fallback, 'fallback', $key, $rule, $now, $backoff);

        if ($result !== null) {
            return $result;
        }

        $this->logger->warning('No rate limiter backend available; applying fail-open policy.', [
            'fail_open' => $this->failOpen,
            'rule' => $rule->name,
            'key' => $key,
        ]);

        $resetAt = $now + $rule->window;

        return $this->failOpen
            ? RateLimitResult::allowed($rule->maxAttempts, $rule->maxAttempts, $resetAt)
            : RateLimitResult::denied($rule->maxAttempts, $resetAt, $rule->window);
    }

    public function reset(string $key, RateLimitRule $rule): void
    {
        foreach ([$this->primary, $this->fallback] as $backend) {
            if ($backend === null) {
                continue;
            }

            try {
                $backend->reset($key, $rule);
            } catch (Throwable $exception) {
                $this->logger->error('Rate limiter reset failed.', ['exception' => $exception, 'key' => $key]);
            }
        }
    }

    public function isAvailable(): bool
    {
        return $this->primary->isAvailable() || ($this->fallback?->isAvailable() ?? false);
    }

    /**
     * Run one backend, returning null when it is unavailable or throws.
     * @param string $role Role of the backend, only used for the log message
     * @return RateLimitResult|null Result, or null when the backend could not answer
     */
    private function attempt(
        ?RateLimiterInterface $backend,
        string $role,
        string $key,
        RateLimitRule $rule,
        int $now,
        ?BackoffPolicy $backoff
    ): ?RateLimitResult {
        if ($backend === null) {
            return null;
        }

        try {
            if (!$backend->isAvailable()) {
                $this->logger->warning('Rate limiter backend is not available.', ['role' => $role, 'key' => $key]);

                return null;
            }

            return $backend->consume($key, $rule, $now, $backoff);
        } catch (Throwable $exception) {
            $this->logger->error('Rate limiter backend failed.', [
                'role' => $role,
                'key' => $key,
                'exception' => $exception,
            ]);

            return null;
        }
    }
}
