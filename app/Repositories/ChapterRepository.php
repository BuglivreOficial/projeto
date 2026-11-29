<?php
namespace App\Repositories;

use App\Models\Chapter;
use PDO;

final class ChapterRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @param int $mangaId Manga whose chapters are listed
     * @return list<Chapter> Chapters of the manga, ordered by insertion
     */
    public function allByManga(int $mangaId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM chapters WHERE manga_id = :manga_id ORDER BY id');
        $statement->execute(['manga_id' => $mangaId]);

        return array_map(static fn (array $row): Chapter => Chapter::fromRow($row), $statement->fetchAll());
    }

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?Chapter
    {
        $statement = $this->pdo->prepare('SELECT * FROM chapters WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch());
    }

    /**
     * Look up a chapter by its number within a manga.
     * @param int $mangaId Manga the chapter belongs to
     * @param string $number Chapter number
     */
    public function findByNumber(int $mangaId, string $number): ?Chapter
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM chapters WHERE manga_id = :manga_id AND number = :number LIMIT 1'
        );
        $statement->execute(['manga_id' => $mangaId, 'number' => $number]);

        return $this->first($statement->fetch());
    }

    /**
     * Insert a chapter and return the stored record.
     * @param int $mangaId Manga the chapter belongs to
     * @param string $number Chapter number
     * @param string|null $title Optional chapter title
     */
    public function create(int $mangaId, string $number, ?string $title): Chapter
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO chapters (manga_id, number, title) VALUES (:manga_id, :number, :title)'
        );
        $statement->execute(['manga_id' => $mangaId, 'number' => $number, 'title' => $title]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * Update the number and title of a chapter and return the stored record.
     * @param int $id Primary key
     * @param string $number Chapter number
     * @param string|null $title Optional chapter title
     */
    public function update(int $id, string $number, ?string $title): Chapter
    {
        $statement = $this->pdo->prepare('UPDATE chapters SET number = :number, title = :title WHERE id = :id');
        $statement->execute(['number' => $number, 'title' => $title, 'id' => $id]);

        return $this->findById($id);
    }

    /**
     * Record how many pages were extracted from the archive and return the stored record.
     * @param int $id Primary key
     * @param int $pages Number of pages stored in the archive
     */
    public function setPages(int $id, int $pages): Chapter
    {
        $statement = $this->pdo->prepare('UPDATE chapters SET pages_count = :pages_count WHERE id = :id');
        $statement->execute(['pages_count' => $pages, 'id' => $id]);

        return $this->findById($id);
    }

    /**
     * Permanently remove a chapter.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM chapters WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?Chapter
    {
        return $row === false ? null : Chapter::fromRow($row);
    }
}
