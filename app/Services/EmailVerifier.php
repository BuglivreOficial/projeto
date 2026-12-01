<?php
namespace App\Services;

use App\Models\User;
use App\Repositories\EmailVerificationRepository;
use Core\Database\Database;
use Core\Mail\Mailer;
use Core\Mail\SmtpMailer;

/**
 * Issues an email confirmation token for a user and delivers it by email.
 * Shared by the sign-up flow, the profile update and the resend endpoint.
 */
final class EmailVerifier
{
    /** Lifetime of a confirmation token, in seconds. */
    public const TOKEN_TTL = 86400;

    /**
     * @param EmailVerificationRepository $tokens Persistence of the issued tokens
     * @param Mailer $mailer Transport used to deliver the token
     */
    public function __construct(
        private EmailVerificationRepository $tokens,
        private Mailer $mailer
    ) {}

    /**
     * Build the verifier from the environment; the optional arguments keep it testable.
     */
    public static function fromConfig(?EmailVerificationRepository $tokens = null, ?Mailer $mailer = null): self
    {
        return new self(
            $tokens ?? new EmailVerificationRepository(Database::connection()),
            $mailer ?? SmtpMailer::fromConfig()
        );
    }

    /**
     * Issue a fresh token for the user, replacing any previous one, and email it.
     * @param User $user Account to confirm
     */
    public function send(User $user): void
    {
        $token = bin2hex(random_bytes(32));

        $this->tokens->create($user->id, hash('sha256', $token), date('Y-m-d H:i:s', time() + self::TOKEN_TTL));

        $this->mailer->send($user->email, 'Confirm your email', $this->message($token));
    }

    /**
     * HTML body of the confirmation email, carrying the plain token the client must send back.
     */
    private function message(string $token): string
    {
        return sprintf(
            '<p>Use the token below to confirm your email address. It expires in %d hours.</p><p><strong>%s</strong></p>',
            self::TOKEN_TTL / 3600,
            htmlspecialchars($token, ENT_QUOTES)
        );
    }
}
