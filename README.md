# CareerTrack

CareerTrack is a job application management system. It helps a job seeker record applications, interviews, notes, and progress from one account.

Registration, login, logout, job application CRUD, interview scheduling, application notes, and a versioned JSON REST API for applications are available. Passwords are hashed with `password_hash()` and verified with `password_verify()`. Authenticated sessions store only user id, name, and email. API clients use opaque Bearer tokens (SHA-256 hashed at rest). Every application, interview, and note query is scoped to the signed-in user.

## Requirements

- PHP 8.5 or newer, with the `pdo_mysql` extension
- Composer 2
- MySQL 8.0.16 or newer (`pdo_mysql` talks to it; creating the database is a separate approved step). 8.0.16 is the minimum because the schema uses enforced `CHECK` constraints.
- A web browser

Bootstrap 5 and Bootstrap Icons are loaded from a CDN. This project does not install application frameworks.

## Project layout

```text
CareerTrack/
├── public/                 # Web root. The server must point here.
│   ├── index.php           # Front controller (session for non-/api/ only)
│   ├── router.php          # Built-in PHP server router script
│   ├── .htaccess           # Apache rewrite rules
│   └── assets/             # CSS, JavaScript, and images
├── app/
│   ├── Core/               # Database, Session, Auth, Csrf, Router, Request, Response, Validator
│   ├── Controllers/
│   ├── Models/
│   └── Views/
│       ├── layouts/        # Shared Bootstrap layout
│       ├── partials/       # Header, footer, flash, form fields
│       ├── auth/           # Register and login
│       ├── dashboard/      # Authenticated landing page
│       └── ...
├── config/                 # Example config and route table. config.php is local only.
├── database/               # schema.sql, careertrack_test_schema.sql; seeds optional
├── docs/                   # Production readiness runbooks (future Ubuntu VPS)
├── storage/
│   ├── logs/               # Error logs. Not web-accessible.
│   └── rate_limits/        # Runtime rate-limit counters (writable by PHP)
├── tests/                  # Native PHP CLI tests (unit, http, db)
├── composer.json
├── composer.lock
└── AGENTS.md
```

Application code lives in `app/` under the `App\` namespace. Composer maps `App\Models\Application` to `app/Models/Application.php`.

The web server document root must be `public/`. Configuration, models, and logs stay outside that directory so they are not served as static files.

## Production readiness (documentation only)

CareerTrack is developed and tested **locally**. There is no live VPS deployment in this step.

Future single-server Ubuntu + Nginx + PHP-FPM 8.5 + MySQL 8 runbooks:

- [docs/production.md](docs/production.md) — overview, local vs future VPS, PHP 8.5 packaging notes
- [docs/database-production.md](docs/database-production.md) — schema init and least-privilege DB user
- [docs/backup-restore.md](docs/backup-restore.md) — encrypted backups, off-server copies, retention, restore drills
- [docs/deployment.md](docs/deployment.md) — first deploy, updates, rollback
- [docs/permissions.md](docs/permissions.md) — file permission matrix

Those guides label **Local (optional)** vs **Future VPS (do not run yet)** (and **Future VPS — destructive** where restore/overwrite applies). Do not purchase hosting or run production SQL from this documentation alone. Canonical production DB usernames are documented in [docs/database-production.md](docs/database-production.md) (`careertrack_app`, `careertrack_backup`); config examples still use the local placeholder `careertrack`.

## Setup

From the project root:

```bash
composer install
```

There are no third-party packages yet. This command generates `vendor/autoload.php` from `composer.json`.

Copy the configuration template and edit the local file with your MySQL username and password:

```bash
cp config/config.example.php config/config.php
```

`config/config.php` is ignored by Git. Do not commit that file, and do not paste its password into chat, issues, or logs.

Start the built-in PHP server:

```bash
php -S localhost:8000 -t public public/router.php
```

Useful URLs:

- [http://localhost:8000](http://localhost:8000) — homepage
- [http://localhost:8000/register](http://localhost:8000/register) — create an account
- [http://localhost:8000/login](http://localhost:8000/login) — sign in
- [http://localhost:8000/dashboard](http://localhost:8000/dashboard) — stats, recent applications, upcoming interviews
- [http://localhost:8000/applications](http://localhost:8000/applications) — job applications (search, filter, sort, paginate)
- [http://localhost:8000/interviews](http://localhost:8000/interviews) — upcoming and past interviews
- `POST /api/v1/auth/token` — issue an API Bearer token (JSON: email, password)
- `GET /api/v1/applications` — list applications (Bearer auth)

### API quick start

```bash
# Issue a token (plaintext returned once)
curl -sS -X POST http://localhost:8000/api/v1/auth/token \
  -H 'Content-Type: application/json' \
  -d '{"email":"you@example.com","password":"your-password"}'

# Use the token
curl -sS http://localhost:8000/api/v1/applications \
  -H 'Authorization: Bearer YOUR_TOKEN'
```

Stop the server with Ctrl+C.

## Tests

Native PHP CLI scripts (no PHPUnit). From the project root:

```bash
# Unit + DB safeguard checks (no MySQL writes)
php tests/run_all.php
# or: composer test

# HTTP suites (server must be running)
BASE_URL=http://localhost:8000 php tests/run_all.php

# Optional FS fail-closed check against shared storage/rate_limits
RUN_FS_HARDENING=1 BASE_URL=http://localhost:8000 php tests/http/api_auth.php

# Web email rate-limit proof (isolated storage; IP bucket cannot preempt)
DIR="$PWD/storage/rate_limits_http_test"
mkdir -p "$DIR"
CAREERTRACK_ALLOW_RATE_LIMIT_DIR=1 CAREERTRACK_RATE_LIMIT_DIR="$DIR" \
  php -S localhost:8000 -t public public/router.php
# In another shell:
CAREERTRACK_RATE_LIMIT_DIR="$DIR" BASE_URL=http://localhost:8000 \
  php tests/http/web_csrf_auth.php
CAREERTRACK_RATE_LIMIT_DIR="$DIR" BASE_URL=http://localhost:8000 \
  php tests/http/web_register_rate_limit.php

# Database suites (careertrack_test only; never auto-created)
# 1. Copy config/config.test.example.php → config/config.test.php
# 2. Create careertrack_test manually after explicit approval
# 3. Run:
RUN_DB_TESTS=1 php tests/run_all.php
```

Database test overrides require CLI execution, `RUN_DB_TESTS=1`, an explicit `Database::useConfigPath()` call, and database name exactly `careertrack_test`. `Database` itself rejects other names (including `careertrack`) and never falls back to `config/config.php` when an override is requested. Env alone does not switch configuration. Tests never `CREATE`/`DROP` databases.

Rate-limit storage may be redirected only when both `CAREERTRACK_ALLOW_RATE_LIMIT_DIR=1` and `CAREERTRACK_RATE_LIMIT_DIR` are set (for isolated HTTP tests). Without the allow flag, the default `storage/rate_limits` directory is used.

## Security notes

- Sessions use a custom name, `HttpOnly`, `SameSite=Lax`, and `Secure` when HTTPS is active.
- Successful login calls `session_regenerate_id(true)` and refuses to authenticate if regeneration fails.
- CSRF tokens are created with `random_bytes(32)`, compared with `hash_equals()`, and rotated after login and logout.
- Every matched non-API `POST` route is CSRF-checked in the router before the controller runs. Logout is POST-only. Routes under `/api/v1` skip CSRF and use Bearer tokens instead. API requests do not start a PHP session.
- `POST /api/v1/auth/token` and web `POST /login` are rate-limited (per IP and per email) with a fixed 15-minute window (20/IP, 10/email). API keys use the `api_login_*` namespace; web keys use `web_login_*` so budgets stay separate. Exceeding the limit returns HTTP 429 with `Retry-After` (web flashes “Too many attempts…” and does not authenticate). Near a window reset, up to about twice the limit can succeed in a short burst (fixed-window trade-off). If rate-limit storage is unavailable, authentication fails closed with HTTP 503 (web flashes “Sign in temporarily unavailable…”). Counters live in per-key JSON files updated via atomic temp-file rename. Mutual exclusion uses 256 permanent shard lock files (keys hash to a shard; shard locks are never deleted) plus a global admission lock when creating a new JSON counter. A new JSON counter is never created without holding both the global admission lock and the corresponding shard lock. At most 10,000 JSON counter files are kept; existing keys still update under their shard lock only at capacity, while new keys return unavailable when the cap is full. Unknown emails and empty password hashes still run `password_verify()` against a fixed dummy hash for timing consistency, but empty hashes never authenticate.
- Web `POST /register` is rate-limited **per client IP only** (`web_register_ip_*`, 10 attempts / 15 minutes). There is no registration email bucket (avoids blocking a victim email from signing up). Invalid form submissions and CSRF failures do not consume the register IP budget. Exceeding the limit returns HTTP 429 with `Retry-After` and flashes “Too many registration attempts…”. If rate-limit storage is unavailable, registration fails closed with HTTP 503 (“Registration temporarily unavailable…”) and does not create an account. Register, login, and API token budgets use separate key namespaces.
- Redirects only allow trusted local paths (no open redirects).
- Old input never stores passwords or the CSRF field.
- Registration and login never store plaintext passwords; hashes never appear in HTML or session data.
- Dynamic HTML output is escaped with `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
- Application, interview, and note routes use `{id}` placeholders for positive integers only. Create, update, and status-history writes use database transactions when status changes.
- Application list filters use GET query parameters. Sort columns come from an allowlist; search values are bound and LIKE wildcards are escaped.
- Interviews belong to an owned application. `user_id` always comes from the session. Upcoming lists use `scheduled_at >= now` with outcome `scheduled`.
- Notes belong to an owned application. They are listed on the application details page; create/edit/delete use dedicated pages.
- Application status history is recorded on create and status change (same DB transaction) and shown as a newest-first timeline on the application details page.
- API tokens are random opaque strings. Only SHA-256 hashes are stored. Tokens expire (default 30 days) and can be revoked. Application API responses never include `user_id` or password hashes.

## What is not included yet

- API endpoints for interviews, notes, and dashboard statistics

Every feature that reads or writes user data checks that the row belongs to the logged-in user.

## Roadmap

1. Project skeleton — completed
2. Configuration and database connection — completed
3. Application foundation: router, request/response, homepage, 404 — completed
4. Shared layout, Bootstrap 5, sessions, CSRF, form helpers — completed
5. User registration — completed
6. Login / logout — completed
7. Job applications CRUD — completed
8. Search, filtering, sorting, and pagination — completed
9. Dashboard statistics and recent applications — completed
10. Interviews — completed
11. Notes — completed
12. Status history timeline — completed
13. REST API foundation — completed
14. API security audit — completed
15. API security hardening — completed
16. Tests and polish — completed
17. Production readiness — docs 17.1–17.5 and Steps 17.6–17.8 completed (app config, error handling/logging, security headers, trusted-proxy HTTPS/client-IP detection)
