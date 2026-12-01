<?php
namespace App\Controllers\Admin;

use App\Models\Type;
use App\Models\User;
use App\Repositories\TypeRepository;
use App\Requests\CreateTypeRequest;
use App\Requests\UpdateTypeRequest;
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
 * Manga type administration. Moderators may list, create, update, activate and
 * deactivate types; only admins may delete them.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminTypeController
{
    /** Roles allowed to manage types: moderators and admins. */
    private const MANAGERS = [User::ROLE_MODERATOR, User::ROLE_ADMIN];

    private TypeRepository $types;

    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?TypeRepository $types = null)
    {
        $this->types = $types ?? new TypeRepository(Database::connection());
    }

    #[Router('/admin/types', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->types->paginate($page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Type $model): array => $model->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/admin/types', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(CreateTypeRequest::class)]
    public function store(AuthenticatedUser $user, CreateTypeRequest $request): Response
    {
        $this->assertNameIsAvailable($request->name);

        $created = $this->types->create($request->name);

        return Response::json($created->toArray(), 201, 'Type created.');
    }

    #[Router('/admin/types/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(UpdateTypeRequest::class)]
    public function update(AuthenticatedUser $user, UpdateTypeRequest $request, string $id): Response
    {
        $target = $this->find($id);
        $name = $request->name ?? $target->name;

        $this->assertNameIsAvailable($name, $target->id);

        $updated = $this->types->update($target->id, $name);

        return Response::json($updated->toArray(), 200, 'Type updated.');
    }

    #[Router('/admin/types/{id}/activate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function activate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $activated = $this->types->activate($target->id);

        return Response::json($activated->toArray(), 200, 'Type activated.');
    }

    #[Router('/admin/types/{id}/deactivate', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function deactivate(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $deactivated = $this->types->deactivate($target->id);

        return Response::json($deactivated->toArray(), 200, 'Type deactivated.');
    }

    #[Router('/admin/types/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);

        $this->types->delete($target->id);

        return Response::json(null, 200, 'Type deleted.');
    }

    /**
     * Resolve the addressed type or fail with 404.
     */
    private function find(string $id): Type
    {
        $type = ctype_digit($id) ? $this->types->findById((int) $id) : null;

        if ($type === null) {
            throw new NotFoundException('Type not found.');
        }

        return $type;
    }

    /**
     * Reject a name already used by another type. The generated slug is the normalized key,
     * so "Mangá" and "MANGA" collide. The addressed type is ignored so an update keeps its name.
     */
    private function assertNameIsAvailable(string $name, ?int $ignoreId = null): void
    {
        $existing = $this->types->findByName($name);

        if ($existing !== null && $existing->id !== $ignoreId) {
            throw new ConflictException('The type name is already taken.');
        }
    }
}
