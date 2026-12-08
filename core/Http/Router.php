<?php
namespace Core\Http;

use Core\Exceptions\NotFoundException;

final class Router
{
    public function __construct(
        private RouteLoader $loader,
        private Dispatcher $dispatcher
    ) {}

    /**
     * Resolve a request into a response.
     * @param Request $request Incoming request
     * @throws NotFoundException When no route matches the request
     */
    public function handle(Request $request): Response
    {
        $match = $this->loader->load()->match($request->method, $request->path);

        if ($match === null) {
            throw new NotFoundException();
        }

        return $this->dispatcher->dispatch($match, $request);
    }
}
