<?php
namespace Core\Http;

use Core\RateLimit\RateLimitMiddleware;
use Core\RateLimit\RateLimitResult;
use Core\Security\AuthenticatedUser;
use Core\Security\AuthMiddleware;
use Core\Validation\Validator;
use RuntimeException;

final class Dispatcher
{
    public function __construct(
        private Validator $validator,
        private ?AuthMiddleware $auth = null,
        private ?ResponseCache $cache = null,
        private ?RateLimitMiddleware $rateLimit = null
    ) {}

    /**
     * Validate the request body when the route declares a DTO and run the controller action.
     * @param RouteMatch $match Matched route and its parameters
     * @param Request $request Incoming request
     */
    public function dispatch(RouteMatch $match, Request $request): Response
    {
        $route = $match->route;
        $cacheKey = $this->cacheKey($match, $request);
        $controller = new $route->controller();

        // Authentication comes first so the rate limit identity can be the user/plan, and both
        // run before the cache so a cached response is never served past the limit.
        $user = $route->auth ? $this->authenticatedUser($request, $route->roles) : null;
        $limit = $this->rateLimit?->enforce($route, $request, $user);

        if ($cacheKey !== null) {
            $cached = $this->cache->get($cacheKey);

            if ($cached !== null) {
                return $this->withLimitHeaders(Response::json($cached), $limit);
            }
        }

        $arguments = array_values($match->params);

        if ($route->validation !== null) {
            $arguments = [$this->validator->validated($request->input(), $route->validation), ...$arguments];
        }

        if ($route->auth) {
            $arguments = [$user, ...$arguments];
        }

        if ($route->request) {
            $arguments = [$request, ...$arguments];
        }

        $result = $controller->{$route->action}(...$arguments);
        $response = $result instanceof Response ? $result : Response::json($result);

        if ($route->invalidatesCache && $this->cache !== null) {
            $this->cache->invalidate();
        }

        if ($cacheKey !== null && $response->status() === 200 && is_array($response->data())) {
            $this->cache->put($cacheKey, $response->data(), $route->cacheTtl);
        }

        return $this->withLimitHeaders($response, $limit);
    }

    /**
     * Echo the rate limit headers onto a successful response; error responses (including the 429
     * from the middleware itself) carry their own headers.
     * @param RateLimitResult|null $limit Result returned by the middleware, or null when unlimited
     */
    private function withLimitHeaders(Response $response, ?RateLimitResult $limit): Response
    {
        if ($limit === null || $response->status() >= 400) {
            return $response;
        }

        return $response->withHeaders($limit->headers());
    }

    /**
     * Build the cache key for a cacheable route, or null when the route must not be cached.
     * Authenticated routes are never cached, as their payload is scoped to the bearer.
     * @param RouteMatch $match Matched route and its parameters
     * @param Request $request Incoming request
     */
    private function cacheKey(RouteMatch $match, Request $request): ?string
    {
        $route = $match->route;

        if ($this->cache === null || $route->cacheTtl === null || $route->auth) {
            return null;
        }

        return $request->method . ' ' . $request->path . '?' . http_build_query($request->queryAll());
    }

    /**
     * Resolve the authenticated user, failing closed when the middleware was not wired.
     * @param string[] $roles Roles allowed to reach the route; empty means any authenticated user
     */
    private function authenticatedUser(Request $request, array $roles): AuthenticatedUser
    {
        if ($this->auth === null) {
            throw new RuntimeException('The auth middleware is not configured.');
        }

        return $this->auth->authenticate($request, $roles);
    }
}
