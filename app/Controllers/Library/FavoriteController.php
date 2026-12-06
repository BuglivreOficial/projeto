<?php
namespace App\Controllers\Library;

use App\Models\Manga;
use App\Repositories\FavoriteRepository;
use App\Repositories\MangaRepository;
use Core\Attributes\Auth;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Support\Pagination;

/**
 * Personal library: the mangas the authenticated user marked as favorite.
 */
final class FavoriteController
{
    private FavoriteRepository $favorites;
    private MangaRepository $mangas;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(?FavoriteRepository $favorites = null, ?MangaRepository $mangas = null)
    {
        $this->favorites = $favorites ?? new FavoriteRepository(Database::connection());
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
    }

    #[Router('/favorites', methods: ['GET'])]
    #[Auth]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->favorites->paginate($user->id, [
            'search' => $request->query('q'),
            'sort' => $request->query('sort'),
        ], $page, $perPage);

        // Only active mangas are exposed; a disabled one silently drops out of the page.
        $mangas = array_values(array_filter(
            $this->mangas->findManyByIds($result['ids']),
            static fn (Manga $manga): bool => $manga->isActive()
        ));

        return Response::json(Pagination::wrap(
            array_map(static fn (Manga $manga): array => $manga->toArray(), $mangas),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/favorites/{id}', methods: ['POST'])]
    #[Auth]
    public function store(AuthenticatedUser $user, string $id): Response
    {
        $manga = $this->manga($id);
        $this->favorites->add($user->id, $manga->id);

        return Response::json($manga->toArray(), 201, 'Manga added to favorites.');
    }

    #[Router('/favorites/{id}', methods: ['DELETE'])]
    #[Auth]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $manga = $this->manga($id);
        $this->favorites->remove($user->id, $manga->id);

        return Response::json(null, 200, 'Manga removed from favorites.');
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
