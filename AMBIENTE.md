# Configuração do Ambiente — PHP + Apache + MySQL + Redis + Meilisearch + Mailpit

Documentação do ambiente instalado nesta máquina para servir o projeto em `c:\projetos\projeto\public`.

Última atualização: 2026-12-06

---

## 1. Visão geral

| Item | Valor |
|---|---|
| Sistema | Windows Server, x64 |
| Projeto | `c:\projetos\projeto` — DocumentRoot é `c:\projetos\projeto\public` |
| PHP | 8.4.28 (Thread Safe / ZTS, Visual C++ 2022 x64) |
| SAPI em uso | `cgi-fcgi` (FastCGI via mod_fcgid) |
| Apache | 2.4.71 (Win64, VS18 — Apache Lounge), mod_fcgid 2.3.10 |
| Porta pública | 80 (HTTP) |
| Composer | 2.11.3 (`C:\php\composer.phar`) |
| MySQL | 8.4.7 LTS — `C:\mysql\` (serviço `MySQL84`, `127.0.0.1:3306`) |
| Redis | 5.0.14.1 — `C:\redis\` (serviço `Redis`, `127.0.0.1:6379`) |
| Meilisearch | 1.59.0 — `C:\tools\meilisearch\` (Tarefa Agendada `Meilisearch`, `127.0.0.1:7700`) |
| Mailpit (SMTP) | v1.34.1 — `C:\tools\mailpit\` (Tarefa Agendada `Mailpit`, SMTP `127.0.0.1:1025`, UI `127.0.0.1:8025`) |
| Acesso externo | Habilitado (firewall liberado) — `http://82.153.205.154/` e `https://82.153.205.154/` (Let's Encrypt) |

---

## 2. Diretórios

| Caminho | Descrição |
|---|---|
| `c:\projetos\projeto\public` | Raiz dos documentos (`DocumentRoot`) — contém `index.php` e `.htaccess` |
| `c:\projetos\projeto\.env` | Configuração da aplicação (não versionado — contém segredos) |
| `c:\projetos\projeto\storage\logs` | Logs JSON diários da aplicação |
| `c:\projetos\projeto\storage\meilisearch\data` | Dados do Meilisearch |
| `C:\php` | Instalação do PHP |
| `C:\php\php.ini` | Arquivo de configuração ativo do PHP (base `php.ini-production`) |
| `C:\php\php-cgi.exe` | Binário FastCGI usado pelo Apache |
| `C:\php\ext` | Extensões (DLLs) do PHP |
| `C:\php\composer.phar` | Composer (executável PHP) |
| `C:\php\composer.bat` | Wrapper do comando `composer` no Windows |
| `C:\Apache24` | Instalação do Apache (`ServerRoot`) |
| `C:\Apache24\conf\httpd.conf` | Configuração principal do Apache |
| `C:\Apache24\modules` | Módulos do Apache (`.so`), incluindo `mod_fcgid.so` |
| `C:\Apache24\logs` | Logs (`access_log`, `error_log`, `httpd.pid`) |
| `C:\mysql` | Instalação do MySQL (`bin`, `lib`, `share`, `data`) |
| `C:\mysql\my.ini` | Configuração ativa do MySQL |
| `C:\redis` | Instalação do Redis (`redis-server.exe`, `redis-cli.exe`) |
| `C:\redis\redis.windows.conf` | Configuração ativa do Redis |
| `C:\tools\meilisearch` | Binário do Meilisearch |
| `C:\tools\mailpit` | Binário do Mailpit e banco de mensagens (`mailpit.db`) |

---

## 3. Apache — `C:\Apache24\conf\httpd.conf`

Configurações aplicadas (linhas relevantes):

```apache
Define SRVROOT "C:/Apache24"

Listen 80
ServerName localhost:80

# Módulos habilitados
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule fcgid_module   modules/mod_fcgid.so

DocumentRoot "C:/projetos/projeto/public"
<Directory "C:/projetos/projeto/public">
    Options Indexes FollowSymLinks ExecCGI
    AllowOverride All
    Require all granted
</Directory>

<IfModule dir_module>
    DirectoryIndex index.php index.html
</IfModule>

# PHP via FastCGI (mod_fcgid)
<IfModule fcgid_module>
    FcgidInitialEnv PHPRC "C:/php"
    FcgidInitialEnv PATH "C:/php;C:/Windows/System32;C:/Windows"
    AddHandler fcgid-script .php
    FcgidWrapper "C:/php/php-cgi.exe" .php
    FcgidMaxRequestLen 268435456
    FcgidIOTimeout 300
    FcgidBusyTimeout 300
    FcgidIdleTimeout 120
</IfModule>

LogLevel warn
```

Observações:
- `ExecCGI` é obrigatório no `Options` para o handler do `mod_fcgid` funcionar (sem ele o Apache retorna **403**).
- `AllowOverride All` habilita o uso do `.htaccess` em `public`.
- `mod_fcgid.so` (versão 2.3.10, win64-VS18) foi copiado manualmente para `C:\Apache24\modules\`.
- `mod_rewrite` reescreve as requisições para `index.php` (front controller único), exceto ficheiros/diretórios físicos.

---

## 4. PHP — `C:\php\php.ini`

Base: `php.ini-production` (com `display_errors = Off`). Ajustes aplicados:

```ini
extension_dir = "C:/php/ext"
date.timezone = "Asia/Shanghai"

; Extensões habilitadas
extension=bz2
extension=curl
extension=ftp
extension=fileinfo
extension=gd
extension=gettext
extension=gmp
extension=intl
extension=ldap
extension=mbstring
extension=exif
extension=mysqli
extension=openssl
extension=pdo_mysql
extension=pdo_pgsql
extension=pdo_sqlite
extension=pgsql
extension=shmop
extension=soap
extension=sockets
extension=sodium
extension=sqlite3
extension=xsl
extension=zip
zend_extension=opcache

upload_max_filesize = 64M
post_max_size = 64M
max_execution_time = 120
memory_limit = 256M
```

Módulos carregados (`php -m`): bcmath, bz2, calendar, ctype, curl, date, dom, exif, fileinfo, filter, ftp, gd, gettext, gmp, hash, iconv, intl, json, ldap, libxml, mbstring, mysqli, mysqlnd, openssl, pcre, PDO, pdo_mysql, pdo_pgsql, pdo_sqlite, pgsql, Phar, random, readline, Reflection, session, shmop, SimpleXML, soap, sockets, sodium, SPL, sqlite3, standard, tokenizer, xml, xmlreader, xmlwriter, xsl, Zend OPcache, zip, zlib.

### Composer

| Item | Valor |
|---|---|
| Versão | 2.11.3 |
| Executável | `C:\php\composer.phar` |
| Comando Windows | `C:\php\composer.bat` (no PATH, chamado como `composer`) |

Conteúdo de `C:\php\composer.bat`:

```bat
@echo OFF
setlocal DISABLEDELAYEDEXPANSION
php "%~dp0composer.phar" %*
```

Observação: `git` não está instalado. Não impede o uso normal do Composer (dependências do Packagist), mas pacotes de desenvolvimento vindos de repositórios Git podem exigir o Git.

---

## 5. Serviços e tarefas do Windows

| Nome | Tipo | Executável | Estado |
|---|---|---|---|
| `Apache2.4` | Serviço | `"C:\Apache24\bin\httpd.exe" -k runservice` | Running / Automático |
| `MySQL84` | Serviço | `C:\mysql\bin\mysqld.exe --defaults-file=C:\mysql\my.ini MySQL84` | Running / Automático |
| `Redis` | Serviço | `"C:\redis\redis-server.exe" --service-run C:\redis\redis.windows.conf --loglevel notice` | Running / Automático |
| `Meilisearch` | Tarefa Agendada | `C:\tools\meilisearch\meilisearch.exe --db-path "C:\projetos\projeto\storage\meilisearch\data" --http-addr 127.0.0.1:7700 --master-key <MEILISEARCH_KEY> --no-analytics` | Running / SYSTEM, AtStartup |
| `Mailpit` | Tarefa Agendada | `C:\tools\mailpit\mailpit.exe --smtp 127.0.0.1:1025 --listen 127.0.0.1:8025 --database C:\tools\mailpit\mailpit.db` | Running / SYSTEM, AtStartup |

Observação: o Meilisearch e o Mailpit rodam como **Tarefas Agendadas** (não como serviços) para não dependerem de um terminal aberto; ambas iniciam com o sistema (`AtStartup`, conta `SYSTEM`) e são reiniciadas em caso de falha.

Instalação do serviço do Apache: `C:\Apache24\bin\httpd.exe -k install -n "Apache2.4"`

---

## 6. MySQL

| Item | Valor |
|---|---|
| Versão | 8.4.7 (Community, winx64) |
| Diretório | `C:\mysql` |
| Configuração | `C:\mysql\my.ini` |
| Data dir | `C:\mysql\data` |
| Serviço Windows | `MySQL84` (Running / Automático) |
| Porta | 3306 — bind em `127.0.0.1` (não exposto à internet) |
| Charset padrão | `utf8mb4` / `utf8mb4_0900_ai_ci` |
| Log de erro | `C:\mysql\data\mysql-error.log` |

Configuração aplicada em `C:\mysql\my.ini`:

```ini
[mysqld]
basedir=C:/mysql
datadir=C:/mysql/data
port=3306
bind-address=127.0.0.1
character-set-server=utf8mb4
collation-server=utf8mb4_0900_ai_ci
skip-name-resolve
log-error=C:/mysql/data/mysql-error.log

[client]
port=3306
default-character-set=utf8mb4
```

> O `skip-name-resolve` evita a resolução reversa de `127.0.0.1`, que causava ambiguidade entre as contas `projeto@localhost` e `projeto@127.0.0.1` ("Access denied").

Sequência de instalação executada:

```powershell
# Inicializa o data dir (cria root@localhost sem senha)
C:\mysql\bin\mysqld.exe --defaults-file=C:\mysql\my.ini --initialize-insecure --console

# Instala o serviço do Windows e inicia
C:\mysql\bin\mysqld.exe --install MySQL84 --defaults-file=C:\mysql\my.ini
Start-Service MySQL84
```

Banco e usuários:

| Item | Valor |
|---|---|
| Database | `projeto` (`utf8mb4` / `utf8mb4_0900_ai_ci`) |
| Usuário da aplicação | `projeto` |
| Senha da aplicação | definida no `.env` (`DB_PASSWORD`) |
| Usuário administrativo | `root@localhost` |

Credenciais e integração com o projeto:
- As senhas **não** são versionadas: as da aplicação ficam no `.env` (ignorado pelo Git); o `.env.example` é versionado sem senha.
- A configuração do projeto fica em `config/database.php`, lida pelas variáveis `DB_*` do `.env`.
- Módulo PHP usado: `pdo_mysql` (habilitado).

### Migrations

O schema é versionado em `database/migrations/` (23 arquivos `.sql`, do `001_create_users_table.sql` ao `023_add_vip_expires_at_to_users.sql`). Aplicação (o `--password` na linha de comando sofre interpolação do PowerShell; use `MYSQL_PWD`):

```powershell
$env:MYSQL_PWD='<DB_PASSWORD>'
Get-ChildItem c:\projetos\projeto\database\migrations\*.sql | Sort-Object Name | ForEach-Object {
    C:\mysql\bin\mysql.exe -u projeto -D projeto -e "source $($_.FullName.Replace('\','/'))"
}
```

---

## 7. Redis

| Item | Valor |
|---|---|
| Versão | 5.0.14.1 (Redis for Windows) |
| Diretório | `C:\redis` |
| Configuração | `C:\redis\redis.windows.conf` |
| Serviço Windows | `Redis` (Running / Automático) |
| Porta | 6379 — `127.0.0.1` |
| Uso no projeto | Rate limit (`#[RateLimit]`), blacklist de tokens (`revoked-token:<id>`) e cache da versão de token (`token-version:<id>`) |

Ajustes em `C:\redis\redis.windows.conf`: `logfile "C:/redis/redis.log"` e `dir C:/redis`.

---

## 8. Meilisearch

| Item | Valor |
|---|---|
| Versão | 1.59.0 |
| Binário | `C:\tools\meilisearch\meilisearch.exe` |
| Dados | `C:\projetos\projeto\storage\meilisearch\data` |
| Endereço | `http://127.0.0.1:7700` |
| Índice | `mangas` (atributos pesquisáveis: `name`, `titles`, `synopsis`) |
| Persistência | Tarefa Agendada `Meilisearch` (SYSTEM, AtStartup) |

Integração (ver `AGENTS.md` → **Pesquisa**):
- `SEARCH_DRIVER=meilisearch` no `.env` liga o motor; qualquer outro valor faz o catálogo cair no `LIKE` do MySQL.
- Criar/configurar o índice: `php bin/console search:setup`
- Reconstruir a partir do MySQL: `php bin/console search:reindex`
- Aplicar o outbox pendente: `php bin/console search:sync`

---

## 9. Mailpit (SMTP de desenvolvimento)

| Item | Valor |
|---|---|
| Versão | v1.34.1 |
| Binário | `C:\tools\mailpit\mailpit.exe` |
| SMTP | `127.0.0.1:1025` |
| Interface web / API | `http://127.0.0.1:8025` |
| Banco de mensagens | `C:\tools\mailpit\mailpit.db` |
| Persistência | Tarefa Agendada `Mailpit` (SYSTEM, AtStartup) |

- O projeto envia e-mails transacionais (confirmação de e-mail no cadastro, redefinição de senha) via SMTP; o Mailpit captura essas mensagens em vez de entregá-las externamente.
- A configuração do projeto (`.env`): `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`, `MAIL_USERNAME=`/`MAIL_PASSWORD=` vazios (sem autenticação), `MAIL_ENCRYPTION=` vazio.
- `MAIL_FROM_ADDRESS` precisa de um domínio **com ponto** (ex.: `no-reply@projeto.local`): o PHPMailer rejeita remetentes como `no-reply@localhost`.

---

## 10. Configuração da aplicação — `.env`

O `.env` na raiz do projeto é lido pelo `phpdotenv` e é a fonte das configurações (`DB_*`, `JWT_*`, `MAIL_*`, `SEARCH_*`, `CORS_*`, `LOG_*`, `DOCS_*`, `BILLING_*`, `REDIS_URL`). Ele **não** é versionado.

Pontos de atenção:
- Valores com espaços ou caracteres especiais precisam de aspas (ex.: `DOCS_TITLE="Projeto API"`); o `phpdotenv` lança `InvalidFileException` em caso de espaço inesperado.
- `APP_DEBUG=false` em produção: em erro 500 a mensagem só é exposta quando `APP_DEBUG=true`.
- `JWT_SECRET` deve ter no mínimo 32 bytes (HS256).
- CORS: `CORS_ALLOWED_ORIGINS=*` libera qualquer origem.

---

## 11. Firewall / Acesso à internet

Regras de entrada criadas (perfil `Any`, ação Allow):

| Regra | Tipo | Detalhe |
|---|---|---|
| `Projeto API - HTTP (TCP 80)` | Porta | TCP 80 |
| `Projeto API - HTTPS (TCP 443)` | Porta | TCP 443 |
| `Projeto API - Apache httpd.exe` | Programa | `C:\Apache24\bin\httpd.exe` |

O Apache escuta em `0.0.0.0:80`, `[::]:80`, `0.0.0.0:443` e `[::]:443`; a API responde **200** pelo IP público em HTTP e HTTPS.

Acesso público: `http://82.153.205.154/` e `https://82.153.205.154/`

Para remover as liberações de firewall:

```powershell
Remove-NetFirewallRule -DisplayName "Projeto API - HTTP (TCP 80)","Projeto API - HTTPS (TCP 443)","Projeto API - Apache httpd.exe"
```

---

## 12. Rede

| Item | Valor |
|---|---|
| IP público | `82.153.205.154` (atribuído direto na interface Ethernet) |
| Adaptador VPN/túnel | `ProTUN` — IP `10.2.0.2` |
| IP de saída efetivo | passa pelo túnel ProTUN |

Observação: a máquina possui IP público direto na interface Ethernet, portanto **não é necessário port forwarding** em roteador. O tráfego de saída passa pelo túnel ProTUN, mas o acesso de entrada pela Internet funciona pela Ethernet.

---

## 13. Comandos úteis

```powershell
# Apache
C:\Apache24\bin\httpd.exe -t                 # testar configuração
C:\Apache24\bin\httpd.exe -k restart         # reiniciar
C:\Apache24\bin\httpd.exe -k stop            # parar
C:\Apache24\bin\httpd.exe -k start           # iniciar

# Serviços
Get-Service Apache2.4, MySQL84, Redis
Restart-Service Apache2.4
Start-Service MySQL84
Restart-Service Redis

# Tarefas agendadas (Meilisearch / Mailpit)
Get-ScheduledTask -TaskName Meilisearch, Mailpit | Select-Object TaskName, State
Start-ScheduledTask -TaskName Meilisearch
Restart-ScheduledTask -TaskName Mailpit

# PHP
php -v
php -m

# Composer
composer install
composer dump-autoload
composer diagnose

# Console da aplicação (busca)
php bin/console search:setup
php bin/console search:reindex
php bin/console search:sync

# Testes
php vendor/bin/phpunit --no-coverage

# Logs
Get-Content C:\Apache24\logs\error_log -Tail 50
Get-Content C:\Apache24\logs\access_log -Tail 50
Get-Content c:\projetos\projeto\storage\logs\app-*.log -Tail 20
```

---

## 14. Logs e arquivos

| Arquivo | Conteúdo |
|---|---|
| `C:\Apache24\logs\error_log` | Erros/diagnóstico do Apache |
| `C:\Apache24\logs\access_log` | Requisições HTTP |
| `C:\Apache24\logs\httpd.pid` | PID do processo do Apache |
| `C:\mysql\data\mysql-error.log` | Erros/diagnóstico do MySQL |
| `C:\redis\redis.log` | Log do Redis |
| `c:\projetos\projeto\storage\logs\app-YYYY-MM-DD.log` | Log JSON da aplicação (um por dia) |

---

## 15. Pendências / segurança

- **HTTPS (443) configurado** — certificado Let's Encrypt para o IP (perfil `shortlived`, validade ~6 dias) servido pelo `mod_ssl`, renovado automaticamente pela tarefa `LetsEncrypt-Renew` (ver seção 16). Para produção séria, ainda recomenda-se um domínio próprio (certificado de 90 dias e renovação mais folgada).
- **Nenhuma conta de administrador criada** — o cadastro público cria apenas papel `user`; um `admin`/`moderador` deve ser criado via SQL (`UPDATE users SET role='admin' ...` ou `INSERT` direto), pois os endpoints de administração exigem um token privilegiado.
- **MySQL/Redis/Meilisearch/Mailpit** escutam apenas em `127.0.0.1` — não expostos à internet. Guardar as credenciais em cofre de senhas.
- **`APP_DEBUG=false`** ativo em produção (mensagens de erro 500 não são expostas).
- **CORS `*`** — restringir `CORS_ALLOWED_ORIGINS` para os domínios reais do front-end.
- Para domínio próprio: criar registro DNS tipo A apontando para `82.153.205.154`.
- `public\index.php` é o front controller (autoload do Composer + `Core\Application::run`) e `public\.htaccess` reescreve as requisições para ele; as respostas saem em JSON no envelope padrão.
- Recomendações adicionais: restringir acesso por IP (`Require ip`) ou adicionar autenticação básica caso a API não deva ficar totalmente pública.

---

## 16. HTTPS (Let's Encrypt para o IP)

Desde 2026 o Let's Encrypt emite certificados para endereços IP (IPv4/IPv6), mas **apenas** com o perfil `shortlived` (validade de 160 h, ~6 dias) e validação por `http-01` ou `tls-alpn-01` (o desafio `dns-01` não se aplica a IP).

| Item | Valor |
|---|---|
| Cliente ACME | `lego` 5.9.0 — `C:\tools\lego\lego.exe` |
| Conta / armazenamento | `C:\tools\lego\data` |
| Certificado | `C:\tools\lego\data\certificates\82.153.205.154.crt` (+ `.key`, `.issuer.crt`) |
| Validação | `http-01` via webroot: `C:\projetos\projeto\public\.well-known\acme-challenge` (o `.htaccess` já libera arquivos físicos) |
| Apache | `mod_ssl` + `mod_socache_shmcb` habilitados; `Listen 443 https`; `<VirtualHost *:443>` no fim do `httpd.conf` |
| Renovação | Tarefa Agendada `LetsEncrypt-Renew` (SYSTEM, diária às 03:30) → `C:\tools\lego\renew.ps1`, que roda o lego e reinicia o Apache só quando o certificado muda |

Emissão/renovação manual:

```powershell
C:\tools\lego\lego.exe run --accept-tos --server letsencrypt --profile shortlived `
  --http --http.webroot "C:\projetos\projeto\public" --path "C:\tools\lego\data" -d 82.153.205.154
C:\Apache24\bin\httpd.exe -k restart
```

Observações:
- Como a validade é de ~6 dias, a renovação automática é **obrigatória**: sem ela o HTTPS expira em poucos dias.
- Para ensaiar sem consumir os limites de produção, use `--server letsencrypt-staging` (certificado não confiável, apenas para teste); remova o certificado gerado antes de emitir o de produção, pois o lego guarda os arquivos em `certificates/` com o nome do IP.
