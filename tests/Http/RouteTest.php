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
}
