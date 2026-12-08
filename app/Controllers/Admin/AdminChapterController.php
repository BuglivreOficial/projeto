<?php
namespace App\Controllers\Admin;

use App\Models\Chapter;
use App\Models\Manga;
use App\Models\Notification;
use App\Models\User;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use App\Repositories\NotificationRepository;
use App\Requests\CreateChapterRequest;
use App\Requests\UpdateChapterRequest;
use Core\Attributes\Auth;
use Core\Attributes\InvalidatesCache;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Exceptions\ValidationException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\UploadedFile;
use Core\Security\AuthenticatedUser;
use Core\Storage\CbzExtractor;
use RuntimeException;

/**
 * Chapter administration. Moderators may list, publish and update chapters; only admins may delete them.
 * Publishing takes a .cbz archive and keeps only the images whose name carries a number, ordered by it.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminChapterController
{
    /** Roles allowed to manage chapters: moderators and admins. */
    private const MANAGERS = [User::ROLE_MODERATOR, User::ROLE_ADMIN];

    /** Largest accepted .cbz archive, in bytes. */
    private const MAX_ARCHIVE_SIZE = 50 * 1024 * 1024;

    private ChapterRepository $chapters;
    private MangaRepository $mangas;
    private CbzExtractor $pages;
    private NotificationRepository $notifications;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(
        ?ChapterRepository $chapters = null,
        ?MangaRepository $mangas = null,
        ?CbzExtractor $pages = null,
        ?NotificationRepository $notifications = null
    ) {
        $this->chapters = $chapters ?? new ChapterRepository(Database::connection());
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
        $this->pages = $pages ?? CbzExtractor::fromConfig();
        $this->notifications = $notifications ?? new NotificationRepository(Database::connection());
    }

    #[Router('/admin/mangas/{mangaId}/chapters', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(AuthenticatedUser $user, string $mangaId): Response
    {
        $manga = $this->findManga($mangaId);

        return Response::json(array_map(
            static fn (Chapter $chapter): array => $chapter->toArray(),
            $this->chapters->allByManga($manga->id)
        ));
    }

    #[Router('/admin/mangas/{mangaId}/chapters', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    #[Validate(CreateChapterRequest::class)]
    public function store(Request $request, AuthenticatedUser $user, CreateChapterRequest $data, string $mangaId): Response
    {
        $manga = $this->findManga($mangaId);
        $archive = $this->archiveFrom($request);

        $this->assertNumberIsAvailable($manga->id, $data->number);

        $chapter = $this->chapters->create($manga->id, $data->number, $data->title);

        try {
            $pages = $this->pages->extract($archive->tmpPath, (string) $chapter->id);
        } catch (RuntimeException $exception) {
            $this->chapters->delete($chapter->id);

            throw new ValidationException(['archive' => [$exception->getMessage()]]);
        }

        $chapter = $this->chapters->setPages($chapter->id, count($pages));

        // Notify every user who favorited the manga that a new chapter is available.
        $this->notifications->fanOutToFavorites($manga->id, $chapter->id, Notification::TYPE_CHAPTER_PUBLISHED);

        return Response::json($chapter->toArray(), 201, 'Chapter created.');
    }

    #[Router('/admin/chapters/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    #[Validate(UpdateChapterRequest::class)]
    public function update(AuthenticatedUser $user, UpdateChapterRequest $data, string $id): Response
    {
        $target = $this->find($id);

        $number = $data->number ?? $target->number;
        $title = $data->title ?? $target->title;

        $this->assertNumberIsAvailable($target->mangaId, $number, $target->id);

        $updated = $this->chapters->update($target->id, $number, $title);

        return Response::json($updated->toArray(), 200, 'Chapter updated.');
    }

    #[Router('/admin/chapters/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    #[InvalidatesCache]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);

        $this->chapters->delete($target->id);
        $this->pages->delete((string) $target->id);

        return Response::json(null, 200, 'Chapter deleted.');
    }

    /**
     * Resolve the addressed chapter or fail with 404.
     */
    private function find(string $id): Chapter
    {
        $chapter = ctype_digit($id) ? $this->chapters->findById((int) $id) : null;

        if ($chapter === null) {
            throw new NotFoundException('Chapter not found.');
        }

        return $chapter;
    }

    /**
     * Resolve the addressed manga or fail with 404.
     */
    private function findManga(string $id): Manga
    {
        $manga = ctype_digit($id) ? $this->mangas->findById((int) $id) : null;

        if ($manga === null) {
            throw new NotFoundException('Manga not found.');
        }

        return $manga;
    }

    /**
     * Reject a number already used by another chapter of the same manga.
     * The addressed chapter is ignored so an update keeps its own number.
     */
    private function assertNumberIsAvailable(int $mangaId, string $number, ?int $ignoreId = null): void
    {
        $existing = $this->chapters->findByNumber($mangaId, $number);

        if ($existing !== null && $existing->id !== $ignoreId) {
            throw new ConflictException('The chapter number is already taken.');
        }
    }

    /**
     * Validate the uploaded archive, if any, before it reaches the extractor.
     */
    private function archiveFrom(Request $request): UploadedFile
    {
        $file = $request->file('archive');

        if ($file === null || !$file->wasProvided()) {
            throw new ValidationException(['archive' => ['The archive field is required.']]);
        }

        if (!$file->isValid()) {
            throw new ValidationException(['archive' => ['The archive file could not be uploaded.']]);
        }

        if ($file->size > self::MAX_ARCHIVE_SIZE) {
            throw new ValidationException(['archive' => ['The archive file is too large.']]);
        }

        return $file;
    }
}
