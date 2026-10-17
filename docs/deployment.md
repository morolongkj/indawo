# Deployment (Hostinger / shared hosting / VPS)

No Docker or Kubernetes required. You need PHP 8.2+ (extensions: `intl`, `mbstring`, `json`, `mysqlnd`/`mysqli`, `openssl`, `curl`), MySQL 8, and Apache/LiteSpeed with `mod_rewrite`.

Recommended layout: `app.example.com` → Angular build, `api.example.com` → `backend/public`.
(Single-domain alternative: serve the SPA at `/` and point `/api` to `backend/public`; then `environment.prod.ts` `apiUrl: '/api/v1'` works unchanged.)

## Backend

1. Upload `backend/` **outside** `public_html` (e.g. `~/indawo/backend`) and point the API (sub)domain's document root at `backend/public`.
   On Hostinger without document-root control: copy `backend/public/*` into `public_html/api/` and edit `index.php` → `require FCPATH . '../../indawo/backend/app/Config/Paths.php';`.
2. `composer install --no-dev --optimize-autoloader` (locally if the host has no Composer, then upload `vendor/`).
3. Copy `.env.example` → `.env` and set:
   * `CI_ENVIRONMENT = production`, `app.baseURL`
   * `database.default.*` (MySQL)
   * `indawo.jwtSecret` — `php -r 'echo bin2hex(random_bytes(32));'`
   * `indawo.corsAllowedOrigins` — your frontend URL(s), comma separated
4. Make `writable/` and `public/uploads/` writable by PHP.
5. Database:
   ```bash
   php spark migrate --all
   php spark db:seed PlatformSeeder      # registry + starting plans (no admin in production)
   php spark indawo:sync                 # re-run on every deploy
   php spark indawo:admin "Your Name" you@example.com   # create the first super admin
   ```
6. Cron (hPanel → Advanced → Cron Jobs), daily:
   ```
   0 1 * * * /usr/bin/php /home/USER/indawo/backend/spark indawo:subscriptions
   ```
   (expires trials → past_due, marks unpaid renewals past_due, suspends past_due after the grace period).

   Also schedule:
   ```
   */15 * * * * /usr/bin/php /home/USER/indawo/backend/spark indawo:jobs           # overdue invoices, expired quotations, lapsed booking holds, unpaid ticket reservations, reminders, advert/promotion schedules
   * * * * *    /usr/bin/php /home/USER/indawo/backend/spark indawo:notifications  # deliver queued email/SMS with retry
   ```

### Environment (`backend/.env`)

| Key | Purpose |
|---|---|
| `CI_ENVIRONMENT = production` | Hides error details from API responses (logged server-side). |
| `indawo.jwtSecret` | ≥ 32 random characters. Required. |
| `indawo.signingSecret` | ≥ 32 random characters for ticket QR and marketplace referral signatures (recommended; otherwise derived from the JWT secret). |
| `indawo.frontendUrl` | Public SPA URL used in emailed portal links, e.g. `https://app.indawo.co.ls`. |
| `indawo.corsAllowedOrigins` | Comma-separated SPA origins. |
| `database.default.*` | MySQL 8 (InnoDB, utf8mb4). |
| `email.fromEmail`, `email.fromName`, `email.protocol = smtp`, `email.SMTPHost/User/Pass/Port/Crypto` | Outbound email. Without `fromEmail` messages are logged, not sent. |

### Files and permissions

* `writable/` must be writable by PHP and **never** web-served: it holds logs, cache, sessions and private uploads (documents, payment proofs, housekeeping evidence).
* Only `public/` is the document root for the API.
* Back up the database and `writable/uploads/` together.

## Frontend

1. Set `apiUrl` in `frontend/src/environments/environment.prod.ts` (e.g. `https://api.example.com/api/v1`).
2. `npm ci && npx ng build` → upload `frontend/dist/frontend/browser/*` to the app's document root. The included `.htaccess` rewrites client routes to `index.html`.

## Every deploy

```bash
cd backend && composer install --no-dev -o
php spark migrate --all
php spark indawo:sync
php spark cache:clear
```

## Local development

```bash
# backend (SQLite by default — see .env)
cd backend && composer install
php spark migrate --all && php spark db:seed DatabaseSeeder
php spark serve                      # http://localhost:8080

# frontend
cd frontend && npm install && npx ng serve   # http://localhost:4200

# tests
cd backend && composer test                     # SQLite suite (mysql group excluded)
cd frontend && npx ng test --watch=false && npx ng build

# real-MySQL concurrency suite (uses a separate, disposable database; it is wiped)
cd backend && env INDAWO_MYSQL_TESTS=1 'database.tests.DBDriver=MySQLi' 'database.tests.hostname=127.0.0.1' \
  'database.tests.database=indawo_test' 'database.tests.username=root' 'database.tests.password=…' \
  'database.tests.charset=utf8mb4' 'database.tests.DBCollat=utf8mb4_unicode_ci' composer test:mysql
```

Demo data: `php spark db:seed DatabaseSeeder` (or `DemoBusinessSeeder` on an existing demo) creates *Indawo Demo Lodge & Conference Centre* (admin `admin@demolodge.test`) with the Leadership Conference 2026 scenario, and the venue-only *Maseru Civic Hall* (`admin@civichall.test`). Seeders are idempotent and additive.

To develop against MySQL instead, switch the `database.default.*` block in `backend/.env`.
