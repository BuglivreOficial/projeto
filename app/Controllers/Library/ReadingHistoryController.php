<?php
namespace App\Controllers\Library;

use App\Models\Manga;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use App\Repositories\ReadingHistoryRepository;
use App\Requests\UpdateReadingHistoryRequest;
use Core\Attributes\Auth;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Support\Pagination;

/**
 * Reading history behind "continue reading": the last chapter visited per manga.
 */
final class ReadingHistoryController
{
    private ReadingHistoryRepository $history;
    private MangaRepository $mangas;
    private ChapterRepository $chapters;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(
        ?ReadingHistoryRepository $history = null,
        ?MangaRepository $mangas = null,
        ?ChapterRepository $chapters = null
    ) {
        $this->history = $history ?? new ReadingHistoryRepository(Database::connection());
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
        $this->chapters = $chapters ?? new ChapterRepository(Database::connection());
    }

    #[Router('/history', methods: ['GET'])]
    #[Auth]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->history->paginate($user->id, $page, $perPage);

        return Response::json(Pagination::wrap($result['items'], $result['total'], $page, $perPage));
    }

    #[Router('/history/{mangaId}', methods: ['PUT'])]
    #[Auth]
    #[Validate(UpdateReadingHistoryRequest::class)]
    public function update(AuthenticatedUser $user, UpdateReadingHistoryRequest $data, string $mangaId): Response
    {
        $manga = $this->manga($mangaId);
        $chapter = $this->chapters->findByNumber($manga->id, $data->chapter_number);

        if ($chapter === null) {
            throw new NotFoundException('Chapter not found.');
        }

        $this->history->record($user->id, $manga->id, $chapter->id, $chapter->number);

        return Response::json([
            'manga_id' => $manga->id,
            'chapter_id' => $chapter->id,
            'chapter_number' => $chapter->number,
        ], 200, 'Reading progress saved.');
    }

    /**
     * Resolve the addressed active manga or fail with 404.
     */
    private function manga(string $id): Manga
    {
        $manga = ctype_digit($id) ? $this->mangas->findById((int) $id) : null;

        if ($manga === null || !$manga->isActive()) {
            throw new NotFoundException('Manga not found.');
        }

        return $manga;
    }
}
