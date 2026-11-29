<?php
namespace Tests\Http;

use Core\Http\Request;
use Core\Http\UploadedFile;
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

    public function testExposesUploadedFilesByFieldName(): void
    {
        $file = new UploadedFile('cover.png', 'C:/tmp/php123.tmp', 2048, UPLOAD_ERR_OK);

        $request = new Request('POST', '/admin/mangas', '127.0.0.1', [], [], ['cover' => $file]);

        $this->assertSame($file, $request->file('cover'));
        $this->assertSame(['cover' => $file], $request->files());
    }

    public function testReturnsNullForAbsentFile(): void
    {
        $this->assertNull((new Request('POST', '/admin/mangas', '127.0.0.1'))->file('cover'));
    }

    public function testReadsQueryParameter(): void
    {
        $request = new Request('GET', '/mangas', '127.0.0.1', [], [], [], ['page' => '2', 'q' => 'one']);

        $this->assertSame('2', $request->query('page'));
        $this->assertSame('one', $request->query('q'));
    }

    public function testReturnsNullForAbsentQueryParameter(): void
    {
        $this->assertNull((new Request('GET', '/mangas', '127.0.0.1'))->query('page'));
    }

    public function testReturnsDefaultForAbsentQueryParameter(): void
    {
        $this->assertSame('1', (new Request('GET', '/mangas', '127.0.0.1'))->query('page', '1'));
    }

    public function testIgnoresNonScalarQueryParameter(): void
    {
        $request = new Request('GET', '/mangas', '127.0.0.1', [], [], [], ['category' => ['1', '2']]);

        $this->assertNull($request->query('category'));
    }
}
