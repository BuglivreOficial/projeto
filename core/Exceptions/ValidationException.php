<?php
namespace Core\Exceptions;

final class ValidationException extends HttpException
{
    /**
     * @param array<string, list<string>> $errors Error messages indexed by field
     * @param string $message Client-facing message
     */
    public function __construct(array $errors, string $message = 'Validation failed')
    {
        parent::__construct($message, 422, $errors);
    }
}
