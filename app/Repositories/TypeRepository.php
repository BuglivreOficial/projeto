<?php
namespace App\Repositories;

use App\Models\Type;
use PDO;

final class TypeRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<Type> Every type ordered by id
     */
    public function all(): array
    {
        $statement = $this->pdo->query('SELECT * FROM types ORDER BY id');

        return array_map(static fn (array $row): Type => Type::fromRow($row), $statement->fetchAll());
    }

    /**
     * List a page of types.
     * @param int $page 1-based page number
     * @param int $perPage Number of types per page
     * @return array{items: list<Type>, total: int}
     */
    public function paginate(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM types')->fetchColumn();

        $statement = $this->pdo->prepare('SELECT * FROM types ORDER BY id LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map(static fn (array $row): Type => Type::fromRow($row), $statement->fetchAll()),
            'total' => $total,
        ];
    }

    /**
     * @return list<Type> Active types ordered by id
     */
    public function allActive(): array
    {
        $statement = $this->pdo->query('SELECT * FROM types WHERE is_active = 1 ORDER BY id');

        return array_map(static fn (array $row): Type => Type::fromRow($row), $statement->fetchAll());
    }

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?Type
    {
        $statement = $this->pdo->prepare('SELECT * FROM types WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch());
    }

    /**
     * @param string $slug Slug to look up
     */
    public function findBySlug(string $slug): ?Type
    {
        $statement = $this->pdo->prepare('SELECT * FROM types WHERE slug = :slug LIMIT 1');
        $statement->execute(['slug' => $slug]);

        return $this->first($statement->fetch());
    }

    /**
     * Look up a type by name, case- and accent-insensitively: the derived slug is the
     * normalized key, so "Mangá" and "MANGA" resolve to the same type.
     * @param string $name Type name
     */
    public function findByName(string $name): ?Type
    {
        return $this->findBySlug(Type::slugify($name));
    }

    /**
     * Insert a type, deriving its slug from the name, and return the stored record.
     * Uniqueness is enforced by the caller and by the unique indexes on the name and slug columns.
     */
    public function create(string $name): Type
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO types (name, slug) VALUES (:name, :slug)'
        );

        $statement->execute([
            'name' => $name,
            'slug' => Type::slugify($name),
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * Update the name of a type and regenerate its slug, returning the stored record.
     * @param int $id Primary key
     */
    public function update(int $id, string $name): Type
    {
        $statement = $this->pdo->prepare(
            'UPDATE types SET name = :name, slug = :slug WHERE id = :id'
        );

        $statement->execute([
            'name' => $name,
            'slug' => Type::slugify($name),
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Enable a type and return the stored record.
     * @param int $id Primary key
     */
    public function activate(int $id): Type
    {
        return $this->setActive($id, true);
    }

    /**
     * Disable a type and return the stored record.
     * @param int $id Primary key
     */
    public function deactivate(int $id): Type
    {
        return $this->setActive($id, false);
    }

    /**
     * Permanently remove a type.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM types WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * @param int $id Primary key
     * @param bool $active New active state
     */
    private function setActive(int $id, bool $active): Type
    {
        $statement = $this->pdo->prepare('UPDATE types SET is_active = :is_active WHERE id = :id');
        $statement->execute([
            'is_active' => $active ? 1 : 0,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?Type
    {
        return $row === false ? null : Type::fromRow($row);
    }
}
