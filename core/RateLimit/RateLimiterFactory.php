<?php
namespace Core\RateLimit;

use Core\Log\LoggerInterface;
use InvalidArgumentException;
use Predis\Client;

/**
 * Builds the rate limiter and its middleware from the config/rate_limit.php values, keeping the
 * wiring out of the controllers and the Application boot code.
 */
final class RateLimiterFactory
{
    /**
     * @param Client|null $redis Redis client (required by the redis driver)
     * @param array $config rate_limit config section
     */
    public static function limiter(?Client $redis, LoggerInterface $logger, array $config): RateLimiterInterface
    {
        $prefix = (string) ($config['prefix'] ?? 'rate-limit');

        $primary = match ((string) ($config['driver'] ?? 'redis')) {
            'apcu' => new ApcuRateLimiter($prefix),
            'memory' => new InMemoryRateLimiter(),
            'redis' => self::redisLimiter($redis),
            default => self::redisLimiter($redis),
        };

        $fallback = match ((string) ($config['fallback'] ?? '')) {
            'apcu' => new ApcuRateLimiter($prefix),
            'memory' => new InMemoryRateLimiter(),
            default => null,
        };

        return new FallbackRateLimiter($primary, $fallback, (bool) ($config['fail_open'] ?? true), $logger);
    }

    /**
     * @param array $config rate_limit config section
     * @param PlanResolverInterface|null $plans Plan resolver, or null to use the role-based default
     */
    public static function middleware(
        LoggerInterface $logger,
        array $config,
        RateLimiterInterface $limiter,
        ?PlanResolverInterface $plans = null,
        ?RateLimitMetricsInterface $metrics = null
    ): RateLimitMiddleware {
        return new RateLimitMiddleware(
            $limiter,
            new ClientIdentifier((string) ($config['api_key_header'] ?? 'X-Api-Key')),
            $plans ?? new RolePlanResolver(),
            $config,
            $logger,
            $metrics ?? new NullRateLimitMetrics()
        );
    }

    private static function redisLimiter(?Client $redis): RateLimiterInterface
    {
        if ($redis === null) {
            throw new InvalidArgumentException('The redis rate limit driver requires a Redis client.');
        }

        return new RedisRateLimiter($redis);
    }
}
