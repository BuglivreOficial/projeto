<?php
namespace App\Models;

final class User
{
    public const ROLE_USER = 'user';
    public const ROLE_MODERATOR = 'moderador';
    public const ROLE_ADMIN = 'admin';

    /** Roles that may be assigned through the administration endpoints. */
    public const ROLES = ['user', 'vip', 'suporte', 'moderador', 'admin'];

    /**
     * @param int $id Primary key
     * @param string $name Display name
     * @param string $username Unique handle
     * @param string $email Unique email address
     * @param string $role Access level
     * @param string $passwordHash Hashed password (never exposed in responses)
     * @param string|null $bannedAt Timestamp of the ban, or null when the account is active
     * @param int $tokenVersion Generation of the issued tokens; bumped to revoke every existing token
     * @param string|null $emailVerifiedAt Timestamp the email was confirmed, or null while it is unverified
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $username,
        public readonly string $email,
        public readonly string $role,
        public readonly string $passwordHash,
        public readonly ?string $bannedAt = null,
        public readonly int $tokenVersion = 0,
        public readonly ?string $emailVerifiedAt = null
    ) {}

    /**
     * Build a user from a row of the users table.
     * @param array $row Row of the users table
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['username'],
            (string) $row['email'],
            (string) $row['role'],
            (string) $row['password_hash'],
            isset($row['banned_at']) ? (string) $row['banned_at'] : null,
            isset($row['token_version']) ? (int) $row['token_version'] : 0,
            isset($row['email_verified_at']) ? (string) $row['email_verified_at'] : null
        );
    }

    /**
     * Whether the account is currently banned.
     */
    public function isBanned(): bool
    {
        return $this->bannedAt !== null;
    }

    /**
     * Whether the email address was already confirmed.
     */
    public function isEmailVerified(): bool
    {
        return $this->emailVerifiedAt !== null;
    }

    /**
     * Public representation of the user, without the password hash.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'role' => $this->role,
            'banned_at' => $this->bannedAt,
            'email_verified_at' => $this->emailVerifiedAt,
        ];
    }
}
