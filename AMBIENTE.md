# Configuração do Ambiente — PHP + Apache + Composer

Documentação do ambiente instalado nesta máquina para servir o projeto em `c:\projeto\public`.

Última atualização: 2026-11-28

---

## 1. Visão geral

| Item | Valor |
|---|---|
| Sistema | Windows Server 2022 (build 20348), x64 |
| PHP | 8.4.28 (Thread Safe / ZTS, Visual C++ 2022 x64) |
| SAPI em uso | `cgi-fcgi` (FastCGI via mod_fcgid) |
| Apache | 2.4.71 (Win64, VS18 — Apache Lounge) |
| Porta | 80 (HTTP) |
| DocumentRoot | `C:\projeto\public` |
| Serviço Windows | `Apache2.4` (Running / Automático) |
| Composer | 2.11.3 (`C:\php\composer.phar`) |
| Acesso externo | Habilitado (firewall liberado) — `http://82.153.205.154/` |
| Banco de dados | MySQL 8.4.3 LTS — `C:\mysql\` (serviço `MySQL84`, porta 3306 em `127.0.0.1`) |

---

## 2. Diretórios

| Caminho | Descrição |
|---|---|
| `C:\php` | Instalação do PHP |
| `C:\php\php.ini` | Arquivo de configuração ativo do PHP |
| `C:\php\php-cgi.exe` | Binário FastCGI usado pelo Apache |
| `C:\php\ext` | Extensões (DLLs) do PHP |
| `C:\php\composer.phar` | Composer (executável PHP) |
| `C:\php\composer.bat` | Wrapper do comando `composer` no Windows |
| `C:\Apache24` | Instalação do Apache (`ServerRoot`) |
| `C:\Apache24\conf\httpd.conf` | Configuração principal do Apache |
| `C:\Apache24\modules` | Módulos do Apache (`.so`) |
| `C:\Apache24\logs` | Logs (`access_log`, `error_log`, `httpd.pid`) |
| `C:\Apache24\bin\httpd.exe` | Executável do Apache |
| `C:\projeto\public` | Raiz dos documentos (`DocumentRoot`) — contém `index.php` e `.htaccess` |
| `C:\mysql` | Instalação do MySQL (`bin`, `lib`, `share`, `data`) |
| `C:\mysql\my.ini` | Configuração ativa do MySQL |
| `C:\mysql\data` | Data dir do MySQL (bases, logs e certificados) |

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

DocumentRoot "C:/projeto/public"
<Directory "C:/projeto/public">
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
</IfModule>

LogLevel warn
```

Observações:
- `ExecCGI` é obrigatório no `Options` para o handler do `mod_fcgid` funcionar (sem ele o Apache retorna **403**).
- `AllowOverride All` habilita o uso do `.htaccess` em `public`.
- `mod_fcgid.so` (versão 2.3.10, win64-VS18) foi copiado manualmente para `C:\Apache24\modules\`.
- Módulos padrão do Apache Lounge mantidos (mime, dir, log_config, alias, headers, authz_core, authz_host, env, setenvif, etc.).
- Módulos commentados/desabilitados: `mod_proxy`, `mod_proxy_fcgi`, `mod_ssl`, `mod_vhosts`, MPM/ssl extra includes, etc.

---

## 4. PHP — `C:\php\php.ini`

Base: `php.ini-development`. Ajustes aplicados:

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
```

Módulos carregados (`php -m`): bcmath, bz2, calendar, ctype, curl, date, dom, exif, fileinfo, filter, ftp, gd, gettext, gmp, hash, iconv, intl, json, ldap, libxml, mbstring, mysqli, mysqlnd, openssl, pcre, PDO, pdo_mysql, pdo_pgsql, pdo_sqlite, pgsql, Phar, random, readline, Reflection, session, shmop, SimpleXML, soap, sockets, sodium, SPL, sqlite3, standard, tokenizer, xml, xmlreader, xmlwriter, xsl, Zend OPcache, zip, zlib.

### Composer

| Item | Valor |
|---|---|
| Versão | 2.11.3 |
| Executável | `C:\php\composer.phar` |
| Comando Windows | `C:\php\composer.bat` (no PATH, chamado como `composer`) |
| Instalado em | 2026-11-28 (instalador oficial, verificado por SHA-384) |

Conteúdo de `C:\php\composer.bat`:

```bat
@echo OFF
setlocal DISABLEDELAYEDEXPANSION
php "%~dp0composer.phar" %*
```

Diagnóstico (`composer diagnose`): tudo OK — pubkeys, versão, OpenSSL 3.0.22, curl 8.23.0, extensão `zip` presente, conectividade com o Packagist (http/https) OK.

Observação: `git` não está instalado. Não impede o uso normal do Composer (dependências do Packagist), mas pacotes de desenvolvimento vindos de repositórios Git podem exigir o Git.

---

## 5. Serviço do Windows

| Propriedade | Valor |
|---|---|
| Nome | `Apache2.4` |
| Executável | `"C:\Apache24\bin\httpd.exe" -k runservice` |
| Conta | `LocalSystem` |
| Inicialização | Automática (Auto) |
| Estado atual | Running |

Instalado via: `C:\Apache24\bin\httpd.exe -k install -n "Apache2.4"`

---

## 6. MySQL

| Item | Valor |
|---|---|
| Versão | 8.4.3 LTS (Community, winx64) |
| Diretório | `C:\mysql` |
| Configuração | `C:\mysql\my.ini` |
| Data dir | `C:\mysql\data` |
| Serviço Windows | `MySQL84` (Running / Automático) |
| Porta | 3306 — bind em `127.0.0.1` (não exposto à internet) |
| Charset padrão | `utf8mb4` / `utf8mb4_0900_ai_ci` |
| Log de erro | `C:\mysql\data\mysql-error.log` |
| Instalação | ZIP oficial (`dev.mysql.com`), sem instalador MSI |

Configuração aplicada em `C:\mysql\my.ini`:

```ini
[mysqld]
basedir=C:/mysql
datadir=C:/mysql/data
port=3306
bind-address=127.0.0.1
character-set-server=utf8mb4
collation-server=utf8mb4_0900_ai_ci
log-error=C:/mysql/data/mysql-error.log

[client]
port=3306
default-character-set=utf8mb4
```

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
| Usuário da aplicação | `projeto@localhost` |
| Senha da aplicação | definida em `C:\projeto\.env` (`DB_PASSWORD`) |
| Usuário administrativo | `root@localhost` |

Credenciais e integração com o projeto:

- As senhas **não** são versionadas: as da aplicação ficam em `C:\projeto\.env` (ignorado pelo Git); o `.env.example` é versionado sem senha.
- A configuração do projeto fica em `C:\projeto\config\database.php`, lida pelas variáveis `DB_*` do `.env`.
- Módulo PHP usado: `pdo_mysql` (habilitado).

---

## 7. Firewall / Acesso à internet

Regras de entrada criadas (perfil `Any`, ação Allow):

| Regra | Tipo | Detalhe |
|---|---|---|
| `Apache HTTP (TCP 80)` | Porta | TCP 80 |
| `Apache httpd.exe` | Programa | `C:\Apache24\bin\httpd.exe` |

Verificação externa (validada a partir de múltiplos países):
- TCP connect na porta 80: OK
- HTTP: **200 OK**

Acesso público: `http://82.153.205.154/`

---

## 8. Rede

| Item | Valor |
|---|---|
| IP público | `82.153.205.154` (atribuído direto na interface Ethernet) |
| Gateway Ethernet | `51.79.97.254` |
| Adaptador VPN/túnel | `ProTUN` — IP `10.2.0.2` |
| IP de saída efetivo | `10.2.0.2` (rota padrão via ProTUN) |

Observação: a máquina possui IP público direto, portanto **não é necessário port forwarding** em roteador. Há dois gateways configurados (Ethernet e túnel ProTUN); o tráfego de saída passa pelo túnel, mas o acesso de entrada pela Internet funciona pela Ethernet.

---

## 9. Ambiente / variáveis

- `C:\php` foi adicionado ao **PATH do sistema** (comando `php` disponível em novos terminais).
- Variáveis do FastCGI definidas no Apache: `PHPRC=C:/php`, `PATH` incluindo `C:/php`.

---

## 10. Comandos úteis

```powershell
# Apache
C:\Apache24\bin\httpd.exe -t                 # testar configuração
C:\Apache24\bin\httpd.exe -k restart         # reiniciar
C:\Apache24\bin\httpd.exe -k stop            # parar
C:\Apache24\bin\httpd.exe -k start           # iniciar

# Serviço
Get-Service Apache2.4
Start-Service Apache2.4
Stop-Service Apache2.4
Restart-Service Apache2.4

# PHP
php -v
php -m
php -i

# Composer
composer --version
composer diagnose
composer install
composer update
composer require vendor/pacote

# MySQL
C:\mysql\bin\mysql.exe -u root -p -e "SHOW DATABASES;"   # conectar como root
Get-Service MySQL84                                       # status do serviço
Start-Service MySQL84                                     # iniciar
Stop-Service MySQL84                                      # parar
C:\mysql\bin\mysqld.exe --console                         # modo console (manual)

# Logs
Get-Content C:\Apache24\logs\error_log -Tail 50
Get-Content C:\Apache24\logs\access_log -Tail 50
```

---

## 11. Logs e arquivos

| Arquivo | Conteúdo |
|---|---|
| `C:\Apache24\logs\error_log` | Erros/diagnóstico do Apache |
| `C:\Apache24\logs\access_log` | Requisições HTTP |
| `C:\Apache24\logs\httpd.pid` | PID do processo |
| `C:\mysql\data\mysql-error.log` | Erros/diagnóstico do MySQL |

---

## 12. Pendências / segurança

- **HTTPS (443) não configurado** — `mod_ssl` desabilitado; apenas HTTP na porta 80.
- **MySQL** — credenciais definidas na instalação e em `C:\projeto\.env` (guardar em cofre de senhas); escuta apenas em `127.0.0.1`; backups ainda não automatizados.
- O PHP está exposto publicamente em modo de desenvolvimento. Recomendações:
  - restringir acesso por IP no Apache (bloco `<RequireAll>` / `Require ip`),
  - adicionar autenticação básica (`.htpasswd`),
  - ou colocar atrás de Cloudflare/proxy reverso com TLS.
- Para domínio próprio: criar registro DNS tipo A apontando para `82.153.205.154`.
- `public\index.php` é o front controller (autoload do Composer + `Core\Application::run`) e `public\.htaccess` reescreve as requisições para ele; as respostas saem em JSON no envelope padrão.

Para remover as liberações de firewall:

```powershell
Remove-NetFirewallRule -DisplayName "Apache HTTP (TCP 80)","Apache httpd.exe"
```
