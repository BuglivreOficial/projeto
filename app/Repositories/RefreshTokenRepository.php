<?php
namespace App\Repositories;

use PDO;

final class RefreshTokenRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Store a fresh refresh token for the user.
     * @param int $userId Account the token belongs to
     * @param string $tokenHash SHA-256 hash of the plain token
     * @param string $expiresAt Expiration as "Y-m-d H:i:s"
     */
    public function create(int $userId, string $tokenHash, string $expiresAt): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO refresh_tokens (user_id, token_hash, expires_at)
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
            'SELECT user_id, expires_at FROM refresh_tokens WHERE token_hash = :token_hash LIMIT 1'
        );

        $statement->execute(['token_hash' => $tokenHash]);
        $row = $statement->fetch();

        if ($row === false || strtotime((string) $row['expires_at']) <= time()) {
            return null;
        }

        return (int) $row['user_id'];
    }

    /**
     * Remove a single refresh token by its hash; used to rotate a token on every exchange.
     * @param string $tokenHash SHA-256 hash of the token
     * @return bool True when a row was removed, false when the token was already consumed
     */
    public function deleteByHash(string $tokenHash): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM refresh_tokens WHERE token_hash = :token_hash');

        $statement->execute(['token_hash' => $tokenHash]);

        return $statement->rowCount() > 0;
    }

    /**
     * Remove every refresh token issued for the user.
     * @param int $userId Account the tokens belong to
     */
    public function deleteByUser(int $userId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM refresh_tokens WHERE user_id = :user_id');

        $statement->execute(['user_id' => $userId]);
    }
}
