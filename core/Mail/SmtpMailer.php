<?php
namespace Core\Mail;

use PHPMailer\PHPMailer\Exception as PhpMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class SmtpMailer implements Mailer
{
    /**
     * @param array $config Values from config/mail.php
     */
    public function __construct(private array $config) {}

    /**
     * Build the mailer from config/mail.php (fed by the MAIL_* environment variables).
     */
    public static function fromConfig(): self
    {
        return new self(require dirname(__DIR__, 2) . '/config/mail.php');
    }

    /**
     * Send an HTML email through the configured SMTP server.
     * @throws RuntimeException When the SMTP server rejects the message
     */
    public function send(string $to, string $subject, string $html): void
    {
        $mailer = new PHPMailer(true);

        try {
            $mailer->isSMTP();
            $mailer->Host = $this->config['host'];
            $mailer->Port = $this->config['port'];
            $mailer->CharSet = 'UTF-8';
            $mailer->SMTPAuth = $this->config['username'] !== '';

            if ($mailer->SMTPAuth) {
                $mailer->Username = $this->config['username'];
                $mailer->Password = $this->config['password'];
            }

            if ($this->config['encryption'] !== '') {
                $mailer->SMTPSecure = $this->config['encryption'];
            }

            $mailer->setFrom($this->config['from_address'], $this->config['from_name']);
            $mailer->addAddress($to);
            $mailer->isHTML(true);
            $mailer->Subject = $subject;
            $mailer->Body = $html;
            $mailer->send();
        } catch (PhpMailerException $exception) {
            throw new RuntimeException('Unable to send the email: ' . $exception->getMessage(), 0, $exception);
        }
    }
}
