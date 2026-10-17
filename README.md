# Indawo

Modular, multi-tenant SaaS for hospitality, venues, bookings, accommodation, events and facilities.
Organisations switch on only the capabilities they need; everything is tenant-isolated.

* **Backend** — CodeIgniter 4.7 / PHP 8.2+ REST API, MySQL 8 (`backend/`)
* **Frontend** — Angular 22, standalone components + signals, Bootstrap 5 (`frontend/`)
* **Docs** — [implementation status](docs/implementation-status.md) · [architecture](docs/architecture.md) · [modules](docs/modules.md) · [database](docs/database.md) · [API](docs/api.md) · [security](docs/security.md) · [deployment](docs/deployment.md)

## Status

| Phase | Scope | State |
|---|---|---|
| 1 Foundation | Auth (JWT + rotating refresh), multi-tenancy, super admin, organisations & branding, branches, users, roles & permissions, plans, module registry & activation, feature flags, audit log, base UI | ✅ done |
| 2 Resources | Generic catalog, types, amenities, images, pricing, closures, availability and calendar | ✅ management slice implemented |
| 3 Customers | Individual and organisation customer records | ✅ core CRUD implemented |
| 3 Bookings | Internal lifecycle plus branded public availability, pricing and booking requests | ✅ core booking slice implemented |
| Marketplace | Public home/search, accommodation-aware stay pricing, opt-in listings, promoted placement, adverts and tenant storefront links | ✅ discovery foundation implemented |
| 4 Accommodation | Room types/units, rate plans, nightly inventory, stays, allocation, check-in/out and public booking | ✅ core hospitality operations implemented |
| 4 Housekeeping | Room readiness, checkout cleaning tasks, checklists, inspections, issues and lost property | ✅ core room operations implemented |
| 5 Finance & Payments | Quotations (versioned), invoices, deposits, credit notes, offline payment providers, proof review, receipts, refunds | ✅ implemented |
| 6–7 Events & Ticketing | Programmes, attendees, ticket sales, signed QR tickets, mobile scanner | ✅ implemented |
| 8 Catering | Menus, meal packages, orders, dietary needs, kitchen schedule | ✅ implemented |
| 9 Operations, Documents, Notifications | Tasks and templates, private documents, in-app + email notifications | ✅ implemented |
| 10 Reporting | Module-aware reports with CSV/PDF | ✅ implemented |
| Portal & monetisation | Customer portal, marketplace events, commissions, promotions, advert billing/tracking, manual SaaS billing | ✅ implemented |

Remaining gaps and optional enhancements are listed in [docs/completion-report.md](docs/completion-report.md).

## Quick start (development)

```bash
cd backend
composer install
php spark migrate --all
php spark db:seed DatabaseSeeder
php spark serve                    # API on http://localhost:8080

cd ../frontend
npm install
npx ng serve                       # app on http://localhost:4200
```

Development uses SQLite (`backend/writable/indawo.sqlite`); switch to MySQL in `backend/.env`.

### Demo accounts

| Who | Where | Email | Password |
|---|---|---|---|
| Organisation admin (Indawo Demo Lodge & Conference Centre) | `/login` | `admin@demolodge.test` | `DemoLodge!2026` |
| Venue-only organisation (Maseru Civic Hall) | `/login` | `admin@civichall.test` | `DemoLodge!2026` |
| Customer portal (ABC Leadership Institute) | `/indawo-demo-lodge/portal` → request a link | customer email on the demo customer | — (emailed link; logged when SMTP is not configured) |
| Branch manager (Maseru Main only) | `/login` | `manager@demolodge.test` | `DemoLodge!2026` |
| Receptionist (Roma Lodge only) | `/login` | `reception@demolodge.test` | `DemoLodge!2026` |
| Housekeepers (Roma Lodge only) | `/login` | `alice@demolodge.test` / `lineo@demolodge.test` | `DemoLodge!2026` |
| Housekeeping supervisor (Roma Lodge only) | `/login` | `supervisor@demolodge.test` | `DemoLodge!2026` |
| Finance officer / Event manager | `/login` | `finance@…` / `events@demolodge.test` | `DemoLodge!2026` |
| Maluti Mountain Retreat admin | `/login` | `admin@malutiretreat.test` | `DemoBusiness!2026` |
| Semonkong Falls Lodge admin | `/login` | `admin@semonkongfalls.test` | `DemoBusiness!2026` |
| Thaba Bosiu Cultural Centre admin | `/login` | `admin@thababosiu.test` | `DemoBusiness!2026` |
| Leribe Business Hub admin | `/login` | `admin@leribehub.test` | `DemoBusiness!2026` |
| Super admin | `/platform/login` | `admin@indawo.test` | `IndawoAdmin!2026` |

(The super-admin seed account is never created in production — use `php spark indawo:admin`.)

## Tests

```bash
cd backend && vendor/bin/phpunit          # tenant isolation, modules, auth, resources, bookings, accommodation, housekeeping, marketplace
cd frontend && npx ng test --watch=false  # services, guards, interceptor, directives
```

## Useful commands

| Command | Purpose |
|---|---|
| `php spark indawo:sync` | Sync module manifests → `modules` / `permissions` / `features` (every deploy) |
| `php spark indawo:subscriptions` | Daily cron: expire trials, suspend after grace period |
| `php spark indawo:admin` | Create a super administrator |
