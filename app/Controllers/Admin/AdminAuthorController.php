<?php
namespace App\Controllers\Admin;

use App\Models\User;
use App\Repositories\AuthorRepository;
use App\Requests\CreateAuthorRequest;
use App\Requests\UpdateAuthorRequest;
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
 * Manga author administration. Moderators may list, create, update, activate and
 * deactivate authors; only admins may delete them.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminAuthorController extends AdminTaxonomyController
{
    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?AuthorRepository $authors = null)
    {
        parent::__construct($authors ?? new AuthorRepository(Database::connection()));
    }

    protected function label(): string
    {
        return 'Author';
    }

    #[Router('/admin/authors', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        return $this->respondPage($request);
    }

    #[Router('/admin/authors', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    #[Validate(CreateAuthorRequest::class)]
    public function store(AuthenticatedUser $user, CreateAuthorRequest $request): Response
    {
        return $this->respondCreated($request->name);
    }

    #[Router('/admin/authors/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    #[Validate(UpdateAuthorRequest::class)]
    public function update(AuthenticatedUser $user, UpdateAuthorRequest $request, string $id): Response
    {
        return $this->respondUpdated($id, $request->name);
    }

    #[Router('/admin/authors/{id}/activate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    public function activate(AuthenticatedUser $user, string $id): Response
    {
        return $this->respondActivated($id);
    }

    #[Router('/admin/authors/{id}/deactivate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[InvalidatesCache]
    public function deactivate(AuthenticatedUser $user, string $id): Response
    {
        return $this->respondDeactivated($id);
    }

    #[Router('/admin/authors/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    #[InvalidatesCache]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        return $this->respondDeleted($id);
    }
}
