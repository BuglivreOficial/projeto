<?php
namespace Tests\Http;

use Core\Http\Route;
use Core\Http\RouteCollection;
use PHPUnit\Framework\TestCase;

final class RouteCollectionTest extends TestCase
{
    private function collection(): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add('GET', new Route('/users/{id}', 'DynamicController', 'show'));
        $routes->add('GET', new Route('/users/me', 'StaticController', 'me'));

        return $routes;
    }

    public function testPrefersExactMatchOverDynamicTemplate(): void
    {
        $match = $this->collection()->match('GET', '/users/me');

        $this->assertNotNull($match);
        $this->assertSame('StaticController', $match->route->controller);
        $this->assertSame([], $match->params);
    }

    public function testMatchesDynamicTemplateWithParameters(): void
    {
        $match = $this->collection()->match('GET', '/users/42');

        $this->assertNotNull($match);
        $this->assertSame('DynamicController', $match->route->controller);
        $this->assertSame(['id' => '42'], $match->params);
    }

    public function testReturnsNullForUnregisteredMethod(): void
    {
        $this->assertNull($this->collection()->match('POST', '/users/42'));
    }

    public function testReturnsNullWhenNothingMatches(): void
    {
        $this->assertNull($this->collection()->match('GET', '/unknown'));
    }

    public function testSurvivesArrayRoundTrip(): void
    {
        $restored = RouteCollection::fromArray($this->collection()->toArray());
        $match = $restored->match('GET', '/users/42');

        $this->assertNotNull($match);
        $this->assertSame(['id' => '42'], $match->params);
    }
}
