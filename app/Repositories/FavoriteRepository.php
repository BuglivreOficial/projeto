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
     * List a page of favorite manga ids, most recently added first unless sorted by name.
     * @param int $userId Account
     * @param array{search?: string|null, sort?: string|null} $filters Optional name search and sort ("recent" or "title")
     * @param int $page 1-based page number
     * @param int $perPage Number of mangas per page
     * @return array{ids: list<int>, total: int}
     */
    public function paginate(int $userId, array $filters, int $page, int $perPage): array
    {
        $search = trim((string) ($filters['search'] ?? ''));

        // Inactive mangas are excluded from both the page and the count, so meta.total matches the items.
        $conditions = ['f.user_id = :user_id', 'm.is_active = 1'];
        $parameters = ['user_id' => $userId];

        if ($search !== '') {
            $conditions[] = 'm.name LIKE :search';
            $parameters['search'] = '%' . $search . '%';
        }

        $where = implode(' AND ', $conditions);

        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM favorites f JOIN mangas m ON m.id = f.manga_id WHERE ' . $where
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();

        $order = ($filters['sort'] ?? 'recent') === 'title'
            ? 'm.name ASC'
            : 'f.created_at DESC, f.id DESC';

        $statement = $this->pdo->prepare(
            'SELECT f.manga_id FROM favorites f JOIN mangas m ON m.id = f.manga_id
             WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT :limit OFFSET :offset'
        );

        foreach ($parameters as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }

        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'ids' => array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)),
            'total' => $total,
        ];
    }

    /**
     * Count how many mangas the user has favorited.
     * @param int $userId Account
     */
    public function countForUser(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM favorites WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }
}
