<?php
namespace Core\Http;

use Core\Exceptions\NotFoundException;
use Core\Exceptions\TooManyRequestsException;

final class Router
{
    public function __construct(
        private RouteLoader $loader,
        private Dispatcher $dispatcher,
        private RateLimiter $rateLimiter
    ) {}

    /**
     * Resolve a request into a response.
     * @param Request $request Incoming request
     * @throws NotFoundException When no route matches the request
     * @throws TooManyRequestsException When the matched route rate limit is exceeded
     */
    public function handle(Request $request): Response
    {
        $match = $this->loader->load()->match($request->method, $request->path);

        if ($match === null) {
            throw new NotFoundException();
        }

        $this->enforceRateLimit($match->route, $request);

        return $this->dispatcher->dispatch($match, $request);
    }

    /**
     * Consume one attempt of the route rate limit, when the route defines one.
     * @param Route $route Matched route
     * @param Request $request Incoming request
     * @throws TooManyRequestsException
     */
    private function enforceRateLimit(Route $route, Request $request): void
    {
        if ($route->rateLimit === null) {
            return;
        }

        $key = $request->ip . ' ' . $request->method . ' ' . $request->path;
        $result = $this->rateLimiter->attempt($key, $route->rateLimit['maxAttempts'], $route->rateLimit['window']);

        if (!$result['allowed']) {
            throw new TooManyRequestsException(
                $result['retryAfter'],
                $route->rateLimit['maxAttempts'],
                $result['remaining']
            );
        }
    }
}
