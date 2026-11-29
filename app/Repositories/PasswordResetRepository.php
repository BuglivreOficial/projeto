<?php
namespace App\Repositories;

use PDO;

final class PasswordResetRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Store a new reset token for the email, replacing any previous one.
     * @param string $email Account email
     * @param string $tokenHash SHA-256 hash of the plain token
     * @param string $expiresAt Expiration as "Y-m-d H:i:s"
     */
    public function create(string $email, string $tokenHash, string $expiresAt): void
    {
        $this->deleteByEmail($email);

        $statement = $this->pdo->prepare(
            'INSERT INTO password_resets (email, token_hash, expires_at) VALUES (:email, :token_hash, :expires_at)'
        );

        $statement->execute([
            'email' => $email,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * @param string $tokenHash SHA-256 hash of the presented token
     * @return string|null Email bound to a still-valid token, or null when unknown or expired
     */
    public function emailForValidToken(string $tokenHash): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT email, expires_at FROM password_resets WHERE token_hash = :token_hash LIMIT 1'
        );

        $statement->execute(['token_hash' => $tokenHash]);
        $row = $statement->fetch();

        if ($row === false || strtotime((string) $row['expires_at']) <= time()) {
            return null;
        }

        return (string) $row['email'];
    }

    /**
     * Remove every reset token issued for the email.
     * @param string $email Account email
     */
    public function deleteByEmail(string $email): void
    {
        $statement = $this->pdo->prepare('DELETE FROM password_resets WHERE email = :email');

        $statement->execute(['email' => $email]);
    }
}
