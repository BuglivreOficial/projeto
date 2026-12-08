<?php
namespace App\Controllers\Catalog;

use App\Models\Category;
use App\Models\Manga;
use App\Repositories\AuthorRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\MangaRepository;
use Core\Attributes\Cache;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Search\SearchEngine;
use Core\Search\SearchEngineFactory;
use Core\Support\Pagination;
use Throwable;

/**
 * Public manga catalog. Only active mangas are exposed, with search, filters and pagination.
 */
final class MangaController
{
    /** Status value used when the client sends an unknown one, so the page comes back empty. */
    private const UNKNOWN_STATUS = '__none__';

    private MangaRepository $mangas;
    private AuthorRepository $authors;
    private CategoryRepository $categories;
    private ?SearchEngine $engine;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     * The search engine defaults to the configured one (null when the driver is the MySQL fallback).
     */
    public function __construct(
        ?MangaRepository $mangas = null,
        ?AuthorRepository $authors = null,
        ?CategoryRepository $categories = null,
        ?SearchEngine $engine = null
    ) {
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
        $this->authors = $authors ?? new AuthorRepository(Database::connection());
        $this->categories = $categories ?? new CategoryRepository(Database::connection());
        $this->engine = $engine ?? SearchEngineFactory::fromConfig();
    }

    #[Router('/mangas', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60, windows: [['max' => 1000, 'window' => 3600]])]
    #[Cache(ttl: 60)]
    public function index(Request $request): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->search($this->filters($request), $page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Manga $manga): array => $manga->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/mangas/recent', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    #[Cache(ttl: 60)]
    public function recent(Request $request): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->mangas->recent($page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Manga $manga): array => $manga->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/mangas/{slug}', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    #[Cache(ttl: 120)]
    public function show(string $slug): Response
    {
        $manga = $this->mangas->findActiveBySlug($slug);

        if ($manga === null) {
            throw new NotFoundException('Manga not found.');
        }

        return Response::json($this->detail($manga));
    }

    /**
     * Resolve a page of mangas. A free-text query goes through the search engine when it is
     * configured and reachable; every other case (no query, no engine, or a failing engine) falls
     * back to the MySQL query, so the catalog never depends on the search service being up.
     * @param array{search: string|null, categoryIds: list<int>|null, authorId: int|null, status: string|null} $filters
     * @return array{items: list<Manga>, total: int}
     */
    private function search(array $filters, int $page, int $perPage): array
    {
        $term = trim((string) ($filters['search'] ?? ''));

        if ($term !== '' && $this->engine !== null) {
            try {
                $found = $this->engine->search($term, $filters, $page, $perPage);

                return ['items' => $this->mangas->findManyByIds($found['ids']), 'total' => $found['total']];
            } catch (Throwable) {
                // The search service is optional: a failure must not take the catalog down.
            }
        }

        return $this->mangas->paginate($filters, $page, $perPage);
    }

    /**
     * Build the filter set from the query string. An unknown value simply matches nothing.
     * @return array{search: string|null, categoryIds: list<int>|null, authorId: int|null, status: string|null}
     */
    private function filters(Request $request): array
    {
        return [
            'search' => $request->query('q'),
            'categoryIds' => $this->categoryIds($request),
            'authorId' => $this->authorId($request->query('author')),
            'status' => $this->status($request->query('status')),
        ];
    }

    /**
     * Validate the status filter against the known statuses; null leaves the filter off and an
     * unknown value resolves to a non-matching one, so the page comes back empty instead of ignoring the filter.
     */
    private function status(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return in_array($value, Manga::STATUSES, true) ? $value : self::UNKNOWN_STATUS;
    }

    /**
     * Resolve the category filter from the repeated `category` parameter, accepting each value as a
     * numeric id or a slug. An empty list leaves the filter off; an unknown value resolves to 0, so
     * the page comes back empty instead of ignoring the filter.
     * @return list<int>|null Resolved category ids, or null when no filter was sent
     */
    private function categoryIds(Request $request): ?array
    {
        $values = array_values(array_filter(
            $request->queryList('category'),
            static fn (string $value): bool => trim($value) !== ''
        ));

        if ($values === []) {
            return null;
        }

        return array_map(
            function (string $value): int {
                $category = ctype_digit($value)
                    ? $this->categories->findById((int) $value)
                    : $this->categories->findBySlug($value);

                return $category?->id ?? 0;
            },
            $values
        );
    }

    /**
     * Resolve the author filter from a numeric id or a slug; null leaves the filter off and an
     * unknown value resolves to 0, so the page comes back empty instead of ignoring the filter.
     */
    private function authorId(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $author = ctype_digit($value)
            ? $this->authors->findById((int) $value)
            : $this->authors->findBySlug($value);

        return $author?->id ?? 0;
    }

    /**
     * Public representation of a manga with its author and active categories resolved.
     */
    private function detail(Manga $manga): array
    {
        $data = $manga->toArray();
        $data['author'] = $this->authors->findById($manga->authorId)?->toArray();
        $data['categories'] = array_values(array_map(
            static fn (Category $category): array => $category->toArray(),
            array_filter(
                $this->categories->allActive(),
                static fn (Category $category): bool => in_array($category->id, $manga->categoryIds, true)
            )
        ));

        return $data;
    }
}
