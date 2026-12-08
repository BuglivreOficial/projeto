<?php
namespace App\Controllers\Catalog;

use App\Repositories\AuthorRepository;
use Core\Attributes\Cache;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Http\Response;

/**
 * Public author catalog. Only active authors are exposed, so clients can build filters from them.
 */
final class AuthorController extends TaxonomyController
{
    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?AuthorRepository $authors = null)
    {
        parent::__construct($authors ?? new AuthorRepository(Database::connection()));
    }

    #[Router('/authors', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    #[Cache(ttl: 300)]
    public function index(): Response
    {
        return $this->activeList();
    }
}
