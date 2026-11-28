<?php
namespace Core\Http;

final class RouteCollection
{
    /** @var array<string, array<string, Route>> Routes indexed by HTTP method and path template */
    private array $routes = [];

    /**
     * Register a route for an HTTP method.
     * @param string $method HTTP method
     * @param Route $route Route to register
     */
    public function add(string $method, Route $route): void
    {
        $this->routes[strtoupper($method)][$route->path] = $route;
    }

    /**
     * Find the route for a request, preferring an exact path match over dynamic templates.
     * @param string $method HTTP method
     * @param string $path Request path
     */
    public function match(string $method, string $path): ?RouteMatch
    {
        $routes = $this->routes[strtoupper($method)] ?? [];

        if (isset($routes[$path])) {
            return new RouteMatch($routes[$path], []);
        }

        foreach ($routes as $route) {
            $params = $route->match($path);

            if ($params !== null) {
                return new RouteMatch($route, $params);
            }
        }

        return null;
    }

    /**
     * @return array Plain values stored in the route cache
     */
    public function toArray(): array
    {
        $routes = [];

        foreach ($this->routes as $method => $methodRoutes) {
            foreach ($methodRoutes as $path => $route) {
                $routes[$method][$path] = $route->toArray();
            }
        }

        return $routes;
    }

    /**
     * @param array $data Values produced by toArray()
     */
    public static function fromArray(array $data): self
    {
        $collection = new self();

        foreach ($data as $method => $methodRoutes) {
            foreach ($methodRoutes as $path => $route) {
                $collection->add($method, Route::fromArray($path, $route));
            }
        }

        return $collection;
    }
}
