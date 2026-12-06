<?php
namespace Core;

use App\Repositories\UserRepository;
use Core\Database\Database;
use Core\Http\Cors;
use Core\Http\Dispatcher;
use Core\Http\ExceptionHandler;
use Core\Http\RateLimiter;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\RouteCache;
use Core\Http\RouteLoader;
use Core\Http\Router;
use Core\Log\Logger;
use Core\Security\AuthMiddleware;
use Core\Security\Jwt;
use Core\Security\TokenBlacklist;
use Core\Security\TokenVersionGuard;
use Core\Validation\Validator;
use Dotenv\Dotenv;
use Predis\Client;
use Throwable;

final class Application
{
    private Config $config;

    public function __construct(private string $basePath)
    {
        $this->basePath = rtrim($basePath, '/\\');

        Dotenv::createImmutable($this->basePath)->safeLoad();

        $this->config = Config::fromDirectory($this->basePath . '/config');
    }

    /**
     * Handle the current request and send the resulting response.
     */
    public function run(): void
    {
        $redis = new Client($this->config->get('redis'));

        $logger = Logger::fromConfig((array) $this->config->get('logging', []), $redis);

        $guarded = new AuthMiddleware(
            Jwt::fromEnvironment(),
            new TokenBlacklist($redis, $logger),
            new TokenVersionGuard($redis, new UserRepository(Database::connection()), $logger),
            $logger
        );

        $router = new Router(
            new RouteLoader($this->basePath . '/app/Controllers', new RouteCache($this->basePath . '/cache/routes.php')),
            new Dispatcher(new Validator(), $guarded),
            new RateLimiter($redis, $logger)
        );

        $handler = new ExceptionHandler((bool) $this->config->get('app.debug', false), $logger);

        $cors = Cors::fromConfig((array) $this->config->get('cors', []));

        $request = Request::fromGlobals((array) $this->config->get('app.trusted_proxies', []));
        $startedAt = microtime(true);

        if ($request->method === 'OPTIONS') {
            // Answer the CORS preflight without matching a route: a browser sends it for any path.
            $response = Response::json(null, 204)->withHeaders($cors->preflightHeaders($request));
        } else {
            try {
                $response = $router->handle($request);
            } catch (Throwable $e) {
                $response = $handler->render($e);
            }

            $response = $response->withHeaders($cors->headers($request));
        }

        $this->logAccess($logger, $request, $response, $startedAt);

        $response->send();
        $logger->flush();
    }

    /**
     * Record a one-line access log; the level follows the response status so production keeps only the essential.
     * @param Logger $logger Application logger
     * @param Request $request Incoming request
     * @param Response $response Rendered response
     * @param float $startedAt Microtime when the request handling started
     */
    private function logAccess(Logger $logger, Request $request, Response $response, float $startedAt): void
    {
        $status = $response->status();
        $level = $status >= 500 ? 'error' : ($status >= 400 ? 'warning' : 'info');

        $logger->log($level, $request->method . ' ' . $request->path . ' -> ' . $status, [
            'method' => $request->method,
            'path' => $request->path,
            'status' => $status,
            'ip' => $request->ip,
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);
    }
}
