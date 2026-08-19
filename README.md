# RC_ERP — Remote Center ERP (Production)

Production-ready Laravel application for **Remote Center** (`remotecenter.com.bd`).

This repository contains **only the files required to run the Laravel application
in production**. Development-only folders (skills, AI_CONTEXT, legacy PHP app,
Docker dev stack, internal docs, scripts, Excel templates) have been removed to
keep the repo lean.

---

## Project Snapshot

| Item | Value |
|---|---|
| **Project name** | Remote Center ERP (RC_ERP_v2) |
| **Domain** | `remotecenter.com.bd` |
| **Framework** | Laravel 12 |
| **Laravel version** | `^12.0` |
| **PHP version** | `^8.2` (8.3 or 8.4 recommended in production) |
| **Database** | PostgreSQL 16 |
| **Cache / Queue / Session** | Redis 7 (`predis` client) |
| **Auth** | Laravel Sanctum |
| **PDF** | barryvdh/laravel-dompdf |
| **Needs queue worker?** | **Yes** — Redis queue (`QUEUE_CONNECTION=redis`), 2 workers via Supervisor |
| **Needs scheduler?** | **Yes** — `* * * * * php artisan schedule:run` (4 scheduled jobs) |
| **Needs Node/Vite build?** | **Tailwind CLI build only** (`npm run build:css` or `bun run build:css`). **Not Vite.** Built CSS is already committed in `laravel/public/assets/css/`, so Node is optional on the server. |
| **Long-running workers** | 2 — (1) Laravel queue worker, (2) PostgreSQL `LISTEN/NOTIFY` worker (exactly 1 process) |

---

## Repository Structure

```
rcerp-production/
├── laravel/              # The Laravel 12 application
│   ├── app/              # Application code (models, controllers, services)
│   ├── bootstrap/
│   ├── config/           # 30+ config files
│   ├── database/
│   │   ├── migrations/   # 218 migrations
│   │   ├── seeders/
│   │   ├── factories/
│   │   ├── sql/          # Raw SQL schema files (auth, accounting, stock, sales...)
│   │   └── etl/          # ETL verification scripts
│   ├── public/           # Web root (index.php + compiled assets)
│   ├── resources/        # Views (339 blade templates), CSS source, help pages
│   ├── routes/           # web.php, api.php, console.php
│   ├── storage/          # (empty, structure preserved)
│   ├── tests/            # PHPUnit tests
│   ├── artisan
│   ├── composer.json
│   ├── package.json      # Tailwind CSS build scripts
│   ├── bun.lock
│   ├── .env.example
│   └── phpunit.xml
├── supervisor/           # Supervisor configs for queue + listen-notify workers
│   ├── rcerp-queue-worker.conf
│   ├── rcerp-listen-notify.conf
│   └── README.md
├── postgres/
│   └── init/01-init-database.sql   # PostgreSQL role + database init
├── deployment/
│   ├── nginx.conf                        # Laravel-only nginx config
│   ├── nginx.conf.legacy-combined.example # Legacy + Laravel combined (transition phase)
│   ├── cron                              # Crontab entry for the scheduler
│   └── DEPLOYMENT.md                     # Step-by-step server provisioning guide
├── .env.example         # Root-level env template (copy → laravel/.env)
├── .gitignore
└── README.md            # This file
```

---

## What was excluded (and why)

The original `debugRC` repo was **166 MB** with many folders not required to run
the Laravel app. This clean repo is **~25 MB**. Excluded:

| Folder / file | Size | Reason |
|---|---|---|
| `skills/` | 61 MB | AI/dev tooling templates — not runtime code |
| `legacy/` | 17 MB | Separate PHP/MySQL app (transition phase). Deploy separately if needed — see "Legacy App" below. |
| `AI_CONTEXT/` | 4.2 MB | Internal architecture docs — not needed to run |
| `docs/` | 3.8 MB | Migration/dev docs — not needed to run |
| `mysql_archive/` | 12 KB | Old MySQL data dump — app uses PostgreSQL |
| `docker/`, `Dockerfile`, `docker-compose.yml`, `.dockerignore`, `.env.docker` | — | Docker is dev-only per the project's own deployment guide |
| `scripts/` | 276 KB | Python dev/audit scripts |
| `download/` | 392 KB | Patch files and dev docs |
| `systemd/` | 24 KB | Alternative process manager (we use Supervisor) |
| `debugRC/` | empty | Empty folder |
| `*.xlsx`, root `*.md` docs | — | Excel templates and standalone docs |
| `.git/` | 55 MB | Old history — fresh repo starts clean |

### Legacy App (transition phase)

The original repo includes a `legacy/` folder containing the old PHP/MySQL
application that runs **alongside** Laravel during the migration transition
(sharing sessions via Redis). This clean repo **excludes** it to save space.

- If you are **past the transition** (Laravel only): you do not need `legacy/`.
- If you are **still in transition**: copy the `legacy/` folder from the
  original `debugRC` repo to the server separately, and use
  `deployment/nginx.conf.legacy-combined.example` instead of `nginx.conf`.

---

## Quick Start (Production Server)

See [`deployment/DEPLOYMENT.md`](deployment/DEPLOYMENT.md) for the full
step-by-step guide. Summary:

```bash
# 1. On the server (Ubuntu 22.04):
sudo apt install -y nginx postgresql-16 redis-server php8.3-fpm php8.3-pgsql \
    php8.3-redis php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip composer

# 2. Clone this repo
sudo mkdir -p /var/www/rcerp && sudo chown $USER:$USER /var/www/rcerp
git clone <YOUR_NEW_REPO_URL> /var/www/rcerp

# 3. Install PHP dependencies
cd /var/www/rcerp/laravel
composer install --no-dev --optimize-autoloader

# 4. Configure environment
cp ../.env.example .env
php artisan key:generate
# edit .env: set DB_*, REDIS_*, APP_URL, MAIL_*

# 5. Database
sudo -u postgres createuser -P rcerp_app
sudo -u postgres createdb -O rcerp_app rcerp
php artisan migrate --force
php artisan db:seed --force

# 6. (Optional) Rebuild CSS — only if you changed resources/css/
npm install && npm run build:css   # or: bun install && bun run build:css

# 7. Permissions
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache

# 8. Nginx + cron + supervisor
sudo cp ../deployment/nginx.conf /etc/nginx/sites-available/remotecenter
sudo ln -s /etc/nginx/sites-available/remotecenter /etc/nginx/sites-enabled/
sudo crontab -e -u www-data   # paste deployment/cron
sudo cp ../supervisor/*.conf /etc/supervisor/conf.d/
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl start rcerp-queue-worker:* rcerp-listen-notify
sudo systemctl reload nginx
```

---

## Original Repository

This clean repo was derived from: `https://github.com/sajidchowdhury/debugRC`
