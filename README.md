# Sheets Sync

Google Sheets → MySQL ETL with a Filament admin panel. Map spreadsheet tabs to destination tables, sync on demand or on a schedule, and browse imported rows.

## Tech stack

- PHP 8.3+
- Laravel 13
- MySQL
- Filament 5 (Livewire, Alpine.js, Tailwind CSS)
- `google/apiclient` (Google Sheets API, service account)

## Google Cloud Service Account

1. Create a Google Cloud project.
2. Enable the **Google Sheets API**.
3. Create a **Service Account**, then create a JSON key.
4. Save the key as `storage/app/google/credentials.json` (copy from `storage/app/google/credentials.example.json` first if needed).
5. Open each target Google Sheet → Share → add the service account `client_email` as **Viewer**.

Credentials path is configured via `GOOGLE_SHEETS_CREDENTIALS_PATH` in `.env` (default: `storage/app/google/credentials.json`). The app resolves that path with `base_path()`, so keep it project-relative.

## Install (Ubuntu)

```bash
chmod +x setup.sh
./setup.sh
```

The script checks for `php`, `composer`, `mysql`, and `npm`; creates `.env` if missing; runs `composer install` and `php artisan key:generate --force`; prepares Google credentials; prompts for DB settings; verifies the connection; runs `php artisan migrate --seed --force`; runs `npm install` and `npm run build`; sets write permissions; then starts background processes: `queue:work`, `schedule:work`, and `serve` (logs under `storage/logs/`).

### Manual install

```bash
cp .env.example .env
composer install --no-interaction --prefer-dist
php artisan key:generate --force

mkdir -p storage/app/google
cp storage/app/google/credentials.example.json storage/app/google/credentials.json
# Replace credentials.json with your real Service Account key

# Create DB if needed, then align DB_* in .env
# CREATE DATABASE `sheets_sync` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

php artisan migrate --seed --force
npm install
npm run build
chmod -R ug+rwX storage bootstrap/cache

php artisan queue:work --tries=3 --sleep=1 &
php artisan schedule:work &
# Pick a free port if 8000 is already taken by another host/app
php artisan serve --host=127.0.0.1 --port=8001 &
```

`./setup.sh` detects whether the preferred port (from `APP_URL`, default `8000`) is free, suggests the next available port when it is busy, prompts for `SERVE_PORT`, writes `APP_URL`, then starts `serve` on that port.


### Seeded admin

| Field    | Value             |
|----------|-------------------|
| Email    | `admin@example.com` |
| Password | `Admin1234.@`     |

Admin URL: `{APP_URL}/admin` (default `http://localhost:8000/admin`).

Default DB settings in `.env.example`: database `sheets_sync`, user `root`, password `admin1234`.

## Admin configuration

- **My Sheets** — register spreadsheet sources by full Google Sheets URL or raw spreadsheet ID. Each source can have multiple mappings (`tab_name` → `target_table`, column maps, optional `unique_by_column`, `auto_discover_columns`). **Sync Now** imports all mappings for that source.
- **Visual Mapper** — pick an active source, load tab names from Google, preview headers/sample rows, map columns, and save a mapping (one tab/table mapping per save; add more mappings on the same source for multi-table sync).
- **Synced Data** — list of destination tables that exist and are referenced by mappings; **View** opens a Filament table for that entity (search, sort, pagination).

Dashboard widget **SheetOverviewStats** shows active spreadsheets, configured mappings, and sync log count.

## Schema evolution

Schema changes are **additive only**. When a mapping runs, missing destination tables/columns are created (`CREATE TABLE` / `ALTER TABLE`). Columns removed from the sheet (or mapping) are **not** dropped from MySQL, to avoid data loss.

If `unique_by_column` is set, that DB column is created with a **UNIQUE** index so upserts work. Ensure the sheet values for that column are unique.

## CLI, schedule, tests

Sync all active sources:

```bash
php artisan sheets:sync
```

Sync one spreadsheet (URL or ID):

```bash
php artisan sheets:sync "https://docs.google.com/spreadsheets/d/SPREADSHEET_ID/edit"
# or
php artisan sheets:sync SPREADSHEET_ID
```

Scheduler (`routes/console.php`) runs `sheets:sync` **hourly** with `withoutOverlapping()`. Install Laravel’s minute cron:

```cron
* * * * * cd /path/to/sheets-sync && php artisan schedule:run >> /dev/null 2>&1
```

Tests:

```bash
php artisan test
```
