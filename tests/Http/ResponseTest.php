<?php
namespace Tests\Http;

use Core\Http\Response;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testJsonResponseKeepsTheEnvelope(): void
    {
        $response = Response::json(['id' => 1], 201, 'Created');

        $this->assertSame(201, $response->status());
        $this->assertSame(
            ['success' => true, 'message' => 'Created', 'data' => ['id' => 1], 'errors' => null],
            $this->decoded($response)
        );
    }

    public function testErrorResponseKeepsTheEnvelope(): void
    {
        $response = Response::error('Invalid', 422, ['email' => ['The email field is required.']]);

        $this->assertSame(422, $response->status());
        $this->assertSame(
            ['success' => false, 'message' => 'Invalid', 'data' => null, 'errors' => ['email' => ['The email field is required.']]],
            $this->decoded($response)
        );
    }

    public function testHtmlResponseSendsTheRawBodyWithoutTheEnvelope(): void
    {
        $this->assertSame('<h1>Docs</h1>', $this->raw(Response::html('<h1>Docs</h1>')));
    }

    public function testRawResponseSendsTheBodyAsIs(): void
    {
        $this->assertSame('{"openapi":"3.0.3"}', $this->raw(Response::raw('{"openapi":"3.0.3"}')));
    }

    /**
     * @return array Decoded envelope written by send()
     */
    private function decoded(Response $response): array
    {
        return (array) json_decode($this->raw($response), true);
    }

    /**
     * Trigger the response rendering and capture the body it writes.
     */
    private function raw(Response $response): string
    {
        ob_start();
        $response->send();

        return (string) ob_get_clean();
    }
}
