<?php
namespace Tests\Support;

use Predis\Client;

/**
 * In-memory stand-in for Predis\Client, covering the commands used by TokenBlacklist.
 */
final class FakeRedis extends Client
{
    /** @var array<string, string> */
    public array $store = [];

    public function __construct() {}

    public function setex($key, $ttl, $value)
    {
        $this->store[$key] = (string) $value;

        return 'OK';
    }

    public function exists($key)
    {
        return isset($this->store[$key]) ? 1 : 0;
    }
}
