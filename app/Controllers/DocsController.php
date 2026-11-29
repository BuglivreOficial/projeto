<?php
namespace App\Controllers;

use Core\Attributes\Router;
use Core\Config;
use Core\Docs\OpenApiGenerator;
use Core\Http\Response;
use Core\Http\RouteCache;
use Core\Http\RouteCollection;
use Core\Http\RouteLoader;

/**
 * Serves the API documentation: the Swagger UI page and the OpenAPI document it consumes.
 * These two routes are the only ones that do not use the standard JSON envelope.
 */
final class DocsController
{
    private const SPEC_PATH = '/docs/openapi.json';

    private Config $config;

    /**
     * Dependencies default to the real ones; optional arguments keep the controller testable.
     * @param Config|null $config Application configuration
     * @param RouteCollection|null $routes Route collection, resolved from the controllers when omitted
     */
    public function __construct(?Config $config = null, private ?RouteCollection $routes = null)
    {
        $this->config = $config ?? Config::fromDirectory($this->basePath() . '/config');
    }

    #[Router('/docs', methods: ['GET'])]
    public function ui(): Response
    {
        return Response::html($this->swaggerUi());
    }

    #[Router(self::SPEC_PATH, methods: ['GET'])]
    public function spec(): Response
    {
        $document = (new OpenApiGenerator(
            (string) $this->config->get('docs.title', 'API'),
            (string) $this->config->get('docs.version', '1.0.0'),
            (string) $this->config->get('docs.description', '')
        ))->generate($this->routes(), [self::class]);

        return Response::raw(
            (string) json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Resolve the route collection from the controllers directory, reusing the route cache.
     */
    private function routes(): RouteCollection
    {
        if ($this->routes !== null) {
            return $this->routes;
        }

        $basePath = $this->basePath();

        return (new RouteLoader($basePath . '/app/Controllers', new RouteCache($basePath . '/cache/routes.php')))->load();
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * HTML page bootstrapping Swagger UI (assets served from a CDN) against the generated document.
     */
    private function swaggerUi(): string
    {
        $title = htmlspecialchars((string) $this->config->get('docs.title', 'API'), ENT_QUOTES);
        $specPath = self::SPEC_PATH;

        return <<<HTML
        <!doctype html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$title} — API docs</title>
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css">
            <style>body { margin: 0; }</style>
        </head>
        <body>
            <div id="swagger-ui"></div>
            <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js" crossorigin></script>
            <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-standalone-preset.js" crossorigin></script>
            <script>
                window.ui = SwaggerUIBundle({
                    url: '{$specPath}',
                    dom_id: '#swagger-ui',
                    deepLinking: true,
                    displayRequestDuration: true,
                    presets: [SwaggerUIBundle.presets.apis, SwaggerUIStandalonePreset],
                    plugins: [SwaggerUIBundle.plugins.DownloadUrl],
                    layout: 'StandaloneLayout',
                });
            </script>
        </body>
        </html>
        HTML;
    }
}
