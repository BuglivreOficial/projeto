<?php
namespace App\Controllers\Admin;

use App\Models\User;
use App\Repositories\CategoryRepository;
use App\Requests\CreateCategoryRequest;
use App\Requests\UpdateCategoryRequest;
use Core\Attributes\Auth;
use Core\Attributes\InvalidatesCache;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;

/**
 * Manga category administration. Moderators may list, create, update, activate and
 * deactivate categories; only admins may delete them.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminCategoryController extends AdminTaxonomyController
{
    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?CategoryRepository $categories = null)
    {
        parent::__construct($categories ?? new CategoryRepository(Database::connection()));
    }

    protected function label(): string
    {
        return 'Category';
    }

    #[Router('/admin/categories', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        return $this->respondPage($request);
    }

    #[Router('/admin/categories', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    #[Validate(CreateCategoryRequest::class)]
    public function store(AuthenticatedUser $user, CreateCategoryRequest $request): Response
    {
        return $this->respondCreated($request->name);
    }

    #[Router('/admin/categories/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    #[Validate(UpdateCategoryRequest::class)]
    public function update(AuthenticatedUser $user, UpdateCategoryRequest $request, string $id): Response
    {
        return $this->respondUpdated($id, $request->name);
    }

    #[Router('/admin/categories/{id}/activate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    public function activate(AuthenticatedUser $user, string $id): Response
    {
        return $this->respondActivated($id);
    }

    #[Router('/admin/categories/{id}/deactivate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    public function deactivate(AuthenticatedUser $user, string $id): Response
    {
        return $this->respondDeactivated($id);
    }

    #[Router('/admin/categories/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    #[InvalidatesCache]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        return $this->respondDeleted($id);
    }
}
