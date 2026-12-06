<?php
namespace Core\Http;

use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use Predis\Client;
use Throwable;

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

    private LoggerInterface $logger;

    public function __construct(private Client $client, ?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new NullLogger();
    }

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
        try {
            [$count, $retryAfter] = $this->client->eval(self::SCRIPT, 1, 'rate-limit:' . md5($key), $window);
        } catch (Throwable $exception) {
            // The limiter must never take the API down: a Redis outage fails open instead of
            // surfacing a 500 on every rate limited route.
            $this->logger->error('Rate limiter backend is unavailable; failing open.', [
                'exception' => $exception,
            ]);

            return ['allowed' => true, 'remaining' => $maxAttempts, 'retryAfter' => 0];
        }

        return [
            'allowed' => $count <= $maxAttempts,
            'remaining' => max(0, $maxAttempts - (int) $count),
            'retryAfter' => max(0, (int) $retryAfter),
        ];
    }
}
