<?php
namespace App\Controllers\Admin;

use App\Models\Author;
use App\Models\User;
use App\Repositories\AuthorRepository;
use App\Requests\CreateAuthorRequest;
use App\Requests\UpdateAuthorRequest;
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
 * Manga author administration. Moderators may list, create, update, activate and
 * deactivate authors; only admins may delete them.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminAuthorController
{
    /** Roles allowed to manage authors: moderators and admins. */
    private const MANAGERS = [User::ROLE_MODERATOR, User::ROLE_ADMIN];

    private AuthorRepository $authors;

    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?AuthorRepository $authors = null)
    {
        $this->authors = $authors ?? new AuthorRepository(Database::connection());
    }

    #[Router('/admin/authors', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->authors->paginate($page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Author $model): array => $model->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/admin/authors', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(CreateAuthorRequest::class)]
    public function store(AuthenticatedUser $user, CreateAuthorRequest $request): Response
    {
        $this->assertNameIsAvailable($request->name);

        $created = $this->authors->create($request->name);

        return Response::json($created->toArray(), 201, 'Author created.');
    }

    #[Router('/admin/authors/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(UpdateAuthorRequest::class)]
    public function update(AuthenticatedUser $user, UpdateAuthorRequest $request, string $id): Response
    {
        $target = $this->find($id);
        $name = $request->name ?? $target->name;

        $this->assertNameIsAvailable($name, $target->id);

        $updated = $this->authors->update($target->id, $name);

        return Response::json($updated->toArray(), 200, 'Author updated.');
    }

    #[Router('/admin/authors/{id}/activate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function activate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $activated = $this->authors->activate($target->id);

        return Response::json($activated->toArray(), 200, 'Author activated.');
    }

    #[Router('/admin/authors/{id}/deactivate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function deactivate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $deactivated = $this->authors->deactivate($target->id);

        return Response::json($deactivated->toArray(), 200, 'Author deactivated.');
    }

    #[Router('/admin/authors/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);

        $this->authors->delete($target->id);

        return Response::json(null, 200, 'Author deleted.');
    }

    /**
     * Resolve the addressed author or fail with 404.
     */
    private function find(string $id): Author
    {
        $author = ctype_digit($id) ? $this->authors->findById((int) $id) : null;

        if ($author === null) {
            throw new NotFoundException('Author not found.');
        }

        return $author;
    }

    /**
     * Reject a name already used by another author. The generated slug is the normalized key,
     * so "Eiichiro Oda" and "EIICHIRO ODA" collide. The addressed author is ignored so an update keeps its name.
     */
    private function assertNameIsAvailable(string $name, ?int $ignoreId = null): void
    {
        $existing = $this->authors->findByName($name);

        if ($existing !== null && $existing->id !== $ignoreId) {
            throw new ConflictException('The author name is already taken.');
        }
    }
}
