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
| `storage.driver` | `local` (default) or `s3`. See *Object storage* below. |
| `indawo.googleClientId` | Optional OAuth **web** client ID for "Sign in with Google" in the customer portal. In Google Cloud Console add the SPA origins (and verified custom domains) as *Authorised JavaScript origins*. Organisations can switch it off with the `customer_google_sign_in` feature. |
| `indawo.customDomainTarget` | Hostname organisations point their custom domain's CNAME at, e.g. `domains.indawo.co.ls`. Shown in the domain settings screen. |
| `indawo.platformDomains` | Comma-separated platform hostnames that can never be claimed as custom domains (the `frontendUrl` and CORS hosts are always included). |

### Files and permissions

* `writable/` must be writable by PHP and **never** web-served: it holds logs, cache, sessions and — with the `local` storage driver — private uploads (documents, payment proofs, housekeeping evidence).
* Only `public/` is the document root for the API.
* Back up the database and `writable/uploads/` together (or the object storage buckets when `storage.driver = s3`).

### Object storage (optional)

Private files can live in any S3-compatible bucket (AWS S3, Cloudflare R2, Backblaze B2, Wasabi, DigitalOcean Spaces, MinIO). No SDK is needed.

| Key | Purpose |
|---|---|
| `storage.driver = s3` | Turn object storage on. |
| `storage.s3Endpoint` | e.g. `https://<account>.r2.cloudflarestorage.com`; empty means AWS for `s3Region`. |
| `storage.s3Region` | e.g. `af-south-1`; `auto` for R2. |
| `storage.s3Bucket` | **Private** bucket for documents, payment proofs and housekeeping evidence. Never make it public. |
| `storage.s3Key`, `storage.s3Secret` | Access key with read/write/delete on the bucket(s). |
| `storage.s3PathStyle` | `true` (default) for MinIO and most non-AWS providers; `false` for AWS virtual-hosted URLs. |
| `storage.s3Prefix` | Optional key prefix, e.g. `production`. |
| `storage.s3ServerSideEncryption` | `true` to request AES256 encryption at rest. |
| `storage.s3PublicBucket`, `storage.publicUrl` | Optional: a publicly readable bucket and its CDN/website URL for logos, resource photos and adverts. Without both, public images stay in `public/uploads`. |
| `storage.localFallback` | `true` (default): files not yet in the bucket are still served from local disk. |

Database paths do not change. After switching, copy existing files once (safe to re-run; `--dry-run` lists them, `--delete-local` frees disk after each confirmed copy):

```bash
php spark indawo:storage-sync
```

### Custom domains

Organisations on a plan with the `custom_domains` feature add a domain under **Settings → Custom domains**. They prove ownership with a TXT record at `_indawo-verify.<domain>` and point a CNAME at `indawo.customDomainTarget`. The web server must accept those hosts and serve the SPA (and, with a same-origin `apiUrl`, the API) for them — for example a catch-all virtual host with on-demand TLS (Caddy, Cloudflare for SaaS, or a wildcard certificate). Verified domains are added to CORS automatically, emailed portal links use the primary domain, and opening the domain takes visitors straight to the organisation's page. List any platform hosts in `platformHosts` in `environment.prod.ts` to skip the domain lookup there.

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
