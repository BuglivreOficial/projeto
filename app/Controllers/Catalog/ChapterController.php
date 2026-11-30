<?php
namespace App\Controllers\Catalog;

use App\Models\Chapter;
use App\Models\Manga;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Http\Response;
use Core\Storage\CbzExtractor;

/**
 * Public chapter catalog. Chapters are reachable only through an active manga, and their pages are
 * exposed as the public URLs of the images extracted from the .cbz.
 */
final class ChapterController
{
    private MangaRepository $mangas;
    private ChapterRepository $chapters;
    private CbzExtractor $pages;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(
        ?MangaRepository $mangas = null,
        ?ChapterRepository $chapters = null,
        ?CbzExtractor $pages = null
    ) {
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
        $this->chapters = $chapters ?? new ChapterRepository(Database::connection());
        $this->pages = $pages ?? self::pageExtractor();
    }

    #[Router('/mangas/{slug}/chapters', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    public function index(string $slug): Response
    {
        $manga = $this->manga($slug);

        return Response::json(array_map(
            static fn (Chapter $chapter): array => $chapter->toArray(),
            $this->chapters->allByManga($manga->id)
        ));
    }

    #[Router('/mangas/{slug}/chapters/{number}', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    public function show(string $slug, string $number): Response
    {
        $manga = $this->manga($slug);
        $chapter = $this->chapters->findByNumber($manga->id, $number);

        if ($chapter === null) {
            throw new NotFoundException('Chapter not found.');
        }

        $data = $chapter->toArray();
        $data['pages'] = $this->pages->pages((string) $chapter->id);

        return Response::json($data);
    }

    /**
     * Resolve the addressed active manga or fail with 404. Chapters of an inactive manga stay hidden.
     */
    private function manga(string $slug): Manga
    {
        $manga = $this->mangas->findActiveBySlug($slug);

        if ($manga === null) {
            throw new NotFoundException('Manga not found.');
        }

        return $manga;
    }

    /**
     * Build the page reader from the upload configuration.
     */
    private static function pageExtractor(): CbzExtractor
    {
        $config = require dirname(__DIR__, 3) . '/config/upload.php';

        return new CbzExtractor($config['chapters_directory'], $config['chapters_url']);
    }
}
