<?php
namespace App\Controllers\Admin;

use App\Models\Category;
use App\Models\User;
use App\Repositories\CategoryRepository;
use App\Requests\CreateCategoryRequest;
use App\Requests\UpdateCategoryRequest;
use Core\Attributes\Auth;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Support\Pagination;

/**
 * Manga category administration. Moderators may list, create, update, activate and
 * deactivate categories; only admins may delete them.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminCategoryController
{
    /** Roles allowed to manage categories: moderators and admins. */
    private const MANAGERS = [User::ROLE_MODERATOR, User::ROLE_ADMIN];

    private CategoryRepository $categories;

    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?CategoryRepository $categories = null)
    {
        $this->categories = $categories ?? new CategoryRepository(Database::connection());
    }

    #[Router('/admin/categories', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->categories->paginate($page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Category $model): array => $model->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/admin/categories', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(CreateCategoryRequest::class)]
    public function store(AuthenticatedUser $user, CreateCategoryRequest $request): Response
    {
        $this->assertNameIsAvailable($request->name);

        $created = $this->categories->create($request->name);

        return Response::json($created->toArray(), 201, 'Category created.');
    }

    #[Router('/admin/categories/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(UpdateCategoryRequest::class)]
    public function update(AuthenticatedUser $user, UpdateCategoryRequest $request, string $id): Response
    {
        $target = $this->find($id);
        $name = $request->name ?? $target->name;

        $this->assertNameIsAvailable($name, $target->id);

        $updated = $this->categories->update($target->id, $name);

        return Response::json($updated->toArray(), 200, 'Category updated.');
    }

    #[Router('/admin/categories/{id}/activate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function activate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $activated = $this->categories->activate($target->id);

        return Response::json($activated->toArray(), 200, 'Category activated.');
    }

    #[Router('/admin/categories/{id}/deactivate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function deactivate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $deactivated = $this->categories->deactivate($target->id);

        return Response::json($deactivated->toArray(), 200, 'Category deactivated.');
    }

    #[Router('/admin/categories/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);

        $this->categories->delete($target->id);

        return Response::json(null, 200, 'Category deleted.');
    }

    /**
     * Resolve the addressed category or fail with 404.
     */
    private function find(string $id): Category
    {
        $category = ctype_digit($id) ? $this->categories->findById((int) $id) : null;

        if ($category === null) {
            throw new NotFoundException('Category not found.');
        }

        return $category;
    }

    /**
     * Reject a name already used by another category. The generated slug is the normalized key,
     * so "Ação" and "AÇÃO" collide. The addressed category is ignored so an update keeps its name.
     */
    private function assertNameIsAvailable(string $name, ?int $ignoreId = null): void
    {
        $existing = $this->categories->findByName($name);

        if ($existing !== null && $existing->id !== $ignoreId) {
            throw new ConflictException('The category name is already taken.');
        }
    }
}
