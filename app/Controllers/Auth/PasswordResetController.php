<?php
namespace App\Controllers\Auth;

use App\Repositories\PasswordResetRepository;
use App\Repositories\UserRepository;
use App\Requests\ForgotPasswordRequest;
use App\Requests\ResetPasswordRequest;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\ValidationException;
use Core\Http\Response;
use Core\Mail\Mailer;
use Core\Mail\SmtpMailer;
use Core\Security\TokenVersionGuard;

final class PasswordResetController {
    /** Lifetime of a reset token, in seconds. */
    private const TOKEN_TTL = 3600;

    private UserRepository $users;
    private PasswordResetRepository $resets;
    private Mailer $mailer;
    private TokenVersionGuard $versions;

    /**
     * Dependencies default to the real ones; optional arguments keep the controller testable.
     */
    public function __construct(
        ?UserRepository $users = null,
        ?PasswordResetRepository $resets = null,
        ?Mailer $mailer = null,
        ?TokenVersionGuard $versions = null
    ) {
        $this->users = $users ?? new UserRepository(Database::connection());
        $this->resets = $resets ?? new PasswordResetRepository(Database::connection());
        $this->mailer = $mailer ?? SmtpMailer::fromConfig();
        $this->versions = $versions ?? TokenVersionGuard::fromEnvironment($this->users);
    }

    #[Router('/password/forgot', methods: ['POST'])]
    #[RateLimit(maxAttempts: 5, window: 60)]
    #[Validate(ForgotPasswordRequest::class)]
    public function forgot(ForgotPasswordRequest $request): Response {
        $user = $this->users->findByEmail($request->email);

        if ($user !== null) {
            $token = bin2hex(random_bytes(32));

            $this->resets->create(
                $user->email,
                hash('sha256', $token),
                date('Y-m-d H:i:s', time() + self::TOKEN_TTL)
            );

            $this->mailer->send($user->email, 'Password reset', $this->message($token));
        }

        // The same response whether the email exists or not, to avoid user enumeration.
        return Response::json(null, 200, 'If the email is registered, a reset link has been sent.');
    }

    #[Router('/password/reset', methods: ['POST'])]
    #[RateLimit(maxAttempts: 5, window: 60)]
    #[Validate(ResetPasswordRequest::class)]
    public function reset(ResetPasswordRequest $request): Response {
        $email = $this->resets->emailForValidToken(hash('sha256', $request->token));
        $user = $email === null ? null : $this->users->findByEmail($email);

        if ($user === null) {
            throw new ValidationException(['token' => ['The reset token is invalid or has expired.']]);
        }

        $this->users->updatePassword($user->id, password_hash($request->password, PASSWORD_DEFAULT));
        $this->resets->deleteByEmail($user->email);
        $this->versions->bump($user->id);

        return Response::json(null, 200, 'Password updated.');
    }

    /**
     * HTML body of the reset email, carrying the plain token the client must send back.
     */
    private function message(string $token): string
    {
        return sprintf(
            '<p>Use the token below to reset your password. It expires in %d minutes.</p><p><strong>%s</strong></p>',
            self::TOKEN_TTL / 60,
            htmlspecialchars($token, ENT_QUOTES)
        );
    }
}
