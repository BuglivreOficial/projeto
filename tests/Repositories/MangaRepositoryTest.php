<?php
namespace Tests\Repositories;

use App\Models\Manga;
use App\Models\MangaTitle;
use App\Repositories\MangaRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class MangaRepositoryTest extends TestCase
{
    private PDO $pdo;
    private MangaRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec(
            'CREATE TABLE mangas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                cover TEXT NOT NULL,
                synopsis TEXT NOT NULL,
                status TEXT NOT NULL,
                author_id INTEGER NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE manga_categories (
                manga_id INTEGER NOT NULL,
                category_id INTEGER NOT NULL,
                PRIMARY KEY (manga_id, category_id)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE manga_titles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                type TEXT NOT NULL DEFAULT \'synonym\',
                UNIQUE (manga_id, title)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE search_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                operation TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE chapters (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                number TEXT NOT NULL,
                title TEXT NULL,
                pages_count INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->repository = new MangaRepository($this->pdo);
    }

    public function testSlugifyDerivesSlugFromTheName(): void
    {
        $this->assertSame('one-piece', Manga::slugify('One Piece'));
        $this->assertSame('manga', Manga::slugify('???'));
    }

    public function testCreateStoresTheMangaWithDerivedSlug(): void
    {
        $manga = $this->create('One Piece');

        $this->assertSame(1, $manga->id);
        $this->assertSame('One Piece', $manga->name);
        $this->assertSame('one-piece', $manga->slug);
        $this->assertSame(Manga::STATUS_IN_PROGRESS, $manga->status);
        $this->assertSame(1, $manga->authorId);
        $this->assertTrue($manga->isActive());
        $this->assertSame([], $manga->categoryIds);
    }

    public function testCreateAssociatesCategories(): void
    {
        $manga = $this->create('One Piece', [2, 1]);

        $this->assertSame([1, 2], $manga->categoryIds);
    }

    public function testCreateDeduplicatesCategories(): void
    {
        $manga = $this->create('One Piece', [3, 3, 1]);

        $this->assertSame([1, 3], $manga->categoryIds);
    }

    public function testFindByNameMatchesIgnoringCaseAndAccents(): void
    {
        $this->create('One Piece');

        $found = $this->repository->findByName('ONE PIECE');

        $this->assertNotNull($found);
        $this->assertSame('One Piece', $found->name);
    }

    public function testAllReturnsEveryMangaWithItsCategoryIds(): void
    {
        $this->create('One Piece', [1, 2]);
        $this->create('Naruto');

        $mangas = $this->repository->all();

        $this->assertCount(2, $mangas);
        $this->assertSame([1, 2], $mangas[0]->categoryIds);
        $this->assertSame([], $mangas[1]->categoryIds);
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
        $manga = $this->create('One Piece');

        $updated = $this->repository->update($manga->id, 'One Piece Red', '/c.png', 'New synopsis', Manga::STATUS_COMPLETED, 1);

        $this->assertSame('One Piece Red', $updated->name);
        $this->assertSame('one-piece-red', $updated->slug);
        $this->assertSame(Manga::STATUS_COMPLETED, $updated->status);
    }

    public function testUpdateKeepsCategoriesWhenTheListIsNotProvided(): void
    {
        $manga = $this->create('One Piece', [1, 2]);

        $updated = $this->repository->update($manga->id, 'One Piece', '/c.png', 'Synopsis', Manga::STATUS_IN_PROGRESS, 1);

        $this->assertSame([1, 2], $updated->categoryIds);
    }

    public function testUpdateReplacesCategoriesWhenTheListIsProvided(): void
    {
        $manga = $this->create('One Piece', [1, 2]);

        $updated = $this->repository->update($manga->id, 'One Piece', '/c.png', 'Synopsis', Manga::STATUS_IN_PROGRESS, 1, [3]);

        $this->assertSame([3], $updated->categoryIds);
    }

    public function testUpdateReplacesTheAuthor(): void
    {
        $manga = $this->create('One Piece');

        $updated = $this->repository->update($manga->id, 'One Piece', '/c.png', 'Synopsis', Manga::STATUS_IN_PROGRESS, 42);

        $this->assertSame(42, $updated->authorId);
    }

    public function testDeactivateFlagsMangaAsInactive(): void
    {
        $manga = $this->create('One Piece');

        $deactivated = $this->repository->deactivate($manga->id);

        $this->assertFalse($deactivated->isActive());
        $this->assertFalse($this->repository->findById($manga->id)->isActive());
    }

    public function testActivateFlagsMangaAsActive(): void
    {
        $manga = $this->create('One Piece');
        $this->repository->deactivate($manga->id);

        $activated = $this->repository->activate($manga->id);

        $this->assertTrue($activated->isActive());
    }

    public function testDeleteRemovesTheMangaAndItsCategoryLinks(): void
    {
        $manga = $this->create('One Piece', [1, 2], 1, [new MangaTitle('OP')]);

        $this->repository->delete($manga->id);

        $this->assertNull($this->repository->findById($manga->id));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM manga_categories')->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM manga_titles')->fetchColumn());
    }

    public function testCreateStoresAlternativeTitles(): void
    {
        $manga = $this->create('Shingeki no Kyojin', [], 1, [
            new MangaTitle('Attack on Titan', MangaTitle::TYPE_ENGLISH),
            new MangaTitle('AoT', MangaTitle::TYPE_ABBREVIATION),
        ]);

        $this->assertCount(2, $manga->titles);
        $this->assertSame('Attack on Titan', $manga->titles[0]->title);
        $this->assertSame(MangaTitle::TYPE_ABBREVIATION, $manga->titles[1]->type);
        $this->assertCount(2, $this->repository->findById($manga->id)->titles);
    }

    public function testPaginateFindsAMangaByItsAlternativeTitle(): void
    {
        $this->create('Shingeki no Kyojin', [], 1, [new MangaTitle('Attack on Titan')]);
        $this->create('Naruto');

        $result = $this->repository->paginate($this->filters(['search' => 'Attack on Titan']), 1, 20);

        $this->assertSame(1, $result['total']);
        $this->assertSame('Shingeki no Kyojin', $result['items'][0]->name);
    }

    public function testUpdateReplacesTitlesWhenTheListIsProvided(): void
    {
        $manga = $this->create('One Piece', [], 1, [new MangaTitle('OP')]);

        $updated = $this->repository->update(
            $manga->id,
            'One Piece',
            '/c.png',
            'S',
            Manga::STATUS_IN_PROGRESS,
            1,
            null,
            [new MangaTitle('Wan Pisu', MangaTitle::TYPE_ROMAJI)]
        );

        $this->assertCount(1, $updated->titles);
        $this->assertSame('Wan Pisu', $updated->titles[0]->title);
    }

    public function testUpdateKeepsTitlesWhenTheListIsNotProvided(): void
    {
        $manga = $this->create('One Piece', [], 1, [new MangaTitle('OP')]);

        $updated = $this->repository->update($manga->id, 'One Piece', '/c.png', 'S', Manga::STATUS_IN_PROGRESS, 1);

        $this->assertCount(1, $updated->titles);
        $this->assertSame('OP', $updated->titles[0]->title);
    }

    public function testPaginateReturnsActiveMangasWithTheTotal(): void
    {
        $this->create('One Piece', [1, 2]);
        $this->create('Naruto');

        $result = $this->repository->paginate($this->filters(), 1, 20);

        $this->assertSame(2, $result['total']);
        $this->assertCount(2, $result['items']);
        $this->assertSame('One Piece', $result['items'][0]->name);
        $this->assertSame([1, 2], $result['items'][0]->categoryIds);
    }

    public function testPaginateExcludesInactiveMangas(): void
    {
        $this->create('One Piece');
        $hidden = $this->create('Naruto');
        $this->repository->deactivate($hidden->id);

        $result = $this->repository->paginate($this->filters(), 1, 20);

        $this->assertSame(1, $result['total']);
        $this->assertSame('One Piece', $result['items'][0]->name);
    }

    public function testPaginateFiltersBySearchTerm(): void
    {
        $this->create('One Piece');
        $this->create('Naruto');

        $result = $this->repository->paginate($this->filters(['search' => 'piece']), 1, 20);

        $this->assertSame(1, $result['total']);
        $this->assertSame('One Piece', $result['items'][0]->name);
    }

    public function testPaginateFiltersByCategory(): void
    {
        $this->create('One Piece', [1, 2]);
        $this->create('Naruto', [2]);

        $result = $this->repository->paginate($this->filters(['categoryIds' => [1]]), 1, 20);

        $this->assertSame(1, $result['total']);
        $this->assertSame('One Piece', $result['items'][0]->name);
    }

    public function testPaginateFiltersByMultipleCategories(): void
    {
        $this->create('One Piece', [1]);
        $this->create('Naruto', [2]);
        $this->create('Bleach', [3]);

        $result = $this->repository->paginate($this->filters(['categoryIds' => [1, 2]]), 1, 20);

        $this->assertSame(2, $result['total']);
        $this->assertSame(['One Piece', 'Naruto'], array_column($result['items'], 'name'));
    }

    public function testPaginateFiltersByAuthor(): void
    {
        $this->create('One Piece', [], 1);
        $this->create('Naruto', [], 2);

        $result = $this->repository->paginate($this->filters(['authorId' => 2]), 1, 20);

        $this->assertSame(1, $result['total']);
        $this->assertSame('Naruto', $result['items'][0]->name);
    }

    public function testPaginateFiltersByStatus(): void
    {
        $this->create('One Piece');
        $completed = $this->create('Naruto');
        $this->repository->update($completed->id, 'Naruto', '/c.png', 'S', Manga::STATUS_COMPLETED, 1);

        $result = $this->repository->paginate($this->filters(['status' => Manga::STATUS_COMPLETED]), 1, 20);

        $this->assertSame(1, $result['total']);
        $this->assertSame('Naruto', $result['items'][0]->name);
    }

    public function testPaginateReturnsTheRequestedPageButTheTotalOfMatches(): void
    {
        $this->create('One Piece');
        $this->create('Naruto');
        $this->create('Bleach');

        $result = $this->repository->paginate($this->filters(), 2, 2);

        $this->assertSame(3, $result['total']);
        $this->assertCount(1, $result['items']);
        $this->assertSame('Bleach', $result['items'][0]->name);
    }

    public function testFindActiveBySlugIgnoresInactiveMangas(): void
    {
        $manga = $this->create('One Piece');
        $this->repository->deactivate($manga->id);

        $this->assertNull($this->repository->findActiveBySlug('one-piece'));
    }

    public function testFindActiveBySlugReturnsTheManga(): void
    {
        $this->create('One Piece', [1, 2]);

        $found = $this->repository->findActiveBySlug('one-piece');

        $this->assertNotNull($found);
        $this->assertSame('One Piece', $found->name);
        $this->assertSame([1, 2], $found->categoryIds);
    }

    public function testRecentListsMangasWithTheNewestChapterFirst(): void
    {
        $onePiece = $this->create('One Piece');
        $naruto = $this->create('Naruto');
        $this->create('Bleach'); // No chapters: kept out of the recent feed.

        $this->addChapter($onePiece->id, '1', '2026-01-01 10:00:00');
        $this->addChapter($naruto->id, '1', '2026-02-01 10:00:00');

        $result = $this->repository->recent(1, 20);

        $this->assertSame(2, $result['total']);
        $this->assertSame('Naruto', $result['items'][0]->name);
        $this->assertSame('One Piece', $result['items'][1]->name);
    }

    public function testRecentUsesTheLatestChapterOfEachManga(): void
    {
        $onePiece = $this->create('One Piece');
        $naruto = $this->create('Naruto');

        $this->addChapter($onePiece->id, '1', '2026-01-01 10:00:00');
        $this->addChapter($naruto->id, '1', '2026-02-01 10:00:00');
        $this->addChapter($onePiece->id, '2', '2026-03-01 10:00:00');

        $result = $this->repository->recent(1, 20);

        $this->assertSame('One Piece', $result['items'][0]->name);
    }

    public function testRecentExcludesInactiveMangas(): void
    {
        $manga = $this->create('One Piece');
        $this->addChapter($manga->id, '1', '2026-01-01 10:00:00');
        $this->repository->deactivate($manga->id);

        $result = $this->repository->recent(1, 20);

        $this->assertSame(0, $result['total']);
    }

    /**
     * @param array{search?: string|null, categoryIds?: list<int>|null, authorId?: int|null, status?: string|null} $overrides
     * @return array{search: string|null, categoryIds: list<int>|null, authorId: int|null, status: string|null}
     */
    private function filters(array $overrides = []): array
    {
        return array_merge(
            ['search' => null, 'categoryIds' => null, 'authorId' => null, 'status' => null],
            $overrides
        );
    }

    /**
     * Insert a chapter with an explicit creation time, so the "recent" ordering can be asserted.
     */
    private function addChapter(int $mangaId, string $number, string $createdAt): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO chapters (manga_id, number, created_at) VALUES (:manga_id, :number, :created_at)'
        );
        $statement->execute(['manga_id' => $mangaId, 'number' => $number, 'created_at' => $createdAt]);
    }

    /**
     * @param list<int> $categoryIds
     * @param list<MangaTitle> $titles
     */
    private function create(string $name, array $categoryIds = [], int $authorId = 1, array $titles = []): Manga
    {
        return $this->repository->create(
            $name,
            '/uploads/covers/' . Manga::slugify($name) . '.png',
            'Synopsis of ' . $name,
            Manga::STATUS_IN_PROGRESS,
            $authorId,
            $categoryIds,
            $titles
        );
    }
}
