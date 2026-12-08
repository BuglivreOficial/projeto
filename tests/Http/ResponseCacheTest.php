<?php
namespace Tests\Http;

use Core\Http\ResponseCache;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use RuntimeException;
use Tests\Support\FakeRedis;

final class ResponseCacheTest extends TestCase
{
    public function testStoresAndReadsBackAPayload(): void
    {
        $cache = new ResponseCache(new FakeRedis());

        $cache->put('GET /mangas?', ['items' => [['id' => 1]]], 60);

        $this->assertSame(['items' => [['id' => 1]]], $cache->get('GET /mangas?'));
    }

    public function testReturnsNullOnMiss(): void
    {
        $this->assertNull((new ResponseCache(new FakeRedis()))->get('GET /missing?'));
    }

    public function testDoesNotStoreWhenTtlIsNotPositive(): void
    {
        $redis = new FakeRedis();

        (new ResponseCache($redis))->put('GET /mangas?', ['items' => []], 0);

        $this->assertSame([], $redis->store);
    }

    public function testInvalidateMakesPreviousEntriesUnreachable(): void
    {
        $redis = new FakeRedis();
        $cache = new ResponseCache($redis);

        $cache->put('GET /mangas?', ['items' => [1]], 60);
        $this->assertSame(['items' => [1]], $cache->get('GET /mangas?'));

        $cache->invalidate();

        $this->assertNull($cache->get('GET /mangas?'));
        $this->assertSame('1', $redis->store['http-cache:version']);
    }

    public function testInvalidationIsVisibleToAnotherInstance(): void
    {
        $redis = new FakeRedis();
        (new ResponseCache($redis))->put('GET /mangas?', ['items' => [1]], 60);

        (new ResponseCache($redis))->invalidate();

        $this->assertNull((new ResponseCache($redis))->get('GET /mangas?'));
    }

    public function testFailsOpenWhenRedisIsUnavailable(): void
    {
        $cache = new ResponseCache(new FailingRedis());

        $this->assertNull($cache->get('GET /mangas?'));

        $cache->put('GET /mangas?', ['items' => []], 60);
        $cache->invalidate();

        $this->addToAssertionCount(1);
    }
}

final class FailingRedis extends Client
{
    public function __construct() {}

    public function get($key)
    {
        throw new RuntimeException('Redis is down.');
    }

    public function setex($key, $ttl, $value)
    {
        throw new RuntimeException('Redis is down.');
    }

    public function incr($key)
    {
        throw new RuntimeException('Redis is down.');
    }
}
