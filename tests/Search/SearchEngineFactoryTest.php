<?php
namespace Tests\Search;

use Core\Search\MeilisearchEngine;
use Core\Search\SearchEngineFactory;
use PHPUnit\Framework\TestCase;

final class SearchEngineFactoryTest extends TestCase
{
    private array $environment;

    protected function setUp(): void
    {
        $this->environment = $_ENV;
    }

    protected function tearDown(): void
    {
        $_ENV = $this->environment;
    }

    public function testReturnsNullWhenTheDriverIsTheMysqlFallback(): void
    {
        unset($_ENV['SEARCH_DRIVER']);

        $this->assertNull(SearchEngineFactory::fromConfig());
    }

    public function testBuildsTheMeilisearchEngineWhenConfigured(): void
    {
        $_ENV['SEARCH_DRIVER'] = 'meilisearch';
        $_ENV['MEILISEARCH_HOST'] = 'http://127.0.0.1:7700';

        $this->assertInstanceOf(MeilisearchEngine::class, SearchEngineFactory::fromConfig());
    }
}
