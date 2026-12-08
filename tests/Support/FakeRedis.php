<?php
namespace Tests\Support;

use Predis\Client;

/**
 * In-memory stand-in for Predis\Client, covering the commands used by
 * TokenBlacklist, TokenVersionGuard and the log RedisHandler.
 */
final class FakeRedis extends Client
{
    /** @var array<string, string> */
    public array $store = [];

    /** @var array<string, list<string>> */
    public array $lists = [];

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

    public function get($key)
    {
        return $this->store[$key] ?? null;
    }

    public function incr($key)
    {
        $value = (int) ($this->store[$key] ?? 0) + 1;
        $this->store[$key] = (string) $value;

        return $value;
    }

    public function del($key)
    {
        $existed = 0;

        foreach (is_array($key) ? $key : [$key] as $single) {
            $existed += isset($this->store[$single]) ? 1 : 0;
            unset($this->store[$single], $this->lists[$single]);
        }

        return $existed;
    }

    public function rpush($key, array $values)
    {
        foreach ($values as $value) {
            $this->lists[$key][] = (string) $value;
        }

        return count($this->lists[$key]);
    }

    public function ltrim($key, $start, $stop)
    {
        $this->lists[$key] = array_values(array_slice($this->lists[$key] ?? [], $start, $stop === -1 ? null : $stop - $start + 1));

        return 'OK';
    }

    public function lrange($key, $start, $stop)
    {
        return array_values(array_slice($this->lists[$key] ?? [], $start, $stop === -1 ? null : $stop - $start + 1));
    }
}
