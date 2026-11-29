<?php
namespace Tests\Docs;

use Core\Attributes\Email;
use Core\Attributes\Length;
use Core\Attributes\Required;
use Core\Docs\OpenApiGenerator;
use Core\Http\Route;
use Core\Http\RouteCollection;
use PHPUnit\Framework\TestCase;

final class OpenApiGeneratorTest extends TestCase
{
    private const CONTROLLER = 'App\\Controllers\\Auth\\AuthController';

    private RouteCollection $routes;

    protected function setUp(): void
    {
        $this->routes = new RouteCollection();
        $this->routes->add('POST', new Route('/register', self::CONTROLLER, 'register', ['maxAttempts' => 5, 'window' => 60], OpenApiFixtureRequest::class));
        $this->routes->add('GET', new Route('/me', self::CONTROLLER, 'me', null, null, true));
        $this->routes->add('GET', new Route('/users/{id}', self::CONTROLLER, 'show', ['maxAttempts' => 30, 'window' => 60]));
        $this->routes->add('GET', new Route('/admin/users', self::CONTROLLER, 'index', null, null, true, ['moderador', 'admin']));
    }

    private function generate(array $exclude = []): array
    {
        return (new OpenApiGenerator('Test API', '2.1.0', 'Docs'))->generate($this->routes, $exclude);
    }

    public function testBuildsTheDocumentHeader(): void
    {
        $document = $this->generate();

        $this->assertSame('3.0.3', $document['openapi']);
        $this->assertSame('Test API', $document['info']['title']);
        $this->assertSame('2.1.0', $document['info']['version']);
        $this->assertSame([['name' => 'Auth']], $document['tags']);
    }

    public function testDescribesRequestBodyFromTheValidationDto(): void
    {
        $operation = $this->generate()['paths']['/register']['post'];

        $this->assertSame(
            '#/components/schemas/OpenApiFixtureRequest',
            $operation['requestBody']['content']['application/json']['schema']['$ref']
        );

        $schema = $this->generate()['components']['schemas']['OpenApiFixtureRequest'];

        $this->assertSame(['name', 'email'], $schema['required']);
        $this->assertSame(1, $schema['properties']['name']['minLength']);
        $this->assertSame(120, $schema['properties']['name']['maxLength']);
        $this->assertSame('email', $schema['properties']['email']['format']);
        $this->assertSame('Contact email of the user.', $schema['properties']['email']['description']);
    }

    public function testAdvertisesTheBearerSchemeOnProtectedRoutes(): void
    {
        $document = $this->generate();

        $this->assertSame('http', $document['components']['securitySchemes']['bearerAuth']['type']);
        $this->assertSame([['bearerAuth' => []]], $document['paths']['/me']['get']['security']);
        $this->assertSame('Unauthenticated', $document['paths']['/me']['get']['responses']['401']['description']);
    }

    public function testExtractsPathParametersAndRateLimitResponses(): void
    {
        $operation = $this->generate()['paths']['/users/{id}']['get'];

        $this->assertSame('id', $operation['parameters'][0]['name']);
        $this->assertTrue($operation['parameters'][0]['required']);
        $this->assertArrayHasKey('429', $operation['responses']);
        $this->assertArrayNotHasKey('401', $operation['responses']);
    }

    public function testAdvertisesForbiddenOnRoleRestrictedRoutes(): void
    {
        $operation = $this->generate()['paths']['/admin/users']['get'];

        $this->assertSame('Forbidden', $operation['responses']['403']['description']);
    }

    public function testAlwaysIncludesTheResponseEnvelopes(): void
    {
        $schemas = $this->generate()['components']['schemas'];

        $this->assertSame('boolean', $schemas['SuccessEnvelope']['properties']['success']['type']);
        $this->assertFalse($schemas['ErrorEnvelope']['properties']['success']['example']);
        $this->assertSame('Validation failed', $this->generate()['paths']['/register']['post']['responses']['422']['description']);
    }

    public function testSkipsExcludedControllers(): void
    {
        $document = $this->generate([self::CONTROLLER]);

        $this->assertSame([], $document['paths']);
        $this->assertSame([], $document['tags']);
        $this->assertArrayNotHasKey('securitySchemes', $document['components']);
    }
}

final class OpenApiFixtureRequest
{
    #[Required]
    #[Length(1, 120)]
    public string $name = '';

    /** Contact email of the user. */
    #[Required]
    #[Email]
    public string $email = '';
}
