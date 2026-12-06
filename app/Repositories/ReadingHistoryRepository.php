<?php
namespace App\Repositories;

use PDO;

final class ReadingHistoryRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Record the latest chapter a user read within a manga, replacing the previous progress.
     * The timestamp is written explicitly so the application timezone is authoritative on both
     * MySQL and SQLite (the column default only applies on insert).
     * @param int $userId Account
     * @param int $mangaId Manga being read
     * @param int|null $chapterId Chapter the reader stopped at, or null when it is unknown
     * @param string $chapterNumber Chapter number, kept even when the chapter is later removed
     */
    public function record(int $userId, int $mangaId, ?int $chapterId, string $chapterNumber): void
    {
        $existing = $this->pdo->prepare(
            'SELECT id FROM reading_history WHERE user_id = :user_id AND manga_id = :manga_id LIMIT 1'
        );
        $existing->execute(['user_id' => $userId, 'manga_id' => $mangaId]);
        $row = $existing->fetch();

        $now = date('Y-m-d H:i:s');

        if ($row === false) {
            $statement = $this->pdo->prepare(
                'INSERT INTO reading_history (user_id, manga_id, chapter_id, chapter_number, updated_at)
                 VALUES (:user_id, :manga_id, :chapter_id, :chapter_number, :updated_at)'
            );

            $statement->execute([
                'user_id' => $userId,
                'manga_id' => $mangaId,
                'chapter_id' => $chapterId,
                'chapter_number' => $chapterNumber,
                'updated_at' => $now,
            ]);

            return;
        }

        $statement = $this->pdo->prepare(
            'UPDATE reading_history
             SET chapter_id = :chapter_id, chapter_number = :chapter_number, updated_at = :updated_at
             WHERE id = :id'
        );

        $statement->execute([
            'chapter_id' => $chapterId,
            'chapter_number' => $chapterNumber,
            'updated_at' => $now,
            'id' => (int) $row['id'],
        ]);
    }

    /**
     * List a page of the reader history, most recently read first, joined with the manga.
     * @param int $userId Account
     * @param array{search?: string|null} $filters Optional name search
     * @param int $page 1-based page number
     * @param int $perPage Number of entries per page
     * @return array{items: list<array>, total: int}
     */
    public function paginate(int $userId, array $filters, int $page, int $perPage): array
    {
        $search = trim((string) ($filters['search'] ?? ''));

        // Inactive mangas are excluded from both the page and the count, so meta.total matches the items.
        $conditions = ['h.user_id = :user_id', 'm.is_active = 1'];
        $parameters = ['user_id' => $userId];

        if ($search !== '') {
            $conditions[] = 'm.name LIKE :search';
            $parameters['search'] = '%' . $search . '%';
        }

        $where = implode(' AND ', $conditions);

        $count = $this->pdo->prepare(
            'SELECT COUNT(*) FROM reading_history h JOIN mangas m ON m.id = h.manga_id WHERE ' . $where
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT h.manga_id, h.chapter_id, h.chapter_number, h.updated_at,
                    m.name AS manga_name, m.slug AS manga_slug, m.cover AS manga_cover
             FROM reading_history h
             JOIN mangas m ON m.id = h.manga_id
             WHERE ' . $where . '
             ORDER BY h.updated_at DESC, h.id DESC LIMIT :limit OFFSET :offset'
        );

        foreach ($parameters as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }

        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        $items = array_map(static fn (array $row): array => [
            'manga_id' => (int) $row['manga_id'],
            'chapter_id' => $row['chapter_id'] === null ? null : (int) $row['chapter_id'],
            'chapter_number' => (string) $row['chapter_number'],
            'updated_at' => (string) $row['updated_at'],
            'manga' => [
                'name' => (string) $row['manga_name'],
                'slug' => (string) $row['manga_slug'],
                'cover' => (string) $row['manga_cover'],
            ],
        ], $statement->fetchAll());

        return ['items' => $items, 'total' => $total];
    }

    /**
     * The reading progress a user has on a manga, or null when it was never opened.
     * @param int $userId Account
     * @param int $mangaId Manga being checked
     * @return array{manga_id: int, chapter_id: int|null, chapter_number: string, updated_at: string}|null
     */
    public function findForManga(int $userId, int $mangaId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT manga_id, chapter_id, chapter_number, updated_at
             FROM reading_history WHERE user_id = :user_id AND manga_id = :manga_id LIMIT 1'
        );

        $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'manga_id' => (int) $row['manga_id'],
            'chapter_id' => $row['chapter_id'] === null ? null : (int) $row['chapter_id'],
            'chapter_number' => (string) $row['chapter_number'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }

    /**
     * Remove every history entry of a user.
     * @param int $userId Account
     */
    public function clear(int $userId): void
    {
        $statement = $this->pdo->prepare('DELETE FROM reading_history WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);
    }

    /**
     * Remove the history entry of a user for a single manga; a missing one is a no-op.
     * @param int $userId Account
     * @param int $mangaId Manga to drop
     */
    public function delete(int $userId, int $mangaId): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM reading_history WHERE user_id = :user_id AND manga_id = :manga_id'
        );

        $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId]);
    }

    /**
     * Count how many mangas the user has in their reading history.
     * @param int $userId Account
     */
    public function countForUser(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM reading_history WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }
}
