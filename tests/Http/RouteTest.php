<?php
namespace Tests\Http;

use Core\Http\Route;
use PHPUnit\Framework\TestCase;

final class RouteTest extends TestCase
{
    public function testDoesNotMatchStaticRoutes(): void
    {
        $this->assertNull((new Route('/login', 'Controller', 'login'))->match('/login'));
    }

    public function testExtractsSingleParameter(): void
    {
        $this->assertSame(['id' => '42'], (new Route('/users/{id}', 'C', 'a'))->match('/users/42'));
    }

    public function testExtractsMultipleParameters(): void
    {
        $route = new Route('/users/{id}/posts/{postId}', 'C', 'a');

        $this->assertSame(['id' => '7', 'postId' => '99'], $route->match('/users/7/posts/99'));
    }

    public function testRejectsTrailingSegments(): void
    {
        $this->assertNull((new Route('/users/{id}', 'C', 'a'))->match('/users/42/edit'));
    }

    public function testRejectsLiteralMismatch(): void
    {
        $this->assertNull((new Route('/users/{id}', 'C', 'a'))->match('/posts/42'));
    }

    public function testAuthFlagSurvivesCacheRoundTrip(): void
    {
        $route = new Route('/me', 'C', 'me', null, null, true);

        $restored = Route::fromArray('/me', $route->toArray());

        $this->assertTrue($restored->auth);
    }

    public function testAuthDefaultsToFalse(): void
    {
        $this->assertFalse((new Route('/ping', 'C', 'ping'))->auth);
    }

    public function testRolesSurviveCacheRoundTrip(): void
    {
        $route = new Route('/admin/users', 'C', 'index', null, null, true, ['moderador', 'admin']);

        $restored = Route::fromArray('/admin/users', $route->toArray());

        $this->assertSame(['moderador', 'admin'], $restored->roles);
    }

    public function testRolesDefaultToEmpty(): void
    {
        $this->assertSame([], (new Route('/me', 'C', 'me', null, null, true))->roles);
    }

    public function testRequestFlagSurvivesCacheRoundTrip(): void
    {
        $route = new Route('/admin/mangas', 'C', 'store', null, null, true, ['admin'], true);

        $restored = Route::fromArray('/admin/mangas', $route->toArray());

        $this->assertTrue($restored->request);
    }

    public function testRequestDefaultsToFalse(): void
    {
        $this->assertFalse((new Route('/ping', 'C', 'ping'))->request);
    }

    public function testCacheTtlSurvivesCacheRoundTrip(): void
    {
        $route = new Route('/mangas', 'C', 'index', null, null, false, [], false, 60);

        $restored = Route::fromArray('/mangas', $route->toArray());

        $this->assertSame(60, $restored->cacheTtl);
    }

    public function testCacheTtlDefaultsToNull(): void
    {
        $this->assertNull((new Route('/ping', 'C', 'ping'))->cacheTtl);
    }

    public function testInvalidatesCacheSurvivesCacheRoundTrip(): void
    {
        $route = new Route('/admin/mangas', 'C', 'store', null, null, true, [], false, null, true);

        $restored = Route::fromArray('/admin/mangas', $route->toArray());

        $this->assertTrue($restored->invalidatesCache);
    }

    public function testInvalidatesCacheDefaultsToFalse(): void
    {
        $this->assertFalse((new Route('/ping', 'C', 'ping'))->invalidatesCache);
    }
}
