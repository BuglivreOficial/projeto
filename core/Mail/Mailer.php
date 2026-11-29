<?php
namespace Core\Mail;

interface Mailer
{
    /**
     * Send an HTML email.
     * @param string $to Recipient email address
     * @param string $subject Email subject
     * @param string $html HTML body
     */
    public function send(string $to, string $subject, string $html): void;
}
