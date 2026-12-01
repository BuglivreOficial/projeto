<?php
namespace App\Controllers\Auth;

use App\Repositories\EmailVerificationRepository;
use App\Repositories\UserRepository;
use App\Requests\VerifyEmailRequest;
use App\Services\EmailVerifier;
use Core\Attributes\Auth;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Exceptions\ValidationException;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;

/**
 * Email confirmation: a token is mailed at sign-up and can be confirmed here.
 */
final class EmailVerificationController
{
    private UserRepository $users;
    private EmailVerificationRepository $tokens;
    private EmailVerifier $verifier;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(
        ?UserRepository $users = null,
        ?EmailVerificationRepository $tokens = null,
        ?EmailVerifier $verifier = null
    ) {
        $this->users = $users ?? new UserRepository(Database::connection());
        $this->tokens = $tokens ?? new EmailVerificationRepository(Database::connection());
        $this->verifier = $verifier ?? EmailVerifier::fromConfig($this->tokens);
    }

    #[Router('/email/verify', methods: ['POST'])]
    #[RateLimit(maxAttempts: 10, window: 60)]
    #[Validate(VerifyEmailRequest::class)]
    public function verify(VerifyEmailRequest $request): Response
    {
        $userId = $this->tokens->userIdForValidToken(hash('sha256', $request->token));
        $user = $userId === null ? null : $this->users->findById($userId);

        if ($user === null) {
            throw new ValidationException(['token' => ['The confirmation token is invalid or has expired.']]);
        }

        $this->tokens->deleteByUser($user->id);

        return Response::json(
            $this->users->markEmailVerified($user->id, date('Y-m-d H:i:s'))->toArray(),
            200,
            'Email confirmed.'
        );
    }

    #[Router('/email/resend', methods: ['POST'])]
    #[Auth]
    #[RateLimit(maxAttempts: 3, window: 300)]
    public function resend(AuthenticatedUser $user): Response
    {
        $account = $this->users->findById($user->id);

        if ($account === null) {
            throw new NotFoundException('User not found.');
        }

        if ($account->isEmailVerified()) {
            return Response::json($account->toArray(), 200, 'Email already confirmed.');
        }

        $this->verifier->send($account);

        return Response::json(null, 200, 'Confirmation email sent.');
    }
}
