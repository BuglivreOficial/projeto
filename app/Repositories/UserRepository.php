<?php
namespace App\Repositories;

use App\Models\User;
use PDO;

final class UserRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?User
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch());
    }

    /**
     * @param string $email Email address to look up
     */
    public function findByEmail(string $email): ?User
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);

        return $this->first($statement->fetch());
    }

    /**
     * @param string $username Handle to look up
     */
    public function findByUsername(string $username): ?User
    {
        $statement = $this->pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $statement->execute(['username' => $username]);

        return $this->first($statement->fetch());
    }

    /**
     * Insert a user and return the stored record.
     * @param string $passwordHash Result of password_hash()
     */
    public function create(
        string $name,
        string $username,
        string $email,
        string $passwordHash,
        string $role
    ): User {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (name, username, email, password_hash, role)
             VALUES (:name, :username, :email, :password_hash, :role)'
        );

        $statement->execute([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role,
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * Replace the password hash of a user.
     * @param int $id Primary key
     * @param string $passwordHash Result of password_hash()
     */
    public function updatePassword(int $id, string $passwordHash): void
    {
        $statement = $this->pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');

        $statement->execute([
            'password_hash' => $passwordHash,
            'id' => $id,
        ]);
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?User
    {
        return $row === false ? null : User::fromRow($row);
    }
}
