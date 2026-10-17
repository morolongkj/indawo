# Architecture

Indawo is a **modular monolith**: one deployable backend (CodeIgniter 4) and one SPA (Angular), with modules that are independently structured and talk to each other only through kernel services.

```
indawo/
├── backend/            CodeIgniter 4 REST API (PHP 8.2+)
│   ├── app/Core/       Kernel: tenancy, module system, auth, subscriptions, audit, HTTP plumbing
│   ├── app/Modules/    One folder per module (manifest, controllers, services, models, migrations)
│   ├── app/Auth/       Sign-in, tokens, session profile
│   ├── app/Platform/   SaaS super-admin API
│   ├── app/Models/     Kernel models (tenants, plans, registry, audit …)
│   └── tests/          PHPUnit (unit + feature)
├── frontend/           Angular 22 (standalone components, signals, Bootstrap 5)
└── docs/
```

## Request pipeline (tenant API)

```
HTTP → cors → throttle:api → [route filters] → controller → service → TenantScopedModel → DB
                               auth          (JWT → TenantContext: tenant, user, branches)
                               tenant        (organisation status / trial gate)
                               module:<key>  (RequireTenantModule — added automatically per module)
                               permission:x  (declared per route)
```

* **`TenantContext`** (request-scoped service) holds the tenant, the user and the branches they may access. It is set once by the `auth` filter.
* **`TenantScopedModel`** is the base for every tenant-owned table. It injects `WHERE tenant_id = ?` into every select/count/update/delete, stamps `tenant_id` on insert, rejects foreign `tenant_id`s, makes `tenant_id` immutable, and **throws when there is no tenant context** (fail closed). Optional branch scoping (`$branchColumn`) limits rows to the user's branches. The only escape hatch is the explicit `forTenant($id)`, used by platform/system code.
* **Controllers are thin**: validate input (`Validator` → 422), call a service, return the envelope. Services throw typed `ApiException`s; `ApiController::_remap`, the filters and the global `ApiExceptionHandler` all render them through `ApiErrorResponse`.

## Kernel services (`Config\Services`)

| Service | Responsibility |
|---|---|
| `tenantContext` | Who is calling, for which tenant and branches |
| `moduleRegistry` | Loads module manifests from `Config\Indawo::$modules`; dependency graph; registers routes; syncs catalog to DB |
| `moduleService` | Single authority on "is module X enabled for tenant T" (plan entitlement + tenant switch + dependencies + global kill switch) |
| `permissionService` | Permission-key checks (wildcards `*`, `booking.*`), delegation (anti-escalation) |
| `featureService` | Feature flags, resolved: module off → tenant override → plan → default |
| `subscriptionService` | Plans, entitlements, limits/usage, plan changes |
| `audit` | Append-only audit trail with secret masking |
| `jwt`, `tokenService`, `authService`, `sessionService` | Authentication and the `/auth/me` session profile |

## Modules

Every module ships a `ModuleDefinition` (manifest) that declares identity, dependencies, permissions, features, navigation, settings sections, default configuration, routes, dashboard cards and usage counters. See [modules.md](modules.md).

The registry wraps each module's routes with `auth`, `tenant` and `module:<key>`, so a module cannot forget its own activation check and module checks are never scattered through controllers.

## Cross-module integration

* **Extension points** (`ModuleService::extensions()`): enabled modules contribute implementations, e.g. Accommodation and Catering add their charges to a booking's quotation/invoice through `finance.booking_lines`; payment gateways plug into `payments.providers`.
* **Domain events** (`CodeIgniter\Events`): `booking.statusChanged` is raised from the single history choke point of `BookingService`; Finance, Accommodation, Operations, Marketplace and Notifications subscribe. Every listener checks that its own module is enabled for the tenant, so disabling a module never breaks another.
* **One booking, many facets**: Bookings own the commercial reservation; Accommodation stays, Catering orders, Events, Quotations, Invoices and Operations tasks reference `booking_id`. A stay can attach to an existing booking (`BookingService::appendItems`) so a conference keeps one primary booking.
* **Transactions** go through `App\Core\Support\Transaction` (nested calls join; the outermost retries InnoDB deadlocks). Money is computed in integer cents.
* **Customer portal**: `customer` JWTs (`CustomerAuthFilter` → `TenantContext::setCustomer`) and `PortalScope` restrict every portal query to the customer and, for record links, to one booking/order.
* **Notifications** are written to an outbound queue inside the business transaction and delivered after the response / by `indawo:notifications`, so a rolled-back action never sends mail.
* **Documents/PDFs**: dompdf renders branded PDFs from `app/Views/pdf/*` with remote resources disabled; private files stream through authorised endpoints only.

## Frontend

* `core/` — `ApiService` (envelope unwrapping, `ApiError`), `AuthService` (login, rotating refresh, restore on boot), `SessionService` (signals for modules/permissions/features/navigation), `ModuleService.isEnabled()`, `PermissionService.can()`, `FeatureService`, guards (`tenantAuthGuard`, `platformAuthGuard`, `moduleGuard`, `permissionGuard`), the auth interceptor and layouts.
* `shared/` — page header, empty/loading states, pagination, drawer, confirm dialog, toasts, `*appCan` and `*appIfModule` directives.
* Feature folders (`dashboard`, `branches`, `users`, `resources`, `customers`, `bookings`, `accommodation`, `housekeeping`, `finance`, `events` (incl. tickets and scanner), `catering` (incl. kitchen), `operations`, `documents`, `reports`, `portal`, `marketplace`, `public-booking` (incl. public event page), `settings`, `platform`, `auth`) own lazy routes. `/:slug/portal` is the customer portal and `/:slug/events/:eventSlug` the public event page. `/` and `/search` are the cross-tenant marketplace; the public booking storefront is tenant-resolved by organisation slug; authenticated features use module + permission guards.
* Marketplace aggregation deliberately traverses operational tenants through `TenantContext::runAs()`. A tenant is included only when its Marketplace module and explicit `marketplace_enabled` setting are both on; resource services still enforce active/public listing rules.
* Navigation and settings menus are **not hard-coded**: they come from the backend session profile, built from the manifests of enabled modules filtered by permission.

Frontend checks are a UX convenience; **the API independently enforces every rule**.

## Mobile readiness

The API is stateless (Bearer tokens, refresh tokens in the response body), JSON-only and paginated, so an Ionic/Capacitor app can reuse `core/` unchanged; `TokenStorageService` is the single place to swap in native secure storage.

## Why not microservices

Indawo targets standard shared/VPS hosting. A modular monolith gives module isolation (own folders, manifests, migrations, routes, tests; communication through kernel contracts) without distributed-systems cost. A module can later be extracted because its boundaries are already explicit.
