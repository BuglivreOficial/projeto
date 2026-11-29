<?php
namespace Tests\Repositories;

use App\Models\Category;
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

    public function testSlugifyDerivesSlugFromTheName(): void
    {
        $this->assertSame('acao', Category::slugify('Ação'));
        $this->assertSame('manga-acao', Category::slugify('Mangá Ação!'));
        $this->assertSame('categoria', Category::slugify('???'));
    }

    public function testSlugifyNormalizesCaseAndAccents(): void
    {
        $this->assertSame(Category::slugify('Ação'), Category::slugify('AÇÃO'));
        $this->assertSame(Category::slugify('Café'), Category::slugify('CAFE'));
    }

    public function testCreateGeneratesSlugFromTheName(): void
    {
        $category = $this->repository->create('Ação');

        $this->assertSame(1, $category->id);
        $this->assertSame('Ação', $category->name);
        $this->assertSame('acao', $category->slug);
        $this->assertTrue($category->isActive());
    }

    public function testFindByNameMatchesIgnoringCaseAndAccents(): void
    {
        $this->repository->create('Ação');

        $found = $this->repository->findByName('AÇÃO');

        $this->assertNotNull($found);
        $this->assertSame('Ação', $found->name);
    }

    public function testAllReturnsEveryCategory(): void
    {
        $this->repository->create('Ação');
        $this->repository->create('Romance');

        $this->assertCount(2, $this->repository->all());
    }

    public function testFindBySlugReturnsCategory(): void
    {
        $this->repository->create('Ação');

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

    public function testUpdateRegeneratesTheSlugFromTheNewName(): void
    {
        $category = $this->repository->create('Ação');

        $updated = $this->repository->update($category->id, 'Aventura');

        $this->assertSame('Aventura', $updated->name);
        $this->assertSame('aventura', $updated->slug);
    }

    public function testUpdateKeepsItsOwnSlugWhenTheNameIsUnchanged(): void
    {
        $category = $this->repository->create('Ação');

        $updated = $this->repository->update($category->id, 'Ação');

        $this->assertSame('acao', $updated->slug);
    }

    public function testDeactivateFlagsCategoryAsInactive(): void
    {
        $category = $this->repository->create('Ação');

        $deactivated = $this->repository->deactivate($category->id);

        $this->assertFalse($deactivated->isActive());
        $this->assertFalse($this->repository->findById($category->id)->isActive());
    }

    public function testActivateFlagsCategoryAsActive(): void
    {
        $category = $this->repository->create('Ação');
        $this->repository->deactivate($category->id);

        $activated = $this->repository->activate($category->id);

        $this->assertTrue($activated->isActive());
    }

    public function testDeleteRemovesTheCategory(): void
    {
        $category = $this->repository->create('Ação');

        $this->repository->delete($category->id);

        $this->assertNull($this->repository->findById($category->id));
    }
}
