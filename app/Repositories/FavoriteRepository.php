<?php
namespace App\Repositories;

use PDO;

final class FavoriteRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Mark a manga as favorite; adding it twice is a no-op.
     * @param int $userId Account
     * @param int $mangaId Manga to favorite
     */
    public function add(int $userId, int $mangaId): void
    {
        // Native prepared statements reject a named placeholder used twice, so the
        // outer insert and the guard subquery use distinct names for the same values.
        $statement = $this->pdo->prepare(
            'INSERT INTO favorites (user_id, manga_id)
             SELECT :new_user_id, :new_manga_id
             WHERE NOT EXISTS (
                 SELECT 1 FROM favorites WHERE user_id = :existing_user_id AND manga_id = :existing_manga_id
             )'
        );

        $statement->execute([
            'new_user_id' => $userId,
            'new_manga_id' => $mangaId,
            'existing_user_id' => $userId,
            'existing_manga_id' => $mangaId,
        ]);
    }

    /**
     * Drop a manga from the favorites; removing a missing one is a no-op.
     * @param int $userId Account
     * @param int $mangaId Manga to drop
     */
    public function remove(int $userId, int $mangaId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM favorites WHERE user_id = :user_id AND manga_id = :manga_id');

        $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId]);
    }

    /**
     * @param int $userId Account
     * @param int $mangaId Manga to check
     */
    public function exists(int $userId, int $mangaId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM favorites WHERE user_id = :user_id AND manga_id = :manga_id LIMIT 1'
        );

        $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId]);

        return $statement->fetch() !== false;
    }

    /**
     * List a page of favorite manga ids, most recently added first.
     * @param int $userId Account
     * @param int $page 1-based page number
     * @param int $perPage Number of mangas per page
     * @return array{ids: list<int>, total: int}
     */
    public function paginate(int $userId, int $page, int $perPage): array
    {
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM favorites WHERE user_id = :user_id');
        $count->execute(['user_id' => $userId]);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT manga_id FROM favorites WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
        );

        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'ids' => array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)),
            'total' => $total,
        ];
    }
}
