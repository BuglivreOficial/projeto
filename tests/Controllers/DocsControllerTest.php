<?php
namespace Tests\Controllers;

use App\Controllers\DocsController;
use Core\Config;
use Core\Http\Response;
use Core\Http\Route;
use Core\Http\RouteCollection;
use PHPUnit\Framework\TestCase;

final class DocsControllerTest extends TestCase
{
    private DocsController $controller;

    protected function setUp(): void
    {
        $routes = new RouteCollection();
        $routes->add('POST', new Route('/register', 'App\\Controllers\\Auth\\AuthController', 'register'));

        $this->controller = new DocsController(
            Config::fromDirectory(dirname(__DIR__, 2) . '/config'),
            $routes
        );
    }

    public function testServesTheSwaggerUiPage(): void
    {
        $response = $this->controller->ui();

        $this->assertSame(200, $response->status());

        $body = $this->body($response);

        $this->assertStringContainsString('swagger-ui.css', $body);
        $this->assertStringContainsString('SwaggerUIStandalonePreset', $body);
        $this->assertStringContainsString("url: '/docs/openapi.json'", $body);
    }

    public function testServesTheGeneratedDocument(): void
    {
        $document = (array) json_decode($this->body($this->controller->spec()), true);

        $this->assertSame('3.0.3', $document['openapi']);
        $this->assertArrayHasKey('/register', $document['paths']);
        $this->assertArrayNotHasKey('/docs', $document['paths']);
    }

    /**
     * Trigger the response rendering and capture the raw body it writes.
     */
    private function body(Response $response): string
    {
        ob_start();
        $response->send();

        return (string) ob_get_clean();
    }
}
