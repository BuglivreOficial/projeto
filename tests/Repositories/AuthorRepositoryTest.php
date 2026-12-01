<?php
namespace Tests\Repositories;

use App\Models\Author;
use App\Repositories\AuthorRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class AuthorRepositoryTest extends TestCase
{
    private AuthorRepository $repository;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE authors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->repository = new AuthorRepository($pdo);
    }

    public function testSlugifyDerivesSlugFromTheName(): void
    {
        $this->assertSame('eiichiro-oda', Author::slugify('Eiichiro Oda'));
        $this->assertSame('autor', Author::slugify('???'));
    }

    public function testCreateGeneratesSlugFromTheName(): void
    {
        $author = $this->repository->create('Eiichiro Oda');

        $this->assertSame(1, $author->id);
        $this->assertSame('Eiichiro Oda', $author->name);
        $this->assertSame('eiichiro-oda', $author->slug);
        $this->assertTrue($author->isActive());
    }

    public function testFindByNameMatchesIgnoringCaseAndAccents(): void
    {
        $this->repository->create('Eiichiro Oda');

        $found = $this->repository->findByName('EIICHIRO ODA');

        $this->assertNotNull($found);
        $this->assertSame('Eiichiro Oda', $found->name);
    }

    public function testAllReturnsEveryAuthor(): void
    {
        $this->repository->create('Eiichiro Oda');
        $this->repository->create('Masashi Kishimoto');

        $this->assertCount(2, $this->repository->all());
    }

    public function testAllActiveReturnsOnlyActiveAuthors(): void
    {
        $this->repository->create('Eiichiro Oda');
        $hidden = $this->repository->create('Masashi Kishimoto');
        $this->repository->deactivate($hidden->id);

        $active = $this->repository->allActive();

        $this->assertCount(1, $active);
        $this->assertSame('Eiichiro Oda', $active[0]->name);
    }

    public function testFindBySlugReturnsAuthor(): void
    {
        $this->repository->create('Eiichiro Oda');

        $author = $this->repository->findBySlug('eiichiro-oda');

        $this->assertNotNull($author);
        $this->assertSame('Eiichiro Oda', $author->name);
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
        $author = $this->repository->create('Eiichiro Oda');

        $updated = $this->repository->update($author->id, 'Masashi Kishimoto');

        $this->assertSame('Masashi Kishimoto', $updated->name);
        $this->assertSame('masashi-kishimoto', $updated->slug);
    }

    public function testUpdateKeepsItsOwnSlugWhenTheNameIsUnchanged(): void
    {
        $author = $this->repository->create('Eiichiro Oda');

        $updated = $this->repository->update($author->id, 'Eiichiro Oda');

        $this->assertSame('eiichiro-oda', $updated->slug);
    }

    public function testDeactivateFlagsAuthorAsInactive(): void
    {
        $author = $this->repository->create('Eiichiro Oda');

        $deactivated = $this->repository->deactivate($author->id);

        $this->assertFalse($deactivated->isActive());
        $this->assertFalse($this->repository->findById($author->id)->isActive());
    }

    public function testActivateFlagsAuthorAsActive(): void
    {
        $author = $this->repository->create('Eiichiro Oda');
        $this->repository->deactivate($author->id);

        $activated = $this->repository->activate($author->id);

        $this->assertTrue($activated->isActive());
    }

    public function testDeleteRemovesTheAuthor(): void
    {
        $author = $this->repository->create('Eiichiro Oda');

        $this->repository->delete($author->id);

        $this->assertNull($this->repository->findById($author->id));
    }
}
