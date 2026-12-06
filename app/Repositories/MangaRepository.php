<?php
namespace App\Repositories;

use App\Models\Manga;
use App\Models\MangaTitle;
use PDO;
use Throwable;

final class MangaRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<Manga> Every manga ordered by id, with its category ids and titles
     */
    public function all(): array
    {
        return $this->hydrate($this->pdo->query('SELECT * FROM mangas ORDER BY id')->fetchAll());
    }

    /**
     * List every manga, active or not, paginated. Used by the admin listing.
     * @param int $page 1-based page number
     * @param int $perPage Number of mangas per page
     * @return array{items: list<Manga>, total: int} Page of mangas with its ids, plus the total
     */
    public function paginateAll(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM mangas')->fetchColumn();

        $statement = $this->pdo->prepare('SELECT * FROM mangas ORDER BY id LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return ['items' => $this->hydrate($statement->fetchAll()), 'total' => $total];
    }

    /**
     * List the active mangas matching the filters, paginated.
     * Every filter is optional; an absent one is simply not applied, and an unknown value matches nothing.
     * @param array{search?: string|null, categoryIds?: list<int>|null, authorId?: int|null, status?: string|null} $filters
     * @param int $page 1-based page number
     * @param int $perPage Number of mangas per page
     * @return array{items: list<Manga>, total: int} Page of mangas with its category ids, plus the total of matches
     */
    public function paginate(array $filters, int $page, int $perPage): array
    {
        $conditions = ['m.is_active = 1'];
        $parameters = [];

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            // Native prepared statements reject a named placeholder used twice, so the title
            // subquery binds the same term under its own name.
            $conditions[] = '(m.name LIKE :search_name OR EXISTS (SELECT 1 FROM manga_titles t WHERE t.manga_id = m.id AND t.title LIKE :search_title))';
            $parameters['search_name'] = '%' . self::escapeLike($search) . '%';
            $parameters['search_title'] = '%' . self::escapeLike($search) . '%';
        }

        $categoryIds = $filters['categoryIds'] ?? null;

        if (is_array($categoryIds) && $categoryIds !== []) {
            $placeholders = [];
            foreach (array_values($categoryIds) as $index => $categoryId) {
                $name = 'category_id_' . $index;
                $placeholders[] = ':' . $name;
                $parameters[$name] = (int) $categoryId;
            }
            $conditions[] = 'EXISTS (SELECT 1 FROM manga_categories mc WHERE mc.manga_id = m.id AND mc.category_id IN (' . implode(', ', $placeholders) . '))';
        }

        if (($filters['authorId'] ?? null) !== null) {
            $conditions[] = 'm.author_id = :author_id';
            $parameters['author_id'] = (int) $filters['authorId'];
        }

        if ((string) ($filters['status'] ?? '') !== '') {
            $conditions[] = 'm.status = :status';
            $parameters['status'] = (string) $filters['status'];
        }

        $where = implode(' AND ', $conditions);

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM mangas m WHERE ' . $where);
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT m.* FROM mangas m WHERE ' . $where . ' ORDER BY m.id LIMIT :limit OFFSET :offset'
        );

        foreach ($parameters as $name => $value) {
            $statement->bindValue(':' . $name, $value);
        }

        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return ['items' => $this->hydrate($statement->fetchAll()), 'total' => $total];
    }

    /**
     * List the active mangas that have chapters, most recently updated first. The update time is
     * the newest chapter of each manga, so a freshly published chapter bumps the manga to the top.
     * @param int $page 1-based page number
     * @param int $perPage Number of mangas per page
     * @return array{items: list<Manga>, total: int} Page of mangas with its category ids, plus the total of matches
     */
    public function recent(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query(
            'SELECT COUNT(DISTINCT m.id) FROM mangas m
             JOIN chapters c ON c.manga_id = m.id
             WHERE m.is_active = 1'
        )->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT m.*, MAX(c.created_at) AS last_chapter_at
             FROM mangas m
             JOIN chapters c ON c.manga_id = m.id
             WHERE m.is_active = 1
             GROUP BY m.id
             ORDER BY last_chapter_at DESC, m.id DESC
             LIMIT :limit OFFSET :offset'
        );

        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return ['items' => $this->hydrate($statement->fetchAll()), 'total' => $total];
    }

    /**
     * Escape the LIKE wildcards so a user term is matched literally instead of as a pattern.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Attach the category ids and titles to a set of manga rows.
     * @param array $rows Rows of the mangas table
     * @return list<Manga>
     */
    private function hydrate(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $categories = $this->categoriesForAll($rows);
        $titles = $this->titlesForAll($rows);

        return array_map(
            static fn (array $row): Manga => Manga::fromRow(
                $row,
                $categories[(int) $row['id']] ?? [],
                $titles[(int) $row['id']] ?? []
            ),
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
     * Look up an active manga by slug; disabled mangas are not exposed.
     * @param string $slug Slug to look up
     */
    public function findActiveBySlug(string $slug): ?Manga
    {
        $statement = $this->pdo->prepare('SELECT * FROM mangas WHERE slug = :slug AND is_active = 1 LIMIT 1');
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
     * Load the mangas addressed by the given ids, keeping the requested order and carrying their
     * category ids and titles. Used to hydrate a page of ids returned by the search engine.
     * @param list<int> $ids Manga ids, in the order they should come back
     * @return list<Manga> Mangas found, in the requested order
     */
    public function findManyByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare('SELECT * FROM mangas WHERE id IN (' . $placeholders . ')');
        $statement->execute($ids);

        $rows = [];

        foreach ($statement->fetchAll() as $row) {
            $rows[(int) $row['id']] = $row;
        }

        if ($rows === []) {
            return [];
        }

        $categories = $this->categoriesForAll($rows);
        $titles = $this->titlesForAll($rows);

        $mangas = [];

        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $mangas[] = Manga::fromRow($rows[$id], $categories[$id] ?? [], $titles[$id] ?? []);
            }
        }

        return $mangas;
    }

    /**
     * Insert a manga with its categories and titles, deriving the slug from the name, and return the stored record.
     * @param list<int> $categoryIds Associated category ids
     * @param list<MangaTitle> $titles Alternative titles
     */
    public function create(
        string $name,
        string $cover,
        string $synopsis,
        string $status,
        int $authorId,
        array $categoryIds,
        array $titles = []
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
            $this->syncTitles($id, $titles);
            $this->enqueue($id, 'upsert');

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();

            throw $exception;
        }

        return $this->findById($id);
    }

    /**
     * Update a manga, regenerating the slug, and return the stored record.
     * Categories and titles are replaced only when the list is provided.
     * @param int $id Primary key
     * @param list<int>|null $categoryIds Associated category ids, or null to leave them unchanged
     * @param list<MangaTitle>|null $titles Alternative titles, or null to leave them unchanged
     */
    public function update(
        int $id,
        string $name,
        string $cover,
        string $synopsis,
        string $status,
        int $authorId,
        ?array $categoryIds = null,
        ?array $titles = null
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

            if ($titles !== null) {
                $this->syncTitles($id, $titles);
            }

            $this->enqueue($id, 'upsert');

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
     * Permanently remove a manga, its category associations and its titles.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $this->pdo->beginTransaction();

        try {
            $this->enqueue($id, 'delete');

            $statement = $this->pdo->prepare('DELETE FROM manga_categories WHERE manga_id = :manga_id');
            $statement->execute(['manga_id' => $id]);

            $statement = $this->pdo->prepare('DELETE FROM manga_titles WHERE manga_id = :manga_id');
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

        $this->enqueue($id, 'upsert');

        return $this->findById($id);
    }

    /**
     * Record a search index operation to be drained later by the "search:sync" command, so the
     * administration flow never waits on the search engine.
     * @param int $mangaId Manga primary key the operation refers to
     * @param string $operation "upsert" to (re)index the manga, "delete" to evict it
     */
    private function enqueue(int $mangaId, string $operation): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO search_outbox (manga_id, operation) VALUES (:manga_id, :operation)'
        );
        $statement->execute(['manga_id' => $mangaId, 'operation' => $operation]);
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
     * @param int $id Manga primary key whose categories and titles are loaded
     */
    private function first(array|false $row, int $id): ?Manga
    {
        return $row === false
            ? null
            : Manga::fromRow($row, $this->categoriesOf($id), $this->titlesOf($id));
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

    /**
     * Replace the alternative titles of a manga, deduplicating by title text.
     * @param int $mangaId Manga primary key
     * @param list<MangaTitle> $titles Titles to store
     */
    private function syncTitles(int $mangaId, array $titles): void
    {
        $statement = $this->pdo->prepare('DELETE FROM manga_titles WHERE manga_id = :manga_id');
        $statement->execute(['manga_id' => $mangaId]);

        if ($titles === []) {
            return;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO manga_titles (manga_id, title, type) VALUES (:manga_id, :title, :type)'
        );

        $seen = [];

        foreach ($titles as $title) {
            $name = trim($title->title);

            if ($name === '' || isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;

            $statement->execute([
                'manga_id' => $mangaId,
                'title' => $name,
                'type' => $title->type,
            ]);
        }
    }

    /**
     * @param int $mangaId Manga primary key
     * @return list<MangaTitle> Titles ordered by insertion
     */
    private function titlesOf(int $mangaId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT title, type FROM manga_titles WHERE manga_id = :manga_id ORDER BY id'
        );
        $statement->execute(['manga_id' => $mangaId]);

        return array_map(static fn (array $row): MangaTitle => MangaTitle::fromRow($row), $statement->fetchAll());
    }

    /**
     * @param list<array> $rows Fetched manga rows
     * @return array<int, list<MangaTitle>> Titles indexed by manga id
     */
    private function titlesForAll(array $rows): array
    {
        $ids = array_map('intval', array_column($rows, 'id'));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $statement = $this->pdo->prepare(
            'SELECT manga_id, title, type FROM manga_titles WHERE manga_id IN (' . $placeholders . ')
             ORDER BY manga_id, id'
        );
        $statement->execute($ids);

        $grouped = [];

        foreach ($statement->fetchAll() as $row) {
            $grouped[(int) $row['manga_id']][] = MangaTitle::fromRow($row);
        }

        return $grouped;
    }
}
