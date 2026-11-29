<?php
namespace Core\Http;

use Core\Attributes\Auth;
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
     */
    public function __construct(
        private string $controllersDirectory,
        private RouteCache $cache
    ) {}

    /**
     * Return the route collection, rebuilding it only when the controllers changed.
     */
    public function load(): RouteCollection
    {
        $scanner = new ControllerScanner($this->controllersDirectory);
        $signature = $scanner->signature();
        $cached = $this->cache->get($signature);

        if ($cached !== null) {
            return RouteCollection::fromArray($cached);
        }

        $routes = $this->build($scanner->classes());
        $this->cache->put($signature, $routes->toArray());

        return $routes;
    }

    /**
     * Read the #[Router], #[RateLimit], #[Validate] and #[Auth] attributes of every public controller method.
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

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $rateLimit = $this->rateLimitFrom($method->getAttributes(RateLimit::class)) ?? $classRateLimit;
                $validation = $this->validationFrom($method->getAttributes(Validate::class));
                $roles = $this->authRoles($method->getAttributes(Auth::class)) ?? $classRoles;
                $expectsRequest = $this->expectsRequest($method);

                foreach ($method->getAttributes(Router::class) as $attribute) {
                    $router = $attribute->newInstance();
                    $route = new Route($router->path, $class, $method->getName(), $rateLimit, $validation, $roles !== null, $roles ?? [], $expectsRequest);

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
     * @return array|null [maxAttempts, window] or null when the attribute is absent
     */
    private function rateLimitFrom(array $attributes): ?array
    {
        if ($attributes === []) {
            return null;
        }

        $rateLimit = $attributes[0]->newInstance();

        return ['maxAttempts' => $rateLimit->maxAttempts, 'window' => $rateLimit->window];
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
