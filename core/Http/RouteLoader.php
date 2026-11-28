<?php
namespace Core\Http;

use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use ReflectionClass;
use ReflectionMethod;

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
     * Read the #[Router] and #[RateLimit] attributes of every public controller method.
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

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $rateLimit = $this->rateLimitFrom($method->getAttributes(RateLimit::class)) ?? $classRateLimit;

                foreach ($method->getAttributes(Router::class) as $attribute) {
                    $router = $attribute->newInstance();
                    $route = new Route($router->path, $class, $method->getName(), $rateLimit);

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
}
