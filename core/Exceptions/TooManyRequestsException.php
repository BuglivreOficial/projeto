<?php
namespace Core\Exceptions;

final class TooManyRequestsException extends HttpException
{
    /**
     * @param int $retryAfter Seconds until the client may retry (window reset or end of a backoff block)
     * @param int $limit Attempts allowed inside the window
     * @param int $remaining Attempts left inside the window (normally 0)
     * @param int $resetAt Unix timestamp the window resets, or 0 to derive it from $retryAfter
     */
    public function __construct(
        int $retryAfter,
        int $limit,
        int $remaining,
        int $resetAt = 0,
        string $message = 'Too Many Requests'
    ) {
        $resetAt = $resetAt > 0 ? $resetAt : time() + $retryAfter;

        parent::__construct($message, 429, null, [
            'Retry-After' => $retryAfter,
            'X-RateLimit-Limit' => $limit,
            'X-RateLimit-Remaining' => $remaining,
            'X-RateLimit-Reset' => $resetAt,
            'RateLimit-Limit' => $limit,
            'RateLimit-Remaining' => $remaining,
            'RateLimit-Reset' => max(0, $resetAt - time()),
        ]);
    }
}
