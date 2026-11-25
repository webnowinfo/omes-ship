<div align="center">

# OpenMES

### Open-Source Manufacturing Execution System

*Flexible, tablet-ready MES for small manufacturers*

🌐 [getopenmes.com](https://getopenmes.com) · 📖 [Documentation](https://getopenmes.com/documentation/)

[![License: AGPL-3.0](https://img.shields.io/badge/License-AGPL--3.0-blue.svg)](https://www.gnu.org/licenses/agpl-3.0)
[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-14+-336791?logo=postgresql&logoColor=white)](https://www.postgresql.org)

</div>

---

This guide installs OpenMES on a regular server or workstation: PHP, a web
server and PostgreSQL, without Docker. It works on Linux, macOS and Windows.

## Requirements

| Software | Version | Notes |
|---|---|---|
| **PHP** | **8.3 or 8.4** | 8.2 is too old for the locked dependencies; 8.5 is not supported yet. On Windows use the **NTS x64** build. |
| **Composer** | 2.x | Installs Laravel 12 and the other PHP packages. |
| **Node.js** | **20.19+** or **22.12+** | Needed to build the frontend (Vite 7). Node 20.0–20.18 and 21.x will not work. 22 LTS recommended. |
| **PostgreSQL** | **14+** (17 recommended) | **MySQL, MariaDB and SQLite are not supported**, even though the setup wizard lists them — parts of the app use PostgreSQL-only SQL. |
| **Web server** | Nginx or Apache | Must be able to proxy WebSockets (see [step 5](#5-configure-the-web-server)). |
| **Git** | any | Optional, for cloning and updating. |

### PHP extensions

Enable these in `php.ini`:

- `pdo_pgsql`, `pgsql` — database
- `gd` (with JPEG, FreeType and WebP support) — images, labels, PDFs
- `zip` — Excel import/export, module uploads
- `mbstring`, `sockets`
- Laravel's standard set, usually on by default: `ctype`, `curl`, `dom`,
  `fileinfo`, `openssl`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`

Check with `php -m`. On Windows, uncomment the matching `extension=` lines in
`php.ini` (for example `extension=pdo_pgsql`).

`pcntl` is optional and Linux/macOS only — without it, queue job timeouts are
not enforced, which is fine for most installations.

---

## Installation

### 1. Get the code

```bash
git clone https://github.com/Mes-Open/OpenMes.git openmes
cd openmes
```

The Laravel application lives in `backend/`. `packages/ui` is a shared UI
library the frontend build links to — keep the repository together; do not copy
`backend/` out on its own.

### 2. Create the database

Connect to PostgreSQL as a superuser (`sudo -u postgres psql` on Linux,
`psql -U postgres` on Windows/macOS) and run:

```sql
CREATE USER openmes WITH PASSWORD 'choose-a-strong-password';
CREATE DATABASE openmes OWNER openmes;
```

### 3. Install dependencies and build the frontend

```bash
cd backend
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

For a development setup, use plain `composer install` (includes test tools) and
`npm run dev` for hot reload instead of `npm run build`.

### 4. Prepare `.env`

```bash
cp .env.example .env        # Windows: copy .env.example .env
```

Edit `backend/.env` and change the Reverb host — the default points at a Docker
container name:

```dotenv
REVERB_HOST=127.0.0.1
```

Leave the rest for now. The setup wizard fills in the app URL, the encryption
key and the database settings.

> If you change `REVERB_APP_KEY`, also set `VITE_REVERB_APP_KEY` to the same
> value and run `npm run build` again — the browser bundle has the key built in.

Make sure the web server user can write to `backend/storage`,
`backend/bootstrap/cache` and `backend/.env` (Linux example:
`sudo chown -R www-data:www-data storage bootstrap/cache .env`).

### 5. Configure the web server

Point the document root at **`backend/public`** and proxy **`/app/`** to Reverb
on port 8080. The browser opens its live-update WebSocket on the same host and
port as the site, so without this proxy the app works but screens do not update
live.

**Nginx** (with PHP-FPM):

```nginx
server {
    listen 80;
    server_name openmes.example.com;
    root /var/www/openmes/backend/public;
    index index.php;
    client_max_body_size 64M;

    # Live updates (Laravel Reverb WebSocket)
    location /app/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_set_header Host $host;
        proxy_read_timeout 120s;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;   # or 127.0.0.1:9000
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

**Apache** (enable `mod_rewrite`, `mod_proxy`, `mod_proxy_http` and
`mod_proxy_wstunnel`). `backend/public/.htaccess` already handles URL rewriting:

```apache
<VirtualHost *:80>
    ServerName openmes.example.com
    DocumentRoot "/var/www/openmes/backend/public"

    <Directory "/var/www/openmes/backend/public">
        AllowOverride All
        Require all granted
    </Directory>

    # Live updates (Laravel Reverb WebSocket)
    ProxyPass        /app/ ws://127.0.0.1:8080/app/
    ProxyPassReverse /app/ ws://127.0.0.1:8080/app/
</VirtualHost>
```

For a quick local try without a web server, `php artisan serve` (from
`backend/`) also works, but it handles one request at a time and live updates
will not work because nothing proxies `/app/`.

### 6. Start Reverb

Reverb pushes live updates to the browser. From `backend/`:

```bash
php artisan reverb:start --host=127.0.0.1 --port=8080
```

Keep it running (see [Background processes](#background-processes)).

#### Running Reverb on a local development machine

Local stacks often already use port 8080 for something else (on Windows, Laragon's
default site does), so run Reverb on **8090** instead. Three places must agree on
that port:

1. **`backend/.env`**: Laravel publishes updates to this address:

   ```dotenv
   REVERB_HOST=127.0.0.1
   REVERB_PORT=8090
   REVERB_SERVER_HOST=127.0.0.1
   REVERB_SERVER_PORT=8090
   REVERB_SCHEME=http
   ```

   Then run `php artisan config:clear`.

2. **Web server**: proxy `/app/` to `http://127.0.0.1:8090` instead of 8080 (see
   step 5). The browser still connects to the site's own host and port; only the
   proxy target changes.

3. **Start Reverb** in a terminal from `backend/` and leave the window open:

   ```bash
   php artisan reverb:start --host=127.0.0.1 --port=8090 --debug
   ```

   `--debug` prints every connection and message, which is useful while
   developing. Leave it off for normal use. Stop Reverb with `Ctrl+C`.

On Windows, if `php` is not on the `PATH`, call it by its full path, e.g.
`C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe artisan reverb:start --host=127.0.0.1 --port=8090`.

Check that it is up:

```bash
# Linux/macOS
curl -s -o /dev/null -w "%{http_code}\n" http://127.0.0.1:8090    # any response, e.g. 404, means it is listening
# Windows PowerShell
Test-NetConnection 127.0.0.1 -Port 8090                            # TcpTestSucceeded : True
```

If Reverb is not running, the app still works but screens do not update live, and
`storage/logs/laravel.log` fills with `Pusher error: cURL error 7: Failed to
connect to 127.0.0.1 port 8090`.

### 7. Run the setup wizard

Open the site in a browser (e.g. `http://openmes.example.com`). The setup wizard
starts automatically and walks you through:

1. **Environment** — application name, URL and timezone; generates the
   encryption key.
2. **Database** — choose **PostgreSQL** and enter the database, user and
   password from step 2. The wizard runs the migrations and seeds the default
   data.
3. **Administrator** — create the first admin account.

When it finishes, log in with the admin account. The wizard locks itself once
installation is complete.

---

## Background processes

Besides the web server, keep these running, from `backend/`:

| Command | Required | Purpose |
|---|---|---|
| `php artisan reverb:start --host=127.0.0.1 --port=8080` | Yes | Live updates in the browser |
| `php artisan schedule:run` every minute | Yes | OEE calculation, maintenance events, quality triggers, cleanup jobs |
| `php artisan queue:work --sleep=1 --tries=5 --timeout=120` | Only if `QUEUE_CONNECTION` is not `sync` | Background jobs |
| `php artisan mqtt:listen` | Optional | Machine data over MQTT |
| `php artisan modbus:poll` | Optional | Machine data over Modbus TCP |

**Scheduler** — add a cron entry (Linux/macOS):

```cron
* * * * * cd /var/www/openmes/backend && php artisan schedule:run >> /dev/null 2>&1
```

On Windows, create a Task Scheduler task that runs
`php artisan schedule:run` in the `backend` folder every minute, or keep
`php artisan schedule:work` running in a terminal.

**Queue** — `.env.example` uses `QUEUE_CONNECTION=sync`, which runs jobs inside
the web request and needs no worker. For production, `QUEUE_CONNECTION=database`
with a `queue:work` process is recommended.

**Keeping processes alive** — on Linux use systemd or Supervisor. A Supervisor
example for Reverb:

```ini
[program:openmes-reverb]
command=php artisan reverb:start --host=127.0.0.1 --port=8080
directory=/var/www/openmes/backend
user=www-data
autostart=true
autorestart=true
```

Use the same pattern for `queue:work`, `mqtt:listen` and `modbus:poll` if you
need them.

---

## Updating

```bash
git pull
cd backend
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear
```

Then restart Reverb and any queue workers so they load the new code.

---

## Troubleshooting

| Symptom | Fix |
|---|---|
| `could not find driver` | `pdo_pgsql` is not enabled. Enable it in `php.ini` and restart PHP-FPM or the web server. |
| `npm run build` fails with an engine or syntax error | Node.js is too old. Use 20.19+ or 22.12+ (`node -v`). |
| `composer install` says your PHP version does not satisfy a requirement | Use PHP 8.3 or 8.4 (`php -v`). The CLI and the web server may use different PHP builds — check both. |
| SQL errors mentioning `ilike` or `::text` | The app is connected to MySQL/MariaDB. Use PostgreSQL. |
| Pages work but nothing updates live | Reverb is not running, `REVERB_HOST` is not `127.0.0.1`, or the web server does not proxy `/app/` to Reverb's port (8080, or 8090 locally; see [Running Reverb on a local development machine](#running-reverb-on-a-local-development-machine)). Check the browser console for WebSocket errors. Run `php artisan config:clear` after editing `.env`. |
| HTTP 500 right after install, or "Permission denied" in logs | The web server cannot write to `backend/storage` or `backend/bootstrap/cache`. |
| Scheduled data (e.g. OEE) never appears | The scheduler is not running — see [Background processes](#background-processes). |
| "ADMIN_USERNAME, ADMIN_EMAIL, or ADMIN_PASSWORD is not configured" when resetting or replacing the example company | Both wipe the database and re-create the admin account from these three `.env` values. Set them in `backend/.env` (see `.env.example`), run `php artisan config:clear`, and log in with them afterwards. |

Logs are in `backend/storage/logs/`.

---

## Offline operation

This build runs on a local network with **no internet access**:

- **Fonts and frontend assets** are bundled at build time (`npm run build`); pages
  load nothing from external hosts.
- **API docs** (`/docs/api`) use a local copy of Stoplight Elements in
  `backend/public/vendor/stoplight-elements/`.
- **Usage reporting is off.** `OPENMES_TELEMETRY=false` (set in `.env.example`)
  stops it before any request is attempted, and the installer and Settings toggles
  are hidden. Details: [docs/telemetry.md](docs/telemetry.md).
- **Online self-update is off.** `OPENMES_UPDATES_ENABLED=false` (the default in
  `config/version.php`). Upgrading means deploying a new build of this repository
  and running `php artisan migrate --force`.
- **Webhooks and ERP calls** go only to URLs you configure. Receivers on the local
  network must be allowed on the **Webhooks** page.

Internet access is only needed on the machine that **builds** the application
(`composer install`, `npm ci`, `npm run build`). To install on an offline server,
build on a connected machine and copy the result, including `backend/vendor`,
`backend/node_modules` (only needed to rebuild) and `backend/public/build`.

---

## License

OpenMES core is licensed under the **GNU Affero General Public License v3.0** —
see [LICENSE](LICENSE). Modules in `modules/` are licensed under the Academic Free
License 3.0 — see [LICENSE-AFL-3.0.txt](LICENSE-AFL-3.0.txt). See
[LICENSING.md](LICENSING.md) for the full licensing model.
