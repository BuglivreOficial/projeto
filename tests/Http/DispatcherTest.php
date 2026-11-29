<?php
namespace Tests\Http;

use Core\Attributes\Required;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\UnauthorizedException;
use Core\Exceptions\ValidationException;
use Core\Http\Dispatcher;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\Route;
use Core\Http\RouteMatch;
use Core\Security\AuthenticatedUser;
use Core\Security\AuthMiddleware;
use Core\Security\Jwt;
use Core\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class DispatcherTest extends TestCase
{
    /** HS256 requires a key of at least 32 bytes. */
    private const SECRET = 'test-secret-key-with-at-least-32-bytes!!';

    private function authMiddleware(): AuthMiddleware
    {
        return new AuthMiddleware(new Jwt(self::SECRET));
    }

    public function testInjectsValidatedDtoBeforeRouteParameters(): void
    {
        DispatcherFixtureController::$received = null;
        DispatcherFixtureController::$id = null;

        $route = new Route('/users/{id}', DispatcherFixtureController::class, 'store', null, DispatcherFixtureRequest::class);
        $request = new Request('POST', '/users/7', '127.0.0.1', ['name' => 'Ana']);

        (new Dispatcher(new Validator()))->dispatch(new RouteMatch($route, ['id' => '7']), $request);

        $this->assertInstanceOf(DispatcherFixtureRequest::class, DispatcherFixtureController::$received);
        $this->assertSame('Ana', DispatcherFixtureController::$received->name);
        $this->assertSame('7', DispatcherFixtureController::$id);
    }

    public function testThrowsWhenRequestBodyFailsValidation(): void
    {
        $route = new Route('/users', DispatcherFixtureController::class, 'store', null, DispatcherFixtureRequest::class);
        $request = new Request('POST', '/users', '127.0.0.1', []);

        $this->expectException(ValidationException::class);

        (new Dispatcher(new Validator()))->dispatch(new RouteMatch($route, []), $request);
    }

    public function testDispatchesWithoutValidationWhenRouteDeclaresNone(): void
    {
        $route = new Route('/ping', DispatcherFixtureController::class, 'ping');

        $response = (new Dispatcher(new Validator()))->dispatch(
            new RouteMatch($route, []),
            new Request('GET', '/ping', '127.0.0.1')
        );

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testInjectsAuthenticatedUserWhenRouteRequiresAuth(): void
    {
        DispatcherFixtureController::$user = null;

        $token = (new Jwt(self::SECRET))->encode(['sub' => '7', 'email' => 'ana@example.com', 'role' => 'admin']);
        $route = new Route('/me', DispatcherFixtureController::class, 'me', auth: true);
        $request = new Request('GET', '/me', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        (new Dispatcher(new Validator(), $this->authMiddleware()))->dispatch(new RouteMatch($route, []), $request);

        $this->assertInstanceOf(AuthenticatedUser::class, DispatcherFixtureController::$user);
        $this->assertSame(7, DispatcherFixtureController::$user->id);
    }

    public function testThrowsWhenAuthenticatedRoleIsNotAllowed(): void
    {
        $token = (new Jwt(self::SECRET))->encode(['sub' => '7', 'email' => 'ana@example.com', 'role' => 'user']);
        $route = new Route('/admin/users', DispatcherFixtureController::class, 'me', null, null, true, ['moderador', 'admin']);
        $request = new Request('GET', '/admin/users', '127.0.0.1', [], ['Authorization' => 'Bearer ' . $token]);

        $this->expectException(ForbiddenException::class);

        (new Dispatcher(new Validator(), $this->authMiddleware()))->dispatch(new RouteMatch($route, []), $request);
    }

    public function testThrowsWhenTokenIsMissingOnProtectedRoute(): void
    {
        $route = new Route('/me', DispatcherFixtureController::class, 'me', auth: true);

        $this->expectException(UnauthorizedException::class);

        (new Dispatcher(new Validator(), $this->authMiddleware()))->dispatch(
            new RouteMatch($route, []),
            new Request('GET', '/me', '127.0.0.1')
        );
    }

    public function testIgnoresAuthMiddlewareWhenRouteIsPublic(): void
    {
        $route = new Route('/ping', DispatcherFixtureController::class, 'ping');

        $response = (new Dispatcher(new Validator(), $this->authMiddleware()))->dispatch(
            new RouteMatch($route, []),
            new Request('GET', '/ping', '127.0.0.1')
        );

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testInjectsRequestBeforeDtoAndRouteParameters(): void
    {
        DispatcherFixtureController::$request = null;
        DispatcherFixtureController::$received = null;
        DispatcherFixtureController::$id = null;

        $route = new Route(
            '/admin/mangas/{id}',
            DispatcherFixtureController::class,
            'upload',
            null,
            DispatcherFixtureRequest::class,
            false,
            [],
            true
        );
        $request = new Request('POST', '/admin/mangas/7', '127.0.0.1', ['name' => 'Ana']);

        (new Dispatcher(new Validator()))->dispatch(new RouteMatch($route, ['id' => '7']), $request);

        $this->assertSame($request, DispatcherFixtureController::$request);
        $this->assertInstanceOf(DispatcherFixtureRequest::class, DispatcherFixtureController::$received);
        $this->assertSame('Ana', DispatcherFixtureController::$received->name);
        $this->assertSame('7', DispatcherFixtureController::$id);
    }
}

final class DispatcherFixtureController
{
    public static ?DispatcherFixtureRequest $received = null;
    public static ?string $id = null;
    public static ?AuthenticatedUser $user = null;
    public static ?Request $request = null;

    public function store(DispatcherFixtureRequest $request, string $id): Response
    {
        self::$received = $request;
        self::$id = $id;

        return Response::json(null, 201, 'created');
    }

    public function upload(Request $request, DispatcherFixtureRequest $payload, string $id): Response
    {
        self::$request = $request;
        self::$received = $payload;
        self::$id = $id;

        return Response::json(null, 201, 'uploaded');
    }

    public function ping(): Response
    {
        return Response::json(['pong' => true]);
    }

    public function me(AuthenticatedUser $user): Response
    {
        self::$user = $user;

        return Response::json($user->toArray());
    }
}

final class DispatcherFixtureRequest
{
    #[Required]
    public string $name = '';
}
