<?php
namespace App\Repositories;

use App\Models\Category;
use PDO;

final class CategoryRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<Category> Every category ordered by id
     */
    public function all(): array
    {
        $statement = $this->pdo->query('SELECT * FROM categories ORDER BY id');

        return array_map(static fn (array $row): Category => Category::fromRow($row), $statement->fetchAll());
    }

    /**
     * List a page of categories.
     * @param int $page 1-based page number
     * @param int $perPage Number of categories per page
     * @return array{items: list<Category>, total: int}
     */
    public function paginate(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();

        $statement = $this->pdo->prepare('SELECT * FROM categories ORDER BY id LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map(static fn (array $row): Category => Category::fromRow($row), $statement->fetchAll()),
            'total' => $total,
        ];
    }

    /**
     * @return list<Category> Active categories ordered by id
     */
    public function allActive(): array
    {
        $statement = $this->pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY id');

        return array_map(static fn (array $row): Category => Category::fromRow($row), $statement->fetchAll());
    }

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?Category
    {
        $statement = $this->pdo->prepare('SELECT * FROM categories WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch());
    }

    /**
     * @param string $slug Slug to look up
     */
    public function findBySlug(string $slug): ?Category
    {
        $statement = $this->pdo->prepare('SELECT * FROM categories WHERE slug = :slug LIMIT 1');
        $statement->execute(['slug' => $slug]);

        return $this->first($statement->fetch());
    }

    /**
     * Look up a category by name, case- and accent-insensitively: the derived slug is the
     * normalized key, so "Ação" and "AÇÃO" resolve to the same category.
     * @param string $name Category name
     */
    public function findByName(string $name): ?Category
    {
        return $this->findBySlug(Category::slugify($name));
    }

    /**
     * Insert a category, deriving its slug from the name, and return the stored record.
     * Uniqueness is enforced by the caller and by the unique index on the slug column.
     */
    public function create(string $name): Category
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO categories (name, slug) VALUES (:name, :slug)'
        );

        $statement->execute([
            'name' => $name,
            'slug' => Category::slugify($name),
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * Update the name of a category and regenerate its slug, returning the stored record.
     * @param int $id Primary key
     */
    public function update(int $id, string $name): Category
    {
        $statement = $this->pdo->prepare(
            'UPDATE categories SET name = :name, slug = :slug WHERE id = :id'
        );

        $statement->execute([
            'name' => $name,
            'slug' => Category::slugify($name),
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Enable a category and return the stored record.
     * @param int $id Primary key
     */
    public function activate(int $id): Category
    {
        return $this->setActive($id, true);
    }

    /**
     * Disable a category and return the stored record.
     * @param int $id Primary key
     */
    public function deactivate(int $id): Category
    {
        return $this->setActive($id, false);
    }

    /**
     * Permanently remove a category.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM categories WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * @param int $id Primary key
     * @param bool $active New active state
     */
    private function setActive(int $id, bool $active): Category
    {
        $statement = $this->pdo->prepare('UPDATE categories SET is_active = :is_active WHERE id = :id');
        $statement->execute([
            'is_active' => $active ? 1 : 0,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?Category
    {
        return $row === false ? null : Category::fromRow($row);
    }
}
