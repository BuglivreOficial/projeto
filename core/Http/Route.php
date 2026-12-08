<?php
namespace Core\Http;

final class Route
{
    public readonly string $path;

    /**
     * @param string $path Route template, e.g. /users/{id}
     * @param string $controller Controller class name
     * @param string $action Controller method name
     * @param array|null $rateLimit Rate limit values ([maxAttempts, window]) or null when unlimited
     * @param string|null $validation DTO class whose attributes validate the request body, or null when not validated
     * @param bool $auth Whether the route requires a valid bearer token
     * @param string[] $roles Roles allowed to reach the route; empty means any authenticated user
     * @param bool $request Whether the action expects the incoming Request as its first argument
     * @param int|null $cacheTtl Seconds the JSON response may be cached in Redis, or null when the route is not cached
     * @param bool $invalidatesCache Whether a successful request to this route drops the cached catalog responses
     */
    public function __construct(
        string $path,
        public readonly string $controller,
        public readonly string $action,
        public readonly ?array $rateLimit = null,
        public readonly ?string $validation = null,
        public readonly bool $auth = false,
        public readonly array $roles = [],
        public readonly bool $request = false,
        public readonly ?int $cacheTtl = null,
        public readonly bool $invalidatesCache = false
    ) {
        $this->path = '/' . trim($path, '/');
    }

    /**
     * Match a concrete path against this template.
     * @param string $path Request path
     * @return array|null Values indexed by parameter name, or null when the path does not match
     */
    public function match(string $path): ?array
    {
        if (!str_contains($this->path, '{')) {
            return null;
        }

        $names = [];
        $pattern = '';
        $offset = 0;

        preg_match_all('#\{(\w+)\}#', $this->path, $placeholders, PREG_OFFSET_CAPTURE);

        foreach ($placeholders[0] as $index => [$placeholder, $position]) {
            $pattern .= preg_quote(substr($this->path, $offset, $position - $offset), '#');
            $pattern .= '([^/]+)';
            $names[] = $placeholders[1][$index][0];
            $offset = $position + strlen($placeholder);
        }

        $pattern .= preg_quote(substr($this->path, $offset), '#');

        if (!preg_match('#^' . $pattern . '$#', $path, $values)) {
            return null;
        }

        array_shift($values);

        return array_combine($names, $values);
    }

    /**
     * @return array Plain values stored in the route cache
     */
    public function toArray(): array
    {
        return [
            'controller' => $this->controller,
            'action' => $this->action,
            'rateLimit' => $this->rateLimit,
            'validation' => $this->validation,
            'auth' => $this->auth,
            'roles' => $this->roles,
            'request' => $this->request,
            'cacheTtl' => $this->cacheTtl,
            'invalidatesCache' => $this->invalidatesCache,
        ];
    }

    /**
     * @param string $path Route template
     * @param array $data Values produced by toArray()
     */
    public static function fromArray(string $path, array $data): self
    {
        return new self(
            $path,
            $data['controller'],
            $data['action'],
            $data['rateLimit'],
            $data['validation'] ?? null,
            (bool) ($data['auth'] ?? false),
            $data['roles'] ?? [],
            (bool) ($data['request'] ?? false),
            $data['cacheTtl'] ?? null,
            (bool) ($data['invalidatesCache'] ?? false)
        );
    }
}
