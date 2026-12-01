# Relatório de Verificação do Projeto

Data: 2026-12-01
Ambiente: Windows Server 2022 + Apache 2.4.71 + PHP 8.4.28 (FastCGI/mod_fcgid) + MySQL 8.4 + Redis (cloud) + Meilisearch

Método: leitura de código-fonte, das rotas declaradas por atributo, dos logs do Apache e da aplicação, execução da suíte de testes e requisições HTTP reais contra o servidor.

---

## 1. Problema relatado — `/docs/openapi.json`

**Conclusão: o endpoint está funcionando.** Não há defeito de código.

Evidências coletadas:

| Verificação | Resultado |
|---|---|
| `GET http://localhost/docs` | `200` (página Swagger UI) |
| `GET http://localhost/docs/openapi.json` | `200`, JSON válido de ~103 KB, `openapi: 3.0.3` |
| `GET http://82.153.205.154/docs/openapi.json` (acesso externo) | `200` |
| `GET /docs/openapi.json` no log de acesso, IP do próprio usuário | `200` (várias vezes) |
| Suíte de testes | `OK (363 tests, 680 assertions)` |

A rota está registrada e é servida normalmente. As causas prováveis do "não consigo acessar", em ordem de probabilidade:

1. **Erro de digitação na URL.** O único `404` registrado nos logs para essa rota é exatamente `GET /docs/openapi.jso` (falta o `n` final) — verificado em [access_log](file:///C:/Apache24/logs/access_log). Vale conferir se a URL usada é `/docs/openapi.json` (com `.json`).
2. **HTTPS.** A porta 443 **não está escutando** (confirmado por `netstat`); apenas HTTP/80. Se o navegador forçar `https://` (Chrome "Sempre usar HTTPS" / HSTS) o acesso falha com erro de conexão, mesmo com o `http://` funcionando.
3. **CDN do Swagger UI.** A página `/docs` carrega `swagger-ui.css`/`.js` de `cdn.jsdelivr.net` (ver [DocsController.php](file:///c:/projeto/app/Controllers/DocsController.php#L86-L92)). Se essa CDN estiver bloqueada/lenta na rede do usuário, a página fica em branco — o que costuma ser confundido com "a documentação não abre".

Observação técnica adicional (não é a causa, mas é uma limitação real): a rota só aceita o método `GET`. Requisição `HEAD /docs/openapi.json` retorna `404`. Browsers usam `GET`, então isso não afeta o uso normal.

---

## 2. O que está implementado

### 2.1 Núcleo (infraestrutura) — `core/`
- Roteamento por atributos `#[Router]` com cache em `cache/routes.php` (assinatura por caminho + mtime).
- `Application` → `Router` → `Dispatcher` → `ExceptionHandler`, envelope JSON padronizado.
- Atributos: `#[Router]`, `#[RateLimit]`, `#[Validate]`, `#[Auth]` e regras (`#[Required]`, `#[Email]`, `#[Length]`, `#[Regex]`, `#[In]`, `#[IsArray]`).
- Conexão PDO (`Database`), configuração com notação de pontos (`Config`).
- Logging estruturado em JSON (PSR-3-like), handlers `FileHandler`/`RedisHandler`.
- Upload: `FileStorage` (capas) e `CbzExtractor` (extração de páginas de `.cbz`).
- Mail transacional (`SmtpMailer` via PHPMailer).
- Busca: interface `SearchEngine` + backend `MeilisearchEngine` (cURL) + `SearchEngineFactory`, com fallback para `LIKE` do MySQL.

### 2.2 Autenticação e segurança
- `POST /register`, `POST /login`, `GET /me`, `POST /logout`.
- JWT HS256 (firebase/php-jwt) com claims `sub`, `email`, `role`, `ver`.
- Revogação por token (`TokenBlacklist`/Redis) e revogação em massa por versão (`TokenVersionGuard`).
- Reset de senha: `POST /password/forgot`, `POST /password/reset` (rate limit 5/60s; resposta uniforme para evitar enumeração).
- Autorização por papel em `#[Auth(roles: [...])]`, com `403` quando o papel não é permitido.

### 2.3 Administração (protegida)
| Módulo | Rotas | Papéis de escrita | Delete |
|---|---|---|---|
| Usuários | `/admin/users` (+ban/unban) | moderador, admin | admin |
| Categorias | `/admin/categories` (+activate/deactivate) | moderador, admin | admin |
| Tipos | `/admin/types` (+activate/deactivate) | moderador, admin | admin |
| Autores | `/admin/authors` (+activate/deactivate) | moderador, admin | admin |
| Mangás | `/admin/mangas` (upload de capa, títulos alternativos, categorias) | moderador, admin | admin |
| Capítulos | `/admin/mangas/{id}/chapters` (upload `.cbz`) | moderador, admin | admin |

- Slugs gerados pelo sistema (`Core\Support\Str::slug()`), unicidade de `name` case/acento-insensível com `409`.
- Escalada de privilégio bloqueada; isolamento de admins; autoproteção (não banir/deletar a si mesmo).

### 2.4 Catálogo público
- `GET /mangas` (busca `q`, filtros `category`/`author`/`status`, paginação).
- `GET /mangas/{slug}`, `GET /mangas/{slug}/chapters`, `GET /mangas/{slug}/chapters/{number}`.
- `GET /categories`.
- Rate limit 60/60s; apenas registros ativos.

### 2.5 Busca
- Meilisearch em execução, índice `mangas` populado (**2 documentos** no momento da verificação).
- Outbox `search_outbox` + comandos `php bin/console search:setup|reindex|sync`.
- Sinônimos configurados via `SEARCH_SYNONYMS` (`aot`, `op`).

### 2.6 Documentação
- `GET /docs` (Swagger UI) e `GET /docs/openapi.json` (OpenAPI 3.0.3 gerado em runtime).

### 2.7 Testes
- 363 testes / 680 asserções, todos verdes.

---

## 3. O que NÃO está implementado / lacunas

### 3.1 Infraestrutura e operação
- **HTTPS (443) não configurado** — só HTTP/80 (ver [AMBIENTE.md](file:///c:/projeto/AMBIENTE.md#L318-L326)).
- **`APP_DEBUG=true` está ativo em [.env](file:///c:/projeto/.env#L1)** — em produção, detalhes de erros 500 são expostos. O `.env.example` traz `false`.
- **Sem automação do outbox de busca** — `search:sync` precisa ser executado manualmente; não há agendador (cron/task). O índice fica defasado até rodar o comando.
- **Sem CORS** — nenhum header `Access-Control-Allow-*`; um frontend hospedado em outro domínio não conseguirá consumir a API no navegador.
- **Sem tratamento de `OPTIONS`/preflight** — nenhuma rota responde `OPTIONS`.
- **SMTP de desenvolvimento** — `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025` (servidor de teste local), inadequado para produção.
- **Sem favicon** — `GET /favicon.ico` retorna `404` (cosmético).

### 3.2 API / funcionalidades
- **Catálogo público não expõe `/types` nem `/authors`** — só existe `GET /categories`. O cliente não consegue montar filtros de tipo/autor pela API pública (os filtros `author`/`category` de `/mangas` aceitam id/slug, mas não há rota para listá-los), e o parâmetro `status` é texto livre, sem validação contra `Manga::STATUSES`.
- **Sem paginação nas listagens administrativas** — `GET /admin/users`, `/admin/categories`, `/admin/types`, `/admin/authors`, `/admin/mangas` retornam a coleção inteira.
- **Sem rate limit nas rotas administrativas** — apenas `#[Auth]`; só autenticação e catálogo têm `#[RateLimit]`.
- **Sem verificação/confirmação de e-mail** no cadastro.
- **Sem refresh token** — apenas access token JWT com TTL fixo (`JWT_TTL=3600`); expirou, precisa logar de novo.
- **Sem endpoints de autoatendimento do usuário** — não há como o usuário autenticado alterar o próprio nome/senha (`PUT /admin/users/{id}` é administrativo).
- **Sem recursos de produto comuns a um leitor de mangá**: favoritos/biblioteca, histórico de leitura, comentários/avaliações, "continuar lendo", capítulos recentes/últimas atualizações.

### 3.3 Integridade de dados / arquivos
- **Excluir um mangá não remove as pastas de páginas dos capítulos no disco.** O `ON DELETE CASCADE` apaga as linhas de `chapters` no banco, mas os diretórios `public/uploads/chapters/<id>` permanecem órfãos. Confirmado em [AdminMangaController::destroy](file:///c:/projeto/app/Controllers/Admin/AdminMangaController.php#L137-L147) (remove o mangá e a capa, não as páginas). Já documentado como limitação em [AGENTS.md](file:///c:/projeto/AGENTS.md).
- **Créditos órfãos de capa em update**: o update remove a capa antiga, mas não há tratamento equivalente para limpeza de páginas ao atualizar capítulos (os capítulos não trocam de `.cbz`; recriar exige delete + create).

### 3.4 Qualidade / processo
- `git` não instalado; sem versionamento local, sem CI.
- Sem ambiente conteinerizado (Docker) nem `.env` por ambiente além de `.env`/`.env.example`.

---

## 4. Riscos e prioridades sugeridas

| Prioridade | Item | Motivo |
|---|---|---|
| Alta | `APP_DEBUG=false` em produção | exposição de detalhes internos em erros 500 |
| Alta | Configurar HTTPS/443 (ou bloquear redirecionamento do navegador) | acessos que forçam HTTPS falham hoje |
| Alta | Automatizar `search:sync` (Task Scheduler) | índice de busca fica desatualizado silenciosamente |
| Média | CORS + `OPTIONS` | necessário se houver frontend em outro domínio |
| Média | Limpar páginas de capítulos ao excluir mangá | evita lixo em disco e efeitos colaterais |
| Média | SMTP real | reset de senha não envia e-mail fora do ambiente local |
| Baixa | `/types` e `/authors` públicos; `status` validado | melhora a montagem de filtros no cliente |
| Baixa | Paginação + rate limit no admin | robustez das listagens administrativas |

---

## 5. Resumo

O projeto está **consistente e funcional**: núcleo, autenticação/autorização, administração de usuários/categorias/tipos/autores/mangás/capítulos, catálogo público, busca com Meilisearch, logging, docs e 363 testes passando.

O `/docs/openapi.json` **está operacional** (200 local e externo); o relato de inacessibilidade corresponde muito provavelmente a um erro de digitação na URL (`.jso`), ao redirecionamento automático para HTTPS (porta fechada) ou à CDN do Swagger UI bloqueada — não a um bug no código.

As lacunas concentram-se em **endurecimento de produção** (HTTPS, `APP_DEBUG`, SMTP, CORS, automação do outbox) e em **funcionalidades ainda não construídas** (verificação de e-mail, refresh token, perfil próprio, favoritos/histórico/comentários, endpoints públicos de tipos/autores).
