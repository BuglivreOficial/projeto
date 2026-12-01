<?php
namespace Tests\Repositories;

use App\Models\Type;
use App\Repositories\TypeRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class TypeRepositoryTest extends TestCase
{
    private TypeRepository $repository;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE types (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->repository = new TypeRepository($pdo);
    }

    public function testSlugifyDerivesSlugFromTheName(): void
    {
        $this->assertSame('manga', Type::slugify('Mangá'));
        $this->assertSame('tipo', Type::slugify('???'));
    }

    public function testCreateGeneratesSlugFromTheName(): void
    {
        $type = $this->repository->create('Mangá');

        $this->assertSame(1, $type->id);
        $this->assertSame('Mangá', $type->name);
        $this->assertSame('manga', $type->slug);
        $this->assertTrue($type->isActive());
    }

    public function testFindByNameMatchesIgnoringCaseAndAccents(): void
    {
        $this->repository->create('Mangá');

        $found = $this->repository->findByName('MANGA');

        $this->assertNotNull($found);
        $this->assertSame('Mangá', $found->name);
    }

    public function testAllReturnsEveryType(): void
    {
        $this->repository->create('Mangá');
        $this->repository->create('Webtoon');

        $this->assertCount(2, $this->repository->all());
    }

    public function testAllActiveReturnsOnlyActiveTypes(): void
    {
        $this->repository->create('Mangá');
        $hidden = $this->repository->create('Webtoon');
        $this->repository->deactivate($hidden->id);

        $active = $this->repository->allActive();

        $this->assertCount(1, $active);
        $this->assertSame('Mangá', $active[0]->name);
    }

    public function testFindBySlugReturnsType(): void
    {
        $this->repository->create('Webtoon');

        $type = $this->repository->findBySlug('webtoon');

        $this->assertNotNull($type);
        $this->assertSame('Webtoon', $type->name);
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
        $type = $this->repository->create('Mangá');

        $updated = $this->repository->update($type->id, 'Manhua');

        $this->assertSame('Manhua', $updated->name);
        $this->assertSame('manhua', $updated->slug);
    }

    public function testUpdateKeepsItsOwnSlugWhenTheNameIsUnchanged(): void
    {
        $type = $this->repository->create('Mangá');

        $updated = $this->repository->update($type->id, 'Mangá');

        $this->assertSame('manga', $updated->slug);
    }

    public function testDeactivateFlagsTypeAsInactive(): void
    {
        $type = $this->repository->create('Mangá');

        $deactivated = $this->repository->deactivate($type->id);

        $this->assertFalse($deactivated->isActive());
        $this->assertFalse($this->repository->findById($type->id)->isActive());
    }

    public function testActivateFlagsTypeAsActive(): void
    {
        $type = $this->repository->create('Mangá');
        $this->repository->deactivate($type->id);

        $activated = $this->repository->activate($type->id);

        $this->assertTrue($activated->isActive());
    }

    public function testDeleteRemovesTheType(): void
    {
        $type = $this->repository->create('Mangá');

        $this->repository->delete($type->id);

        $this->assertNull($this->repository->findById($type->id));
    }
}
