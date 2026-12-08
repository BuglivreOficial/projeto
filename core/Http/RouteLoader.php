<?php
namespace Core\Http;

use Core\Attributes\Auth;
use Core\Attributes\Cache;
use Core\Attributes\InvalidatesCache;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

final class RouteLoader
{
    /**
     * @param string $controllersDirectory Controllers root directory
     * @param RouteCache $cache Route cache
     * @param bool $authoritative When true the cache is trusted as-is and the controller
     *        files are not scanned on every request (production). Clear cache/routes.php
     *        after a deploy to rebuild it.
     */
    public function __construct(
        private string $controllersDirectory,
        private RouteCache $cache,
        private bool $authoritative = false
    ) {}

    /**
     * Return the route collection, rebuilding it only when the controllers changed.
     */
    public function load(): RouteCollection
    {
        $scanner = null;

        if ($this->authoritative) {
            $cached = $this->cache->read();
        } else {
            $scanner = new ControllerScanner($this->controllersDirectory);
            $cached = $this->cache->get($scanner->signature());
        }

        if ($cached !== null) {
            return RouteCollection::fromArray($cached);
        }

        $scanner ??= new ControllerScanner($this->controllersDirectory);
        $routes = $this->build($scanner->classes());
        $this->cache->put($scanner->signature(), $routes->toArray());

        return $routes;
    }

    /**
     * Read the #[Router], #[RateLimit], #[Validate], #[Auth], #[Cache] and #[InvalidatesCache]
     * attributes of every public controller method.
     * @param string[] $classes Fully qualified controller class names
     */
    private function build(array $classes): RouteCollection
    {
        $routes = new RouteCollection();

        foreach ($classes as $class) {
            if (!class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            $classRateLimit = $this->rateLimitFrom($reflection->getAttributes(RateLimit::class));
            $classRoles = $this->authRoles($reflection->getAttributes(Auth::class));
            $classCacheTtl = $this->cacheTtlFrom($reflection->getAttributes(Cache::class));

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $rateLimit = $this->rateLimitFrom($method->getAttributes(RateLimit::class)) ?? $classRateLimit;
                $validation = $this->validationFrom($method->getAttributes(Validate::class));
                $roles = $this->authRoles($method->getAttributes(Auth::class)) ?? $classRoles;
                $cacheTtl = $this->cacheTtlFrom($method->getAttributes(Cache::class)) ?? $classCacheTtl;
                $invalidatesCache = $method->getAttributes(InvalidatesCache::class) !== [];
                $expectsRequest = $this->expectsRequest($method);

                foreach ($method->getAttributes(Router::class) as $attribute) {
                    $router = $attribute->newInstance();
                    $route = new Route($router->path, $class, $method->getName(), $rateLimit, $validation, $roles !== null, $roles ?? [], $expectsRequest, $cacheTtl, $invalidatesCache);

                    foreach ($router->methods as $httpMethod) {
                        $routes->add($httpMethod, $route);
                    }
                }
            }
        }

        return $routes;
    }

    /**
     * Turn a #[RateLimit] attribute into plain values, so no Reflection object reaches the cache.
     * @param array $attributes ReflectionAttribute list of the target
     * @return array|null Rate limit values, or null when the attribute is absent
     */
    private function rateLimitFrom(array $attributes): ?array
    {
        if ($attributes === []) {
            return null;
        }

        $rateLimit = $attributes[0]->newInstance();

        return [
            'maxAttempts' => $rateLimit->maxAttempts,
            'window' => $rateLimit->window,
            'plans' => $rateLimit->plans,
            'windows' => $rateLimit->windows,
            'bruteForce' => $rateLimit->bruteForce,
        ];
    }

    /**
     * Read the DTO class of a #[Validate] attribute, as a plain string for the cache.
     * @param array $attributes ReflectionAttribute list of the target
     * @return string|null DTO class name or null when the attribute is absent
     */
    private function validationFrom(array $attributes): ?string
    {
        return $attributes === [] ? null : $attributes[0]->newInstance()->dto;
    }

    /**
     * Read the allowed roles of an #[Auth] attribute, as plain values for the cache.
     * @param array $attributes ReflectionAttribute list of the target
     * @return string[]|null Allowed roles, or null when the attribute is absent
     */
    private function authRoles(array $attributes): ?array
    {
        return $attributes === [] ? null : $attributes[0]->newInstance()->roles;
    }

    /**
     * Read the TTL of a #[Cache] attribute, as a plain value for the cache.
     * @param array $attributes ReflectionAttribute list of the target
     * @return int|null TTL in seconds, or null when the attribute is absent
     */
    private function cacheTtlFrom(array $attributes): ?int
    {
        return $attributes === [] ? null : $attributes[0]->newInstance()->ttl;
    }

    /**
     * Whether the action declares the incoming Request as its first argument, so the Dispatcher injects it.
     * @param ReflectionMethod $method Action being registered
     */
    private function expectsRequest(ReflectionMethod $method): bool
    {
        $parameters = $method->getParameters();

        if ($parameters === []) {
            return false;
        }

        $type = $parameters[0]->getType();

        return $type instanceof ReflectionNamedType && $type->getName() === Request::class;
    }
}
