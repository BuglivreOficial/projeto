<?php
namespace App\Models;

final class User
{
    /**
     * @param int $id Primary key
     * @param string $name Display name
     * @param string $username Unique handle
     * @param string $email Unique email address
     * @param string $role Access level
     * @param string $passwordHash Hashed password (never exposed in responses)
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $username,
        public readonly string $email,
        public readonly string $role,
        public readonly string $passwordHash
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
            (string) $row['password_hash']
        );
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
        ];
    }
}
