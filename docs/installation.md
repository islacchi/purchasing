# Installation and configuration

Back to the [README](../README.md) · [Testing](testing.md) · [RUNBOOK](RUNBOOK.md)

## Requirements

- **PHP 8.2+** with `openssl`, `mbstring`, `zip`, `pdo_mysql`, `fileinfo`,
  `xml`/`dom` (dompdf).
- **Composer**.
- **MySQL 8** or **MariaDB 10.4+** (the tests use in-memory SQLite, which only
  needs the `pdo_sqlite` extension).
- Optional: **Node.js** to run the JS test suite and to rebuild the Tailwind
  stylesheet (`npm run build:css`). It is not needed to run the application -
  the compiled `public/css/tailwind.css` is committed.

PHP limits worth checking:

| Setting | Suggested |
|---------|-----------|
| `post_max_size` | ≥ 10M (this deployment runs 40M) |
| `upload_max_filesize` | ≥ 10M |
| `memory_limit` | ≥ 512M |
| `max_input_vars` | ≥ 1000 |

The high-volume forms submit one JSON payload, so `max_input_vars` no longer
caps their row counts. `RejectTruncatedFormPost` refuses a classic post that
was truncated instead of saving half of it.

## One-command setup

```bash
git clone https://github.com/islacchi/purchasing.git
cd purchasing
composer install
php artisan app:install
php artisan serve
```

`php artisan app:install` is idempotent and does the rest:

1. checks the PHP version, extensions and the DB driver,
2. creates `.env` from `.env.example` if missing and generates `APP_KEY`,
3. creates the writable runtime folders,
4. connects to the database server and creates the database if it does not exist,
5. runs every pending migration,
6. seeds roles, the default accounts, and (with `--demo`) the rich sample data.

Options:

| Flag | Effect |
|------|--------|
| `--force` | No confirmation prompts (for scripts) |
| `--demo` | Also seed `RichSampleDataSeeder` |
| `--no-seed` | Skip roles and accounts |
| `--no-create-database` | Fail instead of creating a missing database |

It uses the `DB_*` values already in `.env` (or the defaults in
`.env.example`). Edit `.env` first if your MySQL user, password, host or
database name differ:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=purchasing_db
DB_USERNAME=root
DB_PASSWORD=
```

Open `http://127.0.0.1:8000` and log in.

`composer setup` is a shortcut for `composer install` followed by
`php artisan app:install --force`.

## Manual setup

If you prefer to do it by hand:

```bash
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

## Default accounts

Seeded by `AdminUserSeeder`. **Change these passwords after the first login.**

| Username | Email | Role | Password |
|----------|-------|------|----------|
| `admin` | `admin@example.com` | Administrator | `admin` |
| `user1` | `user1@example.com` | Procurement Officer | `user1` |
| `user2` | `user2@example.com` | Viewer | `user2` |

The seeder also creates the three roles and the default matrix grants:
Procurement Officer → `Manage` on all six modules, Viewer → `View` on all six.
Administrators are not stored in the matrix.

## Demo data

`DatabaseSeeder` only calls `AdminUserSeeder`. For a populated demo, run the
rich sample seeder explicitly:

```bash
php artisan db:seed --class=RichSampleDataSeeder
```

A committed development snapshot also exists at
`database/purchasing_db.sql`.

## Configuration notes

- **`APP_ENV`** should be `production` in any shared deployment, with
  **`APP_DEBUG=false`**.
- **`APP_URL`** should be the LAN address other PCs use, e.g.
  `http://192.168.0.10:8000`.
- Sessions, cache and queues use the **database** driver in this build
  (`SESSION_DRIVER=database`, `CACHE_STORE=database`,
  `QUEUE_CONNECTION=database`).
- Uploaded supplier files and backups are under `storage/app/private/`.
- Session lifetime settings live in `config/session.php` (see
  [Authentication and access](authentication-and-access.md)).

## Running on the office LAN

- Serve with `php artisan serve --host=0.0.0.0 --port=8000`, Apache pointing
  at `public/`, or any PHP-capable web server.
- Set `APP_URL` to the server's address and log in from another PC to check.
- No internet connection is required: the Tailwind runtime is a local file.

## Scheduling

Register `php artisan schedule:run` every minute (cron or Windows Task
Scheduler). It drives the weekly log prune and the four-hourly delivery toast.
See [Operations](operations.md#scheduled-jobs).

## Backups

Configure nothing: backups are created in-app. Make sure
`storage/app/private/backups/` is writable. Follow
[RUNBOOK.md](RUNBOOK.md) for the weekly off-box copy.
