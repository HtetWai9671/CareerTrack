# Future deployment, updates, and rollback

Companion to [production.md](production.md). All commands labeled **Future VPS (do not run yet)** are examples for a server you have not purchased. Local development continues to use the PHP built-in server described in the root [README.md](../README.md).

## Target stack

| Component | Role |
|-----------|------|
| Ubuntu LTS (24.04 preferred) | Host OS |
| Nginx | TLS termination, static files under `public/`, PHP via FastCGI |
| PHP-FPM **8.5** | Runs `public/index.php` (install via packages.sury.org — see [production.md](production.md)) |
| MySQL 8.0.16+ | `careertrack` database |
| Certbot | Let’s Encrypt certificates |
| Git + Composer 2 | Deploy application code and autoloader |

Document root must be the repository’s **`public/`** directory, not the repo root. Otherwise `config/`, `app/`, and `storage/` could become reachable.

`public/router.php` is only for `php -S` locally. Deny it in Nginx on production. Nginx should pass unknown requests to `public/index.php` (similar intent to `public/.htaccess` for Apache).

## First-time deploy (future VPS)

High-level order. Expand only when you actually provision a host.

1. **Server baseline** — non-root sudo user (examples use `deploy`), `ufw` allow OpenSSH / HTTP / HTTPS, disable password SSH if using keys.
2. **Packages** — Nginx, MySQL, Certbot, Git, unzip; add packages.sury.org (inspect-then-run — [production.md](production.md)); confirm `apt-cache policy php8.5-fpm`; install PHP 8.5 FPM + `php8.5-mysql` + `php8.5-mbstring` + `php8.5-opcache`.
3. **Clone as the deploy user (not root)**

```bash
# Future VPS (do not run yet) — EXAMPLE paths and remote
# Create the directory owned by deploy, then clone without sudo git.
sudo mkdir -p /var/www
sudo chown deploy:deploy /var/www
sudo -u deploy -H git clone git@github.com:YOUR_ORG/CareerTrack.git /var/www/careertrack
cd /var/www/careertrack
sudo -u deploy -H git checkout <deployed-tag-or-commit>
# Later: apply group www-data and modes per permissions.md
```

Do **not** `sudo git clone` into `/var/www/careertrack` (that leaves a root-owned tree and breaks non-root `git` / `composer` / the ownership matrix in [permissions.md](permissions.md)). If you already cloned as root by mistake: `sudo chown -R deploy:www-data /var/www/careertrack` before continuing.

4. **Composer (production)** — run as `deploy`:

```bash
# Future VPS (do not run yet)
cd /var/www/careertrack
sudo -u deploy -H composer install --no-dev --optimize-autoloader
```

Do not commit `vendor/`; it is gitignored and created on the server.

5. **Database** — follow [database-production.md](database-production.md) (import `schema.sql` **once**, then create `careertrack_app` / `careertrack_backup`).
6. **Config** — create `config/config.php` on the server from `config/config.example.php`; set `username` to `careertrack_app`; never commit it.
7. **Permissions** — follow [permissions.md](permissions.md).
8. **Nginx (HTTP first)** — enable an **HTTP-only** site that can serve the app and Let’s Encrypt challenges. Do **not** enable an HTTPS `server` block that references certificate files before Certbot has issued them (Nginx will fail to start/reload).
9. **TLS (Certbot)** — issue certificates, **then** add the HTTPS server + HTTP→HTTPS redirect (sequence below).
10. **PHP production ini (FPM pool or php.ini)** — keep as defense-in-depth even though the app `ErrorHandler` (Step 17.6) also turns display off in production:
    - `display_errors = Off`
    - `display_startup_errors = Off`
    - `log_errors = On`
11. **Smoke tests** — homepage, register/login, create application, `POST /api/v1/auth/token` with HTTPS.
12. **Backups** — enable encrypted off-server dumps ([backup-restore.md](backup-restore.md)).
13. **Record** the deployed Git SHA and date in your private ops notes.

### Fresh-server Nginx + Certbot sequence

**Future VPS (do not run yet)** — order matters:

1. Install Nginx and create a site that listens on **port 80 only** (Phase A below).
2. `sudo nginx -t && sudo systemctl reload nginx` — must succeed **without** any `ssl_certificate` directives.
3. Point DNS at the VPS; open firewall for 80/443.
4. Issue a certificate, for example webroot (works with the HTTP-only site):

```bash
# Future VPS (do not run yet) — EXAMPLE
sudo certbot certonly --webroot \
  -w /var/www/careertrack/public \
  -d example.com \
  --agree-tos -m you@example.com
```

   Alternative once HTTP is healthy: `sudo certbot --nginx -d example.com` (Certbot can edit the site). Prefer understanding the resulting paths under `/etc/letsencrypt/live/example.com/`.

5. **Only after** files such as `fullchain.pem` and `privkey.pem` exist, add the HTTPS server block (Phase B) and switch port 80 to redirect.
6. `sudo nginx -t && sudo systemctl reload nginx` again.

Do not copy a finished “HTTPS + redirect” config onto a host that has never run Certbot — Nginx will refuse missing cert paths.

### Illustrative Nginx configuration

**Future VPS (do not run yet)** — illustrative only; not shipped in this repo. With `root` set to `…/public`, paths such as `app/`, `config/`, `storage/`, `tests/`, and `vendor/` stay outside the URL space.

Newer Nginx may prefer `listen 443 ssl;` plus a separate `http2 on;` directive instead of `listen 443 ssl http2;`. Confirm against your Nginx version. Confirm the PHP-FPM socket after installing `php8.5-fpm` (often `/run/php/php8.5-fpm.sock`).

#### Phase A — HTTP only (before certificates exist)

```nginx
# Future VPS (do not run yet) — EXAMPLE phase A (no ssl_certificate lines)
server {
    listen 80;
    listen [::]:80;
    server_name example.com;

    root /var/www/careertrack/public;
    index index.php;

    # Allow HTTP ACME challenges if using certbot --webroot
    location ^~ /.well-known/acme-challenge/ {
        default_type "text/plain";
        allow all;
    }

    location / {
        try_files $uri /index.php?$query_string;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param HTTP_AUTHORIZATION $http_authorization;
        fastcgi_param HTTP_X_FORWARDED_PROTO $scheme;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }

    location = /router.php { deny all; }
    location ~ \.php$ { deny all; }
    location ~* /\.(?!well-known).* { deny all; }
}
```

#### Phase B — HTTPS after Certbot (then redirect HTTP)

```nginx
# Future VPS (do not run yet) — EXAMPLE phase B (only after certs exist)

server {
    listen 80;
    listen [::]:80;
    server_name example.com;

    location ^~ /.well-known/acme-challenge/ {
        root /var/www/careertrack/public;
        default_type "text/plain";
        allow all;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;   # if unsupported, try: listen 443 ssl http2;
    server_name example.com;

    root /var/www/careertrack/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/example.com/privkey.pem;
    # include /etc/letsencrypt/options-ssl-nginx.conf;  # if present on host

    # Optional defense-in-depth: the PHP app already sends nosniff (and other
    # security headers) via SecurityHeaders on every response. Keeping this
    # Nginx line duplicates nosniff for static files and is harmless if present.
    add_header X-Content-Type-Options nosniff always;

    location / {
        try_files $uri /index.php?$query_string;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        # Preferred: tell PHP the connection is HTTPS (Secure cookies + HSTS).
        fastcgi_param HTTPS on;
        fastcgi_param HTTP_AUTHORIZATION $http_authorization;
        # Overwrite (do not append) forwarded proto with the real scheme.
        # CareerTrack honors X-Forwarded-* only when REMOTE_ADDR is listed in
        # app.trusted_proxies AND the value is a single sanitized token/IP.
        # On typical Nginx→FPM, REMOTE_ADDR is already the client — leave
        # trusted_proxies empty unless PHP’s peer is a separate reverse proxy.
        fastcgi_param HTTP_X_FORWARDED_PROTO $scheme;
        # If you terminate TLS on a proxy that is PHP’s peer, also overwrite:
        #   fastcgi_param HTTP_X_FORWARDED_FOR $remote_addr;
        # and set config.php trusted_proxies to that peer’s exact IP(s).
        # Never pass through a client-supplied X-Forwarded-For chain.
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }

    location = /router.php { deny all; }
    location ~ \.php$ { deny all; }
    location ~* /\.(?!well-known).* { deny all; }
}
```

## Application update procedure

**Future VPS (do not run yet):**

1. Announce a short maintenance window if schema changes are involved.
2. Take an encrypted database backup and copy it off-server ([backup-restore.md](backup-restore.md)).
3. Note current Git SHA: `git rev-parse HEAD` (as `deploy`).
4. Fetch and check out the new tag/commit:

```bash
# Future VPS (do not run yet)
cd /var/www/careertrack
sudo -u deploy -H git fetch --tags origin
sudo -u deploy -H git checkout <new-tag-or-commit>
sudo -u deploy -H composer install --no-dev --optimize-autoloader
```

5. **Database changes** — if the release notes include SQL:
   - Review the statements (no unexpected `DROP`).
   - Apply as MySQL admin (app user is DML-only per [database-production.md](database-production.md)).
   - Do **not** re-import full `database/schema.sql` onto an existing DB.
   - There is no automated migrator in this project today.
6. Reload PHP-FPM / Nginx if config changed:

```bash
# Future VPS (do not run yet)
sudo systemctl reload php8.5-fpm
sudo systemctl reload nginx
```

7. Smoke-test critical paths (login, one write, one API call).
8. Record the new SHA.

Leave `config/config.php` untouched across code updates unless the release explicitly adds new config keys (merge carefully from `config.example.php` without overwriting production secrets).

## Rollback procedure

### Code-only regression (no schema change)

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet)
cd /var/www/careertrack
sudo -u deploy -H git checkout <previous-known-good-sha>
sudo -u deploy -H composer install --no-dev --optimize-autoloader
sudo systemctl reload php8.5-fpm
sudo systemctl reload nginx
```

Re-run smoke tests.

### Schema-changing release failed

1. Stop writing traffic if possible (maintenance page or Nginx 503).
2. Restore the pre-deploy encrypted dump (**Future VPS — destructive** — [backup-restore.md](backup-restore.md)); this may discard data written after the backup.
3. Check out the previous Git SHA and reinstall Composer dependencies as above.
4. Reload PHP-FPM / Nginx.
5. Verify restore + application.
6. Write a short incident note: what failed, which backup was used, new recovery SHA.

**Forward-only schema caution:** not every `ALTER` has an automatic inverse. Prefer expand/contract migrations in future design; until then, backups are the rollback mechanism for data definition changes.

## What not to deploy to the public vhost

| Path | Why |
|------|-----|
| Repo root as docroot | Exposes `config/`, `app/`, `tests/` |
| `tests/` | Test harnesses and local tooling |
| `config/config.php` via URL | Secrets |
| `storage/` via URL | Logs and rate-limit state |
| `public/router.php` | Dev-only built-in server helper |
| Development `CAREERTRACK_ALLOW_RATE_LIMIT_DIR` | Test-only env override |

Do not set `CAREERTRACK_ALLOW_RATE_LIMIT_DIR=1` in production unless you intentionally relocate rate-limit storage and understand the security implications (documented for isolated HTTP tests in the root README).

## Local development (unchanged)

**Local (optional):** continue using:

```bash
# Local (optional) — from repository root
composer install
php -S localhost:8000 -t public public/router.php
```

That path does not replace Nginx hardening. See root [README.md](../README.md) for tests (`php tests/run_all.php`, optional `BASE_URL`, optional `RUN_DB_TESTS=1`).

## Deployment checklist (printable)

- [ ] Ubuntu LTS provisioned; firewall limited; deploy user owns the checkout
- [ ] PHP 8.5 verified via `apt-cache policy` / `php8.5 -v` (sury.org; Ubuntu 24.04 default archive is PHP 8.3, not 8.5)
- [ ] Nginx docroot = `…/public`; HTTP-only site worked before certs were referenced
- [ ] TLS certs issued; then HTTPS enabled; HTTP redirects to HTTPS; `X-Forwarded-Proto` passed to PHP
- [ ] Only `/index.php` executed via FastCGI; `/router.php` and other `*.php` denied
- [ ] MySQL 8.0.16+; schema imported once; `careertrack_app`@`127.0.0.1` + `careertrack_backup`@`127.0.0.1`
- [ ] `config/config.php` present on server only; `username` = `careertrack_app`; `host` = `127.0.0.1`; modes tightened
- [ ] `storage/logs` and `storage/rate_limits` writable by PHP-FPM user
- [ ] `display_errors=Off` in PHP-FPM
- [ ] Smoke tests passed
- [ ] Encrypted off-server backup job scheduled
- [ ] Deployed Git SHA recorded
