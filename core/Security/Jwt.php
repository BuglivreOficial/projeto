<?php
namespace Core\Security;

use Firebase\JWT\JWT as FirebaseJwt;
use Firebase\JWT\Key;

final class Jwt
{
    /**
     * @param string $secret Signing secret shared by issuer and verifier
     * @param int $ttl Token lifetime in seconds
     * @param string $algorithm Signing algorithm
     */
    public function __construct(
        private string $secret,
        private int $ttl = 3600,
        private string $algorithm = 'HS256'
    ) {}

    /**
     * Build the service from the JWT_* environment variables.
     */
    public static function fromEnvironment(): self
    {
        return new self(
            (string) ($_ENV['JWT_SECRET'] ?? ''),
            (int) ($_ENV['JWT_TTL'] ?? 3600)
        );
    }

    /**
     * Sign the claims into a compact JWT, adding the issued-at and expiration claims.
     * @param array $claims Claims to carry in the token, e.g. sub, email, role
     */
    public function encode(array $claims): string
    {
        $now = time();

        return FirebaseJwt::encode(
            $claims + ['iat' => $now, 'exp' => $now + $this->ttl],
            $this->secret,
            $this->algorithm
        );
    }

    /**
     * Verify the signature and expiration of a token.
     * @param string $token Compact JWT
     * @return array Claims carried by the token
     * @throws \Firebase\JWT\JWTException When the token is malformed, expired or signed with another secret
     */
    public function decode(string $token): array
    {
        return (array) FirebaseJwt::decode($token, new Key($this->secret, $this->algorithm));
    }
}
