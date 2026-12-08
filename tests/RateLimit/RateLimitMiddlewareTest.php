<?php
namespace Tests\RateLimit;

use Core\Exceptions\TooManyRequestsException;
use Core\Http\Dispatcher;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\Route;
use Core\Http\RouteMatch;
use Core\RateLimit\ClientIdentifier;
use Core\RateLimit\InMemoryRateLimiter;
use Core\RateLimit\RateLimitMiddleware;
use Core\RateLimit\RolePlanResolver;
use Core\Security\AuthenticatedUser;
use Core\Validation\Validator;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The middleware turns the route definition and the caller identity into effective rules, then
 * throttles the request with a 429 (and rate limit headers) or returns the applied result.
 */
final class RateLimitMiddlewareTest extends TestCase
{
    public function testReturnsTheAppliedLimitWithHeadersWhileUnderTheLimit(): void
    {
        $middleware = $this->middleware();
        $route = $this->route(['maxAttempts' => 5]);

        $result = $middleware->enforce($route, $this->request('GET', '1.2.3.4'), null);

        $this->assertNotNull($result);
        $this->assertTrue($result->allowed);

        $headers = $result->headers();
        $this->assertSame('5', $headers['X-RateLimit-Limit']);
        $this->assertSame('4', $headers['X-RateLimit-Remaining']);
        $this->assertArrayHasKey('X-RateLimit-Reset', $headers);
        $this->assertArrayHasKey('RateLimit-Limit', $headers);
        $this->assertArrayHasKey('RateLimit-Reset', $headers);
    }

    public function testThrowsTooManyRequestsWithHeadersOnceTheLimitIsReached(): void
    {
        $middleware = $this->middleware();
        $route = $this->route(['maxAttempts' => 2]);
        $request = $this->request('GET', '1.2.3.4');

        $middleware->enforce($route, $request, null);
        $middleware->enforce($route, $request, null);

        try {
            $middleware->enforce($route, $request, null);
            $this->fail('Expected the third request to be throttled.');
        } catch (TooManyRequestsException $exception) {
            $this->assertSame(429, $exception->status());

            $headers = $exception->headers();
            $this->assertSame(2, $headers['X-RateLimit-Limit']);
            $this->assertSame(0, $headers['X-RateLimit-Remaining']);
            $this->assertGreaterThan(0, $headers['Retry-After']);
            $this->assertArrayHasKey('RateLimit-Reset', $headers);
        }
    }

    public function testThrottlesPerAuthenticatedUserRatherThanPerIp(): void
    {
        $middleware = $this->middleware();
        $route = $this->route(['maxAttempts' => 1]);
        $request = $this->request('GET', '1.2.3.4');
        $first = new AuthenticatedUser(1, 'ana@example.com', 'user');
        $second = new AuthenticatedUser(2, 'bruno@example.com', 'user');

        $this->assertNotNull($middleware->enforce($route, $request, $first));

        // Same IP, different account: its own bucket.
        $this->assertNotNull($middleware->enforce($route, $request, $second));

        $this->expectException(TooManyRequestsException::class);
        $middleware->enforce($route, $request, $first);
    }

    public function testPlanOverrideReplacesTheRouteLimit(): void
    {
        $middleware = $this->middleware();
        $route = $this->route(['maxAttempts' => 1, 'plans' => ['free' => 3]]);
        $request = $this->request('GET', '1.2.3.4');
        $user = new AuthenticatedUser(1, 'ana@example.com', 'user'); // role "user" ⇒ plan "free"

        $this->assertNotNull($middleware->enforce($route, $request, $user));
        $this->assertNotNull($middleware->enforce($route, $request, $user));
        $this->assertNotNull($middleware->enforce($route, $request, $user));

        $this->expectException(TooManyRequestsException::class);
        $middleware->enforce($route, $request, $user);
    }

    public function testGuestIsLimitedByTheRouteWhenNoPlanApplies(): void
    {
        $middleware = $this->middleware();
        $route = $this->route(['maxAttempts' => 1, 'plans' => ['free' => 5]]);
        $request = $this->request('GET', '1.2.3.4');

        $this->assertNotNull($middleware->enforce($route, $request, null));

        $this->expectException(TooManyRequestsException::class);
        $middleware->enforce($route, $request, null);
    }

    public function testWhitelistedIpSkipsTheLimit(): void
    {
        $middleware = $this->middleware(['ip_whitelist' => ['9.9.9.9']]);
        $route = $this->route(['maxAttempts' => 1]);
        $request = $this->request('GET', '9.9.9.9');

        $this->assertNull($middleware->enforce($route, $request, null));
    }

    public function testBlacklistedIpIsRejectedImmediately(): void
    {
        $middleware = $this->middleware(['ip_blacklist' => ['6.6.6.6']]);

        $this->expectException(TooManyRequestsException::class);
        $middleware->enforce($this->route(['maxAttempts' => 100]), $this->request('GET', '6.6.6.6'), null);
    }

    public function testBruteForceFollowsTheAccountAcrossIpAddresses(): void
    {
        $middleware = $this->middleware();
        $route = $this->route(['maxAttempts' => 100, 'bruteForce' => true]);
        $body = ['identifier' => 'victim@example.com'];

        $this->assertNotNull($middleware->enforce($route, $this->request('POST', '1.1.1.1', $body), null));
        $this->assertNotNull($middleware->enforce($route, $this->request('POST', '1.1.1.1', $body), null));

        // A third attempt for the same account from another IP trips the account counter.
        $this->expectException(TooManyRequestsException::class);
        $middleware->enforce($route, $this->request('POST', '2.2.2.2', $body), null);
    }

    public function testBruteForceFollowsTheIpWhenSprayingDifferentAccounts(): void
    {
        $middleware = $this->middleware();
        $route = $this->route(['maxAttempts' => 100, 'bruteForce' => true]);

        $this->assertNotNull($middleware->enforce($route, $this->request('POST', '3.3.3.3', ['identifier' => 'a@example.com']), null));
        $this->assertNotNull($middleware->enforce($route, $this->request('POST', '3.3.3.3', ['identifier' => 'b@example.com']), null));

        // A third attempt from the same IP (new account) trips the IP counter.
        $this->expectException(TooManyRequestsException::class);
        $middleware->enforce($route, $this->request('POST', '3.3.3.3', ['identifier' => 'c@example.com']), null);
    }

    public function testDisablingTheConfigMakesEveryRouteUnlimited(): void
    {
        $middleware = $this->middleware(['enabled' => false]);

        $this->assertNull($middleware->enforce($this->route(['maxAttempts' => 1]), $this->request('GET', '1.2.3.4'), null));
    }

    public function testRouteWithoutRateLimitIsNotThrottled(): void
    {
        $middleware = $this->middleware();
        $route = new Route('/public', RateLimitFixtureController::class, 'index');

        $this->assertNull($middleware->enforce($route, $this->request('GET', '1.2.3.4'), null));
    }

    public function testDispatcherEchoesHeadersOnSuccessAndThrowsOnTheLimit(): void
    {
        $route = $this->route(['maxAttempts' => 2]);
        $request = $this->request('GET', '1.2.3.4');
        $dispatcher = new Dispatcher(new Validator(), null, null, $this->middleware());

        $response = $dispatcher->dispatch(new RouteMatch($route, []), $request);

        $this->assertSame(200, $response->status());
        $this->assertSame('2', $this->responseHeaders($response)['X-RateLimit-Limit']);

        $dispatcher->dispatch(new RouteMatch($route, []), $request);

        $this->expectException(TooManyRequestsException::class);
        $dispatcher->dispatch(new RouteMatch($route, []), $request);
    }

    /** @return array<string, string> */
    private function responseHeaders(Response $response): array
    {
        $property = new ReflectionProperty(Response::class, 'headers');
        $property->setAccessible(true);

        return $property->getValue($response);
    }

    private function middleware(array $overrides = []): RateLimitMiddleware
    {
        $config = array_merge([
            'enabled' => true,
            'prefix' => 'rl',
            'plans' => [],
            'backoff' => ['enabled' => false],
            'brute_force' => ['max' => 2, 'window' => 300, 'identifier_fields' => ['identifier', 'email']],
            'ip_whitelist' => [],
            'key_whitelist' => [],
            'ip_blacklist' => [],
            'key_blacklist' => [],
        ], $overrides);

        return new RateLimitMiddleware(
            new InMemoryRateLimiter(),
            new ClientIdentifier('X-Api-Key'),
            new RolePlanResolver(),
            $config
        );
    }

    private function route(array $overrides = []): Route
    {
        $definition = array_merge([
            'maxAttempts' => 60,
            'window' => 60,
            'plans' => [],
            'windows' => [],
            'bruteForce' => false,
        ], $overrides);

        return new Route('/limited', RateLimitFixtureController::class, 'index', $definition);
    }

    private function request(string $method, string $ip, array $body = []): Request
    {
        return new Request($method, '/limited', $ip, $body);
    }
}

final class RateLimitFixtureController
{
    public function index(): Response
    {
        return Response::json(['ok' => true]);
    }
}
