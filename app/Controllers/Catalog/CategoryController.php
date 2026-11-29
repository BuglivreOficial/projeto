<?php
namespace App\Controllers\Catalog;

use App\Models\Category;
use App\Repositories\CategoryRepository;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Http\Response;

/**
 * Public category catalog. Only active categories are exposed, so clients can build filters from them.
 */
final class CategoryController
{
    private CategoryRepository $categories;

    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?CategoryRepository $categories = null)
    {
        $this->categories = $categories ?? new CategoryRepository(Database::connection());
    }

    #[Router('/categories', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    public function index(): Response
    {
        return Response::json(array_map(
            static fn (Category $category): array => $category->toArray(),
            $this->categories->allActive()
        ));
    }
}
