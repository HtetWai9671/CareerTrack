# CareerTrack production readiness

This guide prepares CareerTrack for a **future** single-server Ubuntu VPS deployment. Development, testing, and databases stay **local** until you choose to host.

**Status:** documentation only. No hosting account is required to follow this material.

## Related documents

| Document | Topic |
|----------|--------|
| [database-production.md](database-production.md) | Production database, least-privilege users, schema init |
| [backup-restore.md](backup-restore.md) | Encrypted backups, off-server copy, retention, restore verification |
| [deployment.md](deployment.md) | Future first deploy, updates, rollback |
| [permissions.md](permissions.md) | File and directory permission matrix |

## Local vs future VPS

| Label in these docs | Meaning |
|---------------------|---------|
| **Local (optional)** | Safe to consider on your development machine. Still never paste secrets into Git or chat. |
| **Future VPS (do not run yet)** | Example commands for a paid/rented Ubuntu server you do **not** have yet. Do not purchase hosting or run these against a live host as part of Step 17. |
| **Future VPS — destructive** | Future-server commands that can overwrite or delete data. Extra care required. |

The PHP built-in server (`php -S … -t public public/router.php`) is for **local** development only. Production will use Nginx + PHP-FPM with document root `public/`.

## Architecture (target)

```text
Internet → Nginx (TLS) → PHP-FPM 8.5 → public/index.php
                              ↓
                         MySQL 8 (careertrack)
                              ↓
                    storage/rate_limits (local files)
```

Rate limiting uses filesystem locks under `storage/rate_limits`. That design assumes **one application server**. Do not place multiple app nodes behind a load balancer without changing rate-limit storage first.

## Application layout (web-facing boundary)

Verified against this repository:

```text
CareerTrack/
├── public/                 # ONLY this directory is the web document root
│   ├── index.php           # Front controller
│   ├── router.php          # Local PHP built-in server helper (deny on Nginx in production)
│   ├── .htaccess           # Apache rewrite (Nginx uses its own config)
│   └── assets/
├── app/                    # Application code — not web-accessible
├── config/                 # Routes + config.example.php; config.php stays off Git
├── database/               # schema.sql, careertrack_test_schema.sql
├── storage/
│   ├── logs/               # Reserved for private error logs (not under public/)
│   └── rate_limits/        # Runtime rate-limit counters (must be writable by PHP)
├── tests/                  # CLI tests — do not expose on the VPS vhost
├── docs/                   # This documentation
├── composer.json
└── composer.lock
```

Secrets live only in gitignored files such as `config/config.php` (and local `config/config.test.php`). Templates: `config/config.example.php`, `config/config.test.example.php`.

## Prerequisites checklist (future VPS)

Before a first public deploy, confirm:

1. **Ubuntu LTS** — prefer **24.04 (Noble)** for a new VPS. **22.04 (Jammy)** is acceptable if packages below are available.
2. **PHP 8.5** with at least `php8.5-fpm`, `php8.5-cli`, `php8.5-mysql` (PDO MySQL), and typically `php8.5-mbstring`. Also install/enable **`php8.5-opcache`** (or confirm opcache ships with `php8.5-common` via `apt-cache`).
3. **MySQL 8.0.16+** — required because [`database/schema.sql`](../database/schema.sql) uses an enforced `CHECK` constraint.
4. **Nginx** + **Certbot** (Let’s Encrypt) for HTTPS.
5. **Composer 2** on the server for `composer install --no-dev`.
6. **Git** access to the repository (deploy key or HTTPS with a token that is not committed).
7. A domain (or temporary hostname) pointing at the VPS for TLS.

### PHP 8.5 is not in Ubuntu’s default repositories

Ubuntu 24.04 LTS (**Noble**) ships **PHP 8.3** in the main archive, not 8.5. A plain `apt install php-fpm` will **not** satisfy CareerTrack’s `composer.json` requirement (`php >= 8.5`).

**Future VPS (do not run yet):** install PHP 8.5 from [DEB.SURY.ORG](https://deb.sury.org/) / [packages.sury.org](https://packages.sury.org/php/), which publishes coinstallable PHP packages for Ubuntu LTS (including Noble and Jammy). The frozen Launchpad `ppa:ondrej/php` is deprecated; use the current packages.sury.org instructions.

Verify availability **on that host** before relying on it:

```bash
# Future VPS (do not run yet) — after adding the sury.org PHP repository
apt-cache policy php8.5-fpm php8.5-cli php8.5-mysql php8.5-opcache
php8.5 -v   # after install; expect 8.5.x
```

If `apt-cache policy` shows no candidate for `php8.5-fpm`, stop and resolve packaging before continuing.

### Adding the PHP repository (prefer inspect-then-run)

Upstream documents a one-liner that pipes a remote script into `bash`. That is a **supply-chain risk**: a compromised or altered script would run as root.

**Preferred — Future VPS (do not run yet):** download, inspect, then run:

```bash
# Future VPS (do not run yet)
curl -sSL -o /tmp/sury-php-readme.txt https://packages.sury.org/php/README.txt
less /tmp/sury-php-readme.txt    # read what it will do
# Only if the script matches your expectations:
sudo bash /tmp/sury-php-readme.txt
```

Alternatively, follow the current [deb.sury.org](https://deb.sury.org/) / packages.sury.org steps to install the archive keyring and `php.sources` entry **manually** (same end state, no opaque pipe).

**Upstream shortcut (higher risk) — Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — only after you accept curl|bash risk
# curl -sSL https://packages.sury.org/php/README.txt | bash
```

Then:

```bash
# Future VPS (do not run yet)
sudo apt-get update
sudo apt-get install -y php8.5-fpm php8.5-cli php8.5-mysql php8.5-mbstring php8.5-opcache
```

Re-check package names and the README on the day you deploy; third-party repos can change.

### Example package set (illustrative)

```bash
# Future VPS (do not run yet) — illustrative; confirm names with apt-cache
sudo apt-get install -y nginx mysql-server certbot python3-certbot-nginx git unzip
# PHP 8.5 via packages.sury.org as above
# Composer: follow getcomposer.org installer; do not commit installer PHAR into this repo
```

## Security posture (current app vs remaining gaps)

**Already implemented in application code (local codebase):**

- Password hashing (`password_hash` / `password_verify`), session regeneration on login/logout
- CSRF on matched non-API `POST` routes; API uses Bearer tokens (hashed at rest)
- Login rate limiting (web + API) and registration IP rate limiting with fail-closed behavior; counters in `storage/rate_limits` (`web_login_*`, `api_login_*`, `web_register_ip_*`)
- PDO prepared statements; HTML escaping helpers; ownership checks on user data
- `config/config.php` gitignored; document root intended to be `public/` only

**Implemented in application code (Step 17.6):**

- `app.env` in config templates (`local` | `testing` | `production`); missing `app` defaults to `local`
- Centralized `ErrorHandler` registered from `public/index.php`
- Production-safe generic HTML/JSON 500 responses; details in `storage/logs/app-YYYY-MM-DD.log`

**Implemented in application code (Step 17.7):**

- Security response headers via `SecurityHeaders` on every `Response` and ErrorHandler 500
- Baseline: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, restrictive `Permissions-Policy`
- CSP on **HTML** responses only (allows `'self'` + `https://cdn.jsdelivr.net` for Bootstrap/Icons; no `unsafe-inline` / `unsafe-eval`). Not applied to JSON API responses
- **HSTS** (`Strict-Transport-Security: max-age=31536000`) only when `app.env` is `production` **and** HTTPS is detected (direct TLS **or** trusted-proxy overwritten `X-Forwarded-Proto`). No `includeSubDomains` / `preload`. Local HTTP and `testing` never send HSTS

**Implemented in application code (Step 17.8):**

- `app.trusted_proxies` — exact IPv4/IPv6 peer allowlist (default `[]`; no CIDR/wildcards). Invalid entries are dropped and never broaden trust
- `TrustedProxy` shared HTTPS + client-IP helpers used by `Session` (Secure cookie), `SecurityHeaders` (HSTS), and `Request::clientIp()` (rate limiting)
- Forwarded headers are read **only** when `REMOTE_ADDR` matches a configured trusted proxy
- Proxies **must overwrite** (not append) `X-Forwarded-Proto` and `X-Forwarded-For`. CareerTrack accepts a **single** `https` proto token and a **single** client IP in XFF; multi-value/chains fall back to direct HTTPS / `REMOTE_ADDR`
- Prefer keeping `fastcgi_param HTTPS on` on single-VPS Nginx→FPM (see [deployment.md](deployment.md)); leave `trusted_proxies` empty unless PHP’s peer is actually a sanitizing reverse proxy

Keep document root on `public/` so `storage/logs` stays off the web.

## Configuration and secrets (overview)

| File | Git | Purpose |
|------|-----|---------|
| `config/config.example.php` | Tracked | Safe template: `app` + `database` (empty password; example username `careertrack`) |
| `config/config.php` | **Ignored** | Real DB credentials + optional `app.env` for the app |
| `config/config.test.example.php` | Tracked | Test template (`careertrack_test`, `app.env` = testing) |
| `config/config.test.php` | **Ignored** | Local test credentials only |

Set `app.env` to `production` only on a real host. Local Mac development can omit `app` (defaults to `local`) or copy the example block.

Canonical MySQL role names for production are defined in [database-production.md](database-production.md) (`careertrack_app`, `careertrack_backup`). Do not leave the example username unchanged on a VPS without deciding intentionally.

**Local (optional):** copy examples and edit only on your machine:

```bash
# Local (optional)
cp config/config.example.php config/config.php
# Edit config.php locally. Never commit it. Never paste passwords into issues or chat.
```

**Future VPS (do not run yet):** create `config/config.php` on the server only (see [deployment.md](deployment.md) and [permissions.md](permissions.md)). Use the least-privilege app user ([database-production.md](database-production.md)).

## High-level future VPS checklist

Use this as a dry-run list. Detailed commands live in the linked docs.

1. Provision Ubuntu LTS; create a non-root sudo **deploy** user; enable firewall (SSH, HTTP, HTTPS only).
2. Confirm PHP 8.5 packages via packages.sury.org (`apt-cache policy`); install Nginx, PHP-FPM 8.5, MySQL 8, Certbot, Composer, Git.
3. Clone the repository as the deploy user to `/var/www/careertrack` (not as root — see [deployment.md](deployment.md)).
4. Run `composer install --no-dev --optimize-autoloader` as the deploy user.
5. Create production database and least-privilege users; import schema **once** ([database-production.md](database-production.md)).
6. Install `config/config.php` on the server with production DB settings; tighten file mode.
7. Ensure `storage/logs` and `storage/rate_limits` exist and are writable by the PHP-FPM user ([permissions.md](permissions.md)).
8. Configure Nginx with `root …/public`; front-controller-only PHP; pass `Authorization` and `X-Forwarded-Proto`; HTTP→HTTPS ([deployment.md](deployment.md)). Docroot alone keeps `app/`, `config/`, `storage/`, `tests/`, and `vendor/` off the URL space.
9. Obtain TLS certificates; redirect HTTP → HTTPS.
10. Smoke-test web login/register and `POST /api/v1/auth/token`.
11. Enable encrypted, off-server database backups ([backup-restore.md](backup-restore.md)).
12. Document the exact Git ref deployed for later rollback ([deployment.md](deployment.md)).

## What this step does not do

- Purchase or create hosting
- Run SQL against any database
- Install packages on your machine or a server
- Change application PHP code
- Commit or push

## Next engineering steps

Steps **17.6**–**17.8** are implemented in code (app config, error handling/logging, security headers, trusted-proxy HTTPS/client-IP detection).
