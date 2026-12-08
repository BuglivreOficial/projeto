<?php
namespace Core\RateLimit;

/**
 * Who the request is being throttled for. The type prefixes the counter key so a user id and
 * an IP can never collide on the same bucket.
 */
final class ClientIdentity
{
    public const TYPE_USER = 'user';
    public const TYPE_API_KEY = 'api_key';
    public const TYPE_IP = 'ip';

    /**
     * @param string $type One of the TYPE_* constants
     * @param string $value Identifier within that type (user id, API key or IP address)
     */
    public function __construct(
        public readonly string $type,
        public readonly string $value
    ) {}

    /**
     * Namespaced key segment identifying the client, e.g. "user:7" or "ip:203.0.113.4".
     */
    public function key(): string
    {
        return $this->type . ':' . $this->value;
    }
}
