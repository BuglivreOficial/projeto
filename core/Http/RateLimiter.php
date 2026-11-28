<?php
namespace Core\Http;

use Predis\Client;

final class RateLimiter
{
    /**
     * Incrementa o contador e define o TTL na primeira requisição da janela,
     * devolvendo em uma única ida ao servidor o total atual e o tempo restante.
     */
    private const SCRIPT = <<<'LUA'
local current = redis.call('INCR', KEYS[1])
if current == 1 then
    redis.call('EXPIRE', KEYS[1], ARGV[1])
end
return {current, redis.call('TTL', KEYS[1])}
LUA;

    public function __construct(private Client $client) {}

    /**
     * Registra um acesso para a chave informada e verifica se ainda está dentro do limite.
     * A janela é fixa: começa no primeiro acesso e expira após $window segundos.
     * @param string $key Identificador do bucket (ex.: IP do cliente + método + path)
     * @param int $maxAttempts Máximo de acessos permitidos dentro da janela
     * @param int $window Duração da janela em segundos
     * @return array{allowed: bool, remaining: int, retryAfter: int}
     */
    public function attempt(string $key, int $maxAttempts, int $window): array
    {
        [$count, $retryAfter] = $this->client->eval(self::SCRIPT, 1, 'rate-limit:' . md5($key), $window);

        return [
            'allowed' => $count <= $maxAttempts,
            'remaining' => max(0, $maxAttempts - (int) $count),
            'retryAfter' => max(0, (int) $retryAfter),
        ];
    }
}
