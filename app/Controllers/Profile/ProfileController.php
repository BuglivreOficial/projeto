<?php
namespace App\Controllers\Profile;

use App\Repositories\UserRepository;
use App\Requests\UpdateProfileRequest;
use App\Services\EmailVerifier;
use Core\Attributes\Auth;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Exceptions\ValidationException;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Security\TokenVersionGuard;

/**
 * Self-service account management: the authenticated user updates their own profile.
 * The role is never editable here; privileged roles are granted through the admin endpoints.
 */
final class ProfileController
{
    private UserRepository $users;
    private TokenVersionGuard $versions;
    private EmailVerifier $verifier;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(
        ?UserRepository $users = null,
        ?TokenVersionGuard $versions = null,
        ?EmailVerifier $verifier = null
    ) {
        $this->users = $users ?? new UserRepository(Database::connection());
        $this->versions = $versions ?? TokenVersionGuard::fromEnvironment($this->users);
        $this->verifier = $verifier ?? EmailVerifier::fromConfig();
    }

    #[Router('/me', methods: ['PUT'])]
    #[Auth]
    #[Validate(UpdateProfileRequest::class)]
    public function update(AuthenticatedUser $user, UpdateProfileRequest $data): Response
    {
        $current = $this->users->findById($user->id);

        if ($current === null) {
            throw new NotFoundException('User not found.');
        }

        $name = $data->name ?? $current->name;
        $username = $data->username ?? $current->username;
        $email = $data->email ?? $current->email;

        $this->assertUsernameIsAvailable($username, $current->id);
        $this->assertEmailIsAvailable($email, $current->id);

        $passwordHash = $this->passwordHash($data, $current->passwordHash);

        $this->users->update($current->id, $name, $username, $email, $current->role, $passwordHash);

        if ($email !== $current->email) {
            // The new address starts unverified; a fresh confirmation email is sent.
            $this->verifier->send($this->users->unverifyEmail($current->id));
        }

        if ($passwordHash !== null) {
            // Changing the password revokes every token issued so far.
            $this->versions->bump($current->id);
        }

        return Response::json($this->users->findById($current->id)->toArray(), 200, 'Profile updated.');
    }

    /**
     * Reject a username already used by another account.
     */
    private function assertUsernameIsAvailable(string $username, int $selfId): void
    {
        $existing = $this->users->findByUsername($username);

        if ($existing !== null && $existing->id !== $selfId) {
            throw new ConflictException('The username is already taken.');
        }
    }

    /**
     * Reject an email already used by another account.
     */
    private function assertEmailIsAvailable(string $email, int $selfId): void
    {
        $existing = $this->users->findByEmail($email);

        if ($existing !== null && $existing->id !== $selfId) {
            throw new ConflictException('The email is already registered.');
        }
    }

    /**
     * Hash the new password, requiring the current one to match. Returns null when no password is sent.
     */
    private function passwordHash(UpdateProfileRequest $data, string $currentHash): ?string
    {
        if ($data->password === null) {
            return null;
        }

        if ($data->current_password === null || !password_verify($data->current_password, $currentHash)) {
            throw new ValidationException(['current_password' => ['The current password does not match.']]);
        }

        return password_hash($data->password, PASSWORD_DEFAULT);
    }
}
