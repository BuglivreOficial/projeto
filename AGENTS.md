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
```

O cache de rotas (`cache/routes.php`) é gerado automaticamente e invalidado quando os controllers mudam (assinatura por caminho + mtime). Apague o arquivo para forçar o rebuild. A pasta `cache/` é ignorada pelo Git.

## Estrutura

| Caminho | Papel |
|---|---|
| `public/index.php` | Front controller (front controller único) |
| `core/` | Infraestrutura (namespace `Core\`) |
| `core/Attributes/` | Atributos: `Router`, `RateLimit`, `Validate`, `Auth` e regras de validação |
| `core/Http/` | `Router`, `Dispatcher`, `Request` (com os arquivos enviados), `UploadedFile`, `Response`, cache e rate limit |
| `core/Validation/` | `Rule` (interface) e `Validator` |
| `core/Docs/` | `OpenApiGenerator` — monta o documento OpenAPI a partir das rotas |
| `core/Database/` | Conexão PDO (`Database::connection()`) |
| `core/Security/` | `Jwt` (assina/valida tokens via firebase/php-jwt), `AuthMiddleware`, `AuthenticatedUser`, `TokenBlacklist` (revogação no Redis) e `TokenVersionStore`/`TokenVersionGuard` (revogação em massa por versão de token) |
| `core/Mail/` | `Mailer` (interface) e `SmtpMailer` (PHPMailer) para e-mails transacionais |
| `core/Log/` | `LoggerInterface` (estilo PSR-3), `AbstractLogger`, `Logger`, `NullLogger` e os handlers `FileHandler`/`RedisHandler` |
| `core/Storage/` | `FileStorage` — armazena uploads (imagens) localmente com nome aleatório e prefixo público; `CbzExtractor` — extrai de um `.cbz` (ZIP) apenas as imagens enumeradas, ordenadas pelo número |
| `core/Exceptions/` | `HttpException` e derivadas |
| `core/Support/` | Utilitários (`Str::slug()` — geração de slug usada por categorias, tipos e autores) |
| `app/Controllers/` | Controllers da aplicação (namespace `App\Controllers\`) |
| `app/Requests/` | DTOs de entrada com as regras de validação (namespace `App\Requests\`) |
| `app/Models/` | Entidades (namespace `App\Models\`) |
| `app/Repositories/` | Persistência em MySQL (namespace `App\Repositories\`) |
| `database/migrations/` | Schema SQL versionado |
| `config/` | Configurações (`app`, `redis`, `database`, `mail`, `docs`, `upload`) |
| `tests/` | Testes PHPUnit (namespace `Tests\`) |

## Ciclo de uma requisição

1. `public/index.php` → autoload do Composer + `Application::run()`
2. `Application` carrega o `.env` (phpdotenv) e as configs, monta `Router` e `ExceptionHandler`
3. `Router::handle()` faz o match, aplica o rate limit e chama o `Dispatcher` com o `Request`
4. `Dispatcher` aplica o `#[Auth]` (valida o token e injeta `AuthenticatedUser`), valida o body quando a rota declara `#[Validate]` (`Validator::validated()` lança `ValidationException` em caso de erro) e injeta o DTO; quando a action declara `Core\Http\Request` como primeiro parâmetro, o `Request` também é injetado. A ordem dos argumentos é `Request` → `AuthenticatedUser` → DTO → placeholders da rota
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

`#[RateLimit]` usa scripts Lua atômicos no Redis (`INCR`/`EXPIRE`/`TTL`), com chave `ip + método + path`. Ao estourar, lança `TooManyRequestsException` (429) com os headers `Retry-After`, `X-RateLimit-Limit` e `X-RateLimit-Remaining`.

## Autenticação

Endpoints em `App\Controllers\Auth\AuthController`:

| Rota | Descrição |
|---|---|
| `POST /register` | Valida o corpo, garante e-mail/username únicos, grava a senha com `password_hash()` e devolve `201` com o usuário e um token. Conflito responde `409`. O `role` **não** vem do cliente — o cadastro sempre cria usuário com papel `user`; papéis privilegiados são concedidos fora do fluxo público. |
| `POST /login` | Recebe `identifier` (e-mail **ou** username) + `password`, busca o usuário pela coluna correspondente (`@` presente ⇒ e-mail, senão username), confere com `password_verify()` e devolve `200` com o usuário e um token. Credenciais inválidas respondem `401`. |
| `GET /me` | Rota protegida (`#[Auth]`) que valida o token apresentado e devolve `200` com a identidade do portador (`id`, `email`, `role`). Sem token válido responde `401`. |
| `POST /logout` | Rota protegida (`#[Auth]`) que revoga o token apresentado e responde `200`. |

- Senhas **nunca** são armazenadas em texto puro — a coluna é `password_hash` (bcrypt) e o hash não aparece nas respostas (`User::toArray()`).
- O token é um **JWT HS256** assinado por `Core\Security\Jwt`, com os claims `sub` (id), `email`, `role` e `ver` (versão do token), além de `iat`/`exp`.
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

`POST /logout` exige `#[Auth]`. O `Core\Security\TokenBlacklist` grava `revoked-token:<tokenId>` no Redis com TTL até a expiração do token, e o `AuthMiddleware` rejeita tokens revogados com `401` — assim um JWT deixa de ser aceito antes do `exp` sem consultar o banco.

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
| `POST /admin/mangas` | moderador, admin | Recebe `multipart/form-data` (`name`, `synopsis`, `status`, `author_id`, `categories[]`, `cover`), valida `CreateMangaRequest` e responde `201`. `name` já existente responde `409`. |
| `PUT /admin/mangas/{id}` | moderador, admin | Atualização parcial via `UpdateMangaRequest`: campos ausentes ficam inalterados; a capa só é trocada quando um novo arquivo é enviado. `name` já usado por outro mangá responde `409`; mangá inexistente responde `404`. |
| `POST /admin/mangas/{id}/activate` | moderador, admin | Marca `is_active = 1` e responde `200`. |
| `POST /admin/mangas/{id}/deactivate` | moderador, admin | Marca `is_active = 0` e responde `200`. |
| `DELETE /admin/mangas/{id}` | admin | Remove o mangá (com suas associações) e a capa do disco, respondendo `200`. |

- Schema em `010_create_mangas_table.sql` (`name`/`slug` únicos, `cover`, `synopsis`, `status`, `author_id` com FK para `authors`, `is_active`); a relação muitos-para-muitos com as categorias vive em `manga_categories` (`011_create_manga_categories_table.sql`, FKs com `ON DELETE CASCADE`).
- `status` é um dos valores de `App\Models\Manga::STATUSES`: **andamento**, **completo**, **hiato**, **cancelado**.
- O `slug` é gerado pelo sistema a partir do `name` via `App\Models\Manga::slugify()` (fallback `"manga"`); a unicidade do `name` é case/acento-insensível (chave = `slug`), com `409` em `AdminMangaController::assertNameIsAvailable()`.
- **Capa (upload real)**: o arquivo chega em `multipart/form-data` no campo `cover`. O `Request` expõe `file('cover')` (`Core\Http\UploadedFile`) e o `Core\Storage\FileStorage` confere o MIME real (`image/jpeg|png|webp|gif`, até 2 MB) e grava com **nome aleatório** em `public/uploads/covers`, devolvendo a URL pública `/uploads/covers/<nome>`. O nome/extensão enviados pelo cliente nunca são usados. Diretório e prefixo público vêm de `config/upload.php` (`UPLOAD_COVERS_DIRECTORY`).
- `author_id` e `categories` são validados quanto à existência (`assertAuthorIsValid`/`assertCategoriesAreValid`); autor/categoria inválidos, capa ausente ou capa de tipo não suportado respondem `422` (`ValidationException`).
- `App\Repositories\MangaRepository` expõe `all()`, `findById()`, `findBySlug()`, `findByName()`, `create()`, `update()`, `activate()`, `deactivate()` e `delete()`; `create`, `update` e `delete` rodam em **transação** (as associações de categoria são sincronizadas de forma atômica com o mangá). `update()` só substitui as categorias quando a lista é enviada (`null` mantém as atuais).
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
| `GET /mangas/{slug}` | Detalhe de um mangá ativo pelo **slug**, com `author` e `categories` resolvidos (objetos completos). Inexistente ou inativo responde `404`. |
| `GET /mangas/{slug}/chapters` | Lista os capítulos do mangá ativo (mesmo `Chapter::toArray()`). Mangá inexistente ou inativo responde `404`. |
| `GET /mangas/{slug}/chapters/{number}` | Detalhe do capítulo pelo **número** dentro do mangá, com `pages` (URLs públicas das imagens, na ordem de leitura). Mangá/capítulo inexistente ou inativo responde `404`. |
| `GET /categories` | Lista as categorias ativas (mesmo `Category::toArray()`). Serve para o cliente montar os filtros. |

Parâmetros de query de `GET /mangas` (todos opcionais):

| Parâmetro | Efeito |
|---|---|
| `q` | Busca parcial pelo `name` (`LIKE %q%`). |
| `category` | Filtra por categoria, aceitando **id ou slug**. Valor sem correspondência devolve página vazia (não ignora o filtro). |
| `author` | Filtra por autor, aceitando **id ou slug** (mesma regra do `category`). |
| `status` | Filtra pelo `status` (`App\Models\Manga::STATUSES`). |
| `page` | Página (1-based, padrão `1`). |
| `per_page` | Itens por página (padrão `20`, teto `100`). |

- `Core\Http\Request` agora expõe a query string: `Request::query(string $name, ?string $default = null): ?string` devolve o parâmetro (ou o default quando ausente/não escalar), e `Request::fromGlobals()` popula a query a partir de `$_GET`.
- `App\Repositories\MangaRepository` ganhou `paginate(array $filters, int $page, int $perPage): array` (devolve `['items' => list<Manga>, 'total' => int]`, sempre com `is_active = 1` e filtros opcionais `search`/`categoryId`/`authorId`/`status`) e `findActiveBySlug()`; `App\Repositories\CategoryRepository` ganhou `allActive()`.
- Os capítulos usam o `Core\Storage\CbzExtractor` (injetado no controller): o novo `pages(string $folder): list<string>` devolve as URLs públicas das páginas já gravadas, na ordem de leitura (nome = sequência zero-padded), e `[]` quando a pasta não existe.
- Os controllers recebem os repositórios (e o extrator) por parâmetros opcionais, mantendo-se instanciáveis sem argumentos.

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

## Restrições e armadilhas

- **Nunca** quebre o envelope padrão de resposta.
- Preserve a estrutura de subpastas ao gerar identificadores de rota — não use `pathinfo($caminho, PATHINFO_FILENAME)`.
- O cache de rotas deve guardar **valores já processados** dos atributos (sem Reflection em runtime).
- `RecursiveIteratorIterator` **não** possui `getSubPathname()`; use `getPathname()` e subtraia o prefixo da raiz.
