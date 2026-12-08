# AGENTS.md

Guia para agentes de IA (e pessoas) que trabalham neste repositório.

## Visão geral

API REST em **PHP 8.4 sem framework**, com roteamento baseado em **atributos**. A arquitetura é desacoplada: `Application` → `Router` → `Dispatcher`, com `ExceptionHandler` normalizando erros. Persistência em **MySQL**; rate limit em **Redis**.

## Ambiente

Windows + Apache + PHP 8.4 + MySQL 8.4 + Redis. Detalhes completos em [AMBIENTE.md](AMBIENTE.md).

- PHP: `C:\php`
- Projeto: `c:\projeto` — DocumentRoot é `c:\projeto\public`
- MySQL: serviço `MySQL84`, base `projeto` (credenciais no `.env`)
- `git` **não** está instalado nesta máquina

## Comandos

```powershell
composer install                     # instala dependências
composer dump-autoload               # após criar/mover classes
php vendor/bin/phpunit --no-coverage # roda a suíte de testes
php bin/console search:setup         # cria o índice de busca com suas configurações
php bin/console search:reindex       # reconstrói o índice de busca a partir do MySQL
php bin/console search:sync          # aplica as operações pendentes do outbox de busca
```

O cache de rotas (`cache/routes.php`) é gerado automaticamente e invalidado quando os controllers mudam (assinatura por caminho + mtime). Apague o arquivo para forçar o rebuild. A pasta `cache/` é ignorada pelo Git.

## Estrutura

| Caminho | Papel |
|---|---|
| `public/index.php` | Front controller (front controller único) |
| `core/` | Infraestrutura (namespace `Core\`) |
| `core/Attributes/` | Atributos: `Router`, `RateLimit`, `Validate`, `Auth` e regras de validação |
| `core/Http/` | `Router`, `Dispatcher`, `Request` (com os arquivos enviados), `UploadedFile`, `Response` e cache de resposta |
| `core/RateLimit/` | Rate limit: `RateLimitMiddleware`, os storages (`RedisRateLimiter`/`ApcuRateLimiter`/`InMemoryRateLimiter`), `FallbackRateLimiter`, `RateLimiterFactory`, identificação do cliente (`ClientIdentifier`), resolução de plano (`RolePlanResolver`/`VipPlanResolver`), `BackoffPolicy` e as métricas |
| `core/Validation/` | `Rule` (interface) e `Validator` |
| `core/Docs/` | `OpenApiGenerator` — monta o documento OpenAPI a partir das rotas |
| `core/Database/` | Conexão PDO (`Database::connection()`) |
| `core/Security/` | `Jwt` (assina/valida tokens via firebase/php-jwt), `AuthMiddleware`, `AuthenticatedUser`, `TokenBlacklist` (revogação no Redis) e `TokenVersionStore`/`TokenVersionGuard` (revogação em massa por versão de token) |
| `core/Mail/` | `Mailer` (interface) e `SmtpMailer` (PHPMailer) para e-mails transacionais |
| `core/Search/` | `SearchEngine` (interface), `MeilisearchEngine` (backend REST via cURL) e `SearchEngineFactory` (monta o motor a partir de `config/search.php`) |
| `core/Log/` | `LoggerInterface` (estilo PSR-3), `AbstractLogger`, `Logger`, `NullLogger` e os handlers `FileHandler`/`RedisHandler` |
| `core/Storage/` | `FileStorage` — armazena uploads (imagens) localmente com nome aleatório e prefixo público; `CbzExtractor` — extrai de um `.cbz` (ZIP) apenas as imagens enumeradas, ordenadas pelo número |
| `core/Exceptions/` | `HttpException` e derivadas |
| `core/Support/` | Utilitários (`Str::slug()` — geração de slug usada por categorias, tipos e autores; `Pagination` — lê `page`/`per_page` da query e monta os metadados das listagens) |
| `app/Controllers/` | Controllers da aplicação (namespace `App\Controllers\`) |
| `app/Requests/` | DTOs de entrada com as regras de validação (namespace `App\Requests\`) |
| `app/Models/` | Entidades (namespace `App\Models\`) |
| `app/Repositories/` | Persistência em MySQL (namespace `App\Repositories\`) |
| `app/Services/` | Serviços de aplicação (`EmailVerifier` — emite e envia o token de confirmação de e-mail) |
| `app/Search/` | `MangaIndexer` — monta os documentos e sincroniza o índice de busca |
| `bin/console` | CLI de manutenção (comandos de busca) |
| `database/migrations/` | Schema SQL versionado |
| `config/` | Configurações (`app`, `redis`, `database`, `mail`, `docs`, `upload`, `logging`, `search`, `rate_limit`) |
| `tests/` | Testes PHPUnit (namespace `Tests\`) |

## Ciclo de uma requisição

1. `public/index.php` → autoload do Composer + `Application::run()`
2. `Application` carrega o `.env` (phpdotenv) e as configs, monta `Router` e `ExceptionHandler`
3. `Router::handle()` faz o match e chama o `Dispatcher` com o `Request`
4. `Dispatcher` aplica o `#[Auth]` (valida o token e injeta `AuthenticatedUser`), em seguida o rate limit (depois do `#[Auth]`, para poder identificar o portador/plano), valida o body quando a rota declara `#[Validate]` (`Validator::validated()` lança `ValidationException` em caso de erro) e injeta o DTO; quando a action declara `Core\Http\Request` como primeiro parâmetro, o `Request` também é injetado. A ordem dos argumentos é `Request` → `AuthenticatedUser` → DTO → placeholders da rota
5. `Response::send()` imprime o envelope JSON; qualquer exceção passa pelo `ExceptionHandler`

## Convenções

- **Autoload PSR-4**: `Core\` → `core/`, `App\` → `app/`, `Tests\` → `tests/`.
- Uma classe por arquivo. O projeto **não** usa `declare(strict_types=1)`.
- **Idioma**: código, comentários e PHPDoc em **inglês**; documentação do repositório (este arquivo e `AMBIENTE.md`) em **português**.
- Classes de infraestrutura em `core/` são `final`, exceto as feitas para herança (`HttpException`, `Response`).
- `readonly` para dependências e valores imutáveis (ver `Route`, `Request`, `RouteMatch`).
- Atributos ficam em `core/Attributes/`, sempre com alvo explícito em `#[Attribute(...)]`.
- Controllers devem ser instanciáveis **sem argumentos** (o `Dispatcher` usa `new $route->controller()`).

## Envelope de resposta (obrigatório)

Toda resposta usa o mesmo formato:

```json
{ "success": true, "message": null, "data": {}, "errors": null }
```

Use `Response::json()` para sucesso e `Response::error()` para erro. **Nunca** monte JSON manualmente nem fuja do envelope.

A única exceção são as rotas de documentação (`/docs` e `/docs/openapi.json`), que usam `Response::html()` e `Response::raw()` para servir HTML e o documento OpenAPI cru — nenhum endpoint da API pode usar esses helpers.

## Documentação (Swagger / OpenAPI)

A documentação é gerada a partir das próprias rotas e exposta em `/docs`:

| Rota | Descrição |
|---|---|
| `GET /docs` | Página do Swagger UI (assets do `swagger-ui-dist` via CDN) |
| `GET /docs/openapi.json` | Documento OpenAPI 3.0 gerado em runtime |

- `Core\Docs\OpenApiGenerator` percorre a `RouteCollection`, usando os atributos já processados: deriva `tags`/`operationId` do controller, `parameters` dos placeholders `{nome}`, `requestBody` (schema do DTO) do `#[Validate]`, `security` do `#[Auth]` e as respostas `401`/`422`/`429` de `#[Auth]`/`#[Validate]`/`#[RateLimit]`.
- O schema do DTO é lido por Reflection das propriedades públicas: tipo do PHP, `minLength`/`maxLength` de `#[Length]`, `format: email` de `#[Email]`, `pattern` de `#[Regex]`, `enum` de `#[In]` e `required` dos campos `#[Required]`; a primeira linha do PHPDoc vira `description`.
- Toda resposta documentada referencia os schemas de envelope `SuccessEnvelope`/`ErrorEnvelope`; `bearerAuth` é declarado quando alguma rota exige token.
- `App\Controllers\DocsController` é o único consumidor; ele resolve a `RouteCollection` pelo `RouteLoader` (reutilizando o cache de rotas) e exclui a si mesmo do documento.
- Título, versão e descrição vêm de `config/docs.php` (`DOCS_TITLE`, `DOCS_VERSION`, `DOCS_DESCRIPTION`).

## Erros

Lance exceções que estendem `HttpException` — elas carregam `status`, `errors` e `headers`, e o `ExceptionHandler` as converte no envelope. Em erros inesperados (500), a mensagem só é exposta quando `APP_DEBUG=true`.

## Roteamento

Declare `#[Router(path, methods)]` em um método público do controller e, opcionalmente, `#[RateLimit(maxAttempts, window)]` no método ou na classe. Para validar o corpo da requisição, adicione `#[Validate(Dto::class)]` — o DTO validado é injetado como primeiro argumento da action.

```php
namespace App\Controllers;

use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Http\Response;

final class UserController
{
    #[Router('/users/{id}', methods: ['GET'])]
    #[RateLimit(maxAttempts: 30, window: 60)]
    public function show(string $id): Response
    {
        return Response::json(['id' => $id]);
    }
}
```

- Subpastas de `app/Controllers` viram subnamespaces (ex.: `Auth/AuthController.php` → `App\Controllers\Auth\AuthController`).
- Placeholders `{nome}` são passados **posicionalmente** para a action.
- O match exato tem prioridade sobre templates dinâmicos.
- Quando a action declara `Core\Http\Request` como **primeiro** parâmetro, o `Request` recebido é injetado antes do DTO e dos placeholders (usado por rotas com upload). O `RouteLoader` detecta isso por Reflection e grava a flag `request` no cache; o `Dispatcher` a interpreta em runtime.

## Validação

Atributos que implementam `Core\Validation\Rule`, declarados nas propriedades públicas de um DTO:

| Atributo | Uso |
|---|---|
| `#[Required]` | Campo obrigatório (rejeita também `''` e `[]`) |
| `#[Email]` | E-mail válido (`FILTER_VALIDATE_EMAIL`) |
| `#[Length(min, max)]` | Tamanho entre `min` e `max` (`max` opcional) |
| `#[Regex(pattern)]` | Casa com o padrão PCRE informado |
| `#[In([...])]` | Valor deve estar na lista |
| `#[IsArray]` | Valor deve ser um array (ex.: `categories[]`) |

Todos aceitam `message:` para sobrescrever a mensagem padrão. Regras que não sejam `Required` são ignoradas quando o campo está ausente/vazio.

```php
namespace App\Requests;

use Core\Attributes\Email;
use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;

final class RegisterRequest
{
    #[Required] #[Length(1, 120)] public string $name = '';
    #[Required] #[Length(3, 30)] #[Regex('/^[a-zA-Z0-9_.-]+$/')] public string $username = '';
    #[Required] #[Email] public string $email = '';
    #[Required] #[Length(8)] public string $password = '';
}
```

O fluxo HTTP lê o body em `Request` (JSON quando `Content-Type: application/json`, senão os campos de formulário) e valida antes da action quando a rota declara `#[Validate]`:

```php
#[Router('/register', methods: ['POST'])]
#[Validate(RegisterRequest::class)]
public function register(RegisterRequest $request): Response
{
    return Response::json(null, 201, 'User registered.');
}
```

Uso direto do `Validator`:

```php
$validator = new Validator();

$errors = $validator->validate($input, RegisterRequest::class);         // [] quando válido
$validator->validateOrFail($input, RegisterRequest::class);             // lança ValidationException (422)
$dto = $validator->validated($input, RegisterRequest::class);           // valida e devolve o DTO populado
```

`ValidationException` já preenche `errors` do envelope, com uma lista de mensagens por campo. As regras e os nomes das propriedades de cada DTO são lidos por Reflection uma vez e memoizados por processo.

## Rate limit

O rate limit é aplicado pelo `Dispatcher` **depois do `#[Auth]`** (para poder identificar o portador e o plano) e antes do cache de resposta — assim uma resposta cacheada nunca é servida além do limite. Rotas públicas caem na identidade por IP. Implementação em `core/RateLimit/`, configurada por `config/rate_limit.php` e pelas variáveis `RATE_LIMIT_*`.

**Algoritmo — Sliding Window Counter.** Cada janela guarda dois contadores (a janela atual e a anterior) e estima o consumo ponderando a janela anterior pelo tempo já decorrido: `estimativa = floor(anterior * ((janela - decorrido) / janela)) + atual`. Isso remove a rajada na virada da janela típica do *fixed window* sem o custo de memória do *sliding log*. Toda a decisão roda **atomicamente em um único script Lua** no Redis (um round-trip); no APCu, por um spin lock via `apcu_add`.

**Storages.** `RateLimiterInterface` (`consume(key, rule, now, backoff): RateLimitResult`, `reset(key)`, `isAvailable()`).

| Storage | Papel |
|---|---|
| `RedisRateLimiter` | **Padrão**. Script Lua único (`INCR`/`EXPIRE`/ponderação) — atômico e 1 round-trip, com conexão persistente via `REDIS_URL?persistent=1`. |
| `ApcuRateLimiter` | **Fallback** in-host (spin lock com `apcu_add`). Só habilita se as funções `apcu_*` existirem. |
| `InMemoryRateLimiter` | Store em memória por processo, **usado nos testes** (o `tests\Support\FakeRedis` não implementa `eval`). |
| `FallbackRateLimiter` | Decorator: usa o primário e, quando ele está indisponível, cai no secundário; sem nenhum, decide pelo `fail_open`. |

Não há fallback em banco. `driver`/`fallback` são configuráveis (`redis`/`apcu`/`memory`/`''`).

**Identificação do cliente** (`ClientIdentifier`), em ordem de prioridade: **usuário autenticado** (id) → **API key** (header `RATE_LIMIT_API_KEY_HEADER`, padrão `X-Api-Key`) → **IP** (`Request::ip`, já resolvido a partir de `X-Forwarded-For` **apenas para proxies confiáveis**).

**Limites.** `#[RateLimit]` aceita múltiplas janelas simultâneas e override por plano; a requisição é barrada assim que **qualquer** janela estoura.

```php
#[Router('/login', methods: ['POST'])]
#[RateLimit(maxAttempts: 5, window: 60, bruteForce: true)]
public function login(LoginRequest $request): Response { /* ... */ }

#[Router('/mangas', methods: ['GET'])]
#[RateLimit(maxAttempts: 60, window: 60, windows: [['max' => 1000, 'window' => 3600]])]
public function index(): Response { /* ... */ }
```

| Parâmetro | Efeito |
|---|---|
| `maxAttempts` | Tentativas permitidas na janela (padrão `60`). |
| `window` | Duração da janela em segundos (padrão `60`). |
| `windows` | Janelas extras simultâneas (`[['max' => …, 'window' => …]]`), p.ex. 10/segundo **e** 1000/hora. |
| `plans` | Override por plano (`['pro' => 300]`); o valor do plano casado **sobrescreve** o limite da rota. |
| `bruteForce` | Adiciona contadores anti-brute-force por IP e por conta (ver abaixo). |

**Planos.** O plano vem do papel do token — `user` ⇒ **free**, `vip` ⇒ **pro**, `admin`/`moderador` ⇒ **admin**; visitantes são `guest`. `RolePlanResolver` resolve por papel e `VipPlanResolver` (encadeado) distingue o VIP real de um `user` comum. O override pode vir do `plans` da rota (tem prioridade) ou do `plans` da config; **o limite do plano sobrescreve o da rota**.

**Brute force** (`bruteForce: true`, config `brute_force`). Adiciona dois contadores (padrão `max` 10 / `window` 300s), **namespaceados por rota** para um bloqueio em `/login` não vazar para `/register`: um por **IP** (um atacante não pulveriza contas a partir de um IP) e um por **conta** (o primeiro campo presente entre `identifier`/`email`/`username`), cujo bucket é **compartilhado entre todos os IPs** que atacam aquela conta.

**Bloqueio progressivo (backoff).** Quando `backoff.enabled`, a N-ésima violação consecutiva bloqueia o cliente por `steps[N-1]` segundos (o último passo se repete), controlado por `BackoffPolicy`.

**Whitelist / blacklist.** `ip_whitelist`/`key_whitelist` pulam o limite; `ip_blacklist`/`key_blacklist` são sempre rejeitados (`429`).

**Resposta.** Em sucesso, os headers são ecoados na resposta; em `429`, `TooManyRequestsException` lança com JSON do envelope + `Retry-After` e o par de headers de cota:

- `Retry-After` — segundos até poder tentar de novo (reset da janela ou fim do backoff);
- `X-RateLimit-Limit` / `X-RateLimit-Remaining` / `X-RateLimit-Reset` e os equivalentes IETF `RateLimit-Limit` / `RateLimit-Remaining` / `RateLimit-Reset`.

**Fail-open.** Quando nenhum store responde, `fail_open` decide se a requisição é permitida (padrão `true`); a indisponibilidade é logada como `warning`.

**Observabilidade.** Bloqueios são logados em PSR-3 (`warning`, com chave/regra/rota/IP/identidade/`retry_after`). Com `metrics: true`, `RedisRateLimitMetrics` soma os bloqueios num total global e num total por rota.

**Configuração** (`config/rate_limit.php`, variáveis `RATE_LIMIT_*`): `ENABLED`, `DRIVER` (`redis`), `FALLBACK` (`apcu`), `FAIL_OPEN`, `PREFIX`, `API_KEY_HEADER`, as whitelists/blacklists, `BRUTE_FORCE_MAX`/`BRUTE_FORCE_WINDOW`, `BACKOFF_ENABLED`/`BACKOFF_STEPS`/`BACKOFF_TTL`, `METRICS`. O wiring fica em `Core\Application::run()` via `RateLimiterFactory` (monta o limiter, o middleware, o resolvedor de plano e as métricas). **Apague `cache/routes.php` após o deploy** para que os atributos `#[RateLimit]` expandidos passem a valer em produção.

- Testes em `tests/RateLimit/` (`SlidingWindowRateLimiterTest`, `FallbackRateLimiterTest`, `RateLimitMiddlewareTest`) cobrem limites exatos, virada de janela, reset, backoff, concorrência, headers, `429` e brute force por conta/IP.

## Autenticação

Endpoints em `App\Controllers\Auth\AuthController`:

| Rota | Descrição |
|---|---|
| `POST /register` | Valida o corpo, garante e-mail/username únicos, grava a senha com `password_hash()` e devolve `201` com o usuário, um token de acesso e um `refresh_token`. Dispara o e-mail de confirmação (`EmailVerifier::send`). Conflito responde `409`. O `role` **não** vem do cliente — o cadastro sempre cria usuário com papel `user`; papéis privilegiados são concedidos fora do fluxo público. |
| `POST /login` | Recebe `identifier` (e-mail **ou** username) + `password`, busca o usuário pela coluna correspondente (`@` presente ⇒ e-mail, senão username), confere com `password_verify()` e devolve `200` com o usuário, um token de acesso e um `refresh_token`. Credenciais inválidas respondem `401`. |
| `POST /auth/refresh` | Público. Recebe `refresh_token` (`RefreshTokenRequest`), troca-o por um novo par de tokens e **rotaciona** o refresh token (o apresentado é consumido). Token desconhecido responde `401`; conta banida responde `403`. |
| `GET /me` | Rota protegida (`#[Auth]`) que valida o token apresentado e devolve `200` com a identidade do portador (`id`, `email`, `role`). Sem token válido responde `401`. |
| `POST /logout` | Rota protegida (`#[Auth]`) que revoga o token apresentado e apaga os refresh tokens do usuário, respondendo `200`. |

- Senhas **nunca** são armazenadas em texto puro — a coluna é `password_hash` (bcrypt) e o hash não aparece nas respostas (`User::toArray()`).
- O token de acesso é um **JWT HS256** assinado por `Core\Security\Jwt`, com os claims `sub` (id), `email`, `role` e `ver` (versão do token), além de `iat`/`exp`.
- A resposta de `register`/`login`/`auth/refresh` traz `{ user, token, refresh_token }` (ver **Refresh token**).
- Configuração via `.env`: `JWT_SECRET` (mínimo de 32 bytes para HS256) e `JWT_TTL` (segundos).
- Persistência em `App\Repositories\UserRepository` sobre `PDO` (`Core\Database\Database::connection()`). O controller recebe as dependências por parâmetro opcional, mantendo-se instanciável sem argumentos.

### Protegendo rotas (`#[Auth]`)

Marque um método (ou a classe inteira) com `#[Auth]` para exigir um token válido. O `Dispatcher` chama `Core\Security\AuthMiddleware::authenticate()`, que lê o header `Authorization: Bearer <token>`, valida o JWT e injeta `Core\Security\AuthenticatedUser` como **primeiro** argumento da action. Sem token válido, responde `401`.

```php
use Core\Attributes\Auth;
use Core\Security\AuthenticatedUser;

#[Router('/me', methods: ['GET'])]
#[Auth]
public function me(AuthenticatedUser $user): Response
{
    return Response::json($user->toArray());
}
```

- `AuthenticatedUser` expõe `id`, `email` e `role` (claims `sub`, `email`, `role` do token), além de `tokenId` (sha256 do token recebido) e `expiresAt` (claim `exp`).
- O `Request` carrega os headers e os expõe via `header(string $name): ?string` (case-insensitive).
- O middleware é conectado no `Application` (`new Dispatcher(new Validator(), new AuthMiddleware(Jwt::fromEnvironment(), new TokenBlacklist($redis)))`).

Para restringir por papel, informe `roles:` no atributo. O `AuthMiddleware` compara o claim `role` do token com a lista e responde `403` (`ForbiddenException`) quando o papel não está autorizado. Sem `roles` (lista vazia), qualquer usuário autenticado passa.

```php
#[Router('/admin/users', methods: ['GET'])]
#[Auth(roles: ['moderador', 'admin'])] // vazio ⇒ qualquer token válido
public function index(AuthenticatedUser $user): Response
{
    // ...
}
```

- O `RouteLoader` resolve `roles` no build do cache; um `#[Auth]` no método tem prioridade sobre o `#[Auth]` da classe.
- `Route::$roles` guarda os valores já processados; o `Dispatcher` os repassa para `AuthMiddleware::authenticate($request, $roles)`.
- O `OpenApiGenerator` adiciona a resposta `403` quando a rota declara `roles`.

### Logout

`POST /logout` exige `#[Auth]`. O `Core\Security\TokenBlacklist` grava `revoked-token:<tokenId>` no Redis com TTL até a expiração do token, e o `AuthMiddleware` rejeita tokens revogados com `401` — assim um JWT deixa de ser aceito antes do `exp` sem consultar o banco. O logout também apaga todos os **refresh tokens** do usuário (`RefreshTokenRepository::deleteByUser`).

### Refresh token

O access token (JWT) é de vida curta; o **refresh token** é um segredo opaco de vida longa (`REFRESH_TTL`, 30 dias) usado para emitir um novo par sem exigir credenciais.

- Só o `sha256` do token é persistido (`refresh_tokens`, migration `017_create_refresh_tokens_table.sql`); o valor em claro só existe na resposta.
- `AuthController::issueRefreshToken()` gera `bin2hex(random_bytes(32))`, guarda `hash('sha256', $token)` e a expiração (gravada/lida pelo PHP, no fuso da aplicação).
- `POST /auth/refresh` (`AuthController::refresh`) resolve o usuário pelo token, rejeita conta banida (`403`) e **rotaciona**: apaga o token apresentado (`deleteByHash`) e emite um novo par. Um refresh token é, portanto, de **uso único**.
- `App\Repositories\RefreshTokenRepository` expõe `create()`, `userIdForValidToken()`, `deleteByHash()` e `deleteByUser()`.

### Verificação de e-mail

O cadastro cria a conta com `email_verified_at = NULL` e envia um token de confirmação. Endpoints em `App\Controllers\Auth\EmailVerificationController`:

| Rota | Descrição |
|---|---|
| `POST /email/verify` | Público. Recebe `token` (`VerifyEmailRequest`), confirma o e-mail quando o token é válido e não expirado, consome os tokens do usuário e devolve o usuário atualizado. Token inválido/expirado responde `422`. Rate limit 10/60s. |
| `POST /email/resend` | Protegido (`#[Auth]`). Reenvia o e-mail de confirmação quando a conta ainda não foi verificada; se já estiver confirmada, responde `200` sem enviar. Rate limit 3/300s. |

- `App\Services\EmailVerifier` (injetado por parâmetro opcional, `fromConfig()` por padrão) emite o token (`TOKEN_TTL` de 24h), guarda apenas o `sha256` (`email_verifications`, migration `016_create_email_verifications_table.sql`) e envia o e-mail pelo `Mailer`. Ao regerar, substitui o token anterior (um ativo por usuário).
- A coluna `email_verified_at` (migration `015_add_email_verified_at_to_users.sql`) guarda o estado; `User::isEmailVerified()` lê a propriedade `emailVerifiedAt`. `UserRepository` expõe `markEmailVerified()` e `unverifyEmail()`.

### Revogação em massa (versão de token)

Como o JWT é stateless, mudar o papel de um usuário (ex.: rebaixar um `admin` para `user`) **não** invalida o token que ele já possui: o claim `role` continuaria concedendo acesso até o `exp`. Para fechar isso, cada usuário tem um contador `token_version` (coluna em `users`, migration `004_add_token_version_to_users.sql`), assinado no token como claim `ver`.

- `App\Repositories\UserRepository` implementa `Core\Security\TokenVersionStore` (`versionOf()`/`bump()`); o `bump()` executa `token_version = token_version + 1`.
- `Core\Security\TokenVersionGuard` valida o `ver` do token contra a versão atual, com a versão cacheada no Redis (`token-version:<id>`, TTL de 1 hora) para evitar um hit no banco a cada requisição. O `bump()` incrementa no banco e **apaga** a entrada do cache; a próxima requisição recarrega o valor novo.
- O `AuthMiddleware` recebe o guard como terceiro argumento opcional e responde `401` quando o `ver` do token não bate (`isCurrent()`); a checagem só ocorre quando o guard está conectado.
- O guard é disparado sempre que um token antigo deve parar de valer: **mudança de papel** e **troca de senha** (`AdminUserController::update` só quando o papel muda ou a senha é enviada), **ban**/**unban** (`AdminUserController`) e **reset de senha** (`PasswordResetController::reset`).
- Wiring em `Core\Application`: `new TokenVersionGuard($redis, new UserRepository(Database::connection()))` injetado no `AuthMiddleware`, ao lado do `TokenBlacklist`.

### Reset de senha

Endpoints públicos em `App\Controllers\Auth\PasswordResetController`:

| Rota | Descrição |
|---|---|
| `POST /password/forgot` | Valida o e-mail (`ForgotPasswordRequest`), gera um token aleatório, guarda apenas o `sha256` em `password_resets` (TTL de 1 hora) e envia o token por e-mail. Responde `200` **sempre** (mesmo para e-mail inexistente) para evitar enumeração de usuários. Rate limit 5/60s. |
| `POST /password/reset` | Valida `token` + `password` (`ResetPasswordRequest`), troca a senha com `password_hash()` quando o token é válido e não expirado e consome o token. Token inválido/expirado responde `422`. Rate limit 5/60s. |

- Persistência em `App\Repositories\PasswordResetRepository`; a troca de senha usa `UserRepository::updatePassword()` e incrementa a versão de token do usuário, revogando qualquer sessão já autenticada.
- O `expires_at` é sempre gravado e lido pelo PHP (`date()`/`strtotime()`), no mesmo fuso da aplicação — ao inserir tokens manualmente, **não** use `NOW()` do MySQL (fusos diferentes fazem o token nascer expirado).
- Envio pelo `Core\Mail\Mailer` (implementação `SmtpMailer` sobre PHPMailer), configurado em `config/mail.php` e pelas variáveis `MAIL_*` do `.env`.

### Migrations

Toda alteração de tabela deve virar um **novo arquivo versionado** em `database/migrations/` (prefixo numérico sequencial, ex.: `002_...sql`). Nunca edite um migration já aplicado — crie o próximo. O schema fica em `database/migrations/`; aplique os `.sql` no MySQL antes de subir a aplicação.

## Perfil (autoatendimento)

Endpoint protegido em `App\Controllers\Profile\ProfileController` (tag `Profile`).

| Rota | Descrição |
|---|---|
| `PUT /me` | Protegido (`#[Auth]`). Atualização parcial do **próprio** perfil via `UpdateProfileRequest` (`name`, `username`, `email`, `current_password`, `password`): campos ausentes ficam inalterados. `new` username/e-mail já usados por outra conta respondem `409`; sem `current_password` válido ao trocar a senha responde `422`. |

- O `role` **nunca** é editável aqui; papéis privilegiados só mudam pelos endpoints de administração.
- Trocar a senha exige `current_password` conferido com `password_verify()` e, em seguida, incrementa a **versão de token** (`TokenVersionGuard::bump`), revogando qualquer sessão já autenticada.
- Trocar o e-mail **desverifica** a conta (`UserRepository::unverifyEmail`) e dispara um novo e-mail de confirmação (`EmailVerifier::send`).
- O controller recebe `UserRepository`, `TokenVersionGuard` e `EmailVerifier` por parâmetros opcionais, mantendo-se instanciável sem argumentos.

## Assinatura VIP (PIX)

Endpoints em `App\Controllers\Billing\*` (tag `Billing`). A assinatura custa **R$ 2,99** (configurável) e é paga via **PIX avulso**: cada pagamento confirmado libera o **VIP por 30 dias**. A renovação é **manual** — não há cobrança recorrente nem Pix Automático.

| Rota | Descrição |
|---|---|
| `GET /vip` | Protegido (`#[Auth]`). Devolve a situação do portador: `is_vip`, `vip_expires_at`, `price` (`amount`/`currency`), `duration_days` e `available` (se o checkout está habilitado). |
| `POST /vip/checkout` | Protegido (`#[Auth]`). Cria a cobrança PIX no provedor, persiste a assinatura `pending` e responde `201` com o `qr_code`, `qr_code_png` (data URI base64 no Mercado Pago), `qr_code_svg` (nulo no Mercado Pago) e `qr_expires_at`. Rate limit 10/60s. |
| `GET /vip/subscriptions/{id}` | Protegido (`#[Auth]`). Devolve o **próprio** checkout (status e QR). Checkout inexistente ou de outro usuário responde `404`. |
| `POST /webhooks/mercadopago` | **Público**. Webhook do provedor: verifica a assinatura HMAC (`x-signature`) **quando ela vem**, resolve o status do pagamento pelo `data.id` e ativa o VIP quando ele está `approved`, respondendo `200`. Assinatura presente mas inválida responde `400`. |

- **Configuração** (`config/billing.php`, variáveis do `.env`): `BILLING_DRIVER` (`mercadopago` liga o gateway; qualquer outro valor deixa o checkout indisponível), `MERCADOPAGO_ACCESS_TOKEN`, `MERCADOPAGO_WEBHOOK_SECRET`, `VIP_PRICE_CENTS` (padrão `299` = R$ 2,99), `VIP_CURRENCY` (padrão `brl` — o PIX só aceita BRL) e `VIP_DURATION_DAYS` (padrão `30`). O preço/duração vivem nesse arquivo (fonte única).
- **Camada de billing** (`core/Billing/`): a interface `BillingGateway` (`createPixPayment()`, `findPayment()`, `isAvailable()`) tem a implementação `MercadoPagoGateway`, que usa o SDK oficial (`mercadopago/dx-php`) para criar um pagamento com `payment_method_id: 'pix'` (valor em reais, `date_of_expiration` de 24h e o e-mail do pagador em `payer.email`) e lê o QR de `point_of_interaction.transaction_data` (`qr_code` e `qr_code_base64`); `findPayment()` relê o pagamento por id para o webhook. O DTO `PixPayment` carrega `id`, `status`, `qrCode`/`qrCodePng`/`qrCodeSvg`, `expiresAt` e `instructionsUrl`. `BillingGatewayFactory::fromConfig()` devolve `null` quando `driver !== 'mercadopago'` ou sem `MERCADOPAGO_ACCESS_TOKEN` — nesse caso só o checkout fica indisponível (`503`), o resto da API segue funcionando.
- **Persistência**: `App\Models\VipSubscription` + `App\Repositories\VipSubscriptionRepository` sobre `vip_subscriptions` (migration `022_create_vip_subscriptions_table.sql`, ajustada por `024_switch_vip_provider_to_mercadopago.sql`; `provider_id` é único e `user_id` tem FK com `ON DELETE CASCADE`). `claimPaid()` faz um `UPDATE ... WHERE status = 'pending'` e devolve `rowCount() > 0`, garantindo que um webhook duplicado aplique o pagamento **uma única vez**.
- **Serviço**: `App\Services\VipManager` (`startCheckout()` cria a cobrança e a assinatura `pending`; `confirmPayment()` resolve pelo `provider_id`, ignora o desconhecido/já pago e **estende** a janela ativa; `status()` e `subscriptionFor()`). Recebe `VipSubscriptionRepository`, `UserRepository`, `?BillingGateway` e a config por parâmetros opcionais (`fromConfig()` por padrão).
- **Estado do usuário**: a janela VIP vive em `users.vip_expires_at` (migration `023_add_vip_expires_at_to_users.sql`); `User::isVip()` compara com o horário atual e `UserRepository::setVipExpiry()` grava o novo vencimento. `User::toArray()` passou a expor `vip_expires_at` e `is_vip`.
- **Webhook**: `MercadoPagoWebhookController` valida a assinatura HMAC de `x-signature` com `MercadoPago\Webhook\WebhookSignatureValidator` (manifest `id:<data.id>;request-id:<x-request-id>;ts:<ts>;`) **somente quando o header está presente** — o Mercado Pago não assina todas as notificações (os eventos de QR Code chegam sem assinatura), então a fronteira de confiança é a releitura do pagamento por `findPayment()`, que só libera o VIP para uma cobrança `approved` do próprio provedor. O `data.id` vem do corpo/query e qualquer notificação é reconhecida com `200` (mesmo sem assinatura) para o provedor parar de reenviá-la; assinatura presente mas inválida responde `400`.
- **Dependência**: `mercadopago/dx-php` (`composer.json`). Testes em `tests\Services\VipManagerTest`, `tests\Controllers\VipControllerTest` e `tests\Controllers\MercadoPagoWebhookControllerTest`, com o dublê `tests\Support\ArrayBillingGateway`.

## Biblioteca do usuário

Recursos pessoais do usuário autenticado (`App\Controllers\Library\*`, tag `Library`), sempre escopados pelo portador do token.

### Favoritos

Endpoints em `App\Controllers\Library\FavoriteController`:

| Rota | Descrição |
|---|---|
| `GET /favorites` | Protegido (`#[Auth]`). Lista paginada dos mangás favoritos (mais recentes primeiro), com `items`/`meta`. Apenas mangás **ativos** aparecem. |
| `POST /favorites/{id}` | Protegido (`#[Auth]`). Marca o mangá como favorito (idempotente) e responde `201`. Mangá inexistente/inativo responde `404`. |
| `DELETE /favorites/{id}` | Protegido (`#[Auth]`). Remove o mangá dos favoritos (idempotente) e responde `200`. |

- Persistência em `App\Repositories\FavoriteRepository` (`add()`, `remove()`, `exists()`, `paginate()`), sobre `favorites` (migration `018_create_favorites_table.sql`, `UNIQUE (user_id, manga_id)`, FKs com `ON DELETE CASCADE`).
- `paginate()` devolve os **ids** (mais recentes primeiro); o controller hidrata com `MangaRepository::findManyByIds()` e descarta os inativos.

### Histórico de leitura

Endpoints em `App\Controllers\Library\ReadingHistoryController` (base do "continuar lendo"):

| Rota | Descrição |
|---|---|
| `GET /history` | Protegido (`#[Auth]`). Lista paginada do histórico (mais recente primeiro); cada item traz `manga_id`, `chapter_id`, `chapter_number`, `updated_at` e o `manga` (`name`/`slug`/`cover`). |
| `PUT /history/{mangaId}` | Protegido (`#[Auth]`). Grava o progresso (`chapter_number` em `UpdateReadingHistoryRequest`), substituindo o anterior. Mangá inexistente/inativo ou capítulo inexistente responde `404`. |

- Persistência em `App\Repositories\ReadingHistoryRepository` (`record()`, `paginate()`), sobre `reading_history` (migration `019_create_reading_history_table.sql`, `UNIQUE (user_id, manga_id)`, `chapter_id` com `ON DELETE SET NULL`).
- Uma linha por usuário/manga, atualizada a cada leitura; o `updated_at` é gravado explicitamente pelo PHP (fuso da aplicação) para funcionar igual no MySQL e no SQLite.

### Notificações

Endpoints em `App\Controllers\Library\NotificationController` (tag `Library`): caixa de notificações do usuário autenticado. A notificação nasce quando um capítulo é publicado em um mangá que o usuário **favoritou**.

| Rota | Descrição |
|---|---|
| `GET /notifications` | Protegido (`#[Auth]`). Lista paginada das notificações (mais recentes primeiro), com `items`/`meta` e o total de não lidas em `unread`. Cada item traz `id`, `type`, `manga_id`, `chapter_id`, `chapter_number`, `read`, `read_at`, `created_at` e o `manga` (`name`/`slug`/`cover`). |
| `POST /notifications/{id}/read` | Protegido (`#[Auth]`). Marca **uma** notificação como lida (`read_at`); idempotente. Notificação inexistente ou de outro usuário responde `404`. |
| `POST /notifications/read` | Protegido (`#[Auth]`). Marca **todas** as notificações não lidas do usuário e responde `{ marked }`. |

- Persistência em `App\Repositories\NotificationRepository` (`fanOutToFavorites()`, `paginate()`, `countUnread()`, `markRead()`, `markAllRead()`), sobre `notifications` (migration `025_create_notifications_table.sql`; `type` padrão `chapter_published`, `read_at` nulo enquanto não lida, FKs `ON DELETE CASCADE`).
- `fanOutToFavorites()` entrega a notificação a todos os favoritos do mangá em **um único** `INSERT ... SELECT` sobre `favorites` (sem carregar os ids em memória); devolve quantas notificações foram criadas.
- `App\Repositories\FavoriteRepository` não expõe os seguidores: o fan-out lê a própria tabela `favorites`, mantendo o admin **desacoplado** de quem é notificado.
- Os timestamps (`created_at`/`read_at`) são gravados explicitamente pelo PHP (fuso da aplicação), para funcionar igual no MySQL e no SQLite.
- **Gancho**: `AdminChapterController::store` cria as notificações logo após publicar o capítulo, com `Notification::TYPE_CHAPTER_PUBLISHED` (recebe o `NotificationRepository` por parâmetro opcional, mantendo-se instanciável sem argumentos).

## Comentários

Endpoints em `App\Controllers\Catalog\CommentController` (tag `Catalog`): leitura pública, escrita autenticada.

| Rota | Descrição |
|---|---|
| `GET /mangas/{slug}/comments` | Público. Lista paginada dos comentários do mangá ativo (mais recentes primeiro), com o autor (`name`/`username`) resolvido. Cada comentário traz suas `replies` aninhadas (mais antigas primeiro); as respostas **não** entram na paginação nem no `total`. Mangá inexistente/inativo responde `404`. |
| `POST /mangas/{slug}/comments` | Protegido (`#[Auth]`). Valida `CreateCommentRequest` (`body`, até `Comment::MAX_LENGTH`) e responde `201` com o comentário. Rate limit 20/60s. |
| `POST /comments/{id}/replies` | Protegido (`#[Auth]`). Responde a um comentário de **primeiro nível**: valida o mesmo `CreateCommentRequest` e grava a resposta com `parent_id` apontando para o comentário alvo. Comentário inexistente ou de mangá inativo responde `404`; comentário alvo que já é resposta responde `422` (threads de dois níveis). Rate limit 20/60s. |
| `DELETE /comments/{id}` | Protegido (`#[Auth]`). Remove o comentário; só o **autor** ou um `moderador`/`admin` pode (senão `403`). Comentário inexistente responde `404`. Remover o comentário-pai remove suas respostas em cascata. |

- Persistência em `App\Repositories\CommentRepository` (`create()`, `findById()`, `paginate()`, `repliesFor()`, `delete()`), sobre `comments` (migration `020_create_comments_table.sql`, acrescida da coluna `parent_id` por `026_add_parent_id_to_comments.sql`; `parent_id` nulo = comentário de primeiro nível, FK `ON DELETE CASCADE`).
- `paginate()` lista apenas os comentários de primeiro nível (`parent_id IS NULL`) e anexa as respostas via `repliesFor()` (uma consulta `IN (...)`, agrupada por pai), sem paginar as respostas individualmente.
- `Comment::toArray()` devolve `id`, `manga_id`, `user_id`, `parent_id`, `body`, `created_at`, `author` (`name`/`username`) e `replies`.

## Avaliações

Endpoint em `App\Controllers\Catalog\RatingController` (tag `Catalog`):

| Rota | Descrição |
|---|---|
| `POST /mangas/{slug}/rating` | Protegido (`#[Auth]`). Valida `RateMangaRequest` (`score` de 1 a 5), grava/atualiza a nota do usuário e responde com `{ score, average, count }`. Mangá inexistente/inativo responde `404`. Rate limit 20/60s. |

- Uma nota por usuário/manga; reavaliar **substitui** a anterior (`ratings`, migration `021_create_ratings_table.sql`, `UNIQUE (user_id, manga_id)`).
- Persistência em `App\Repositories\RatingRepository` (`rate()`, `summary()`, `scoreFor()`); `summary()` devolve a média arredondada a 2 casas (`null` sem avaliações) e o total.

## Administração de usuários

Endpoints protegidos em `App\Controllers\Admin\AdminUserController` (tag `Admin`). Moderadores podem **listar, criar, alterar, banir e desbanir** contas comuns; apenas administradores podem **deletar**, **conceder o papel `admin`** e **gerenciar outras contas de administrador**. Papéis fora da lista recebem `403`.

| Rota | Papéis | Descrição |
|---|---|---|
| `GET /admin/users` | moderador, admin | Lista todos os usuários (sem o hash de senha). |
| `POST /admin/users` | moderador, admin | Valida `CreateUserRequest`, garante e-mail/username únicos, grava a senha com `password_hash()` e responde `201`. Conflito responde `409`. Este é o único fluxo que pode atribuir papéis privilegiados. |
| `PUT /admin/users/{id}` | moderador, admin | Atualização parcial via `UpdateUserRequest`: campos ausentes ficam inalterados; `password` só é trocado quando enviado. Conflito de e-mail/username responde `409`; usuário inexistente responde `404`. |
| `POST /admin/users/{id}/ban` | moderador, admin | Grava `banned_at` (timestamp da aplicação) e responde `200`. |
| `POST /admin/users/{id}/unban` | moderador, admin | Zera `banned_at` e responde `200`. |
| `DELETE /admin/users/{id}` | admin | Remove o usuário permanentemente e responde `200`. |

- O estado de ban vive na coluna `banned_at` (`NULL` = ativo), adicionada pelo migration `003_add_banned_at_to_users.sql`. Banir e desbanir também incrementam a versão de token do alvo, revogando os tokens já emitidos.
- `POST /login` rejeita contas banidas com `403` (`ForbiddenException`) após conferir a senha.
- **Escalada de privilégio**: o papel `admin` só pode ser atribuído por um administrador (`assertRoleIsAssignable`, responde `403`). Moderadores não conseguem criar nem promover administradores.
- **Isolamento de administradores**: moderadores não podem alterar, banir nem desbanir contas com papel `admin` (`assertCanManageTarget`, responde `403`) — sem isso um moderador redefiniria a senha de um admin e assumiria a conta.
- **Autoproteção**: ninguém pode banir nem deletar a própria conta (`assertIsNotSelf`, responde `403`).
- Os papéis válidos ficam em `App\Models\User::ROLES`; o controller recebe o `UserRepository` por parâmetro opcional, mantendo-se instanciável sem argumentos.
- `UserRepository::update()` mantém o hash atual quando `passwordHash` é `null` (`COALESCE`); `ban()`/`unban()` gravam/limpam `banned_at`; `findById()`/`all()` devolvem o usuário com `bannedAt`.
- `AdminUserController::update` incrementa a versão de token do alvo quando o papel muda ou uma nova senha é enviada — assim um rebaixamento (ex.: `admin` → `user`) revoga na hora o token antigo; mudanças puramente cadastrais (nome, e-mail, username) mantêm as sessões.

## Administração de categorias

Endpoints protegidos em `App\Controllers\Admin\AdminCategoryController` (tag `Admin`). Moderadores podem **listar, criar, alterar, ativar e desativar** categorias; apenas administradores podem **deletar**.

| Rota | Papéis | Descrição |
|---|---|---|
| `GET /admin/categories` | moderador, admin | Lista todas as categorias (ativas e inativas). |
| `POST /admin/categories` | moderador, admin | Valida `CreateCategoryRequest` (`name`) e responde `201` com a categoria criada. `name` já existente responde `409`. |
| `PUT /admin/categories/{id}` | moderador, admin | Atualização parcial via `UpdateCategoryRequest`: o `name` ausente fica inalterado. `name` já usado por outra categoria responde `409`; categoria inexistente responde `404`. |
| `POST /admin/categories/{id}/activate` | moderador, admin | Marca `is_active = 1` e responde `200`. |
| `POST /admin/categories/{id}/deactivate` | moderador, admin | Marca `is_active = 0` e responde `200`. |
| `DELETE /admin/categories/{id}` | admin | Remove a categoria permanentemente e responde `200`. |

- O estado ativo vive na coluna `is_active` (`TINYINT(1)`, `1` = ativa); `name` e `slug` são `VARCHAR(120)` e **ambos têm índice único** (`005_create_categories_table.sql` cria a tabela, `006_add_unique_name_to_categories.sql` adiciona a unicidade do `name`).
- O `slug` é **gerado pelo sistema**, nunca aceito do cliente: `App\Models\Category::slugify()` normaliza o `name` (minúsculas, dígitos e hífens, com transliteração de acentos). Ao renomear, o `slug` é regenerado.
- O `name` também é único e a checagem é **case/acento-insensível** — o mesmo `slug` normalizado é a chave, então `"Ação"` e `"AÇÃO"` colidem. `AdminCategoryController::assertNameIsAvailable()` responde `409` (`ConflictException`) em vez de gerar sufixo.
- `App\Repositories\CategoryRepository` expõe `all()`, `findById()`, `findBySlug()`, `findByName()`, `create()`, `update()`, `activate()`, `deactivate()` e `delete()`; o controller recebe o repositório por parâmetro opcional, mantendo-se instanciável sem argumentos.
- `App\Models\Category` expõe `id`, `name`, `slug` e `active` (`toArray()`), com `isActive()` para o estado atual.

## Administração de tipos

Endpoints protegidos em `App\Controllers\Admin\AdminTypeController` (tag `Admin`). Moderadores podem **listar, criar, alterar, ativar e desativar** tipos; apenas administradores podem **deletar**. São o mesmo desenho das categorias (slug gerado, `name` único, `is_active`).

| Rota | Papéis | Descrição |
|---|---|---|
| `GET /admin/types` | moderador, admin | Lista todos os tipos (ativos e inativos). |
| `POST /admin/types` | moderador, admin | Valida `CreateTypeRequest` (`name`) e responde `201` com o tipo criado. `name` já existente responde `409`. |
| `PUT /admin/types/{id}` | moderador, admin | Atualização parcial via `UpdateTypeRequest`: o `name` ausente fica inalterado. `name` já usado por outro tipo responde `409`; tipo inexistente responde `404`. |
| `POST /admin/types/{id}/activate` | moderador, admin | Marca `is_active = 1` e responde `200`. |
| `POST /admin/types/{id}/deactivate` | moderador, admin | Marca `is_active = 0` e responde `200`. |
| `DELETE /admin/types/{id}` | admin | Remove o tipo permanentemente e responde `200`. |

- Schema em `007_create_types_table.sql` (`name` e `slug` únicos, `is_active`; `name`/`slug` são `VARCHAR(120)`); os tipos padrão (**Mangá, Manhua, Manhwa, Webtoon, Comic, HQ, Pornhwa**) são semeados por `008_seed_types.sql` com `INSERT IGNORE` (idempotente).
- O `slug` é gerado pelo sistema a partir do `name` via `App\Models\Type::slugify()` (fallback `"tipo"`); a unicidade do `name` é case/acento-insensível (chave = `slug`), com `409` em `AdminTypeController::assertNameIsAvailable()`.
- `App\Repositories\TypeRepository` expõe `all()`, `findById()`, `findBySlug()`, `findByName()`, `create()`, `update()`, `activate()`, `deactivate()` e `delete()`; o controller recebe o repositório por parâmetro opcional.
- A normalização de slug (transliteração de acentos, minúsculas, hífens) vive em `Core\Support\Str::slug()` e é compartilhada por `Category` e `Type`.

## Administração de autores

Endpoints protegidos em `App\Controllers\Admin\AdminAuthorController` (tag `Admin`). Moderadores podem **listar, criar, alterar, ativar e desativar** autores; apenas administradores podem **deletar**. São o mesmo desenho das categorias e tipos (slug gerado, `name` único, `is_active`).

| Rota | Papéis | Descrição |
|---|---|---|
| `GET /admin/authors` | moderador, admin | Lista todos os autores (ativos e inativos). |
| `POST /admin/authors` | moderador, admin | Valida `CreateAuthorRequest` (`name`) e responde `201` com o autor criado. `name` já existente responde `409`. |
| `PUT /admin/authors/{id}` | moderador, admin | Atualização parcial via `UpdateAuthorRequest`: o `name` ausente fica inalterado. `name` já usado por outro autor responde `409`; autor inexistente responde `404`. |
| `POST /admin/authors/{id}/activate` | moderador, admin | Marca `is_active = 1` e responde `200`. |
| `POST /admin/authors/{id}/deactivate` | moderador, admin | Marca `is_active = 0` e responde `200`. |
| `DELETE /admin/authors/{id}` | admin | Remove o autor permanentemente e responde `200`. |

- Schema em `009_create_authors_table.sql` (`name` e `slug` únicos, `is_active`; `name`/`slug` são `VARCHAR(120)`).
- O `slug` é gerado pelo sistema a partir do `name` via `App\Models\Author::slugify()` (fallback `"autor"`); a unicidade do `name` é case/acento-insensível (chave = `slug`), com `409` em `AdminAuthorController::assertNameIsAvailable()`.
- `App\Repositories\AuthorRepository` expõe `all()`, `findById()`, `findBySlug()`, `findByName()`, `create()`, `update()`, `activate()`, `deactivate()` e `delete()`; o controller recebe o repositório por parâmetro opcional.
- A normalização de slug (transliteração de acentos, minúsculas, hífens) vive em `Core\Support\Str::slug()` e é compartilhada por `Category`, `Type` e `Author`.

## Administração de mangás

Endpoints protegidos em `App\Controllers\Admin\AdminMangaController` (tag `Admin`). Moderadores podem **listar, criar, alterar, ativar e desativar** mangás; apenas administradores podem **deletar**.

| Rota | Papéis | Descrição |
|---|---|---|
| `GET /admin/mangas` | moderador, admin | Lista todos os mangás (ativos e inativos), cada um com `category_ids`. |
| `POST /admin/mangas` | moderador, admin | Recebe `multipart/form-data` (`name`, `synopsis`, `status`, `author_id`, `categories[]`, `titles[]`, `cover`), valida `CreateMangaRequest` e responde `201`. `name` já existente responde `409`. |
| `PUT /admin/mangas/{id}` | moderador, admin | Atualização parcial via `UpdateMangaRequest`: campos ausentes ficam inalterados; `titles` só é substituído quando enviado; a capa só é trocada quando um novo arquivo é enviado. `name` já usado por outro mangá responde `409`; mangá inexistente responde `404`. |
| `POST /admin/mangas/{id}/activate` | moderador, admin | Marca `is_active = 1` e responde `200`. |
| `POST /admin/mangas/{id}/deactivate` | moderador, admin | Marca `is_active = 0` e responde `200`. |
| `DELETE /admin/mangas/{id}` | admin | Remove o mangá (com suas associações) e a capa do disco, respondendo `200`. |

- Schema em `010_create_mangas_table.sql` (`name`/`slug` únicos, `cover`, `synopsis`, `status`, `author_id` com FK para `authors`, `is_active`); a relação muitos-para-muitos com as categorias vive em `manga_categories` (`011_create_manga_categories_table.sql`, FKs com `ON DELETE CASCADE`); os **títulos alternativos** vivem em `manga_titles` (`013_create_manga_titles_table.sql`, FK para `mangas` com `ON DELETE CASCADE`, `UNIQUE (manga_id, title)`).
- `status` é um dos valores de `App\Models\Manga::STATUSES`: **andamento**, **completo**, **hiato**, **cancelado**.
- O `slug` é gerado pelo sistema a partir do `name` via `App\Models\Manga::slugify()` (fallback `"manga"`); a unicidade do `name` é case/acento-insensível (chave = `slug`), com `409` em `AdminMangaController::assertNameIsAvailable()`.
- **Capa (upload real)**: o arquivo chega em `multipart/form-data` no campo `cover`. O `Request` expõe `file('cover')` (`Core\Http\UploadedFile`) e o `Core\Storage\FileStorage` confere o MIME real (`image/jpeg|png|webp|gif`, até 2 MB) e grava com **nome aleatório** em `public/uploads/covers`, devolvendo a URL pública `/uploads/covers/<nome>`. O nome/extensão enviados pelo cliente nunca são usados. Diretório e prefixo público vêm de `config/upload.php` (`UPLOAD_COVERS_DIRECTORY`).
- `author_id` e `categories` são validados quanto à existência (`assertAuthorIsValid`/`assertCategoriesAreValid`); autor/categoria inválidos, capa ausente ou capa de tipo não suportado respondem `422` (`ValidationException`).
- **Títulos alternativos**: `App\Models\MangaTitle` carrega um `title` e um `type` (`TYPE_ROMAJI`/`NATIVE`/`ENGLISH`/`SYNONYM`/`ABBREVIATION`, em `MangaTitle::TYPES`); `AdminMangaController::assertTitlesAreValid()` aceita tanto `{"title": "...", "type": "..."}` quanto uma string simples (interpretada como `synonym`), rejeita título vazio/`> 180` caracteres e tipo desconhecido com `422`. `MangaRepository::syncTitles()` substitui os títulos deduplicando pelo texto. `Manga::toArray()` devolve `titles` como lista de `{title, type}`.
- `App\Repositories\MangaRepository` expõe `all()`, `findById()`, `findBySlug()`, `findByName()`, `findManyByIds()`, `create()`, `update()`, `activate()`, `deactivate()` e `delete()`; `create`, `update` e `delete` rodam em **transação** (as associações de categoria e os títulos são sincronizados de forma atômica com o mangá). `update()` só substitui as categorias e os títulos quando a lista é enviada (`null` mantém os atuais).
- Toda escrita de mangá (`create`, `update`, `activate`, `deactivate`, `delete`) grava uma operação em `search_outbox` (`014_create_search_outbox_table.sql`) dentro da mesma transação; o índice de busca é atualizado depois por `php bin/console search:sync` (ver a seção **Pesquisa**).
- O controller recebe `MangaRepository`, `AuthorRepository`, `CategoryRepository` e `FileStorage` por parâmetros opcionais, mantendo-se instanciável sem argumentos.

## Administração de capítulos

Endpoints protegidos em `App\Controllers\Admin\AdminChapterController` (tag `Admin`). Moderadores podem **listar, publicar e alterar** capítulos; apenas administradores podem **deletar**. Cada capítulo pertence a um mangá e é publicado por upload de um arquivo **`.cbz`**.

| Rota | Papéis | Descrição |
|---|---|---|
| `GET /admin/mangas/{mangaId}/chapters` | moderador, admin | Lista os capítulos do mangá. Mangá inexistente responde `404`. |
| `POST /admin/mangas/{mangaId}/chapters` | moderador, admin | Recebe `multipart/form-data` (`number`, `title`, `archive`), valida `CreateChapterRequest` e responde `201` com o capítulo e o `pages_count`. `number` já usado no mangá responde `409`. |
| `PUT /admin/chapters/{id}` | moderador, admin | Atualização parcial via `UpdateChapterRequest`: campos ausentes ficam inalterados. `number` já usado por outro capítulo do mesmo mangá responde `409`; capítulo inexistente responde `404`. |
| `DELETE /admin/chapters/{id}` | admin | Remove o capítulo e as páginas extraídas do disco, respondendo `200`. |

- Schema em `012_create_chapters_table.sql`: `manga_id` (FK para `mangas` com `ON DELETE CASCADE`), `number` (`VARCHAR(50)`), `title` (`VARCHAR(180)`, nulo) e `pages_count` (`INT UNSIGNED`, quantas imagens foram guardadas). O índice `UNIQUE (manga_id, number)` impede dois capítulos com o mesmo número no mesmo mangá.
- `number` é obrigatório e validado por `#[Regex('/^\d+(\.\d+)?$/')]` (aceita `12` e `12.5`); `title` é opcional. Não há `is_active`.
- **Publicação por upload de `.cbz`**: o arquivo chega em `multipart/form-data` no campo `archive` e é lido pelo `Core\Storage\CbzExtractor`. Um `.cbz` é um ZIP; o extrator **só aproveita as imagens enumeradas** — mantém apenas imagens cujo **nome contém um número** (`001.jpg`, `page_02.png`) e as ordena por esse número, renomeando-as para uma sequência (`0001.jpg`, `0002.png`, …). Arquivos sem número (ex.: `capa.jpg`) e arquivos que não são imagem (ex.: `ComicInfo.xml`) são descartados. As páginas vão para `public/uploads/chapters/<id do capítulo>` e o `pages_count` registra quantas foram guardadas.
- A validação de upload segue o padrão do mangá: `Core\Http\Request::file('archive')` devolve o `UploadedFile`, o controller recusa arquivo ausente, com falha de upload ou acima de 50 MB, e o `CbzExtractor` confere se o conteúdo é um ZIP legível. Arquivo ausente, inválido, grande demais ou **sem nenhuma página enumerada** responde `422` (`ValidationException`). Diretório e prefixo público vêm de `config/upload.php` (`UPLOAD_CHAPTERS_DIRECTORY`, `/uploads/chapters`).
- Como a pasta das páginas é nomeada pelo **id do capítulo**, o fluxo de publicação é `create` → `extract` → `setPages`; se a extração falhar, o capítulo recém-criado é removido e nada fica no disco.
- `App\Repositories\ChapterRepository` expõe `allByManga()`, `findById()`, `findByNumber()`, `create()`, `update()`, `setPages()` e `delete()`; o controller recebe `ChapterRepository`, `MangaRepository` e `CbzExtractor` por parâmetros opcionais, mantendo-se instanciável sem argumentos.
- Ao deletar um mangá, o `ON DELETE CASCADE` remove as linhas dos capítulos, mas as pastas de páginas em disco não são removidas por esse caminho.

## Catálogo público

Endpoints **públicos** (sem `#[Auth]`) em `App\Controllers\Catalog\*` (tag `Catalog`), com rate limit de 60/60s por rota. Exponhem **apenas registros ativos** para consumo do site.

| Rota | Descrição |
|---|---|
| `GET /mangas` | Lista os mangás ativos com busca, filtros e paginação. Devolve `items` (cada um como `Manga::toArray()`) e `meta` (`total`, `page`, `per_page`, `last_page`). |
| `GET /mangas/recent` | Lista os mangás ativos **atualizados recentemente** (pelo capítulo mais novo), com o mesmo formato `items`/`meta`. Só entram mangás com pelo menos um capítulo. |
| `GET /mangas/{slug}` | Detalhe de um mangá ativo pelo **slug**, com `author` e `categories` resolvidos (objetos completos). Inexistente ou inativo responde `404`. |
| `GET /mangas/{slug}/chapters` | Lista os capítulos do mangá ativo (mesmo `Chapter::toArray()`). Mangá inexistente ou inativo responde `404`. |
| `GET /mangas/{slug}/chapters/{number}` | Detalhe do capítulo pelo **número** dentro do mangá, com `pages` (URLs públicas das imagens, na ordem de leitura). Mangá/capítulo inexistente ou inativo responde `404`. |
| `GET /categories` | Lista as categorias ativas (mesmo `Category::toArray()`). Serve para o cliente montar os filtros. |

Parâmetros de query de `GET /mangas` (todos opcionais):

| Parâmetro | Efeito |
|---|---|
| `q` | Busca textual. Quando um motor de busca está configurado, consulta o índice (tolerante a erros de digitação e títulos alternativos); sem motor (ou se ele falhar), cai no `LIKE %q%` do MySQL. |
| `category` | Filtra por categoria(s), aceitando **id ou slug**. Pode ser repetido (`category[]=acao&category[]=aventura`) para casar **qualquer** das categorias informadas (`IN`). Um valor sem correspondência contribui com `0` e, sozinho, devolve página vazia (não ignora o filtro). |
| `author` | Filtra por autor, aceitando **id ou slug** (mesma regra do `category`). |
| `status` | Filtra pelo `status` (`App\Models\Manga::STATUSES`). |
| `page` | Página (1-based, padrão `1`). |
| `per_page` | Itens por página (padrão `20`, teto `100`). |

- `Core\Http\Request` agora expõe a query string: `Request::query(string $name, ?string $default = null): ?string` devolve o parâmetro (ou o default quando ausente/não escalar), `Request::queryList(string $name): list<string>` devolve os valores de um parâmetro repetido (escalar vira lista de um item), e `Request::fromGlobals()` popula a query a partir de `$_GET`.
- `App\Repositories\MangaRepository` ganhou `paginate(array $filters, int $page, int $perPage): array` (devolve `['items' => list<Manga>, 'total' => int]`, sempre com `is_active = 1` e filtros opcionais `search`/`categoryIds`/`authorId`/`status`), `recent(int $page, int $perPage): array` (mesma forma, ordenado pelo `MAX(chapters.created_at)` do mangá) e `findActiveBySlug()`; `App\Repositories\CategoryRepository` ganhou `allActive()`.
- `/mangas/recent` é servido pela rota **literal**, que o `RouteCollection` casa antes do template dinâmico `/mangas/{slug}` (match exato primeiro).
- **`q` com motor de busca**: `Catalog\MangaController::search()` envia o termo ao `Core\Search\SearchEngine` (injetado por parâmetro opcional; padrão vem de `SearchEngineFactory::fromConfig()`), passa os filtros como expressão e hidrata a página de ids com `MangaRepository::findManyByIds()` (preserva a ordem de relevância). Sem motor configurado, com termo vazio, ou em qualquer falha do motor (o serviço é **opcional**), o método devolve `MangaRepository::paginate()` — ou seja, o catálogo nunca cai por indisponibilidade do índice. Ver a seção **Pesquisa**.
- Os capítulos usam o `Core\Storage\CbzExtractor` (injetado no controller): o novo `pages(string $folder): list<string>` devolve as URLs públicas das páginas já gravadas, na ordem de leitura (nome = sequência zero-padded), e `[]` quando a pasta não existe.
- Os controllers recebem os repositórios (e o extrator) por parâmetros opcionais, mantendo-se instanciáveis sem argumentos.

### Cache de resposta (Redis)

As rotas de **leitura pesada** (as do catálogo público, que rodam várias queries por requisição) podem ter a resposta JSON guardada no Redis por um TTL, evitando o MySQL nas requisições repetidas.

- Declare `#[Cache(ttl: <segundos>)]` no método (ou na classe) da rota. Só rotas **públicas** são cacheadas: `Dispatcher` ignora o atributo quando `#[Auth]` está presente, pois o payload seria compartilhado entre portadores.
- `Core\Http\ResponseCache` guarda o `data` do envelope como JSON em `http-cache:<geração>:<md5(método + path + query)>` (`SETEX`), e o `Dispatcher` reconstrói a resposta com `Response::json()` no *hit*. A chave inclui a **query string** (`Request::queryAll()`), então `?page=1` e `?page=2` são entradas distintas.
- **Fail-open**: uma indisponibilidade do Redis é logada como `warning` e a requisição simplesmente cai no MySQL (mesmo princípio do rate limit e do `TokenBlacklist`).
- **Invalidação por geração + TTL**: cada entrada é prefixada por um contador `http-cache:version` (lido uma vez por requisição e memoizado). Uma escrita no admin chama `ResponseCache::invalidate()`, que faz `INCR` no contador — assim **todas** as respostas cacheadas viram inalcançáveis de uma vez (e expiram no próprio TTL), sem varrer o keyspace.
- Marque a rota de escrita com `#[InvalidatesCache]`. O `Dispatcher` dispara a invalidação quando a ação retorna (exceções de validação/404/409 já curto-circuitam antes). Aplicado em: `POST/PUT/DELETE` de `AdminMangaController`, `AdminChapterController`, `AdminCategoryController`, `AdminTypeController` e `AdminAuthorController`.
- TTLs atuais: `GET /mangas` e `/mangas/recent` = 60s; `/mangas/{slug}`, `/mangas/{slug}/chapters` e `/mangas/{slug}/chapters/{number}` = 120s; `/categories`, `/types` e `/authors` = 300s.
- O `RouteLoader` lê o `#[Cache]` e o `#[InvalidatesCache]`, gravando `cacheTtl` e `invalidatesCache` no cache de rotas; **apague `cache/routes.php`** após o deploy para que eles passem a valer em produção.

## Pesquisa

O **MySQL é a fonte da verdade**; o índice de busca é **derivado** e pode ser reconstruído a qualquer momento. A busca textual do catálogo (`q`) é resolvida por um motor externo — **Meilisearch** — que tolera erros de digitação e casa títulos alternativos, o que o `LIKE` do SQL não faz. Quando o motor não está configurado ou está indisponível, o catálogo **cai** no `LIKE` do MySQL: o motor é sempre opcional.

| Peça | Papel |
|---|---|
| `Core\Search\SearchEngine` | Interface do motor: `setup()`, `index(array $documents)`, `delete(array $ids)`, `search(term, filters, page, perPage): ['ids' => list<int>, 'total' => int]`, `isAvailable(): bool` |
| `Core\Search\MeilisearchEngine` | Backend Meilisearch via **cURL/REST** (sem dependência Composer extra). `setup()` cria o índice e aplica as configurações; `search()` filtra por `active = true` e devolve só os ids |
| `Core\Search\SearchEngineFactory` | `fromConfig(): ?SearchEngine` — devolve `null` quando `driver !== 'meilisearch'` (fallback MySQL); senão monta o `MeilisearchEngine` a partir de `config/search.php` |
| `App\Search\MangaIndexer` | Monta os documentos e sincroniza o índice: `reindex()` (reconstrói tudo a partir do MySQL), `sync()` (aplica o outbox), `document(Manga)` (formato do índice) |
| `App\Repositories\SearchOutboxRepository` | Lado de leitura do outbox: `pending(limit)` e `purge(ids)` |
| `bin/console` | CLI de manutenção (ver comandos em **Comandos**) |

- **Documento indexado** (`MangaIndexer::document()`): `{ id, name, titles (lista de strings, os títulos alternativos), synopsis, category_ids, author_id, status, active }`. Os atributos pesquisáveis são `name`, `titles` e `synopsis`; os filtráveis, `category_ids`, `author_id`, `status` e `active`; o `id` é ordenável.
- **Outbox (`search_outbox`, migration `014_create_search_outbox_table.sql`)**: toda escrita de mangá (`create`, `update`, `activate`, `deactivate`, `delete`) grava uma operação (`upsert`/`delete`) na mesma transação do MySQL, mantendo o admin **desacoplado** da latência do motor. O índice é acertado depois por `php bin/console search:sync`, que colapsa as operações por mangá (`delete` sobrepõe `upsert`), resolve os `upsert` por `findById()` (mangá inexistente vira delete), indexa/deleta em lote e faz `purge()` das linhas aplicadas.
- **Comandos**: `php bin/console search:setup` (cria o índice e aplica as configurações — idempotente), `php bin/console search:reindex` (reconstrói o índice inteiro a partir do MySQL e espera as tarefas pendentes) e `php bin/console search:sync` (aplica o outbox). O entry point carrega o autoload + `.env`, monta o motor pelo factory (erro se `null`) e a conexão PDO.
- **Configuração** (`config/search.php`, variáveis do `.env`): `SEARCH_DRIVER` (`meilisearch` liga o motor; qualquer outro valor usa o `LIKE`), `MEILISEARCH_HOST` (padrão `http://127.0.0.1:7700`), `MEILISEARCH_KEY`, `SEARCH_INDEX` (padrão `mangas`), `SEARCH_TIMEOUT` (segundos) e `SEARCH_SYNONYMS` (**JSON entre aspas simples**, ex.: `SEARCH_SYNONYMS='{"aot": ["attack on titan", "shingeki no kyojin"]}'`). O phpdotenv exige as aspas simples por causa das chaves/aspas do JSON.
- **Sinônimos e ranking**: os grupos de `SEARCH_SYNONYMS` são aplicados como `synonyms` no `setup()` — não exigem reindexação e fazem, por exemplo, `aot` casar com `attack on titan`. O ranking de relevância é o padrão do Meilisearch sobre `name`/`titles`/`synopsis`, e a ordem devolvida pelo motor é preservada na resposta via `MangaRepository::findManyByIds()`.
- **Instalação do Meilisearch** (Windows): o binário fica em `tools/meilisearch/meilisearch.exe` (pasta `tools/` ignorada pelo Git) e os dados em `storage/meilisearch/data` (também ignorada). Suba com:

  ```powershell
  .\tools\meilisearch\meilisearch.exe --db-path .\storage\meilisearch\data --http-addr 127.0.0.1:7700 --master-key <MEILISEARCH_KEY> --no-analytics
  ```

  Depois rode `php bin/console search:setup` e `php bin/console search:reindex` para criar e popular o índice.
- **Testes**: `tests\Support\ArraySearchEngine` é uma implementação in-memory do `SearchEngine` (com `$failSearch` para simular indisponibilidade), usada por `tests\Search\*` e por `tests\Controllers\CatalogMangaControllerTest`.

## Logging

Logs estruturados em **JSON**, um registro por linha, gravados em arquivos **diários** por um logger no estilo da **PSR-3** (sem dependência externa).

| Peça | Papel |
|---|---|
| `Core\Log\LoggerInterface` | Contrato no estilo PSR-3: `emergency`, `alert`, `critical`, `error`, `warning`, `notice`, `info`, `debug` e `log(level, message, context)` |
| `Core\Log\AbstractLogger` | Abstração que encaminha cada nível para `log()` (única exceção à regra de `final` em `core/`) |
| `Core\Log\Logger` | Filtra por nível, interpola `{placeholders}` e entrega um registro estruturado a cada handler; aceita `flush()` no fim da requisição |
| `Core\Log\NullLogger` | Logger no-op, usado como dependência padrão quando nenhum logger é injetado |
| `Core\Log\Handler\FileHandler` | Anexa uma linha JSON por registro em `<channel>-YYYY-MM-DD.log` (mantém o stream aberto e o fecha no `flush()`) |
| `Core\Log\Handler\RedisHandler` | Opcional: acumula registros numa lista Redis (`LOG_REDIS_KEY`, limitada por `LOG_REDIS_MAX`) e os drena para o arquivo no `flush()`, evitando uma escrita em disco por linha |

- **Registro**: cada linha é um JSON com `datetime`, `channel`, `level`, `message` (com os `{placeholders}` do contexto já substituídos) e `context`. Valores `Throwable` no contexto viram `{class, message, file, line, trace}`.
- **Nível mínimo**: `config/logging.php` define `level`; o padrão é `debug` quando `APP_DEBUG=true` e `warning` em produção, ou seja, **em produção só o essencial é gravado**. `LOG_LEVEL` sobrescreve.
- **Configuração** (`config/logging.php`, variáveis `LOG_*`): `LOG_LEVEL`, `LOG_CHANNEL` (prefixo do arquivo), `LOG_DIRECTORY` (padrão `storage/logs`), `LOG_REDIS_BUFFER`, `LOG_REDIS_KEY`, `LOG_REDIS_MAX`. Um valor vazio cai no padrão.
- **Melhor esforço**: `Logger::log()`/`flush()` engolem exceções dos handlers — uma falha de escrita **nunca** quebra a requisição.
- **Wiring** em `Core\Application::run()`: o logger é construído por `Logger::fromConfig()` e injetado no `AuthMiddleware` e no `ExceptionHandler`; após `Response::send()`, `Logger::flush()` fecha o arquivo/descarrega o buffer.
- **O que é logado**: todo acesso (access log, um por requisição, com método, path, status, IP e `duration_ms`) e as falhas de autenticação/autorização. O nível acompanha o status: `5xx` → `error`, `4xx` → `warning`, demais → `info`. O `ExceptionHandler` grava `5xx`/erros inesperados como `error` (com a exceção) e `HttpException` `4xx` como `notice`.
- A pasta `storage/logs/` é criada sob demanda e ignorada pelo Git.

## Testes

- PHPUnit 13; testes em `tests/`, namespaces sob `Tests\` (ex.: `Tests\Http\RouteTest`).
- Rode com `php vendor/bin/phpunit` (ou `--no-coverage`).
- Ao adicionar recurso em `core/`, adicione o teste correspondente em `tests/`.
- `tests\Support\` traz dublês usados pelos testes: `ArraySearchEngine` (busca in-memory, com `$failSearch` para simular indisponibilidade), `ArrayMailer` (captura os e-mails enviados no array `sent`) e `FakeRedis` (Redis in-memory para `TokenBlacklist`/`TokenVersionGuard`). Os repositórios são testados sobre **SQLite in-memory**, com o schema criado no `setUp()`.

## Restrições e armadilhas

- **Nunca** quebre o envelope padrão de resposta.
- Preserve a estrutura de subpastas ao gerar identificadores de rota — não use `pathinfo($caminho, PATHINFO_FILENAME)`.
- O cache de rotas deve guardar **valores já processados** dos atributos (sem Reflection em runtime).
- `RecursiveIteratorIterator` **não** possui `getSubPathname()`; use `getPathname()` e subtraia o prefixo da raiz.
