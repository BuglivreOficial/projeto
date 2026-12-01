<?php
namespace App\Repositories;

use App\Models\Author;
use PDO;

final class AuthorRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<Author> Every author ordered by id
     */
    public function all(): array
    {
        $statement = $this->pdo->query('SELECT * FROM authors ORDER BY id');

        return array_map(static fn (array $row): Author => Author::fromRow($row), $statement->fetchAll());
    }

    /**
     * List a page of authors.
     * @param int $page 1-based page number
     * @param int $perPage Number of authors per page
     * @return array{items: list<Author>, total: int}
     */
    public function paginate(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM authors')->fetchColumn();

        $statement = $this->pdo->prepare('SELECT * FROM authors ORDER BY id LIMIT :limit OFFSET :offset');
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map(static fn (array $row): Author => Author::fromRow($row), $statement->fetchAll()),
            'total' => $total,
        ];
    }

    /**
     * @return list<Author> Active authors ordered by id
     */
    public function allActive(): array
    {
        $statement = $this->pdo->query('SELECT * FROM authors WHERE is_active = 1 ORDER BY id');

        return array_map(static fn (array $row): Author => Author::fromRow($row), $statement->fetchAll());
    }

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?Author
    {
        $statement = $this->pdo->prepare('SELECT * FROM authors WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch());
    }

    /**
     * @param string $slug Slug to look up
     */
    public function findBySlug(string $slug): ?Author
    {
        $statement = $this->pdo->prepare('SELECT * FROM authors WHERE slug = :slug LIMIT 1');
        $statement->execute(['slug' => $slug]);

        return $this->first($statement->fetch());
    }

    /**
     * Look up an author by name, case- and accent-insensitively: the derived slug is the
     * normalized key, so "Eiichiro Oda" and "EIICHIRO ODA" resolve to the same author.
     * @param string $name Author name
     */
    public function findByName(string $name): ?Author
    {
        return $this->findBySlug(Author::slugify($name));
    }

    /**
     * Insert an author, deriving its slug from the name, and return the stored record.
     * Uniqueness is enforced by the caller and by the unique indexes on the name and slug columns.
     */
    public function create(string $name): Author
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO authors (name, slug) VALUES (:name, :slug)'
        );

        $statement->execute([
            'name' => $name,
            'slug' => Author::slugify($name),
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * Update the name of an author and regenerate its slug, returning the stored record.
     * @param int $id Primary key
     */
    public function update(int $id, string $name): Author
    {
        $statement = $this->pdo->prepare(
            'UPDATE authors SET name = :name, slug = :slug WHERE id = :id'
        );

        $statement->execute([
            'name' => $name,
            'slug' => Author::slugify($name),
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * Enable an author and return the stored record.
     * @param int $id Primary key
     */
    public function activate(int $id): Author
    {
        return $this->setActive($id, true);
    }

    /**
     * Disable an author and return the stored record.
     * @param int $id Primary key
     */
    public function deactivate(int $id): Author
    {
        return $this->setActive($id, false);
    }

    /**
     * Permanently remove an author.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM authors WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * @param int $id Primary key
     * @param bool $active New active state
     */
    private function setActive(int $id, bool $active): Author
    {
        $statement = $this->pdo->prepare('UPDATE authors SET is_active = :is_active WHERE id = :id');
        $statement->execute([
            'is_active' => $active ? 1 : 0,
            'id' => $id,
        ]);

        return $this->findById($id);
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?Author
    {
        return $row === false ? null : Author::fromRow($row);
    }
}
