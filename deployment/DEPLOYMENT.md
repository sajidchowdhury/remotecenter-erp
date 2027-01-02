# RC_ERP — Production Deployment Guide

End-to-end guide for deploying the Remote Center ERP Laravel application to a
production server (bare-metal Ubuntu 22.04 VPS).

> **Target domain:** `remotecenter.com.bd`
> **Stack:** Ubuntu 22.04 · Nginx · PHP-FPM 8.3 · PostgreSQL 16 · Redis 7 · Supervisor

---

## 1. Server Requirements

| Component | Version | Purpose |
|---|---|---|
| Ubuntu | 22.04 LTS | OS |
| Nginx | latest | Web server |
| PHP-FPM | 8.3 (or 8.4) | Application runtime |
| PostgreSQL | 16 | Primary database |
| Redis | 7 | Cache, queue, sessions |
| Supervisor | latest | Process manager for queue + LISTEN/NOTIFY workers |
| Composer | 2.x | PHP dependency manager |
| Node.js / Bun | 20+ / latest | Only needed if rebuilding CSS (built CSS is committed) |

### Required PHP extensions
`pgsql`, `redis`, `mbstring`, `xml`, `curl`, `zip`, `bcmath`, `gd` (or `imagick`), `intl`

---

## 2. Provision the Server

```bash
# Update OS
sudo apt update && sudo apt upgrade -y

# Install base stack
sudo apt install -y nginx postgresql-16 redis-server supervisor \
    php8.3-fpm php8.3-cli php8.3-pgsql php8.3-redis php8.3-mbstring \
    php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-gd php8.3-intl \
    composer unzip git

# Enable services
sudo systemctl enable --now nginx postgresql redis-server supervisor
```

---

## 3. Clone the Repository

```bash
sudo mkdir -p /var/www/rcerp
sudo chown $USER:$USER /var/www/rcerp
git clone <YOUR_NEW_REPO_URL> /var/www/rcerp
cd /var/www/rcerp
```

---

## 4. Install PHP Dependencies

```bash
cd /var/www/rcerp/laravel
composer install --no-dev --optimize-autoloader
```

> A `composer.lock` is **not** committed in this repo. The first `composer
> install` on the server will generate it. If you want reproducible builds,
> commit the generated `laravel/composer.lock` afterwards.

---

## 5. Configure Environment

```bash
cd /var/www/rcerp
cp .env.example laravel/.env
cd laravel
php artisan key:generate
```

Edit `laravel/.env` and set the production values:

```dotenv
APP_NAME="Remote Center ERP"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://remotecenter.com.bd
APP_TIMEZONE=Asia/Dhaka

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=rcerp
DB_USERNAME=rcerp_app
DB_PASSWORD=<STRONG_DB_PASSWORD>

REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

# Mail (for password resets)
MAIL_MAILER=smtp
MAIL_HOST=<your-smtp-host>
MAIL_PORT=587
MAIL_USERNAME=<smtp-user>
MAIL_PASSWORD=<smtp-pass>
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@remotecenter.com.bd
MAIL_FROM_NAME="${APP_NAME}"
```

---

## 6. Set Up PostgreSQL

```bash
sudo -u postgres psql <<'SQL'
CREATE ROLE rcerp_app WITH LOGIN PASSWORD '<STRONG_DB_PASSWORD>';
CREATE DATABASE rcerp OWNER rcerp_app ENCODING 'UTF8';
GRANT ALL PRIVILEGES ON DATABASE rcerp TO rcerp_app;
SQL

# Apply the init script (creates extensions, test DB, grants)
sudo -u postgres psql -d rcerp -f /var/www/rcerp/postgres/init/01-init-database.sql
```

### Run migrations + seeders

```bash
cd /var/www/rcerp/laravel
php artisan migrate --force
php artisan db:seed --force
```

---

## 7. (Optional) Rebuild CSS

Built CSS is already committed at `laravel/public/assets/css/rc-erp.css`
(Tailwind utilities for every page) and `rc-erp-ds.css` (the same utilities,
unlayered + scoped to `.rc-ds` for the design-system shell). Only rebuild if
you changed `resources/css/rc-erp.css`, `resources/css/rc-erp-ds.css`, or
added new Tailwind classes to a Blade file. One command builds both:

```bash
cd /var/www/rcerp/laravel
npm install && npm run build:css
# or with Bun:
# bun install && bun run build:css
```

---

## 8. Set Permissions

```bash
sudo chown -R www-data:www-data /var/www/rcerp/laravel/storage
sudo chown -R www-data:www-data /var/www/rcerp/laravel/bootstrap/cache
sudo chmod -R 775 /var/www/rcerp/laravel/storage
sudo chmod -R 775 /var/www/rcerp/laravel/bootstrap/cache
```

---

## 9. Configure Nginx

```bash
sudo cp /var/www/rcerp/deployment/nginx.conf /etc/nginx/sites-available/remotecenter
sudo ln -s /etc/nginx/sites-available/remotecenter /etc/nginx/sites-enabled/

# Remove the default site if present
sudo rm -f /etc/nginx/sites-enabled/default

# Adjust the PHP-FPM socket version if you installed a different PHP version:
#   php8.2-fpm.sock, php8.3-fpm.sock, or php8.4-fpm.sock

sudo nginx -t
sudo systemctl reload nginx
```

### Enable HTTPS with Let's Encrypt

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d remotecenter.com.bd -d www.remotecenter.com.bd
```

Certbot will automatically modify the nginx config to enable HTTPS and set up
auto-renewal.

---

## 10. Configure the Laravel Scheduler (Cron)

```bash
sudo crontab -e -u www-data
```

Paste the single line from `deployment/cron`:

```
* * * * * cd /var/www/rcerp/laravel && php artisan schedule:run >> /dev/null 2>&1
```

This runs every minute and dispatches the 4 scheduled jobs defined in
`laravel/routes/console.php`:

| Job | Schedule |
|---|---|
| `reports:refresh` | every 5 minutes |
| `sales:cancel-stale-drafts` | daily at 02:00 |
| `stock:reconcile-drift` | daily at 03:00 |
| partition export to Parquet | quarterly at 04:30 |

---

## 11. Configure Supervisor (Queue + LISTEN/NOTIFY Workers)

Two long-running workers must be supervised:

1. **Queue worker** — processes async jobs (report generation, partition
   export, batch notifications). Default: 2 processes.
2. **LISTEN/NOTIFY worker** — PostgreSQL realtime event loop. **Exactly 1
   process** (PostgreSQL `LISTEN` does not allow multiple listeners cleanly).

```bash
sudo cp /var/www/rcerp/supervisor/rcerp-queue-worker.conf /etc/supervisor/conf.d/
sudo cp /var/www/rcerp/supervisor/rcerp-listen-notify.conf /etc/supervisor/conf.d/

# IMPORTANT: edit both .conf files to set the correct path (/var/www/rcerp/laravel)
#           and the correct www-data user.
sudo nano /etc/supervisor/conf.d/rcerp-queue-worker.conf
sudo nano /etc/supervisor/conf.d/rcerp-listen-notify.conf

sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start rcerp-queue-worker:*
sudo supervisorctl start rcerp-listen-notify

# Verify
sudo supervisorctl status
```

Expected output:
```
rcerp-listen-notify   RUNNING   pid 12345, uptime 0:01:23
rcerp-queue-worker:0  RUNNING   pid 12346, uptime 0:01:23
rcerp-queue-worker:1  RUNNING   pid 12347, uptime 0:01:23
```

---

## 12. Final Optimization Commands

```bash
cd /var/www/rcerp/laravel

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Reload PHP-FPM to pick up the opcache
sudo systemctl reload php8.3-fpm
```

> When you deploy new code, re-run these cache commands and reload PHP-FPM.

---

## 13. Go-Live Checklist

- [ ] `.env` has production values (APP_DEBUG=false, APP_URL=https://...)
- [ ] `php artisan key:generate` has been run
- [ ] `php artisan migrate --force` completed with no errors
- [ ] `php artisan db:seed --force` completed
- [ ] `storage/` and `bootstrap/cache/` owned by `www-data`, mode 775
- [ ] Nginx config in place, `nginx -t` passes
- [ ] HTTPS certificate installed (certbot)
- [ ] Cron entry installed for `www-data`
- [ ] Both supervisor workers RUNNING
- [ ] `php artisan config:cache && route:cache && view:cache` run
- [ ] Visit `https://remotecenter.com.bd/up` → returns 200 OK
- [ ] Login works, a test invoice can be created
- [ ] Queue jobs process: `php artisan queue:monitor redis:default`
- [ ] Scheduler runs: `php artisan schedule:list`
- [ ] Backups configured (see §14)

---

## 14. Backups

```bash
# Daily PostgreSQL backup (add to root crontab)
sudo crontab -e
# Add:
0 1 * * * pg_dump -U rcerp_app -Fc rcerp > /var/backups/rcerp_$(date +\%Y\%m\%d).dump
# Retain 14 days:
0 2 * * * find /var/backups -name "rcerp_*.dump" -mtime +14 -delete
```

Also back up:
- `laravel/.env` (store securely offline — contains secrets)
- `laravel/storage/app/` (user uploads)
- `legacy/public/uploads/` (if using the legacy app)

---

## 15. Routine Deploy

After the first provisioning, future code deploys are:

```bash
cd /var/www/rcerp
git pull

cd laravel
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart   # workers pick up new code
sudo systemctl reload php8.3-fpm
```

---

## Troubleshooting

| Symptom | Check |
|---|---|
| 500 error on homepage | `sudo tail -f /var/log/nginx/remotecenter_error.log` and `laravel/storage/logs/laravel.log` |
| Queue not processing | `sudo supervisorctl status`, `php artisan queue:failed` |
| Scheduler not running | `sudo crontab -l -u www-data`, `php artisan schedule:list` |
| Session lost | Redis running? `redis-cli ping` → PONG |
| DB connection refused | `sudo systemctl status postgresql`, check `.env` DB_* values |
| CSS missing | `laravel/public/assets/css/rc-erp.css` and `rc-erp-ds.css` exist? Rebuild with `npm run build:css` |
| New page 404 right after `git pull` (views updated fine) | Route cache predates the new route: run §15's `php artisan route:cache && php artisan view:cache && sudo systemctl reload php8.3-fpm` |
