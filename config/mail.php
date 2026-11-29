<?php

/**
 * SMTP settings used to send transactional emails (password reset).
 * Every value can be overridden through the MAIL_* environment variables.
 */
return [
    'host' => $_ENV['MAIL_HOST'] ?? '127.0.0.1',
    'port' => (int) ($_ENV['MAIL_PORT'] ?? 1025),
    'username' => $_ENV['MAIL_USERNAME'] ?? '',
    'password' => $_ENV['MAIL_PASSWORD'] ?? '',
    'encryption' => $_ENV['MAIL_ENCRYPTION'] ?? '',
    'from_address' => $_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@localhost',
    'from_name' => $_ENV['MAIL_FROM_NAME'] ?? 'Projeto',
];
