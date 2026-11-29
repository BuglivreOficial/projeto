<?php
namespace Tests\Repositories;

use App\Repositories\CategoryRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class CategoryRepositoryTest extends TestCase
{
    private CategoryRepository $repository;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->repository = new CategoryRepository($pdo);
    }

    public function testCreateReturnsStoredCategory(): void
    {
        $category = $this->repository->create('Ação', 'acao');

        $this->assertSame(1, $category->id);
        $this->assertSame('Ação', $category->name);
        $this->assertSame('acao', $category->slug);
        $this->assertTrue($category->isActive());
    }

    public function testAllReturnsEveryCategory(): void
    {
        $this->repository->create('Ação', 'acao');
        $this->repository->create('Romance', 'romance');

        $this->assertCount(2, $this->repository->all());
    }

    public function testFindBySlugReturnsCategory(): void
    {
        $this->repository->create('Ação', 'acao');

        $category = $this->repository->findBySlug('acao');

        $this->assertNotNull($category);
        $this->assertSame('Ação', $category->name);
    }

    public function testFindBySlugReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repository->findBySlug('missing'));
    }

    public function testFindByIdReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repository->findById(999));
    }

    public function testUpdateChangesNameAndSlug(): void
    {
        $category = $this->repository->create('Ação', 'acao');

        $updated = $this->repository->update($category->id, 'Aventura', 'aventura');

        $this->assertSame('Aventura', $updated->name);
        $this->assertSame('aventura', $updated->slug);
    }

    public function testDeactivateFlagsCategoryAsInactive(): void
    {
        $category = $this->repository->create('Ação', 'acao');

        $deactivated = $this->repository->deactivate($category->id);

        $this->assertFalse($deactivated->isActive());
        $this->assertFalse($this->repository->findById($category->id)->isActive());
    }

    public function testActivateFlagsCategoryAsActive(): void
    {
        $category = $this->repository->create('Ação', 'acao');
        $this->repository->deactivate($category->id);

        $activated = $this->repository->activate($category->id);

        $this->assertTrue($activated->isActive());
    }

    public function testDeleteRemovesTheCategory(): void
    {
        $category = $this->repository->create('Ação', 'acao');

        $this->repository->delete($category->id);

        $this->assertNull($this->repository->findById($category->id));
    }
}
