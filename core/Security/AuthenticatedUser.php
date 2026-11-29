<?php
namespace Core\Security;

final class AuthenticatedUser
{
    /**
     * @param int $id User id taken from the token "sub" claim
     * @param string $email User email claim
     * @param string $role User role claim
     * @param string $tokenId Opaque id of the presented token (hash of the compact token)
     * @param int $expiresAt Unix timestamp of the token expiration
     */
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $role,
        public readonly string $tokenId = '',
        public readonly int $expiresAt = 0
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role,
        ];
    }
}
