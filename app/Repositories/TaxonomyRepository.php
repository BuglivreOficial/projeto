<?php
namespace App\Repositories;

use App\Models\Taxonomy;
use PDO;

/**
 * Shared persistence for the catalog taxonomy entities (category, type, author). Their tables all
 * have the same shape (id, name, slug, is_active), so one repository body serves every entity; a
 * concrete repository only declares its table and model class.
 *
 * @template T of Taxonomy
 */
abstract class TaxonomyRepository
{
    public function __construct(protected PDO $pdo) {}

    /**
     * Model class hydrated from a table row.
     * @return class-string<T>
     */
    abstract protected function model(): string;

    /**
     * Table holding the entity rows.
     */
    abstract protected function table(): string;

    /**
     * @return list<T> Every record ordered by id
     */
    public function all(): array
    {
        $statement = $this->pdo->query(sprintf('SELECT * FROM %s ORDER BY id', $this->table()));

        return $this->hydrateAll($statement->fetchAll());
    }

    /**
     * List a page of records.
     * @param int $page 1-based page number
     * @param int $perPage Number of records per page
     * @return array{items: list<T>, total: int}
     */
    public function paginate(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query(sprintf('SELECT COUNT(*) FROM %s', $this->table()))->fetchColumn();

        $statement = $this->pdo->prepare(
            sprintf('SELECT * FROM %s ORDER BY id LIMIT :limit OFFSET :offset', $this->table())
        );
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => $this->hydrateAll($statement->fetchAll()),
            'total' => $total,
        ];
    }

    /**
     * @return list<T> Active records ordered by id
     */
    public function allActive(): array
    {
        $statement = $this->pdo->query(sprintf('SELECT * FROM %s WHERE is_active = 1 ORDER BY id', $this->table()));

        return $this->hydrateAll($statement->fetchAll());
    }

    /**
     * @param int $id Primary key
     * @return T|null
     */
    public function findById(int $id): ?Taxonomy
    {
        return $this->find('id', $id);
    }

    /**
     * @param string $slug Slug to look up
     * @return T|null
     */
    public function findBySlug(string $slug): ?Taxonomy
    {
        return $this->find('slug', $slug);
    }

    /**
     * Look up a record by name, case- and accent-insensitively: the derived slug is the normalized
     * key, so two names that normalize alike resolve to the same record.
     * @param string $name Display name
     * @return T|null
     */
    public function findByName(string $name): ?Taxonomy
    {
        return $this->findBySlug(($this->model())::slugify($name));
    }

    /**
     * Insert a record, deriving its slug from the name, and return the stored record.
     * Uniqueness is enforced by the caller and by the unique index on the slug column.
     * @return T
     */
    public function create(string $name): Taxonomy
    {
        $statement = $this->pdo->prepare(
            sprintf('INSERT INTO %s (name, slug) VALUES (:name, :slug)', $this->table())
        );

        $statement->execute([
            'name' => $name,
            'slug' => ($this->model())::slugify($name),
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * Update the name of a record and regenerate its slug, returning the stored record.
     * @param int $id Primary key
     * @return T
     */
    public function update(int $id, string $name): Taxonomy
    {
        $statement = $this->pdo->prepare(
            sprintf('UPDATE %s SET name = :name, slug = :slug WHERE id = :id', $this->table())
        );

        $statement->execute([
            'name' => $name,
            'slug' => ($this->model())::slugify($name),
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Enable a record and return the stored record.
     * @param int $id Primary key
     * @return T
     */
    public function activate(int $id): Taxonomy
    {
        return $this->setActive($id, true);
    }

    /**
     * Disable a record and return the stored record.
     * @param int $id Primary key
     * @return T
     */
    public function deactivate(int $id): Taxonomy
    {
        return $this->setActive($id, false);
    }

    /**
     * Permanently remove a record.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare(sprintf('DELETE FROM %s WHERE id = :id', $this->table()));
        $statement->execute(['id' => $id]);
    }

    /**
     * @param string $column Column to filter by (id or slug)
     * @param string|int $value Value to match
     * @return T|null
     */
    private function find(string $column, string|int $value): ?Taxonomy
    {
        $statement = $this->pdo->prepare(
            sprintf('SELECT * FROM %s WHERE %s = :value LIMIT 1', $this->table(), $column)
        );
        $statement->execute(['value' => $value]);

        return $this->hydrate($statement->fetch());
    }

    /**
     * @param int $id Primary key
     * @param bool $active New active state
     * @return T
     */
    private function setActive(int $id, bool $active): Taxonomy
    {
        $statement = $this->pdo->prepare(
            sprintf('UPDATE %s SET is_active = :is_active WHERE id = :id', $this->table())
        );
        $statement->execute([
            'is_active' => $active ? 1 : 0,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * @param array<int, array> $rows Rows of the entity table
     * @return list<T>
     */
    private function hydrateAll(array $rows): array
    {
        return array_map(fn (array $row): Taxonomy => $this->hydrate($row), $rows);
    }

    /**
     * @param array|false $row Fetched row
     * @return T|null
     */
    private function hydrate(array|false $row): ?Taxonomy
    {
        return $row === false ? null : ($this->model())::fromRow($row);
    }
}
