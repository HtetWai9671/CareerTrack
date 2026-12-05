# Production database preparation

Companion to [production.md](production.md). Covers creating the production MySQL database, least-privilege users, and schema initialization from this repository.

**Do not execute these SQL statements as part of Step 17.** They are examples for a future Ubuntu VPS (or a carefully approved local dry-run you choose separately).

## Canonical MySQL account names

| Role | Username (canonical) | Host | Used in |
|------|----------------------|------|---------|
| MySQL admin | `root` (or your DBA account) | local socket / admin policy | Create DB, users, first schema import, rare DDL |
| Application (PDO) | **`careertrack_app`** | **`127.0.0.1`** | Server `config/config.php` → `database.username` + `database.host` |
| Backup dumps | **`careertrack_backup`** | **`127.0.0.1`** | `mysqldump` via defaults file (`host=127.0.0.1`) |

### Why `127.0.0.1` and not `localhost`

MySQL treats `'user'@'localhost'` and `'user'@'127.0.0.1'` as **different accounts**:

| Client setting | Typical transport | Matching account host |
|----------------|-------------------|------------------------|
| `host` = `127.0.0.1` (TCP) | TCP loopback | `'…'@'127.0.0.1'` |
| `host` = `localhost` | Unix socket (on Linux) | `'…'@'localhost'` |

[`config/config.example.php`](../config/config.example.php) uses **`host` => `127.0.0.1`**. The backup defaults file in [backup-restore.md](backup-restore.md) also uses `host=127.0.0.1`. Therefore production grants use **`@'127.0.0.1'`** so PDO and `mysqldump` authenticate against the same host identity.

Do **not** create only `@'localhost'` while the app connects to `127.0.0.1` (login will fail with “Access denied”). If you later switch the app to socket (`host` = `localhost`), create matching `@'localhost'` users instead—or create both deliberately.

[`config/config.example.php`](../config/config.example.php) and [`config/config.test.example.php`](../config/config.test.example.php) use the placeholder username **`careertrack`**. That is for local templates only.

**On a VPS:** set `config/config.php` to `username` = `careertrack_app`, `host` = `127.0.0.1`. Do not leave the example username unchanged unless you deliberately created a matching MySQL user.

Local tests continue to use `careertrack_test` + `config/config.test.php` (gitignored). Never point production config at `careertrack_test`.

## Requirements

| Requirement | Reason |
|-------------|--------|
| MySQL **8.0.16+** | [`database/schema.sql`](../database/schema.sql) includes an enforced `CHECK` on `applications` (`salary_min <= salary_max`). |
| Character set **utf8mb4** | Matches schema `CHARACTER SET utf8mb4` / `COLLATE utf8mb4_0900_ai_ci`. |
| Collation **utf8mb4_0900_ai_ci** | Same as schema and suitable for MySQL 8 defaults. |

Test database DDL lives in [`database/careertrack_test_schema.sql`](../database/careertrack_test_schema.sql) (`careertrack_test` only). Do **not** use that file for production.

## Schema file behavior

[`database/schema.sql`](../database/schema.sql):

- Creates database `careertrack` if missing (`CREATE DATABASE IF NOT EXISTS`).
- `USE careertrack;`
- Creates tables: `users`, `applications`, `application_status_history`, `interviews`, `notes`, `api_tokens`.
- Uses plain `CREATE TABLE` (**no** `IF NOT EXISTS`) — a **second** import against an existing database will fail when tables already exist.
- Does **not** `DROP` databases or tables.
- Still requires explicit approval before anyone runs it against a real server.

**First-time only:** import `schema.sql` once per empty production database. Never re-run it on a live database to “refresh” schema. Later changes are separate, reviewed `ALTER` (or equivalent) statements applied by an admin ([deployment.md](deployment.md)).

Indexes and constraints already defined in the schema (no extra migration step today):

- Unique: `users.email`, `api_tokens.token_hash`, `applications (id, user_id)`
- Indexes: status/list helpers on applications, history, interviews, notes, tokens
- Foreign keys with `ON DELETE CASCADE` where defined
- `CHECK` on salary range

There is **no** migration framework.

## Recommended production sequence (authoritative path)

Use **one** path: import the full `schema.sql` as admin (it creates the database), then create least-privilege users. Do not also pre-create the database unless you have a reason; if you do, `CREATE DATABASE IF NOT EXISTS` in the schema is a no-op.

### 1. Admin: import schema (first time only)

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — run as MySQL admin, from the app checkout
# Paths assume the repo lives at /var/www/careertrack — adjust to your path.
# Do this only on an empty/new install. Do not re-run against existing tables.
sudo mysql < /var/www/careertrack/database/schema.sql
```

Verify tables exist:

```bash
# Future VPS (do not run yet)
sudo mysql -e "SHOW TABLES FROM careertrack;"
```

Expected tables: `users`, `applications`, `application_status_history`, `interviews`, `notes`, `api_tokens`.

Optional check that the salary `CHECK` is present:

```sql
-- Future VPS (do not run yet) — EXAMPLE
SELECT CONSTRAINT_NAME, CHECK_CLAUSE
FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = 'careertrack';
```

### 2. Admin: create app and backup users

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — interactive admin shell
sudo mysql
```

```sql
-- Future VPS (do not run yet) — EXAMPLE ONLY. Replace both passwords.
-- Do not reuse development passwords. Do not commit these passwords.
-- Host 127.0.0.1 matches config host and backup defaults (TCP), not Unix socket.

-- Application user: DML only (no DDL, no FILE/PROCESS/SUPER/RELOAD).
CREATE USER IF NOT EXISTS 'careertrack_app'@'127.0.0.1'
  IDENTIFIED BY 'replace-with-a-long-random-app-password';

GRANT SELECT, INSERT, UPDATE, DELETE
  ON careertrack.*
  TO 'careertrack_app'@'127.0.0.1';

-- Backup user: least privilege for the documented mysqldump flags
-- (see backup-restore.md). No PROCESS. No ALL PRIVILEGES.
CREATE USER IF NOT EXISTS 'careertrack_backup'@'127.0.0.1'
  IDENTIFIED BY 'replace-with-a-long-random-backup-password';

GRANT SELECT, SHOW VIEW, TRIGGER
  ON careertrack.*
  TO 'careertrack_backup'@'127.0.0.1';

FLUSH PRIVILEGES;
```

Notes:

- Host is **`127.0.0.1`** for app and backup users (see “Why `127.0.0.1`” above).
- If MySQL is on another host later, use that host’s identity — never `'%'` without a strong reason and network controls.
- **Do not** grant `ALL PRIVILEGES`, `FILE`, `PROCESS`, `SUPER`, or access to other databases to app or backup users.
- DDL (`CREATE`/`ALTER`/`DROP`) stays with the admin account.
- Store the backup password in a root-owned MySQL defaults file (mode `600`), not in `config/config.php` — see [backup-restore.md](backup-restore.md).
- **`RELOAD` may be required for the documented dump.** Baseline grants above (`SELECT`, `SHOW VIEW`, `TRIGGER` on `careertrack.*`) match the dump flags intentionally and avoid `PROCESS` / broad admin rights. However, many MySQL 8 `mysqldump` builds still run `FLUSH TABLES WITH READ LOCK` even with `--single-transaction`, which needs global **`RELOAD`**. Treat that as a **likely** follow-up on the target host, not a rare edge case: if the dump fails with a `RELOAD` / access-denied error, grant **only**:

  ```sql
  GRANT RELOAD ON *.* TO 'careertrack_backup'@'127.0.0.1';
  FLUSH PRIVILEGES;
  ```

  Alternatively run scheduled dumps as the MySQL admin. Do **not** grant `PROCESS`, `SUPER`, or `ALL PRIVILEGES` to silence dump errors. Tablespace warnings are avoided with `--no-tablespaces` ([backup-restore.md](backup-restore.md)).

### 3. Application config on the server

**Future VPS (do not run yet):** copy the example and edit **on the server only**:

```bash
# Future VPS (do not run yet)
cd /var/www/careertrack
cp config/config.example.php config/config.php
# Edit (must match MySQL account host):
#   name     = careertrack
#   username = careertrack_app
#   password = (app password from step 2)
#   host     = 127.0.0.1
#   port     = 3306
# chmod guidance: see permissions.md
```

Never copy a local `config/config.php` that contains development passwords into Git or into chat. Prefer creating the production file fresh on the server.

### 4. Connectivity smoke check (after deploy tooling exists)

**Future VPS (do not run yet):** after Nginx/PHP-FPM are configured, confirm the app can connect by loading a page that hits the database (e.g. login). Do not embed the production password in shell history if avoidable (use a mode-`600` defaults file for admin tasks, or the MySQL prompt).

## Local development databases (contrast)

| Database | Schema file | Config template | Purpose |
|----------|-------------|-----------------|--------|
| `careertrack` | `database/schema.sql` | `config/config.example.php` | Local app / future production DB name |
| `careertrack_test` | `database/careertrack_test_schema.sql` | `config/config.test.example.php` | Automated DB tests only (`RUN_DB_TESTS=1`) |

**Local (optional):** creating or migrating these databases is a separate, explicitly approved operation. This document does not authorize running schema SQL now.

## Hardening reminders

1. Production app password: long, random, unique; stored only in server `config/config.php` (mode restricted — [permissions.md](permissions.md)).
2. Backup password: separate from the app password; not stored in the web config file.
3. Disable remote root login where possible; bind MySQL to `127.0.0.1` on a single VPS unless you have a private DB network.
4. Keep automated backups ([backup-restore.md](backup-restore.md)).
5. Do not run `careertrack_test_schema.sql` on production.
6. Seeds under `database/seeds/` are optional local aids — do not assume they belong on production.
7. Do not re-import `database/schema.sql` onto a database that already has tables.
