# Database backup, restore, and retention

Companion to [production.md](production.md) and [database-production.md](database-production.md).

CareerTrack stores all durable user data in MySQL. `storage/rate_limits` is ephemeral security state and is **not** a substitute for database backups. Application code under Git is restored by redeploying a known Git ref ([deployment.md](deployment.md)).

**Do not run dump/restore commands against production as part of Step 17.** Examples below are for a future VPS (or a separate local practice session you approve yourself).

## Goals

1. Capture a consistent logical dump of the `careertrack` database.
2. **Encrypt** backup files at rest.
3. Copy encrypted backups **off the server** (second machine, object storage, or encrypted external drive).
4. Retain backups for a defined period; delete older ones securely.
5. **Verify** restore periodically on a non-production instance.

## What to back up

| Asset | Priority | Notes |
|-------|----------|--------|
| MySQL database `careertrack` | Required | Users, applications, interviews, notes, tokens, history |
| `config/config.php` | Required (separately) | Secrets; encrypt; never commit; store apart from public Git |
| Git-tracked tree | Via Git remote | Source of truth for code; tag releases you deploy |
| `storage/logs` | Optional | Useful for forensics; may contain sensitive request context later |
| `storage/rate_limits` | Skip | Rebuilds at runtime; backing it up is usually unnecessary |

## Backup MySQL user

Create `'careertrack_backup'@'127.0.0.1'` with the grants in [database-production.md](database-production.md) (step 2). The account host must be **`127.0.0.1`** because the defaults file below uses TCP `host=127.0.0.1` (same as PDO). Do **not** use the DML app user for dumps, and do **not** put the backup password in `config/config.php`.

**Future VPS (do not run yet):** store credentials in a defaults file readable only by root (or the backup cron user):

```bash
# Future VPS (do not run yet) — EXAMPLE
sudo tee /root/.my.cnf-careertrack-backup >/dev/null <<'EOF'
[client]
user=careertrack_backup
password=replace-with-backup-password
host=127.0.0.1
port=3306
EOF
sudo chmod 600 /root/.my.cnf-careertrack-backup
```

Never pass `--password=...` on the command line (it leaks via process lists and shell history).

## Backup procedure (logical dump)

This recipe uses `mysqldump dbname` **without** `--databases`. That produces table definitions and data **without** `CREATE DATABASE` / `USE` wrappers, which is what the restore-into-scratch steps below expect.

### mysqldump flags and least privilege

| Flag | Why |
|------|-----|
| `--single-transaction` | Consistent InnoDB snapshot without locking tables for the dump body |
| `--no-tablespaces` | Avoids querying tablespace metadata that often requires **`PROCESS`** — keep that privilege off the backup user |
| `--triggers` | Include triggers; needs **`TRIGGER`** on the schema (CareerTrack has none today; flag stays for safety) |
| `--hex-blob` | Safer binary/blob encoding in SQL text |
| *(omit)* `--routines` | CareerTrack schema has **no** stored routines; omitting avoids extra privilege surface for routine dumps |
| *(omit)* `--databases` | Keeps dump free of `CREATE DATABASE` / `USE` wrappers for scratch restores |

**Grants used (baseline):** `SELECT`, `SHOW VIEW`, `TRIGGER` on `careertrack.*` only — not `PROCESS`, not `ALL PRIVILEGES`, not `SUPER`.

**`RELOAD` may be required:** many MySQL 8 `mysqldump` builds still issue `FLUSH TABLES WITH READ LOCK` even with `--single-transaction`. That needs global **`RELOAD`**. If the dump fails with an access-denied / `RELOAD` error, either:

- grant **only** `GRANT RELOAD ON *.* TO 'careertrack_backup'@'127.0.0.1';` (still not `PROCESS`), or
- run the scheduled dump as the MySQL admin instead of `careertrack_backup`.

Do not add `PROCESS` or broad admin rights to make the dump work. See [database-production.md](database-production.md).

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — EXAMPLE
BACKUP_DIR=/var/backups/careertrack
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
sudo mkdir -p "$BACKUP_DIR"
sudo chmod 700 "$BACKUP_DIR"

# Run the dump inside sudo so the redirect is root-owned under BACKUP_DIR.
sudo sh -c "mysqldump \
  --defaults-extra-file=/root/.my.cnf-careertrack-backup \
  --single-transaction \
  --no-tablespaces \
  --triggers \
  --hex-blob \
  --default-character-set=utf8mb4 \
  careertrack \
  > '${BACKUP_DIR}/careertrack-${STAMP}.sql'"

sudo chmod 600 "${BACKUP_DIR}/careertrack-${STAMP}.sql"
```

### Encrypt the dump (authenticated encryption)

Do **not** use unauthenticated OpenSSL `enc -aes-256-cbc` for backups (ciphertext can be tampered with without detection). Prefer **GnuPG** or **age**.

#### Recommended: GnuPG symmetric

**Integrity (MDC vs AEAD — version-dependent):**

- Default `gpg --symmetric` on common Ubuntu GnuPG builds uses classic OpenPGP **CFB + MDC** (modification detection code). That provides **integrity checking** (tampering is usually detected on decrypt), but it is **not** the same as modern **AEAD** (e.g. AES-OCB / EAX-style modes).
- **AEAD** support in GnuPG is **version- and build-dependent** (typically newer GnuPG 2.3+ with appropriate options/preferences). Do **not** assume every host’s GnuPG uses AEAD for `--symmetric`.
- Still prefer GPG (or age) over raw AES-CBC-without-MAC. Confirm your server’s `gpg --version` when you deploy; record how you encrypted so restores match.

**Key / passphrase storage:**

- Choose a long random passphrase (password manager) or a dedicated GnuPG keypair used only for backups.
- Keep the long-term passphrase / private key **off the app server** (password manager, hardware token, or backup host). Interactive prompt on the VPS for cron-less manual runs is OK (`sudo gpg` needs a real TTY).
- Do **not** store the passphrase in `config/config.php` or in a world-readable file next to the web app.
- A passphrase file on the same VPS as the app weakens off-server protection; prefer prompting, `gpg-agent`, or encrypt on the backup host after a short-lived plaintext transfer.

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — EXAMPLE (gpg prompts twice for passphrase)
# Requires gnupg on the host (apt package gnupg) when you eventually install packages.
sudo gpg --symmetric --cipher-algo AES256 \
  --output "$BACKUP_DIR/careertrack-${STAMP}.sql.gpg" \
  "$BACKUP_DIR/careertrack-${STAMP}.sql"

# Remove plaintext dump after successful encryption
# shred is best-effort on SSDs; short plaintext lifetime + encryption matter more.
sudo shred -u "$BACKUP_DIR/careertrack-${STAMP}.sql" 2>/dev/null \
  || sudo rm -f "$BACKUP_DIR/careertrack-${STAMP}.sql"

sudo chmod 600 "$BACKUP_DIR/careertrack-${STAMP}.sql.gpg"
```

Restores use `gpg --decrypt` with the **same passphrase** (see below). After decrypt, verify the SQL looks like a normal table dump before importing.

#### Alternative: age

**Future VPS (do not run yet)** — if `age` is installed on the backup workflow host:

```bash
# Passphrase mode (age prompts):
age -p -o "$BACKUP_DIR/careertrack-${STAMP}.sql.age" \
  "$BACKUP_DIR/careertrack-${STAMP}.sql"
# Or recipient mode with a public key kept off-box:
# age -r "$AGE_RECIPIENT" -o "...sql.age" "...sql"
```

Decrypt with `age -d` (passphrase or matching private key kept off the app server).

### Off-server storage

Keep at least one copy **away from the VPS disk**:

- `scp` / `rsync` over SSH to another machine you control
- Encrypted object storage (provider encryption **and** your client-side `.gpg` / `.age` file)
- Encrypted external drive for cold copies

**Future VPS (do not run yet):**

```bash
# Future VPS (do not run yet) — EXAMPLE off-box copy
scp "$BACKUP_DIR/careertrack-${STAMP}.sql.gpg" \
  you@backup-host:~/careertrack-backups/
```

Do not sync unencrypted SQL dumps to consumer cloud folders. Do not commit backup files into this Git repository.

## Retention policy (recommended starting point)

| Copy | Retention | Location |
|------|-----------|----------|
| Daily encrypted dump | 7–14 days | Off-server |
| Weekly encrypted dump | 4–8 weeks | Off-server |
| Pre-deploy dump | Until the next successful deploy + 7 days | Off-server |

Automate with cron **on the VPS** later; keep the encryption passphrase out of the web app’s `config/config.php`. Delete expired **`.sql.gpg`** files (or `.sql.age` if you use age) from both the VPS staging directory and off-server storage.

**Future VPS (do not run yet)** — example cleanup and weekly copy sketch:

```bash
# Future VPS (do not run yet) — EXAMPLE: delete local encrypted dumps older than 14 days
# Double-check BACKUP_DIR before enabling in cron.
find /var/backups/careertrack -name 'careertrack-*.sql.gpg' -mtime +14 -delete

# Weekly: copy today's .gpg to a weekly/ tree (run from cron once a week)
# cp /var/backups/careertrack/careertrack-$(date -u +%Y%m%d)*.sql.gpg \
#    /var/backups/careertrack/weekly/
# Then apply a longer find -mtime policy under weekly/ (e.g. +56 days).
```

Mirror retention rules on the off-server store.

## Restoration procedure

Restore only onto an intended target. Prefer a **scratch database** for drills. Restoring over production destroys newer data.

### What DROP statements appear in a normal dump?

For this guide’s command (`mysqldump careertrack` without `--databases`):

| Statement pattern | Expected? | Notes |
|-------------------|-----------|--------|
| `DROP TABLE IF EXISTS \`table_name\`;` | **Yes (normal)** | Default `mysqldump` emits this before each `CREATE TABLE` |
| `CREATE TABLE` / `INSERT` / `LOCK TABLES` … `UNLOCK TABLES` | **Yes (normal)** | Core dump body |
| `CREATE DATABASE` / `USE careertrack` | **No** (with this recipe) | Appears if you used `--databases` |
| `DROP DATABASE` / `DROP DATABASE IF EXISTS` | **Unexpected / dangerous** | Not part of this recipe — abort if present |
| `DROP USER` / `GRANT` / changes outside `careertrack` | **Unexpected / dangerous** | Abort if present |

**Always review before import** (use the **same plaintext path** you decrypt to):

```bash
# Local (optional) — file in the current directory
grep -E '^(DROP |CREATE DATABASE|USE |GRANT |REVOKE )' careertrack-restore.sql | head -n 50

# Future VPS (do not run yet) — plaintext under the backup dir (root-owned); use sudo so
# the non-root deploy user can read it. Prefer sudo grep (opens the file as root) over a
# bare redirect into a root-only path.
sudo grep -E '^(DROP |CREATE DATABASE|USE |GRANT |REVOKE )' \
  /var/backups/careertrack/careertrack-restore.sql | head -n 50
```

Expect lines like `DROP TABLE IF EXISTS \`users\`;` (and the other five tables). If you see `DROP DATABASE`, stop.

### Dump format ↔ restore target

| Dump command shape | Typical file contents | Safe restore pattern |
|--------------------|----------------------|----------------------|
| `mysqldump … careertrack` (this guide, **no** `--databases`) | `DROP TABLE IF EXISTS` + tables + data | Import into a named database: `mysql dbname < dump.sql` |
| `mysqldump --databases careertrack` | Often includes `CREATE DATABASE` / `USE careertrack` | Review header; do **not** blindly import into a scratch name |

### Canonical plaintext restore path (VPS)

On the VPS, decrypt, review, and import the **same** file:

`/var/backups/careertrack/careertrack-restore.sql`

Do not decrypt to one path and review/import another (for example `/root/…`).

### Why `sudo sh -c` for mysql redirects

Shell redirections (`< file`) are set up by **your** shell **before** `sudo` runs. A non-root `deploy` user cannot open a root-only file for `< /var/backups/...`. Running the whole pipeline inside `sudo sh -c '…'` opens the file as root.

`sudo grep … /path` is fine without `sh -c` because `grep` itself (running as root) opens the path.

### 1. Decrypt

**Local (optional)** practice (cwd paths):

```bash
# Local (optional) — disposable restore only
gpg --decrypt \
  --output careertrack-restore.sql \
  careertrack-YYYYMMDDTHHMMSSZ.sql.gpg
chmod 600 careertrack-restore.sql

grep -E '^(DROP |CREATE DATABASE|USE )' careertrack-restore.sql | head -n 50
```

**Future VPS (do not run yet)** — decrypt into the canonical backup-dir path (gpg prompts for passphrase):

```bash
# Future VPS (do not run yet)
# Adjust the .sql.gpg filename to the backup you are restoring.
sudo gpg --decrypt \
  --output /var/backups/careertrack/careertrack-restore.sql \
  /var/backups/careertrack/careertrack-YYYYMMDDTHHMMSSZ.sql.gpg

sudo chmod 600 /var/backups/careertrack/careertrack-restore.sql

# Integrity: gpg should exit 0 (MDC/AEAD check per your GnuPG version). Then review SQL:
sudo grep -E '^(DROP |CREATE DATABASE|USE |GRANT |REVOKE )' \
  /var/backups/careertrack/careertrack-restore.sql | head -n 50
```

For age on the VPS: decrypt to the **same** `/var/backups/careertrack/careertrack-restore.sql` path (`sudo` as needed).

### 2. Create scratch database (admin)

**Local (optional)** or **Future VPS (do not run yet):**

```sql
-- EXAMPLE — disposable restore target (not production)
CREATE DATABASE careertrack_restore_test
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;
```

### 3. Import into scratch (matching this guide’s dump shape)

**Local (optional):**

```bash
# EXAMPLE — local cwd plaintext
mysql careertrack_restore_test < careertrack-restore.sql
```

**Future VPS (do not run yet)** — scratch import of the canonical path:

```bash
# File is root-owned under /var/backups; open it inside sudo sh -c
sudo sh -c 'mysql careertrack_restore_test < /var/backups/careertrack/careertrack-restore.sql'
```

### 4. Production overwrite (**Future VPS — destructive**)

Only when you intentionally replace production data (e.g. failed schema deploy rollback). Normal `DROP TABLE IF EXISTS` lines **will** drop and recreate production tables.

1. Put the app in maintenance / stop traffic if possible.
2. Take a **new** encrypted backup of the current production DB first (if it still has value).
3. Decrypt to `/var/backups/careertrack/careertrack-restore.sql` (step 1 VPS commands).
4. Review with `sudo grep` on **that same path** (expect only `DROP TABLE IF EXISTS` for the six app tables; abort on `DROP DATABASE`).
5. Import explicitly into `careertrack` as admin:

```bash
# Future VPS — destructive — EXAMPLE production restore
# Review (deploy user; sudo so root-owned plaintext is readable):
sudo grep -E '^(DROP |CREATE DATABASE|USE |GRANT |REVOKE )' \
  /var/backups/careertrack/careertrack-restore.sql | head -n 50

# Import: redirection must run under sudo sh -c so the non-root deploy user
# does not need to open the root-owned file for shell '<'.
# Applies DROP TABLE IF EXISTS + CREATE + data for each table.
sudo sh -c 'mysql careertrack < /var/backups/careertrack/careertrack-restore.sql'
```

6. Shred plaintext artifacts (same path).
7. Smoke-test the application (login, one application row, API token issue if used).

This step can discard any writes after the backup timestamp.

### 5. Point a non-production config at the restore DB (drill only)

Use a throwaway config file — never confuse this with production `config/config.php`.

### 6. Wipe plaintext restore artifacts

**Local (optional):**

```bash
# EXAMPLE — shred is best-effort on SSDs
shred -u careertrack-restore.sql 2>/dev/null || rm -f careertrack-restore.sql
```

**Future VPS (do not run yet):**

```bash
sudo shred -u /var/backups/careertrack/careertrack-restore.sql 2>/dev/null \
  || sudo rm -f /var/backups/careertrack/careertrack-restore.sql
```

## Restoration verification checklist

Perform this on a **non-production** restore at least once before you need a real recovery, and after any major schema change.

1. Decrypt succeeds (`gpg` / `age` exits 0; passphrase or key accepted).
2. Header review: only expected `DROP TABLE IF EXISTS` lines; no `DROP DATABASE`.
3. `SHOW TABLES` lists all six application tables.
4. Row counts for `users` / `applications` look plausible vs the backup date notes you keep.
5. Spot-check one known user email (hash present; no plaintext password column).
6. Confirm foreign keys: sample `interviews` / `notes` rows reference existing applications.
7. Application smoke test against the restore DB: login, open an application, list interviews (local or staging only).
8. Document restore duration and any dump/charset issues for the runbook.

## Security of backups

- Treat `.sql` and `.sql.gpg` / `.sql.age` as **credential-equivalent** (password hashes, emails, API token hashes, personal job data).
- Encrypt with authenticated tools (GPG / age) before off-server copy; restrict directory modes (`700` dirs, `600` files).
- Limit who can decrypt; store the long-term passphrase / private key outside the application tree and preferably off the app VPS.
- Do not email unencrypted dumps.
- After a credential incident, rotate MySQL passwords and revoke API tokens even if backups are encrypted.

## Local practice (optional)

**Local (optional):** you may practice `mysqldump` / encrypt / restore against a disposable local database **only** with your own approval. Do not use production credentials. Do not add dump files under the project tree (they are easy to commit by mistake). Prefer a directory outside the repo such as `~/backups/careertrack-practice/`.

## Relationship to application updates

Before applying schema-changing SQL on a future VPS, take an encrypted dump and copy it off-server ([deployment.md](deployment.md)). Code-only deploys still benefit from a recent backup.
