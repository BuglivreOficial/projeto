<?php
namespace App\Repositories;

use App\Models\User;
use Core\Security\TokenVersionStore;
use PDO;

final class UserRepository implements TokenVersionStore
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<User> Every user ordered by id
     */
    public function all(): array
    {
        $statement = $this->pdo->query('SELECT * FROM users ORDER BY id');

        return array_map(static fn (array $row): User => User::fromRow($row), $statement->fetchAll());
    }

    /**
     * List a page of users.
     * @param int $page 1-based page number
     * @param int $perPage Number of users per page
     * @return array{items: list<User>, total: int}
     */
    public function paginate(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

        $statement = $this->pdo->prepare('SELECT * FROM users ORDER BY id LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map(static fn (array $row): User => User::fromRow($row), $statement->fetchAll()),
            'total' => $total,
        ];
    }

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
     * Update the editable fields of a user and return the stored record.
     * @param int $id Primary key
     * @param string $passwordHash Result of password_hash(), or null to keep the current one
     */
    public function update(
        int $id,
        string $name,
        string $username,
        string $email,
        string $role,
        ?string $passwordHash = null
    ): User {
        $statement = $this->pdo->prepare(
            'UPDATE users
             SET name = :name,
                 username = :username,
                 email = :email,
                 role = :role,
                 password_hash = COALESCE(:password_hash, password_hash)
             WHERE id = :id'
        );

        $statement->execute([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'role' => $role,
            'password_hash' => $passwordHash,
            'id' => $id,
        ]);

        return $this->findById($id);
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
     * Mark the email of a user as confirmed and return the stored record.
     * @param int $id Primary key
     * @param string $verifiedAt Confirmation timestamp, kept away from NOW() so the application timezone is authoritative
     */
    public function markEmailVerified(int $id, string $verifiedAt): User
    {
        $statement = $this->pdo->prepare('UPDATE users SET email_verified_at = :email_verified_at WHERE id = :id');

        $statement->execute([
            'email_verified_at' => $verifiedAt,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Clear the email confirmation of a user (used when the address changes) and return the stored record.
     * @param int $id Primary key
     */
    public function unverifyEmail(int $id): User
    {
        $statement = $this->pdo->prepare('UPDATE users SET email_verified_at = NULL WHERE id = :id');

        $statement->execute(['id' => $id]);

        return $this->findById($id);
    }

    /**
     * Store the end of the VIP window of a user and return the stored record.
     * @param int $id Primary key
     * @param string $expiresAt End of the paid VIP window, written by the application timezone
     */
    public function setVipExpiry(int $id, string $expiresAt): User
    {
        $statement = $this->pdo->prepare('UPDATE users SET vip_expires_at = :vip_expires_at WHERE id = :id');

        $statement->execute([
            'vip_expires_at' => $expiresAt,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Mark a user as banned and return the stored record.
     * @param int $id Primary key
     * @param string $bannedAt Ban timestamp, kept away from NOW() so the application timezone is authoritative
     */
    public function ban(int $id, string $bannedAt): User
    {
        $statement = $this->pdo->prepare('UPDATE users SET banned_at = :banned_at WHERE id = :id');

        $statement->execute([
            'banned_at' => $bannedAt,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Clear the ban of a user and return the stored record.
     * @param int $id Primary key
     */
    public function unban(int $id): User
    {
        $statement = $this->pdo->prepare('UPDATE users SET banned_at = NULL WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $this->findById($id);
    }

    /**
     * Permanently remove a user.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * @param int $id Primary key of the user
     */
    public function versionOf(int $id): ?int
    {
        $statement = $this->pdo->prepare('SELECT token_version FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        $row = $statement->fetch();

        return $row === false ? null : (int) $row['token_version'];
    }

    /**
     * Increment the token version of a user, invalidating every token issued so far.
     * @param int $id Primary key of the user
     */
    public function bump(int $id): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE users SET token_version = token_version + 1 WHERE id = :id'
        );

        $statement->execute(['id' => $id]);
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?User
    {
        return $row === false ? null : User::fromRow($row);
    }
}
