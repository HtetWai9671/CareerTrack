# CareerTrack

CareerTrack is a job application management system. It helps a job seeker record applications, interviews, notes, and progress from one account.

The current codebase is the project skeleton. Pages for signing in, applications, interviews, and notes are later steps. A REST API is planned after the core web application works.

## Requirements

- PHP 8.5 or newer, with the `pdo_mysql` extension
- Composer 2
- MySQL 8 or newer (used from Step 2 onward; no database is required to run this skeleton)
- A web browser

Bootstrap 5 is added with the shared page layout in a later step. This skeleton does not install application libraries.

## Project layout

```text
CareerTrack/
├── public/                 # Web root. The server must point here.
│   ├── index.php           # Front controller
│   ├── .htaccess           # Apache rewrite rules
│   └── assets/             # CSS, JavaScript, and images
├── app/
│   ├── Core/               # Router, database, auth helpers (later)
│   ├── Controllers/
│   ├── Models/
│   └── Views/
├── config/                 # Local settings (later). Not web-accessible.
├── database/               # schema.sql and optional seeds (later)
├── storage/logs/           # Error logs. Not web-accessible.
├── tests/
├── composer.json
└── AGENTS.md               # Instructions for AI agents working on this repo
```

Application code lives in `app/` under the `App\` namespace. Composer maps `App\Models\Application` to `app/Models/Application.php`.

The web server document root must be `public/`. Configuration, models, and logs stay outside that directory so they are not served as static files.

## Setup

From the project root:

```bash
composer install
```

There are no third-party packages yet. This command generates `vendor/autoload.php` from `composer.json`.

Start the built-in PHP server with `public/` as the document root:

```bash
php -S localhost:8000 -t public
```

Open [http://localhost:8000](http://localhost:8000). The page should show **CareerTrack**, the text "Project skeleton is running.", and the PHP version.

Stop the server with Ctrl+C.

Apache or Nginx can be used instead. Point the virtual host document root at the `public/` directory. The included `public/.htaccess` sends unknown paths to `index.php` when Apache `mod_rewrite` is enabled. The PHP built-in server does not read `.htaccess`; that file is for Apache.

## What this step does not include

- No database, schema, or seed data
- No configuration file with credentials
- No authentication
- No application, interview, or note features
- No REST API

Every later feature that reads or writes user data will check that the row belongs to the logged-in user.

## Roadmap

1. Project skeleton (this step)
2. Configuration and database connection
3. Routing, shared layout, and CSRF protection
4. Authentication
5. Dashboard
6. Applications, including status history
7. Interviews
8. Notes
9. Dashboard completion
10. Tests and polish
11. REST API, after the web application above is in place
