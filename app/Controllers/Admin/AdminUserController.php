<?php
namespace App\Controllers\Admin;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Requests\CreateUserRequest;
use App\Requests\UpdateUserRequest;
use Core\Attributes\Auth;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\ConflictException;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Security\TokenVersionGuard;
use Core\Support\Pagination;

/**
 * User administration. Moderators may list, create, update, ban and unban regular accounts;
 * only admins may delete, grant the admin role and manage administrator accounts.
 */
#[RateLimit(maxAttempts: 120, window: 60)]
final class AdminUserController
{
    /** Roles allowed to manage users: moderators and admins. */
    private const MANAGERS = [User::ROLE_MODERATOR, User::ROLE_ADMIN];

    private UserRepository $users;
    private TokenVersionGuard $versions;

    /**
     * Dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(?UserRepository $users = null, ?TokenVersionGuard $versions = null)
    {
        $this->users = $users ?? new UserRepository(Database::connection());
        $this->versions = $versions ?? TokenVersionGuard::fromEnvironment($this->users);
    }

    #[Router('/admin/users', methods: ['GET'])]
    #[Auth(roles: self::MANAGERS)]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->users->paginate($page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (User $model): array => $model->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/admin/users', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(CreateUserRequest::class)]
    public function store(AuthenticatedUser $user, CreateUserRequest $request): Response
    {
        if ($this->users->findByEmail($request->email) !== null) {
            throw new ConflictException('The email is already registered.');
        }

        if ($this->users->findByUsername($request->username) !== null) {
            throw new ConflictException('The username is already taken.');
        }

        $this->assertRoleIsAssignable($user, $request->role);

        $created = $this->users->create(
            $request->name,
            $request->username,
            $request->email,
            password_hash($request->password, PASSWORD_DEFAULT),
            $request->role
        );

        return Response::json($created->toArray(), 201, 'User created.');
    }

    #[Router('/admin/users/{id}', methods: ['PUT'])]
    #[Auth(roles: self::MANAGERS)]
    #[Validate(UpdateUserRequest::class)]
    public function update(AuthenticatedUser $user, UpdateUserRequest $request, string $id): Response
    {
        $target = $this->find($id);
        $this->assertCanManageTarget($user, $target);

        $this->assertEmailIsAvailable($request->email, $target);
        $this->assertUsernameIsAvailable($request->username, $target);

        if ($request->role !== null) {
            $this->assertRoleIsAssignable($user, $request->role);
        }

        $updated = $this->users->update(
            $target->id,
            $request->name ?? $target->name,
            $request->username ?? $target->username,
            $request->email ?? $target->email,
            $request->role ?? $target->role,
            $request->password !== null ? password_hash($request->password, PASSWORD_DEFAULT) : null
        );

        // A role or password change must revoke the tokens already issued to the user.
        if ($updated->role !== $target->role || $request->password !== null) {
            $this->versions->bump($target->id);
        }

        return Response::json($updated->toArray(), 200, 'User updated.');
    }

    #[Router('/admin/users/{id}/ban', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function ban(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $this->assertCanManageTarget($user, $target);
        $this->assertIsNotSelf($user, $target, 'ban');

        $banned = $this->users->ban($target->id, date('Y-m-d H:i:s'));
        $this->versions->bump($target->id);

        return Response::json($banned->toArray(), 200, 'User banned.');
    }

    #[Router('/admin/users/{id}/unban', methods: ['POST'])]
    #[Auth(roles: self::MANAGERS)]
    public function unban(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $this->assertCanManageTarget($user, $target);

        $unbanned = $this->users->unban($target->id);
        $this->versions->bump($target->id);

        return Response::json($unbanned->toArray(), 200, 'User unbanned.');
    }

    #[Router('/admin/users/{id}', methods: ['DELETE'])]
    #[Auth(roles: [User::ROLE_ADMIN])]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $target = $this->find($id);
        $this->assertIsNotSelf($user, $target, 'delete');

        $this->users->delete($target->id);

        return Response::json(null, 200, 'User deleted.');
    }

    /**
     * Resolve the addressed user or fail with 404.
     */
    private function find(string $id): User
    {
        $user = ctype_digit($id) ? $this->users->findById((int) $id) : null;

        if ($user === null) {
            throw new NotFoundException('User not found.');
        }

        return $user;
    }

    /**
     * Reject an email already used by another user.
     */
    private function assertEmailIsAvailable(?string $email, User $target): void
    {
        if ($email === null || $email === $target->email) {
            return;
        }

        $existing = $this->users->findByEmail($email);

        if ($existing !== null && $existing->id !== $target->id) {
            throw new ConflictException('The email is already registered.');
        }
    }

    /**
     * Reject a username already used by another user.
     */
    private function assertUsernameIsAvailable(?string $username, User $target): void
    {
        if ($username === null || $username === $target->username) {
            return;
        }

        $existing = $this->users->findByUsername($username);

        if ($existing !== null && $existing->id !== $target->id) {
            throw new ConflictException('The username is already taken.');
        }
    }

    /**
     * Only administrators may grant the admin role, closing the moderator escalation path.
     */
    private function assertRoleIsAssignable(AuthenticatedUser $actor, string $role): void
    {
        if ($role === User::ROLE_ADMIN && $actor->role !== User::ROLE_ADMIN) {
            throw new ForbiddenException('Only administrators may assign the admin role.');
        }
    }

    /**
     * Keep actors out of their own destructive actions.
     */
    private function assertIsNotSelf(AuthenticatedUser $actor, User $target, string $action): void
    {
        if ($actor->id === $target->id) {
            throw new ForbiddenException(sprintf('You cannot %s your own account.', $action));
        }
    }

    /**
     * Only administrators may manage other administrator accounts, so a moderator
     * cannot reset an admin password or ban an admin.
     */
    private function assertCanManageTarget(AuthenticatedUser $actor, User $target): void
    {
        if ($target->role === User::ROLE_ADMIN && $actor->role !== User::ROLE_ADMIN) {
            throw new ForbiddenException('Only administrators may manage administrator accounts.');
        }
    }
}
