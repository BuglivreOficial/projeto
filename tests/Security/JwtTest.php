<?php
namespace Tests\Security;

use Core\Security\Jwt;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use PHPUnit\Framework\TestCase;

final class JwtTest extends TestCase
{
    /** HS256 requires a key of at least 32 bytes. */
    private const SECRET = 'test-secret-key-with-at-least-32-bytes!!';

    public function testEncodesAndDecodesClaims(): void
    {
        $jwt = new Jwt(self::SECRET);
        $claims = $jwt->decode($jwt->encode(['sub' => '7', 'email' => 'ana@example.com', 'role' => 'admin']));

        $this->assertSame('7', $claims['sub']);
        $this->assertSame('ana@example.com', $claims['email']);
        $this->assertSame('admin', $claims['role']);
        $this->assertArrayHasKey('iat', $claims);
        $this->assertArrayHasKey('exp', $claims);
    }

    public function testRejectsTokenSignedWithAnotherSecret(): void
    {
        $token = (new Jwt(self::SECRET . '-a'))->encode(['sub' => '1']);

        $this->expectException(SignatureInvalidException::class);

        (new Jwt(self::SECRET . '-b'))->decode($token);
    }

    public function testRejectsExpiredToken(): void
    {
        $jwt = new Jwt(self::SECRET, -1);

        $this->expectException(ExpiredException::class);

        $jwt->decode($jwt->encode(['sub' => '1']));
    }
}
