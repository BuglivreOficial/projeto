<?php
namespace App\Controllers\Catalog;

use App\Models\Author;
use App\Repositories\AuthorRepository;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Http\Response;

/**
 * Public author catalog. Only active authors are exposed, so clients can build filters from them.
 */
final class AuthorController
{
    private AuthorRepository $authors;

    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?AuthorRepository $authors = null)
    {
        $this->authors = $authors ?? new AuthorRepository(Database::connection());
    }

    #[Router('/authors', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    public function index(): Response
    {
        return Response::json(array_map(
            static fn (Author $author): array => $author->toArray(),
            $this->authors->allActive()
        ));
    }
}
