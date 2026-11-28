<?php
namespace Core\Exceptions;

final class TooManyRequestsException extends HttpException
{
    /**
     * @param int $retryAfter Seconds until the rate limit window resets
     * @param int $limit Attempts allowed inside the window
     * @param int $remaining Attempts left inside the window
     */
    public function __construct(
        int $retryAfter,
        int $limit,
        int $remaining,
        string $message = 'Too Many Requests'
    ) {
        parent::__construct($message, 429, null, [
            'Retry-After' => $retryAfter,
            'X-RateLimit-Limit' => $limit,
            'X-RateLimit-Remaining' => $remaining,
        ]);
    }
}
