<?php
namespace App\Repositories;

use PDO;

final class EmailVerificationRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Store a new verification token for the user, replacing any previous one.
     * @param int $userId Account the token belongs to
     * @param string $tokenHash SHA-256 hash of the plain token
     * @param string $expiresAt Expiration as "Y-m-d H:i:s"
     */
    public function create(int $userId, string $tokenHash, string $expiresAt): void
    {
        $this->deleteByUser($userId);

        $statement = $this->pdo->prepare(
            'INSERT INTO email_verifications (user_id, token_hash, expires_at)
             VALUES (:user_id, :token_hash, :expires_at)'
        );

        $statement->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * @param string $tokenHash SHA-256 hash of the presented token
     * @return int|null User bound to a still-valid token, or null when unknown or expired
     */
    public function userIdForValidToken(string $tokenHash): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT user_id, expires_at FROM email_verifications WHERE token_hash = :token_hash LIMIT 1'
        );

        $statement->execute(['token_hash' => $tokenHash]);
        $row = $statement->fetch();

        if ($row === false || strtotime((string) $row['expires_at']) <= time()) {
            return null;
        }

        return (int) $row['user_id'];
    }

    /**
     * Remove every verification token issued for the user.
     * @param int $userId Account the tokens belong to
     */
    public function deleteByUser(int $userId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM email_verifications WHERE user_id = :user_id');

        $statement->execute(['user_id' => $userId]);
    }
}
