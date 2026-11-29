<?php
namespace Tests\Security;

use Core\Security\TokenBlacklist;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeRedis;

final class TokenBlacklistTest extends TestCase
{
    public function testRevokesAndDetectsToken(): void
    {
        $blacklist = new TokenBlacklist(new FakeRedis());

        $this->assertFalse($blacklist->isRevoked('abc'));

        $blacklist->revoke('abc', time() + 60);

        $this->assertTrue($blacklist->isRevoked('abc'));
    }

    public function testDoesNotStoreAlreadyExpiredToken(): void
    {
        $blacklist = new TokenBlacklist(new FakeRedis());

        $blacklist->revoke('abc', time() - 1);

        $this->assertFalse($blacklist->isRevoked('abc'));
    }
}
