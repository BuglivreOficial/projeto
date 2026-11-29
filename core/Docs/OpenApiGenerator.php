<?php
namespace Core\Docs;

use Core\Attributes\Email;
use Core\Attributes\In;
use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;
use Core\Http\RouteCollection;
use Core\Validation\Rule;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Builds an OpenAPI 3.0 document from the routes registered in the RouteCollection,
 * reading the #[Validate] DTOs to describe request bodies and the #[Auth]/#[RateLimit]
 * metadata to describe the possible responses.
 */
final class OpenApiGenerator
{
    private const CONTROLLERS_PREFIX = 'App\\Controllers\\';
    private const PLACEHOLDER_PATTERN = '#\{(\w+)\}#';
    private const SUCCESS_SCHEMA = 'SuccessEnvelope';
    private const ERROR_SCHEMA = 'ErrorEnvelope';

    /**
     * @param string $title API title
     * @param string $version API version
     * @param string $description API description
     * @param string $serverUrl Base URL prepended to every path
     */
    public function __construct(
        private string $title,
        private string $version,
        private string $description = '',
        private string $serverUrl = '/'
    ) {}

    /**
     * @param RouteCollection $routes Registered routes
     * @param list<string> $excludeControllers Controllers whose routes are omitted, e.g. the docs controller itself
     * @return array OpenAPI 3.0 document
     */
    public function generate(RouteCollection $routes, array $excludeControllers = []): array
    {
        $paths = [];
        $tags = [];
        $schemas = $this->envelopeSchemas();
        $hasAuth = false;

        foreach ($routes->toArray() as $method => $methodRoutes) {
            foreach ($methodRoutes as $path => $route) {
                if (in_array($route['controller'], $excludeControllers, true)) {
                    continue;
                }

                $paths[$path][strtolower($method)] = $this->operation($method, $path, $route, $schemas, $hasAuth);
                $tags[$this->tag($route['controller'])] = true;
            }
        }

        ksort($paths);

        $components = ['schemas' => $schemas];

        if ($hasAuth) {
            $components['securitySchemes'] = [
                'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT'],
            ];
        }

        return [
            'openapi' => '3.0.3',
            'info' => array_filter([
                'title' => $this->title,
                'version' => $this->version,
                'description' => $this->description,
            ], static fn (string $value): bool => $value !== ''),
            'servers' => [['url' => $this->serverUrl]],
            'tags' => array_map(static fn (string $name): array => ['name' => $name], array_keys($tags)),
            'paths' => $paths,
            'components' => $components,
        ];
    }

    /**
     * @param array $route Cached route values
     * @param array $schemas Component schemas, filled with the request DTO when present
     */
    private function operation(string $method, string $path, array $route, array &$schemas, bool &$hasAuth): array
    {
        $operation = [
            'tags' => [$this->tag($route['controller'])],
            'operationId' => $this->className($route['controller']) . '_' . $route['action'] . '_' . strtolower($method),
            'summary' => ucfirst($route['action']),
            'parameters' => $this->pathParameters($path),
        ];

        if ($route['validation'] !== null) {
            $name = $this->className($route['validation']);
            $schemas[$name] = $this->schemaFor($route['validation']);

            $operation['requestBody'] = [
                'required' => true,
                'content' => [
                    'application/json' => ['schema' => ['$ref' => '#/components/schemas/' . $name]],
                ],
            ];
        }

        $operation['responses'] = $this->responses($route);

        if ($route['auth']) {
            $hasAuth = true;
            $operation['security'] = [['bearerAuth' => []]];
        }

        return array_filter($operation, static fn (mixed $value): bool => $value !== []);
    }

    /**
     * @param array $route Cached route values
     */
    private function responses(array $route): array
    {
        $responses = [
            '200' => $this->jsonResponse('Successful response', self::SUCCESS_SCHEMA),
        ];

        if ($route['validation'] !== null) {
            $responses['422'] = $this->jsonResponse('Validation failed', self::ERROR_SCHEMA);
        }

        if ($route['auth']) {
            $responses['401'] = $this->jsonResponse('Unauthenticated', self::ERROR_SCHEMA);
        }

        if (($route['roles'] ?? []) !== []) {
            $responses['403'] = $this->jsonResponse('Forbidden', self::ERROR_SCHEMA);
        }

        if ($route['rateLimit'] !== null) {
            $responses['429'] = $this->jsonResponse('Too many requests', self::ERROR_SCHEMA);
        }

        return $responses;
    }

    private function jsonResponse(string $description, string $schema): array
    {
        return [
            'description' => $description,
            'content' => [
                'application/json' => ['schema' => ['$ref' => '#/components/schemas/' . $schema]],
            ],
        ];
    }

    /**
     * @param string $path Route template, e.g. /users/{id}
     * @return list<array> Path parameters extracted from the placeholders
     */
    private function pathParameters(string $path): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $path, $matches);

        return array_map(
            static fn (string $name): array => [
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ],
            $matches[1]
        );
    }

    /**
     * Build the object schema of a validation DTO from its typed properties and rule attributes.
     */
    private function schemaFor(string $dto): array
    {
        $properties = [];
        $required = [];

        foreach ((new ReflectionClass($dto))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $attributes = $this->rulesOf($property);
            $properties[$property->getName()] = $this->propertySchema($property, $attributes);

            if (isset($attributes[Required::class])) {
                $required[] = $property->getName();
            }
        }

        $schema = ['type' => 'object', 'properties' => $properties];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @param array<string, Rule> $attributes Rule attributes indexed by class name
     */
    private function propertySchema(ReflectionProperty $property, array $attributes): array
    {
        $schema = ['type' => $this->typeOf($property)];

        if (isset($attributes[Email::class])) {
            $schema['format'] = 'email';
        }

        if (isset($attributes[Length::class])) {
            /** @var Length $length */
            $length = $attributes[Length::class];

            if ($length->min > 0) {
                $schema['minLength'] = $length->min;
            }

            if ($length->max !== null) {
                $schema['maxLength'] = $length->max;
            }
        }

        if (isset($attributes[Regex::class])) {
            /** @var Regex $regex */
            $schema['pattern'] = $attributes[Regex::class]->pattern;
        }

        if (isset($attributes[In::class])) {
            /** @var In $in */
            $schema['enum'] = $attributes[In::class]->values;
        }

        $description = $this->firstLine($property->getDocComment());

        if ($description !== null) {
            $schema['description'] = $description;
        }

        return $schema;
    }

    /**
     * @return array<string, Rule> Rule attributes indexed by class name
     */
    private function rulesOf(ReflectionProperty $property): array
    {
        $rules = [];

        foreach ($property->getAttributes() as $attribute) {
            if (is_subclass_of($attribute->getName(), Rule::class)) {
                $rules[$attribute->getName()] = $attribute->newInstance();
            }
        }

        return $rules;
    }

    private function typeOf(ReflectionProperty $property): string
    {
        $type = $property->getType();

        if (!$type instanceof ReflectionNamedType) {
            return 'string';
        }

        return match ($type->getName()) {
            'int' => 'integer',
            'float' => 'number',
            'bool' => 'boolean',
            'array' => 'array',
            default => 'string',
        };
    }

    /**
     * @return array<string, array> The success and error envelope schemas
     */
    private function envelopeSchemas(): array
    {
        $envelope = static fn (bool $success): array => [
            'type' => 'object',
            'properties' => [
                'success' => ['type' => 'boolean', 'example' => $success],
                'message' => ['type' => 'string', 'nullable' => true],
                'data' => ['nullable' => true],
                'errors' => ['type' => 'object', 'nullable' => true],
            ],
        ];

        return [
            self::SUCCESS_SCHEMA => $envelope(true),
            self::ERROR_SCHEMA => $envelope(false),
        ];
    }

    /**
     * Derive the group name from the controller namespace: App\Controllers\Auth\AuthController => Auth.
     */
    private function tag(string $controller): string
    {
        $relative = str_starts_with($controller, self::CONTROLLERS_PREFIX)
            ? substr($controller, strlen(self::CONTROLLERS_PREFIX))
            : $controller;

        $segments = explode('\\', $relative);

        return count($segments) > 1 ? $segments[0] : $this->className($segments[0]);
    }

    /**
     * Short class name without the namespace, e.g. App\Controllers\Auth\AuthController => AuthController.
     */
    private function className(string $class): string
    {
        $segments = explode('\\', $class);

        return end($segments);
    }

    /**
     * @param string|false $comment Doc comment of a property
     * @return string|null First non-empty description line, or null when there is none
     */
    private function firstLine(string|false $comment): ?string
    {
        if ($comment === false) {
            return null;
        }

        foreach (preg_split('/\R/', $comment) ?: [] as $line) {
            $text = trim($line, " \t*/");

            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }
}
