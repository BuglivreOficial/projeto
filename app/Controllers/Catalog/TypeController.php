<?php
namespace App\Controllers\Catalog;

use App\Repositories\TypeRepository;
use Core\Attributes\Cache;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Http\Response;

/**
 * Public type catalog. Only active types are exposed, so clients can build filters from them.
 */
final class TypeController extends TaxonomyController
{
    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?TypeRepository $types = null)
    {
        parent::__construct($types ?? new TypeRepository(Database::connection()));
    }

    #[Router('/types', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    #[Cache(ttl: 300)]
    public function index(): Response
    {
        return $this->activeList();
    }
}
