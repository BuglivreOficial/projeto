<?php
namespace App\Repositories;

use App\Models\Manga;
use PDO;
use Throwable;

final class MangaRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<Manga> Every manga ordered by id, with its category ids
     */
    public function all(): array
    {
        $rows = $this->pdo->query('SELECT * FROM mangas ORDER BY id')->fetchAll();

        if ($rows === []) {
            return [];
        }

        $categories = $this->categoriesForAll($rows);

        return array_map(
            static fn (array $row): Manga => Manga::fromRow($row, $categories[(int) $row['id']] ?? []),
            $rows
        );
    }

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?Manga
    {
        $statement = $this->pdo->prepare('SELECT * FROM mangas WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch(), $id);
    }

    /**
     * @param string $slug Slug to look up
     */
    public function findBySlug(string $slug): ?Manga
    {
        $statement = $this->pdo->prepare('SELECT * FROM mangas WHERE slug = :slug LIMIT 1');
        $statement->execute(['slug' => $slug]);

        $row = $statement->fetch();

        return $row === false ? null : $this->first($row, (int) $row['id']);
    }

    /**
     * Look up a manga by name, case- and accent-insensitively: the derived slug is the
     * normalized key, so "One Piece" and "ONE PIECE" resolve to the same manga.
     * @param string $name Manga name
     */
    public function findByName(string $name): ?Manga
    {
        return $this->findBySlug(Manga::slugify($name));
    }

    /**
     * Insert a manga with its categories, deriving the slug from the name, and return the stored record.
     * @param list<int> $categoryIds Associated category ids
     */
    public function create(
        string $name,
        string $cover,
        string $synopsis,
        string $status,
        int $authorId,
        array $categoryIds
    ): Manga {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO mangas (name, slug, cover, synopsis, status, author_id)
                 VALUES (:name, :slug, :cover, :synopsis, :status, :author_id)'
            );

            $statement->execute([
                'name' => $name,
                'slug' => Manga::slugify($name),
                'cover' => $cover,
                'synopsis' => $synopsis,
                'status' => $status,
                'author_id' => $authorId,
            ]);

            $id = (int) $this->pdo->lastInsertId();
            $this->syncCategories($id, $categoryIds);

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();

            throw $exception;
        }

        return $this->findById($id);
    }

    /**
     * Update a manga, regenerating the slug, and return the stored record.
     * Categories are replaced only when the list is provided.
     * @param int $id Primary key
     * @param list<int>|null $categoryIds Associated category ids, or null to leave them unchanged
     */
    public function update(
        int $id,
        string $name,
        string $cover,
        string $synopsis,
        string $status,
        int $authorId,
        ?array $categoryIds = null
    ): Manga {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare(
                'UPDATE mangas
                 SET name = :name, slug = :slug, cover = :cover, synopsis = :synopsis,
                     status = :status, author_id = :author_id
                 WHERE id = :id'
            );

            $statement->execute([
                'name' => $name,
                'slug' => Manga::slugify($name),
                'cover' => $cover,
                'synopsis' => $synopsis,
                'status' => $status,
                'author_id' => $authorId,
                'id' => $id,
            ]);

            if ($categoryIds !== null) {
                $this->syncCategories($id, $categoryIds);
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();

            throw $exception;
        }

        return $this->findById($id);
    }

    /**
     * Enable a manga and return the stored record.
     * @param int $id Primary key
     */
    public function activate(int $id): Manga
    {
        return $this->setActive($id, true);
    }

    /**
     * Disable a manga and return the stored record.
     * @param int $id Primary key
     */
    public function deactivate(int $id): Manga
    {
        return $this->setActive($id, false);
    }

    /**
     * Permanently remove a manga and its category associations.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare('DELETE FROM manga_categories WHERE manga_id = :manga_id');
            $statement->execute(['manga_id' => $id]);

            $statement = $this->pdo->prepare('DELETE FROM mangas WHERE id = :id');
            $statement->execute(['id' => $id]);

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();

            throw $exception;
        }
    }

    /**
     * @param int $id Primary key
     * @param bool $active New active state
     */
    private function setActive(int $id, bool $active): Manga
    {
        $statement = $this->pdo->prepare('UPDATE mangas SET is_active = :is_active WHERE id = :id');
        $statement->execute([
            'is_active' => $active ? 1 : 0,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Replace the category associations of a manga.
     * @param int $mangaId Manga primary key
     * @param list<int> $categoryIds Category ids to associate
     */
    private function syncCategories(int $mangaId, array $categoryIds): void
    {
        $statement = $this->pdo->prepare('DELETE FROM manga_categories WHERE manga_id = :manga_id');
        $statement->execute(['manga_id' => $mangaId]);

        if ($categoryIds === []) {
            return;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO manga_categories (manga_id, category_id) VALUES (:manga_id, :category_id)'
        );

        foreach (array_unique($categoryIds) as $categoryId) {
            $statement->execute(['manga_id' => $mangaId, 'category_id' => $categoryId]);
        }
    }

    /**
     * @param list<array> $rows Fetched manga rows
     * @return array<int, list<int>> Category ids indexed by manga id
     */
    private function categoriesForAll(array $rows): array
    {
        $ids = array_map('intval', array_column($rows, 'id'));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $statement = $this->pdo->prepare(
            'SELECT manga_id, category_id FROM manga_categories WHERE manga_id IN (' . $placeholders . ')
             ORDER BY manga_id, category_id'
        );
        $statement->execute($ids);

        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $grouped[(int) $row['manga_id']][] = (int) $row['category_id'];
        }

        return $grouped;
    }

    /**
     * @param array|false $row Fetched row
     * @param int $id Manga primary key whose categories are loaded
     */
    private function first(array|false $row, int $id): ?Manga
    {
        return $row === false ? null : Manga::fromRow($row, $this->categoriesOf($id));
    }

    /**
     * @param int $mangaId Manga primary key
     * @return list<int> Associated category ids
     */
    private function categoriesOf(int $mangaId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT category_id FROM manga_categories WHERE manga_id = :manga_id ORDER BY category_id'
        );
        $statement->execute(['manga_id' => $mangaId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
