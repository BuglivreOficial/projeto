<?php
namespace Core\Http;

final class RouteMatch
{
    /**
     * @param Route $route Matched route
     * @param array $params Values indexed by parameter name
     */
    public function __construct(
        public readonly Route $route,
        public readonly array $params
    ) {}
}
