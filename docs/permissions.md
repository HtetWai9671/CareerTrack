# File and directory permissions matrix

Companion to [production.md](production.md) and [deployment.md](deployment.md).

Goals: PHP-FPM can read application code and write only where required; the web document root stays `public/`; secrets are not world-readable; runtime storage is not web-accessible.

Values below are **recommendations for a future Ubuntu VPS**. Local macOS/dev permissions may differ and do not need to match exactly.

## Actors

| Actor | Typical identity on Ubuntu | Needs |
|-------|----------------------------|--------|
| Deploy user | Your sudo user (e.g. `deploy`) | Own the Git checkout; run `git` / `composer` |
| PHP-FPM | `www-data` (Debian/Ubuntu default) | Read code + config; write `storage/rate_limits` (+ `storage/logs` when logging exists) |
| Nginx | `www-data` | Read static files under `public/`; proxy to FPM |
| MySQL | `mysql` | Its own datadir only (not the app tree) |

Confirm the FPM pool user in `/etc/php/8.5/fpm/pool.d/www.conf` (`user =` / `group =`) on the host you build later.

Clone and Composer must run as `deploy`, not root — see [deployment.md](deployment.md).

## Matrix (production intent)

| Path | Owner (example) | Mode (example) | PHP write? | Web URL? |
|------|-----------------|----------------|------------|----------|
| `/var/www/careertrack/` (repo root) | `deploy:www-data` | `750` or `755` | No | No (not docroot) |
| `app/` | `deploy:www-data` | dirs `750`, files `640` | No | No |
| `config/routes.php`, `config/api_routes.php`, `config/*.example.php` | `deploy:www-data` | `640` | No | No |
| `config/config.php` | `deploy:www-data` | **`640`** (or `600` if FPM user owns/group-reads another way) | No | **Never** |
| `config/config.test.php` | — | — | — | **Do not deploy** to production |
| `database/*.sql` | `deploy:www-data` | `640` | No | No |
| `docs/`, `tests/`, `AGENTS.md`, `README.md` | `deploy:www-data` | `640` / dirs `750` | No | No (omit from docroot) |
| `vendor/` | `deploy:www-data` | dirs `750`, files `640` | No | No |
| `public/` | `deploy:www-data` | dirs `755`, files `644` | No | **Yes** (docroot) |
| `public/index.php` | `deploy:www-data` | `644` | No | Yes (via FastCGI) |
| `public/router.php` | `deploy:www-data` | `644` | No | **Deny** in Nginx (dev helper only) |
| `public/.htaccess` | `deploy:www-data` | `644` | No | Ignored by Nginx |
| `public/assets/**` | `deploy:www-data` | `644` / dirs `755` | No | Yes |
| `storage/` | `deploy:www-data` | `750` | See children | No |
| `storage/logs/` | `deploy:www-data` | **`770`** or `750` with FPM write ACL | **Yes** (future ErrorHandler) | No |
| `storage/rate_limits/` | `deploy:www-data` | **`770`** (pre-create) | **Yes** (required today) | No |
| `composer.json` / `composer.lock` | `deploy:www-data` | `640` | No | No |
| `.git/` | `deploy` | `700` | No | No |

Notes:

- Modes assume group `www-data` can read what FPM needs. If the deploy user and FPM user differ, shared group + `640`/`750` is the usual pattern; avoid `777`.
- `config/config.php` must not be `644` on a multi-user host.
- Gitignored test rate-limit dirs (`storage/rate_limits_http_test/`, `storage/rate_limits_test_*`) are for local HTTP tests — do not create them on production.
- **Rate-limit directory mode:** pre-create `storage/rate_limits` as `770`. If PHP creates a missing directory at runtime, `App\Core\RateLimiter` uses `mkdir(..., 0775, true)` (then umask applies). Prefer pre-creating with `770` so production stays tighter.

## Writable runtime directories

CareerTrack today **requires** a writable rate-limit directory:

- Default path: `storage/rate_limits` (created/used by `App\Core\RateLimiter`)
- Contents are gitignored except `storage/rate_limits/.gitignore`
- If the directory is missing or not writable, login, API token issuance, and registration fail closed (HTTP 503) rather than skipping limits

`storage/logs/` exists with a `.gitkeep` placeholder. Application code does not yet write logs there (planned Step 17.7). Still keep it **outside** `public/` and writable by FPM once logging lands.

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — EXAMPLE after clone as deploy
cd /var/www/careertrack
sudo mkdir -p storage/logs storage/rate_limits
sudo chown -R deploy:www-data storage
sudo chmod 770 storage/logs storage/rate_limits
# Also: sudo chown -R deploy:www-data /var/www/careertrack
# Tighten the rest of the tree as in the matrix; avoid chmod -R 777 .
```

## Configuration file protection

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — EXAMPLE
cp config/config.example.php config/config.php
# edit secrets on the server (username = careertrack_app)
chmod 640 config/config.php
chown deploy:www-data config/config.php
# Ensure www-data can read; deploy user can edit
```

## What must stay out of the document root

Nginx `root` must point at `/var/www/careertrack/public` (or `…/CareerTrack/public`). These must not be directly URL-addressable:

- `app/`
- `config/`
- `storage/`
- `database/`
- `tests/`
- `vendor/`
- `docs/`
- `.git/`

Apache users relying on `public/.htaccess` still must set the vhost document root to `public/`; `.htaccess` alone cannot protect parent directories if the vhost root is wrong.

## Local development permissions

**Local (optional):** the PHP built-in server runs as your user, so `storage/rate_limits` only needs to be writable by you. No need to mimic `www-data` ownership on macOS.

```bash
# Local (optional) — only if rate limiting fails closed due to permissions
mkdir -p storage/rate_limits storage/logs
chmod u+rwx storage/rate_limits storage/logs
```

## Quick verification checklist (future VPS)

- [ ] `curl -I https://your.domain/` returns the app, not a directory listing of the repo
- [ ] Confirm Nginx `root` is `…/public` (e.g. `nginx -T` grep root) — this is what keeps `config/` off the web
- [ ] `curl -I https://your.domain/config/config.php` returns **404** (or other non-200), not PHP source or secrets — `../` URL tricks are not a reliable docroot escape test
- [ ] `curl -I https://your.domain/router.php` is denied / not executed
- [ ] Login works (proves DB config readable + rate-limit dir writable)
- [ ] `namei -l /var/www/careertrack/config/config.php` shows no world-writable secret file
- [ ] `storage/rate_limits` owned/grouped so the FPM user can create files (`770` pre-created preferred)
- [ ] No `777` on `config/` or `storage/`
- [ ] Checkout owner is `deploy` (or your deploy user), not `root`
