<?php
namespace Tests\Security;

use Core\Security\TokenVersionGuard;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeRedis;
use Tests\Support\FakeTokenVersionStore;

final class TokenVersionGuardTest extends TestCase
{
    public function testAcceptsTokenMatchingTheCurrentVersion(): void
    {
        $store = new FakeTokenVersionStore();
        $store->versions[7] = 3;

        $guard = new TokenVersionGuard(new FakeRedis(), $store);

        $this->assertTrue($guard->isCurrent(7, 3));
    }

    public function testRejectsTokenWithAStaleVersion(): void
    {
        $store = new FakeTokenVersionStore();
        $store->versions[7] = 3;

        $guard = new TokenVersionGuard(new FakeRedis(), $store);

        $this->assertFalse($guard->isCurrent(7, 2));
    }

    public function testRejectsUnknownUser(): void
    {
        $guard = new TokenVersionGuard(new FakeRedis(), new FakeTokenVersionStore());

        $this->assertFalse($guard->isCurrent(42, 0));
    }

    public function testBumpInvalidatesPreviouslyIssuedTokens(): void
    {
        $store = new FakeTokenVersionStore();
        $store->versions[7] = 0;

        $guard = new TokenVersionGuard(new FakeRedis(), $store);
        $this->assertTrue($guard->isCurrent(7, 0));

        $guard->bump(7);

        $this->assertFalse($guard->isCurrent(7, 0));
        $this->assertTrue($guard->isCurrent(7, 1));
    }

    public function testCachesTheVersionInRedis(): void
    {
        $redis = new FakeRedis();
        $store = new FakeTokenVersionStore();
        $store->versions[7] = 3;

        $guard = new TokenVersionGuard($redis, $store);
        $guard->isCurrent(7, 3);

        $this->assertSame('3', $redis->store['token-version:7']);

        // The store moves on, but the guard keeps serving the cached value until a bump drops it.
        $store->versions[7] = 4;
        $this->assertTrue($guard->isCurrent(7, 3));
    }
}
