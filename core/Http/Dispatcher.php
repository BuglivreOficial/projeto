<?php
namespace Core\Http;

final class Dispatcher
{
    /**
     * Run the controller action and normalize its return value into a response.
     * @param RouteMatch $match Matched route and its parameters
     */
    public function dispatch(RouteMatch $match): Response
    {
        $route = $match->route;
        $controller = new $route->controller();

        $result = $controller->{$route->action}(...array_values($match->params));

        return $result instanceof Response ? $result : Response::json($result);
    }
}
