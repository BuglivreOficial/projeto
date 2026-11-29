<?php
namespace Core;

use App\Repositories\UserRepository;
use Core\Database\Database;
use Core\Http\Dispatcher;
use Core\Http\ExceptionHandler;
use Core\Http\RateLimiter;
use Core\Http\Request;
use Core\Http\RouteCache;
use Core\Http\RouteLoader;
use Core\Http\Router;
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

        $guarded = new AuthMiddleware(
            Jwt::fromEnvironment(),
            new TokenBlacklist($redis),
            new TokenVersionGuard($redis, new UserRepository(Database::connection()))
        );

        $router = new Router(
            new RouteLoader($this->basePath . '/app/Controllers', new RouteCache($this->basePath . '/cache/routes.php')),
            new Dispatcher(new Validator(), $guarded),
            new RateLimiter($redis)
        );

        $handler = new ExceptionHandler((bool) $this->config->get('app.debug', false));

        try {
            $response = $router->handle(Request::fromGlobals());
        } catch (Throwable $e) {
            $response = $handler->render($e);
        }

        $response->send();
    }
}
