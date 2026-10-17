# Module system

## Concepts

| Concept | Example | Where defined |
|---|---|---|
| **Module** — a major capability | `bookings`, `ticketing` | `app/Modules/<Name>/<Name>Module.php` |
| **Feature flag** — a small option inside a module | `public_booking`, `early_checkin` | `ModuleDefinition::features()` |
| **Permission** — an action a user may perform | `booking.create` | `ModuleDefinition::permissions()` |

Modules are listed **once**, in `backend/app/Config/Indawo.php` (`$modules`). Everything else is derived from the manifests.

## When is a module enabled for a tenant?

`ModuleService::isEnabled($key, $tenantId)` is true only when **all** hold:

1. The module exists, is not `planned`, and is not globally disabled by a super admin.
2. It is **core**, or it is **entitled** (in the tenant's current plan, or granted by a super admin as a `plan_override`) **and** switched on in `tenant_modules`.
3. All of its dependencies are enabled (checked recursively).

Disabling a module therefore instantly removes its routes (403 `MODULE_DISABLED`), its permissions, its navigation, its settings sections, its dashboard cards and its feature flags. Data is never deleted.

## Dependency rules

* **Enabling** a module whose dependencies are off → `409 MODULE_DEPENDENCIES_MISSING` (with `missing_dependencies`). Pass `with_dependencies: true` to enable them together (each must be in the plan).
* **Disabling** a module that enabled modules depend on → `409 MODULE_HAS_DEPENDENTS` (with `active_dependents`). Pass `cascade: true` to disable dependents too.
* **Plans** must contain every non-core dependency of the modules they offer (validated on save).
* **Plan downgrade** → modules no longer entitled are switched off (`reconcileWithPlan`).
* The registry rejects unknown dependencies and cycles at boot.

## Module catalog and dependencies

| Key | Name | Core | Depends on | Status |
|---|---|---|---|---|
| `core` | Core | ✓ | — | available |
| `organisations` | Organisation | ✓ | core | available |
| `branches` | Branches | ✓ | organisations | available |
| `users` | Users & Roles | ✓ | core | available |
| `customers` | Customers & CRM | | core | available |
| `resources` | Resources | | branches | available |
| `bookings` | Bookings | | resources, customers | available (internal + public core workflow) |
| `accommodation` | Accommodation | | resources, bookings, customers, branches | available (night stays and room inventory) |
| `housekeeping` | Housekeeping | | accommodation | available (room readiness and cleaning operations) |
| `finance` | Finance | | customers | available (quotations, invoices, deposits, credit notes) |
| `payments` | Payments | | finance | available (providers, proof review, receipts, refunds) |
| `events` | Events | | customers | available (programme, speakers, attendees) |
| `ticketing` | Ticketing | | events, customers, payments | available (ticket types, orders, signed QR, scanning) |
| `catering` | Catering | | bookings | available (menus, packages, orders, kitchen schedule) |
| `operations` | Operations | | users | available (teams, tasks, checklists, templates) |
| `documents` | Documents | | customers | available (private storage, protected downloads) |
| `notifications` | Notifications | | core | available (in-app + email; SMS/push/WhatsApp provider slots) |
| `reporting` | Reporting | | core | available (module-aware reports, CSV/PDF) |
| `marketplace` | Marketplace | | bookings | available (discovery, events, promotions, adverts, commissions) |
| `portal` | Customer portal | ✓ | — | available (passwordless customer self-service) |

`planned` modules are catalogued (plans can include them; permissions and navigation are declared) but cannot be enabled until their phase ships — then remove their planned status override.

## Feature flags

| Key | Module | Default |
|---|---|---|
| `api_access` | core | off |
| `custom_branding` | organisations | on |
| `public_booking`, `guest_checkout` | bookings | on |
| `recurring_bookings` | bookings | off |
| `early_checkin`, `late_checkout` | accommodation | off |
| `ticket_refunds` | ticketing | on |
| `automatic_invoices` | finance | off |
| `online_payments` | payments | on (customers may pay from the portal) |
| `email_notifications` | notifications | on |

Resolution: owning module disabled → **off**; else tenant override → plan setting → default.

## Adding a new module (checklist)

1. `app/Modules/Foo/FooModule.php` extending `ModuleDefinition`:
   * `key()`, `name()`, `description()`, `dependencies()`
   * `permissions()` — e.g. `'foo.view' => 'View foo'`
   * `features()`, `navigation()`, `settingsSections()`, `defaultConfiguration()`
   * `routes(RouteCollection $routes)` — relative to `/api/v1`; add `permission:` filters per route. **Do not** add `auth`/`module` filters; the registry does.
   * optional `publicRoutes()` (`/api/v1/public/...`), `portalRoutes()` (`/api/v1/portal/...`, customer session), `dashboardCards()`, `usageCounters()`, `extensions()`
2. Add the class to `Config\Indawo::$modules`.
3. Models extend `TenantScopedModel` (tenant-owned) — never query tenant tables with raw builders.
4. Migrations in `app/Modules/Foo/Database/Migrations` using `App\Core\Database\Migration` helpers (UUID, `tenant_id`, indexes, FKs).
5. Services hold the logic; controllers extend `ApiController` and stay thin.
6. Frontend: `src/app/foo/` with `foo.routes.ts` guarded by `moduleGuard('foo')` + `permissionGuard(...)`; navigation appears automatically from the manifest.
7. Tests: tenant isolation for the new tables, permission checks, module-disabled rejection.
8. Deploy: `php spark migrate --all && php spark indawo:sync`.

## Extension points and domain events

Modules never call each other's internals for optional behaviour; they contribute implementations or react to events, and every hook is a no-op when the other module is disabled.

| Extension point | Contract | Contributed by |
|---|---|---|
| `resources.occupancy` | `OccupancyProvider` | Bookings |
| `accommodation.room_readiness` | readiness provider | Housekeeping |
| `finance.booking_lines` | `App\Core\Contracts\BookingLineProvider` | Accommodation (stay extras), Catering (confirmed orders) |
| `payments.providers` | `PaymentProviderInterface` | future gateways (M-Pesa, EcoCash, Stripe…) |
| `notifications.channels` | `NotificationChannel` | future SMS / push / WhatsApp gateways |

| Event | Raised by | Consumers |
|---|---|---|
| `booking.statusChanged` | BookingService (every transition) | Accommodation (stay sync), Finance (auto invoice), Operations (task templates), Marketplace (commissions), Notifications |
| `invoice.settlementChanged` | Finance after a payment/refund | Ticketing (issue tickets), Notifications |
| `quotation.sent/accepted/rejected`, `invoice.issued/overdue` | Finance | Notifications |
| `payment.completed/rejected/proofUploaded/refunded`, `receipt.issued` | Payments | Notifications |
| `ticket.issued`, `ticket.orderClosed` | Ticketing | Marketplace (commissions), Notifications |
| `event.statusChanged` | Events | Operations (templates) |
| `accommodation.roomCheckedOut` | Accommodation | Housekeeping |
| `housekeeping.taskAssigned`, `operations.taskAssigned` | Housekeeping, Operations | Notifications |

## Business modules at a glance

* **Finance** — quotations (`draft → sent → viewed → accepted/rejected/expired → converted`, immutable version snapshot per send), invoices (status derived only from settlement totals), credit notes, deposits (none/resource/fixed/percentage/full), PDFs. Invoices are generated from booking pricing snapshots plus module-contributed lines; an accepted quotation takes precedence.
* **Payments** — providers implement `initiatePayment/verifyPayment/getPaymentStatus/refundPayment`; Cash, Bank transfer and Manual ship. Customer proofs are reviewed by staff; only completed payments allocate (capped at balance). Refunds reverse allocations.
* **Events / Ticketing** — events link to (not replace) bookings; ticket inventory uses a conditional atomic increment; QR payload `IDW1.<random code>.<HMAC>`; check-in is a single conditional UPDATE.
* **Catering** — fixed/per-person/per-serving/per-day/custom pricing from packages; confirmed orders appear on the kitchen schedule and in the booking's invoice.
* **Operations** — tasks with checklists; templates generate a booking's or event's tasks once (idempotent generation keys).
* **Documents** — private files under `writable/uploads/tenants/<id>/documents`, random names, MIME/extension/content checks, downloads only via authorised endpoints; customer visibility opt-in.
* **Notifications** — templates with escaped `{{variables}}`, in-app inbox, queued outbound messages (communication history) flushed after the response and by cron.
* **Reporting** — bookings, accommodation (occupancy, ADR, RevPAR, ALOS), finance, events, ticketing, catering and housekeeping; CSV and PDF.
* **Marketplace** — stays/venues/events search, signed referral tokens set `source = marketplace`, commission ledger driven by booking lifecycle, paid promotions and adverts with impression/click tracking.
* **Customer portal** — emailed single-use login links (full access) or record-scoped links from public flows (one booking/order only).
