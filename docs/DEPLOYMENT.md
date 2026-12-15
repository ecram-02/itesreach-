# Deployment

## Server requirements

- PHP 8.5 CLI/FPM with: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zip`, `gd`,
  `intl`, `bcmath`, `redis` (optional; Predis is bundled).
- MySQL 8.0+.
- Redis 6+ (queue + cache).
- Node 20+ (build step only).
- Composer 2.
- A process supervisor (systemd or Supervisor) for the queue worker.
- Cron.

## 1. Prepare the application

```bash
git clone <repository> /var/www/ites-reach
cd /var/www/ites-reach
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `.env` and set at minimum:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://reach.stayvanta.com

DB_HOST=127.0.0.1
DB_DATABASE=ites_reach
DB_USERNAME=ites_reach
DB_PASSWORD=<strong-password>

QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_CLIENT=predis

ITES_ADMIN_NAME="ITES Administrator"
ITES_ADMIN_EMAIL=admin@ites.mw
ITES_ADMIN_PASSWORD=<strong-initial-password>
```

`APP_TIMEZONE` stays `UTC`. The business timezone (`Africa/Blantyre` by default) is an
application setting and controls reporting periods and sending windows.

## 2. Database

Create a dedicated database and user (never use root):

```sql
CREATE DATABASE ites_reach CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ites_reach'@'127.0.0.1' IDENTIFIED BY '<strong-password>';
GRANT ALL PRIVILEGES ON ites_reach.* TO 'ites_reach'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Run migrations and the seeder once:

```bash
php artisan migrate --force --seed
```

The seeder creates roles, permissions, default settings, the default repeat email rule
and the administrator. Remove `ITES_ADMIN_PASSWORD` from `.env` after
the first deploy if you do not want it retained on disk; the existing account is not
overwritten on reseed.

## 3. Build and permissions

```bash
npm ci
npm run build
php artisan storage:link
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache
```

## 4. Queue worker

Sending, repeat email dispatch and IMAP sync all require a worker. Without it, campaigns
remain "queued" and automation appears idle. Jobs are dispatched to explicit queues, so
the worker must consume `emails`, `follow-ups`, `mail-sync` and `default`. A worker
started with only `--queue=default` looks healthy but never sends campaign email.

Systemd unit `/etc/systemd/system/ites-reach-worker.service`:

```ini
[Unit]
Description=ITES Reach queue worker
After=network.target mysql.service redis.service

[Service]
User=www-data
Group=www-data
Restart=always
RestartSec=3
WorkingDirectory=/var/www/ites-reach
ExecStart=/usr/bin/php artisan queue:work redis \
    --queue=emails,follow-ups,mail-sync,default \
    --sleep=1 \
    --tries=3 \
    --timeout=120 \
    --max-time=3600

[Install]
WantedBy=multi-user.target
```

```bash
systemctl daemon-reload
systemctl enable --now ites-reach-worker
```

`--max-time=3600` lets the worker restart hourly so long-running processes do not leak
memory. Use more than one worker only after reviewing per-account rate limits; the
sending guard is database-backed and safe, but more workers increase throughput.

## 5. Scheduler

Add one cron entry for the deploy user:

```cron
* * * * * cd /var/www/ites-reach && php artisan schedule:run >> /dev/null 2>&1
```

The schedule runs:

| Time | Command |
| --- | --- |
| Every minute | `automation:dispatch-follow-ups` |
| Every five minutes | `automation:sync-mailboxes` |
| Every minute | `reports:run-scheduled` |

The commands self-check the Settings switches, so automation can be paused from the UI
without touching cron.

## 6. Web server

Point the document root at `/var/www/ites-reach/public`. Example nginx block:

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name reach.stayvanta.com;
    root /var/www/ites-reach/public;

    index index.php;
    client_max_body_size 10M;

    # Compress text assets before they leave the server.
    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_comp_level 6;
    gzip_types text/plain text/css text/xml text/javascript application/javascript application/json application/xml image/svg+xml;

    # Vite fingerprints these filenames, so they can be cached forever.
    location /build/ {
        try_files $uri =404;
        add_header Cache-Control "public, max-age=31536000, immutable";
        access_log off;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
```

Use TLS. Set `SESSION_SECURE_COOKIE=true` in production so session cookies are only
sent over HTTPS. After changing nginx, run `sudo nginx -t && sudo systemctl reload nginx`.

Without compression and long-lived cache headers, every visit re-downloads the CSS,
Livewire JavaScript and font files. The settings above cut the first load substantially
and make repeat visits reuse the hashed assets.

## 7. SOGo mail server and sender identities

After logging in as the administrator:

1. Open **Settings > Mail server** and enter the SOGo SMTP host/port/encryption,
   IMAP host/port/encryption and IMAP folder. Confirm the **Webmail address** points to
   the webmail colleagues use to create app passwords. Save. This is the only server
   setup a colleague needs.
2. Create the colleague’s login under **Users**. Then do one of the following:
   - **Administrator prepares the identity**: open **Sending accounts > New sending
     account**, choose the colleague under **Mailbox owner**, enter their mailbox
     email and app password, then save. The SMTP and IMAP addresses are filled in from
     **Settings > Mail server**, and the sender name comes from the colleague’s
     **Display name** under **Users** or **My profile**.
   - **Colleague connects their own mailbox**: the colleague opens **Sending accounts >
     Add my sender identity**, confirms the display name shown from their profile,
     follows the webmail app-password guide, enters their own email and mailbox/app
     password once, and saves. The mail server address is applied automatically.
3. Open **Settings > System email** and enter the system mailbox (for example
   `info@itesmw.com`), the sender name and its mailbox/app password. This mailbox sends
   invitations and password resets only. It is not added under Sending accounts and
   cannot be selected for campaigns.
4. Run **Test SMTP** and **Test IMAP** on every sending identity. Only enable and use an
   identity after both tests pass.
5. Invite a test colleague and request a password reset to confirm system-mail delivery
   from the system mailbox.
6. Send a campaign to an internal test address, confirm receipt and reply to it, then
   run **Sync now** and verify the reply appears under **Responses**.

> Each colleague must authenticate with their own mailbox. Using one person's mailbox
> password with another person's From address depends on SOGo sender-authorisation,
> does not deliver replies to the correct inbox and is not supported. Campaigns are
> always sent from the signed-in colleague's own mailbox.

> Live SOGo connectivity has not been verified in development. Do not launch a
> production campaign until the SMTP and IMAP tests pass with real credentials.

## 8. Post-deploy checks

```bash
php artisan about
php artisan about --only=cache
php artisan migrate:status
php artisan queue:monitor default --max=100
curl -I https://reach.stayvanta.com/login
```

The cache section should show `Config`, `Events`, `Routes` and `Views` as `CACHED`.

- Log in, confirm the dashboard loads without console errors.
- Confirm the sidebar shows only permitted modules for each role.
- Generate a daily report and download PDF + Excel.
- Confirm `storage/logs/laravel.log` has no errors after the first scheduled runs.
- Check that `automation:sync-mailboxes` runs without an IMAP error when no account is
  configured (it should simply skip).

## 9. Backups

Back up nightly:

```bash
mysqldump --single-transaction --routines ites_reach | gzip > /backups/ites_reach-$(date +%F).sql.gz
tar -czf /backups/ites-reach-storage-$(date +%F).tar.gz /var/www/ites-reach/storage/app
```

Retain at least 30 days. Encrypt backups at rest. The database contains contact PII;
treat backups as confidential.

## 10. Upgrades

```bash
cd /var/www/ites-reach
php artisan down --retry=60
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --force
npm ci && npm run build
php artisan optimize:clear
php artisan optimize
systemctl restart ites-reach-worker
php artisan up
```

`optimize:clear` removes every production cache so the new code is loaded. Always follow
it with `php artisan optimize` to rebuild the config, event, route and view caches;
running only `optimize:clear` leaves the application noticeably slower.

Never run `migrate:fresh` in production. The seeder is idempotent: it creates missing
roles, permissions, settings and the default rule, and re-syncs role
permissions without overwriting existing records. Re-run it after deploying changes to
`RoleCatalogue` or `PermissionCatalogue`. If a release changes queue job payloads, stop
the worker before deploying and restart it afterwards.
