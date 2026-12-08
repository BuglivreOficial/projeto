<?php
namespace Core;

use App\Repositories\UserRepository;
use Core\Database\Database;
use Core\Http\Cors;
use Core\Http\Dispatcher;
use Core\Http\ExceptionHandler;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\ResponseCache;
use Core\Http\RouteCache;
use Core\Http\RouteLoader;
use Core\Http\Router;
use Core\Log\Logger;
use Core\RateLimit\RateLimiterFactory;
use Core\RateLimit\RedisRateLimitMetrics;
use Core\RateLimit\VipPlanResolver;
use Core\Security\AuthMiddleware;
use Core\Security\Jwt;
use Core\Security\LazyTokenVersionStore;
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

        $this->loadEnvironment();

        $this->config = Config::fromDirectory(
            $this->basePath . '/config',
            $this->basePath . '/cache/config.php',
            (bool) filter_var($_ENV['CONFIG_CACHE'] ?? !filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOL), FILTER_VALIDATE_BOOL)
        );
    }

    /**
     * Populate $_ENV from .env. The parsed values are cached in cache/env.php so a
     * request only re-applies them instead of reading and parsing the file again; the
     * cache is dropped automatically whenever .env changes.
     */
    private function loadEnvironment(): void
    {
        $envFile = $this->basePath . '/.env';
        $cacheFile = $this->basePath . '/cache/env.php';

        if (is_file($cacheFile) && (!is_file($envFile) || filemtime($cacheFile) >= filemtime($envFile))) {
            $values = require $cacheFile;

            if (is_array($values)) {
                foreach ($values as $name => $value) {
                    if (!array_key_exists($name, $_ENV)) {
                        $_ENV[$name] = $value;
                        $_SERVER[$name] = $value;
                        putenv($name . '=' . (string) $value);
                    }
                }

                return;
            }
        }

        $loaded = Dotenv::createImmutable($this->basePath)->safeLoad();

        if (is_array($loaded)) {
            $parent = dirname($cacheFile);

            if (!is_dir($parent)) {
                mkdir($parent, 0777, true);
            }

            file_put_contents($cacheFile, '<?php return ' . var_export($loaded, true) . ';', LOCK_EX);
        }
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
            new TokenVersionGuard(
                $redis,
                new LazyTokenVersionStore(static fn (): UserRepository => new UserRepository(Database::connection())),
                $logger
            ),
            $logger
        );

        $rateLimitConfig = (array) $this->config->get('rate_limit', []);
        $rateLimit = RateLimiterFactory::middleware(
            $logger,
            $rateLimitConfig,
            RateLimiterFactory::limiter($redis, $logger, $rateLimitConfig),
            $this->planResolver(),
            ((bool) ($rateLimitConfig['metrics'] ?? false)) ? new RedisRateLimitMetrics($redis) : null
        );

        $router = new Router(
            new RouteLoader(
                $this->basePath . '/app/Controllers',
                new RouteCache($this->basePath . '/cache/routes.php'),
                (bool) $this->config->get('app.route_cache', false)
            ),
            new Dispatcher(new Validator(), $guarded, new ResponseCache($redis, $logger), $rateLimit)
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
     * Plan resolver used by the per-plan rate limits: VIP subscribers map to "pro" and the
     * admin/moderator roles to "admin". The VIP status lives in users.vip_expires_at (not in the
     * token), so it is read lazily and only for routes that declare plan overrides.
     */
    private function planResolver(): VipPlanResolver
    {
        $users = null;

        return new VipPlanResolver(static function (int $id) use (&$users): bool {
            $users ??= new UserRepository(Database::connection());

            return $users->findById($id)?->isVip() ?? false;
        });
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
