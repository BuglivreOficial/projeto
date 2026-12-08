<?php
namespace Core\RateLimit;

/**
 * No-op metrics used when no metrics backend is configured.
 */
final class NullRateLimitMetrics implements RateLimitMetricsInterface
{
    public function blocked(string $key, string $route, string $identity): void
    {
        // Intentionally empty.
    }
}
