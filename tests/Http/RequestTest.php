<?php
namespace Tests\Http;

use Core\Http\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    public function testDecodesJsonBody(): void
    {
        $input = Request::parseInput('application/json', '{"email":"ana@example.com","password":"secret123"}');

        $this->assertSame(['email' => 'ana@example.com', 'password' => 'secret123'], $input);
    }

    public function testDecodesJsonBodyWithCharset(): void
    {
        $this->assertSame(['role' => 'admin'], Request::parseInput('application/json; charset=utf-8', '{"role":"admin"}'));
    }

    public function testIgnoresInvalidJsonBody(): void
    {
        $this->assertSame([], Request::parseInput('application/json', '{invalid'));
    }

    public function testFallsBackToFormFieldsForNonJsonRequests(): void
    {
        $this->assertSame(['name' => 'Ana'], Request::parseInput('application/x-www-form-urlencoded', '', ['name' => 'Ana']));
    }

    public function testReadsHeadersCaseInsensitively(): void
    {
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer abc']);

        $this->assertSame('Bearer abc', $request->header('authorization'));
        $this->assertSame('Bearer abc', $request->header('AUTHORIZATION'));
    }

    public function testReturnsNullForAbsentHeader(): void
    {
        $this->assertNull((new Request('GET', '/ping', '127.0.0.1'))->header('Authorization'));
    }
}
