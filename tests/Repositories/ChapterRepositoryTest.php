<?php
namespace Tests\Repositories;

use App\Repositories\ChapterRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class ChapterRepositoryTest extends TestCase
{
    private PDO $pdo;
    private ChapterRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec(
            'CREATE TABLE chapters (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                number TEXT NOT NULL,
                title TEXT NULL,
                pages_count INTEGER NOT NULL DEFAULT 0,
                UNIQUE (manga_id, number)
            )'
        );

        $this->repository = new ChapterRepository($this->pdo);
    }

    public function testCreateStoresAChapterWithoutPages(): void
    {
        $chapter = $this->repository->create(1, '1', 'The beginning');

        $this->assertSame(1, $chapter->id);
        $this->assertSame(1, $chapter->mangaId);
        $this->assertSame('1', $chapter->number);
        $this->assertSame('The beginning', $chapter->title);
        $this->assertSame(0, $chapter->pagesCount);
    }

    public function testCreateAcceptsAMissingTitle(): void
    {
        $chapter = $this->repository->create(1, '2', null);

        $this->assertNull($chapter->title);
    }

    public function testFindByIdReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repository->findById(999));
    }

    public function testFindByNumberIsScopedToTheManga(): void
    {
        $this->repository->create(1, '1', null);
        $this->repository->create(2, '1', 'Other manga');

        $found = $this->repository->findByNumber(1, '1');

        $this->assertNotNull($found);
        $this->assertSame(1, $found->mangaId);
        $this->assertNull($this->repository->findByNumber(1, '99'));
    }

    public function testAllByMangaReturnsOnlyItsChapters(): void
    {
        $this->repository->create(1, '1', null);
        $this->repository->create(1, '2', null);
        $this->repository->create(2, '1', null);

        $chapters = $this->repository->allByManga(1);

        $this->assertCount(2, $chapters);
        $this->assertSame(['1', '2'], array_map(static fn ($chapter): string => $chapter->number, $chapters));
    }

    public function testUpdateChangesTheNumberAndTitle(): void
    {
        $chapter = $this->repository->create(1, '1', 'Old');

        $updated = $this->repository->update($chapter->id, '1.5', 'New');

        $this->assertSame('1.5', $updated->number);
        $this->assertSame('New', $updated->title);
    }

    public function testSetPagesRecordsThePageCount(): void
    {
        $chapter = $this->repository->create(1, '1', null);

        $updated = $this->repository->setPages($chapter->id, 18);

        $this->assertSame(18, $updated->pagesCount);
        $this->assertSame(18, $this->repository->findById($chapter->id)->pagesCount);
    }

    public function testDeleteRemovesTheChapter(): void
    {
        $chapter = $this->repository->create(1, '1', null);

        $this->repository->delete($chapter->id);

        $this->assertNull($this->repository->findById($chapter->id));
    }
}
