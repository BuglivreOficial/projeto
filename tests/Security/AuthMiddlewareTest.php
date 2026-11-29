<?php
namespace Tests\Security;

use Core\Exceptions\ForbiddenException;
use Core\Exceptions\UnauthorizedException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use Core\Security\AuthMiddleware;
use Core\Security\Jwt;
use Core\Security\TokenBlacklist;
use Core\Security\TokenVersionGuard;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeRedis;
use Tests\Support\FakeTokenVersionStore;

final class AuthMiddlewareTest extends TestCase
{
    /** HS256 requires a key of at least 32 bytes. */
    private const SECRET = 'test-secret-key-with-at-least-32-bytes!!';

    private function middleware(?Jwt $jwt = null): AuthMiddleware
    {
        return new AuthMiddleware($jwt ?? new Jwt(self::SECRET));
    }

    public function testAuthenticatesValidBearerToken(): void
    {
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7', 'email' => 'ana@example.com', 'role' => 'admin']);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $user = $this->middleware()->authenticate($request);

        $this->assertInstanceOf(AuthenticatedUser::class, $user);
        $this->assertSame(7, $user->id);
        $this->assertSame('ana@example.com', $user->email);
        $this->assertSame('admin', $user->role);
    }

    public function testRejectsMissingAuthorizationHeader(): void
    {
        $this->expectException(UnauthorizedException::class);

        $this->middleware()->authenticate(new Request('GET', '/me', '127.0.0.1'));
    }

    public function testRejectsMalformedAuthorizationHeader(): void
    {
        $this->expectException(UnauthorizedException::class);

        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Token abc']);
        $this->middleware()->authenticate($request);
    }

    public function testRejectsTokenSignedWithAnotherSecret(): void
    {
        $token = (new Jwt(self::SECRET . '-other'))->encode(['sub' => '1']);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $this->expectException(UnauthorizedException::class);

        $this->middleware()->authenticate($request);
    }

    public function testRejectsExpiredToken(): void
    {
        $jwt = new Jwt(self::SECRET, -1);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $jwt->encode(['sub' => '1'])]);

        $this->expectException(UnauthorizedException::class);

        $this->middleware($jwt)->authenticate($request);
    }

    public function testExposesTokenIdAndExpiry(): void
    {
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7']);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $user = $this->middleware()->authenticate($request);

        $this->assertSame(hash('sha256', $token), $user->tokenId);
        $this->assertGreaterThan(time(), $user->expiresAt);
    }

    public function testRejectsRevokedToken(): void
    {
        $blacklist = new TokenBlacklist(new FakeRedis());
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7']);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $blacklist->revoke(hash('sha256', $token), time() + 60);

        $this->expectException(UnauthorizedException::class);

        (new AuthMiddleware(new Jwt(self::SECRET), $blacklist))->authenticate($request);
    }

    public function testAcceptsTokenMatchingTheCurrentVersion(): void
    {
        $store = new FakeTokenVersionStore();
        $store->versions[7] = 0;

        $guard = new TokenVersionGuard(new FakeRedis(), $store);
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7', 'role' => 'user', 'ver' => 0]);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $user = (new AuthMiddleware(new Jwt(self::SECRET), null, $guard))->authenticate($request);

        $this->assertSame(7, $user->id);
    }

    public function testRejectsTokenWithAStaleVersion(): void
    {
        $store = new FakeTokenVersionStore();
        $store->versions[7] = 1;

        $guard = new TokenVersionGuard(new FakeRedis(), $store);
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7', 'role' => 'admin', 'ver' => 0]);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $this->expectException(UnauthorizedException::class);

        (new AuthMiddleware(new Jwt(self::SECRET), null, $guard))->authenticate($request);
    }

    public function testAcceptsRoleListedInTheAllowedSet(): void
    {
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7', 'role' => 'moderador']);
        $request = new Request('GET', '/admin/users', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $user = $this->middleware()->authenticate($request, ['moderador', 'admin']);

        $this->assertSame('moderador', $user->role);
    }

    public function testRejectsRoleOutsideTheAllowedSet(): void
    {
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7', 'role' => 'user']);
        $request = new Request('GET', '/admin/users', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $this->expectException(ForbiddenException::class);

        $this->middleware()->authenticate($request, ['moderador', 'admin']);
    }
}
