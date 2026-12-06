<?php
namespace App\Repositories;

use PDO;

final class RatingRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Store a rating, replacing the previous score of the same user on the same manga.
     * @param int $userId Account
     * @param int $mangaId Manga being rated
     * @param int $score Rating from 1 to 5
     */
    public function rate(int $userId, int $mangaId, int $score): void
    {
        $existing = $this->pdo->prepare(
            'SELECT id FROM ratings WHERE user_id = :user_id AND manga_id = :manga_id LIMIT 1'
        );
        $existing->execute(['user_id' => $userId, 'manga_id' => $mangaId]);
        $row = $existing->fetch();

        if ($row === false) {
            $statement = $this->pdo->prepare(
                'INSERT INTO ratings (user_id, manga_id, score) VALUES (:user_id, :manga_id, :score)'
            );
            $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId, 'score' => $score]);

            return;
        }

        $statement = $this->pdo->prepare('UPDATE ratings SET score = :score WHERE id = :id');
        $statement->execute(['score' => $score, 'id' => (int) $row['id']]);
    }

    /**
     * Aggregate the ratings of a manga.
     * @param int $mangaId Manga whose ratings are summarized
     * @return array{average: float|null, count: int} Average rounded to two decimals, null when there is no rating
     */
    public function summary(int $mangaId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT AVG(score) AS average, COUNT(*) AS total FROM ratings WHERE manga_id = :manga_id'
        );

        $statement->execute(['manga_id' => $mangaId]);
        $row = $statement->fetch();

        $total = (int) ($row['total'] ?? 0);

        return [
            'average' => $total === 0 ? null : round((float) $row['average'], 2),
            'count' => $total,
        ];
    }

    /**
     * @param int $userId Account
     * @param int $mangaId Manga
     * @return int|null Score the user gave the manga, or null when it was not rated
     */
    public function scoreFor(int $userId, int $mangaId): ?int
    {
        $statement = $this->pdo->prepare(
            'SELECT score FROM ratings WHERE user_id = :user_id AND manga_id = :manga_id LIMIT 1'
        );

        $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId]);
        $row = $statement->fetch();

        return $row === false ? null : (int) $row['score'];
    }

    /**
     * Count how many mangas a user has rated.
     * @param int $userId Account
     */
    public function countByUser(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM ratings WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }
}
