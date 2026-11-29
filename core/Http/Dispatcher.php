<?php
namespace Core\Http;

use Core\Security\AuthenticatedUser;
use Core\Security\AuthMiddleware;
use Core\Validation\Validator;
use RuntimeException;

final class Dispatcher
{
    public function __construct(
        private Validator $validator,
        private ?AuthMiddleware $auth = null
    ) {}

    /**
     * Validate the request body when the route declares a DTO and run the controller action.
     * @param RouteMatch $match Matched route and its parameters
     * @param Request $request Incoming request
     */
    public function dispatch(RouteMatch $match, Request $request): Response
    {
        $route = $match->route;
        $controller = new $route->controller();

        $arguments = array_values($match->params);

        if ($route->validation !== null) {
            $arguments = [$this->validator->validated($request->input(), $route->validation), ...$arguments];
        }

        if ($route->auth) {
            $arguments = [$this->authenticatedUser($request, $route->roles), ...$arguments];
        }

        if ($route->request) {
            $arguments = [$request, ...$arguments];
        }

        $result = $controller->{$route->action}(...$arguments);

        return $result instanceof Response ? $result : Response::json($result);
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
