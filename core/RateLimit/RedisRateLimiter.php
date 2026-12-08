<?php
namespace Core\RateLimit;

use Predis\Client;

/**
 * Redis-backed Sliding Window Counter.
 *
 * The whole decision (block check, weighted estimate of the previous window, consume and the
 * progressive backoff) runs inside a single Lua script, so it costs exactly one round trip and
 * is atomic: concurrent requests can never race past the limit.
 */
final class RedisRateLimiter implements RateLimiterInterface
{
    /**
     * KEYS: 1 current-window counter, 2 previous-window counter, 3 block key, 4 violation counter
     * ARGV: 1 limit, 2 window, 3 now, 4 backoff steps CSV, 5 violation TTL
     */
    private const SCRIPT = <<<'LUA'
local limit = tonumber(ARGV[1])
local window = tonumber(ARGV[2])
local now = tonumber(ARGV[3])

local blockTtl = redis.call('TTL', KEYS[3])
if blockTtl > 0 then
    return {0, limit, 0, now + blockTtl, blockTtl, 1}
end

local curr = tonumber(redis.call('GET', KEYS[1]) or '0')
local prev = tonumber(redis.call('GET', KEYS[2]) or '0')
local elapsed = now % window
local weight = (window - elapsed) / window
local estimate = math.floor(prev * weight) + curr
local resetAt = now - elapsed + window

if estimate >= limit then
    local retryAfter = resetAt - now
    if retryAfter < 0 then retryAfter = 0 end
    local hardBlocked = 0

    if ARGV[4] ~= '' then
        local steps = {}
        for value in string.gmatch(ARGV[4], '([^,]+)') do
            steps[#steps + 1] = tonumber(value)
        end

        if #steps > 0 then
            local violations = redis.call('INCR', KEYS[4])
            redis.call('EXPIRE', KEYS[4], tonumber(ARGV[5]))
            local index = violations
            if index > #steps then index = #steps end
            local blockSecs = steps[index]

            if blockSecs > 0 then
                redis.call('SETEX', KEYS[3], blockSecs, 1)
                retryAfter = blockSecs
                hardBlocked = 1
            end
        end
    end

    return {0, limit, 0, resetAt, retryAfter, hardBlocked}
end

local current = redis.call('INCR', KEYS[1])
if current == 1 then
    redis.call('EXPIRE', KEYS[1], window * 2)
end

local remaining = limit - (estimate + 1)
if remaining < 0 then remaining = 0 end
return {1, limit, remaining, resetAt, 0, 0}
LUA;

    public function __construct(private Client $client) {}

    public function consume(string $key, RateLimitRule $rule, int $now, ?BackoffPolicy $backoff = null): RateLimitResult
    {
        $window = $rule->window;
        $index = intdiv($now, $window);

        $steps = $backoff !== null && $backoff->enablesBlocking() ? implode(',', $backoff->steps) : '';
        $violationTtl = $backoff?->violationTtl ?? 3600;

        /** @var array<int, int|string> $response */
        $response = $this->client->eval(
            self::SCRIPT,
            4,
            $key . ':' . $index,
            $key . ':' . ($index - 1),
            $key . ':block',
            $key . ':viol',
            $rule->maxAttempts,
            $window,
            $now,
            $steps,
            $violationTtl
        );

        $allowed = (int) ($response[0] ?? 0) === 1;
        $limit = (int) ($response[1] ?? $rule->maxAttempts);
        $remaining = (int) ($response[2] ?? 0);
        $resetAt = (int) ($response[3] ?? $now);
        $retryAfter = (int) ($response[4] ?? 0);
        $blocked = (int) ($response[5] ?? 0) === 1;

        return $allowed
            ? RateLimitResult::allowed($limit, $remaining, $resetAt)
            : RateLimitResult::denied($limit, $resetAt, $retryAfter, $blocked);
    }

    public function reset(string $key, RateLimitRule $rule): void
    {
        $index = intdiv(time(), $rule->window);

        $this->client->del(
            $key . ':' . $index,
            $key . ':' . ($index - 1),
            $key . ':block',
            $key . ':viol'
        );
    }

    public function isAvailable(): bool
    {
        // Probing with PING would double the round trips on the hot path; consume() raises the
        // connection error instead and the FallbackRateLimiter reacts to it.
        return true;
    }
}
