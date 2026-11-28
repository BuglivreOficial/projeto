<?php
namespace Tests;

use Core\Config;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    private Config $config;

    protected function setUp(): void
    {
        $this->config = Config::fromDirectory(__DIR__ . '/../config');
    }

    public function testReadsConfigWithDotNotation(): void
    {
        $this->assertIsBool($this->config->get('app.debug'));
        $this->assertIsString($this->config->get('redis'));
    }

    public function testReturnsDefaultWhenKeyIsMissing(): void
    {
        $this->assertSame('fallback', $this->config->get('app.missing.key', 'fallback'));
    }
}
