<?php
namespace Core\RateLimit;

use Core\Exceptions\TooManyRequestsException;
use Core\Http\Request;
use Core\Http\Route;
use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use Core\Security\AuthenticatedUser;

/**
 * Applies the rate limit of a route after the caller has been authenticated.
 *
 * Enforcement lives here (and is invoked by the Dispatcher) rather than in the Router so the
 * identity can be the authenticated user, an API key or the client IP. It builds the effective
 * rules (route limit, per-plan override, extra windows and brute-force counters), consults the
 * limiter and throws a 429 when any window is exhausted. On success it returns the applied
 * result so the Dispatcher can echo the RateLimit headers on the response.
 */
final class RateLimitMiddleware
{
    private LoggerInterface $logger;

    private BackoffPolicy $backoff;

    public function __construct(
        private RateLimiterInterface $limiter,
        private ClientIdentifier $identifier,
        private PlanResolverInterface $plans,
        private array $config,
        ?LoggerInterface $logger = null,
        private RateLimitMetricsInterface $metrics = new NullRateLimitMetrics()
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->backoff = $this->buildBackoff((array) ($this->config['backoff'] ?? []));
    }

    /**
     * Enforce the route limit and return the applied result, or null when the route is
     * unlimited or the caller is whitelisted.
     * @throws TooManyRequestsException When any window of the route is exhausted
     */
    public function enforce(Route $route, Request $request, ?AuthenticatedUser $user): ?RateLimitResult
    {
        $definition = $route->rateLimit;

        if ($definition === null || !($this->config['enabled'] ?? true)) {
            return null;
        }

        $identity = $this->identifier->identify($request, $user);

        if ($this->isWhitelisted($request, $identity)) {
            return null;
        }

        if ($this->isBlacklisted($request, $identity)) {
            $this->reject(
                RateLimitResult::denied(1, time() + 3600, 3600),
                $identity,
                $request,
                'blacklist:' . $identity->key(),
                new RateLimitRule('blacklist', 1, 3600)
            );
        }

        $rules = $this->rulesFor($definition, $request, $user, $route->path);

        if ($rules === []) {
            return null;
        }

        $now = time();
        $backoff = $this->backoff->enablesBlocking() ? $this->backoff : null;
        $applied = null;

        foreach ($rules as $rule) {
            $key = $this->key($rule, $identity);
            $result = $this->limiter->consume($key, $rule, $now, $backoff);
            $applied ??= $result;

            if (!$result->allowed) {
                $this->reject($result, $identity, $request, $key, $rule);
            }
        }

        return $applied;
    }

    /**
     * Build the rules enforced for this request: the route window (with its plan override),
     * any extra simultaneous windows and, when enabled, the brute-force counters.
     * @param array $definition Rate limit values stored in the route
     * @param string $path Route path, used to namespace the brute-force counters
     * @return RateLimitRule[]
     */
    private function rulesFor(array $definition, Request $request, ?AuthenticatedUser $user, string $path): array
    {
        $maxAttempts = (int) ($definition['maxAttempts'] ?? 60);
        $window = (int) ($definition['window'] ?? 60);

        $routePlans = (array) ($definition['plans'] ?? []);
        $configPlans = (array) ($this->config['plans'] ?? []);

        if ($routePlans !== [] || $configPlans !== []) {
            $plan = $this->plans->resolve($user);
            $override = $routePlans[$plan] ?? $configPlans[$plan] ?? null;

            if (is_numeric($override) && (int) $override > 0) {
                $maxAttempts = (int) $override;
            }
        }

        $rules = [new RateLimitRule('route', $maxAttempts, $window)];

        foreach (array_values((array) ($definition['windows'] ?? [])) as $index => $extra) {
            $max = (int) ($extra['max'] ?? 0);
            $seconds = (int) ($extra['window'] ?? 0);

            if ($max > 0 && $seconds > 0) {
                $rules[] = new RateLimitRule('window-' . $index, $max, $seconds);
            }
        }

        if (!empty($definition['bruteForce'])) {
            $rules = array_merge($rules, $this->bruteForceRules($request, $path));
        }

        return $rules;
    }

    /**
     * Brute-force rules: one counter per client IP and one per account identifier, so a single
     * attacker cannot spray credentials across many accounts from one IP and cannot hammer one
     * account from many IPs. The counters are namespaced by route, so a limit tripped on /login
     * does not leak into /register.
     * @return RateLimitRule[]
     */
    private function bruteForceRules(Request $request, string $path): array
    {
        $settings = (array) ($this->config['brute_force'] ?? []);
        $max = (int) ($settings['max'] ?? 10);
        $window = (int) ($settings['window'] ?? 300);

        if ($max < 1 || $window < 1) {
            return [];
        }

        $rules = [new RateLimitRule('bruteforce-ip:' . $path, $max, $window)];
        $account = $this->accountIdentifier($request, (array) ($settings['identifier_fields'] ?? ['identifier', 'email', 'username']));

        if ($account !== null) {
            $rules[] = new RateLimitRule('bruteforce-account:' . $path, $max, $window, $account);
        }

        return $rules;
    }

    /**
     * @param string[] $fields Body fields tried in order to find the account identifier
     * @return string|null Normalized account identifier, or null when none is present
     */
    private function accountIdentifier(Request $request, array $fields): ?string
    {
        $input = $request->input();

        foreach ($fields as $field) {
            $value = $input[$field] ?? null;

            if (is_string($value) && $value !== '') {
                return strtolower($value);
            }
        }

        return null;
    }

    /**
     * Fully qualified counter key: prefix + rule name + either the caller identity or, for rules
     * that carry a suffix (the brute-force account counter), the suffix alone so the bucket is
     * shared across every IP hammering that account.
     */
    private function key(RateLimitRule $rule, ClientIdentity $identity): string
    {
        $key = ($this->config['prefix'] ?? 'rate-limit') . ':' . $rule->name;

        if ($rule->keySuffix !== null && $rule->keySuffix !== '') {
            return $key . ':' . $rule->keySuffix;
        }

        return $key . ':' . $identity->key();
    }

    private function isWhitelisted(Request $request, ClientIdentity $identity): bool
    {
        return in_array($request->ip, (array) ($this->config['ip_whitelist'] ?? []), true)
            || in_array($identity->value, (array) ($this->config['key_whitelist'] ?? []), true);
    }

    private function isBlacklisted(Request $request, ClientIdentity $identity): bool
    {
        return in_array($request->ip, (array) ($this->config['ip_blacklist'] ?? []), true)
            || in_array($identity->value, (array) ($this->config['key_blacklist'] ?? []), true);
    }

    /**
     * Log the throttle, bump the metrics and abort with a 429 carrying the rate limit headers.
     */
    private function reject(
        RateLimitResult $result,
        ClientIdentity $identity,
        Request $request,
        string $key,
        RateLimitRule $rule
    ): never {
        $this->logger->warning('Rate limit exceeded.', [
            'key' => $key,
            'rule' => $rule->name,
            'path' => $request->path,
            'ip' => $request->ip,
            'identity' => $identity->key(),
            'retry_after' => $result->retryAfter,
            'blocked' => $result->blocked,
        ]);

        $this->metrics->blocked($key, $request->path, $identity->key());

        throw new TooManyRequestsException(
            $result->retryAfter,
            $result->limit,
            $result->remaining,
            $result->resetAt
        );
    }

    /**
     * @param array $config Backoff section of the rate limit config
     */
    private function buildBackoff(array $config): BackoffPolicy
    {
        if (empty($config['enabled'])) {
            return new BackoffPolicy([]);
        }

        return new BackoffPolicy(
            array_map('intval', array_values((array) ($config['steps'] ?? []))),
            (int) ($config['window'] ?? 3600)
        );
    }
}
