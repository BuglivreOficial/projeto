<?php
namespace Tests\Support;

use Core\Mail\Mailer;

/**
 * Mailer double that records every message instead of sending it.
 */
final class ArrayMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, html: string}> */
    public array $sent = [];

    public function send(string $to, string $subject, string $html): void
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'html' => $html];
    }
}
