<?php
namespace App\Controllers\Admin;

use App\Models\Chapter;
use App\Models\Manga;
use App\Models\MangaTitle;
use App\Models\User;
use App\Repositories\AuthorRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use App\Requests\CreateMangaRequest;
use App\Requests\UpdateMangaRequest;
use Core\Attributes\Auth;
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
use Core\Storage\FileStorage;
use Core\Support\Pagination;

/**
 * Manga administration. Moderators may list, create, update, activate and deactivate
 * mangas; only admins may delete them.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminMangaController
{
    /** Roles allowed to manage mangas: moderators and admins. */
    private const MANAGERS = [User::ROLE_MODERATOR, User::ROLE_ADMIN];

    /** Largest accepted cover file, in bytes. */
    private const MAX_COVER_SIZE = 2 * 1024 * 1024;

    private MangaRepository $mangas;
    private AuthorRepository $authors;
    private CategoryRepository $categories;
    private ChapterRepository $chapters;
    private FileStorage $covers;
    private CbzExtractor $pages;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(
        ?MangaRepository $mangas = null,
        ?AuthorRepository $authors = null,
        ?CategoryRepository $categories = null,
        ?FileStorage $covers = null,
        ?ChapterRepository $chapters = null,
        ?CbzExtractor $pages = null
    ) {
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
        $this->authors = $authors ?? new AuthorRepository(Database::connection());
        $this->categories = $categories ?? new CategoryRepository(Database::connection());
        $this->covers = $covers ?? self::coverStorage();
        $this->chapters = $chapters ?? new ChapterRepository(Database::connection());
        $this->pages = $pages ?? self::pageExtractor();
    }

    #[Router('/admin/mangas', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->mangas->paginateAll($page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Manga $manga): array => $manga->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/admin/mangas', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(CreateMangaRequest::class)]
    public function store(Request $request, AuthenticatedUser $user, CreateMangaRequest $data): Response
    {
        $authorId = $this->assertAuthorIsValid($data->author_id);
        $categoryIds = $this->assertCategoriesAreValid($data->categories);
        $titles = $this->assertTitlesAreValid($data->titles);
        $cover = $this->coverFrom($request, required: true);

        $this->assertNameIsAvailable($data->name);

        $created = $this->mangas->create(
            $data->name,
            $this->covers->store($cover),
            $data->synopsis,
            $data->status,
            $authorId,
            $categoryIds,
            $titles
        );

        return Response::json($created->toArray(), 201, 'Manga created.');
    }

    #[Router('/admin/mangas/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(UpdateMangaRequest::class)]
    public function update(Request $request, AuthenticatedUser $user, UpdateMangaRequest $data, string $id): Response
    {
        $target = $this->find($id);

        $name = $data->name ?? $target->name;
        $synopsis = $data->synopsis ?? $target->synopsis;
        $status = $data->status ?? $target->status;
        $authorId = $data->author_id === null ? $target->authorId : $this->assertAuthorIsValid($data->author_id);
        $categoryIds = $data->categories === null ? null : $this->assertCategoriesAreValid($data->categories);
        $titles = $data->titles === null ? null : $this->assertTitlesAreValid($data->titles);

        $this->assertNameIsAvailable($name, $target->id);

        $cover = $this->coverFrom($request, required: false);
        $coverPath = $cover === null ? $target->cover : $this->covers->store($cover);

        $updated = $this->mangas->update($target->id, $name, $coverPath, $synopsis, $status, $authorId, $categoryIds, $titles);

        if ($cover !== null) {
            $this->covers->delete($target->cover);
        }

        return Response::json($updated->toArray(), 200, 'Manga updated.');
    }

    #[Router('/admin/mangas/{id}/activate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function activate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $activated = $this->mangas->activate($target->id);

        return Response::json($activated->toArray(), 200, 'Manga activated.');
    }

    #[Router('/admin/mangas/{id}/deactivate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function deactivate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $deactivated = $this->mangas->deactivate($target->id);

        return Response::json($deactivated->toArray(), 200, 'Manga deactivated.');
    }

    #[Router('/admin/mangas/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $chapterIds = array_map(
            static fn (Chapter $chapter): int => $chapter->id,
            $this->chapters->allByManga($target->id)
        );

        $this->mangas->delete($target->id);
        $this->covers->delete($target->cover);

        // The ON DELETE CASCADE drops the chapter rows, but their page folders live on disk.
        foreach ($chapterIds as $chapterId) {
            $this->pages->delete((string) $chapterId);
        }

        return Response::json(null, 200, 'Manga deleted.');
    }

    /**
     * Resolve the addressed manga or fail with 404.
     */
    private function find(string $id): Manga
    {
        $manga = ctype_digit($id) ? $this->mangas->findById((int) $id) : null;

        if ($manga === null) {
            throw new NotFoundException('Manga not found.');
        }

        return $manga;
    }

    /**
     * Reject a name already used by another manga. The generated slug is the normalized key,
     * so "One Piece" and "ONE PIECE" collide. The addressed manga is ignored so an update keeps its name.
     */
    private function assertNameIsAvailable(string $name, ?int $ignoreId = null): void
    {
        $existing = $this->mangas->findByName($name);

        if ($existing !== null && $existing->id !== $ignoreId) {
            throw new ConflictException('The manga name is already taken.');
        }
    }

    /**
     * Ensure the addressed author exists and return its id.
     */
    private function assertAuthorIsValid(string $authorId): int
    {
        $author = ctype_digit($authorId) ? $this->authors->findById((int) $authorId) : null;

        if ($author === null) {
            throw new ValidationException(['author_id' => ['The selected author is invalid.']]);
        }

        return $author->id;
    }

    /**
     * Ensure every addressed category exists and return the normalized ids.
     * @param list<mixed> $categoryIds Category ids sent by the client
     * @return list<int> Valid category ids
     */
    private function assertCategoriesAreValid(array $categoryIds): array
    {
        $ids = [];

        foreach ($categoryIds as $categoryId) {
            $category = is_scalar($categoryId) && ctype_digit((string) $categoryId)
                ? $this->categories->findById((int) $categoryId)
                : null;

            if ($category === null) {
                throw new ValidationException(['categories' => ['The selected categories are invalid.']]);
            }

            $ids[] = $category->id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Validate the alternative titles: every entry must carry a non-empty title and a known type
     * (defaulting to "synonym"), and each title must fit the column. A plain string is accepted as a synonym.
     * @param list<mixed> $titles Titles sent by the client
     * @return list<MangaTitle> Valid titles
     */
    private function assertTitlesAreValid(array $titles): array
    {
        $parsed = [];

        foreach ($titles as $entry) {
            $title = trim((string) (is_array($entry) ? ($entry['title'] ?? '') : $entry));

            if ($title === '') {
                throw new ValidationException(['titles' => ['Every title must have a non-empty value.']]);
            }

            if (mb_strlen($title) > 180) {
                throw new ValidationException(['titles' => ['Every title must be at most 180 characters.']]);
            }

            $type = is_array($entry) ? (string) ($entry['type'] ?? MangaTitle::TYPE_SYNONYM) : MangaTitle::TYPE_SYNONYM;

            if (!MangaTitle::isValidType($type)) {
                throw new ValidationException(['titles' => ['The title type is invalid.']]);
            }

            $parsed[] = new MangaTitle($title, $type);
        }

        return $parsed;
    }

    /**
     * Validate the uploaded cover, if any, before it reaches the storage.
     */
    private function coverFrom(Request $request, bool $required): ?UploadedFile
    {
        $file = $request->file('cover');

        if ($file === null || !$file->wasProvided()) {
            if ($required) {
                throw new ValidationException(['cover' => ['The cover field is required.']]);
            }

            return null;
        }

        if (!$file->isValid()) {
            throw new ValidationException(['cover' => ['The cover file could not be uploaded.']]);
        }

        if ($file->size > self::MAX_COVER_SIZE) {
            throw new ValidationException(['cover' => ['The cover file is too large.']]);
        }

        if (!$this->covers->supports($file->mimeType())) {
            throw new ValidationException(['cover' => ['The cover must be a JPEG, PNG, WEBP or GIF image.']]);
        }

        return $file;
    }

    /**
     * Build the cover storage from the upload configuration.
     */
    private static function coverStorage(): FileStorage
    {
        $config = require dirname(__DIR__, 3) . '/config/upload.php';

        return new FileStorage($config['covers_directory'], $config['covers_url']);
    }

    /**
     * Build the page extractor from the upload configuration, used to drop the chapter pages on delete.
     */
    private static function pageExtractor(): CbzExtractor
    {
        $config = require dirname(__DIR__, 3) . '/config/upload.php';

        return new CbzExtractor($config['chapters_directory'], $config['chapters_url']);
    }
}
