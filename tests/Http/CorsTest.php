<?php
namespace Tests\Http;

use Core\Http\Cors;
use Core\Http\Request;
use PHPUnit\Framework\TestCase;

final class CorsTest extends TestCase
{
    public function testWildcardOriginAllowsEveryOrigin(): void
    {
        $cors = Cors::fromConfig(['allowed_origins' => ['*']]);

        $headers = $cors->headers($this->request('https://app.example.com'));

        $this->assertSame('*', $headers['Access-Control-Allow-Origin']);
        $this->assertSame('Origin', $headers['Vary']);
    }

    public function testListedOriginIsEchoedBack(): void
    {
        $cors = Cors::fromConfig(['allowed_origins' => ['https://app.example.com']]);

        $headers = $cors->headers($this->request('https://app.example.com'));

        $this->assertSame('https://app.example.com', $headers['Access-Control-Allow-Origin']);
    }

    public function testUnlistedOriginGetsNoHeader(): void
    {
        $cors = Cors::fromConfig(['allowed_origins' => ['https://app.example.com']]);

        $this->assertSame([], $cors->headers($this->request('https://evil.example.com')));
    }

    public function testCredentialsWithWildcardEchoesTheOrigin(): void
    {
        $cors = Cors::fromConfig(['allowed_origins' => ['*'], 'allow_credentials' => true]);

        $headers = $cors->headers($this->request('https://app.example.com'));

        $this->assertSame('https://app.example.com', $headers['Access-Control-Allow-Origin']);
        $this->assertSame('true', $headers['Access-Control-Allow-Credentials']);
    }

    public function testPreflightAdvertisesMethodsAndHeaders(): void
    {
        $cors = Cors::fromConfig(['allowed_origins' => ['*'], 'max_age' => 600]);

        $headers = $cors->preflightHeaders($this->request('https://app.example.com'));

        $this->assertContains('OPTIONS', explode(', ', $headers['Access-Control-Allow-Methods']));
        $this->assertContains('Authorization', explode(', ', $headers['Access-Control-Allow-Headers']));
        $this->assertSame('600', $headers['Access-Control-Max-Age']);
    }

    private function request(?string $origin): Request
    {
        return new Request('GET', '/mangas', '127.0.0.1', [], $origin === null ? [] : ['Origin' => $origin]);
    }
}
