# API (v1)

Base URL: `/api/v1`. JSON in, JSON out. Authenticate with `Authorization: Bearer <access_token>`.

## Envelope

```json
{ "success": true, "message": "", "data": {}, "errors": [], "meta": { "pagination": { "page": 1, "per_page": 25, "total": 42, "last_page": 2 } } }
```

Errors add a machine-readable `code`:

| HTTP | `code` examples |
|---|---|
| 401 | `UNAUTHENTICATED`, `TOKEN_EXPIRED`, `TOKEN_INVALID`, `INVALID_CREDENTIALS`, `ACCOUNT_DISABLED`, `REFRESH_TOKEN_REUSED` |
| 402 | `TRIAL_EXPIRED` |
| 403 | `PERMISSION_DENIED`, `MODULE_DISABLED`, `TENANT_INACTIVE`, `PLAN_LIMIT_EXCEEDED`, `PRIVILEGE_ESCALATION` |
| 404 | `NOT_FOUND` (also for other tenants' records) |
| 409 | `MODULE_DEPENDENCIES_MISSING`, `MODULE_HAS_DEPENDENTS`, `MODULE_NOT_IN_PLAN`, `MODULE_IS_CORE`, `ROLE_LOCKED`, `LAST_ADMIN`, `PLAN_IN_USE` … |
| 422 | `VALIDATION_FAILED` (`errors` = field → message), `ORGANISATION_REQUIRED` |
| 429 | `TOO_MANY_REQUESTS` |

**Lists** accept `page`, `per_page` (≤100), `search`, `sort`, `direction` and endpoint-specific filters.

## Authentication

| Method | Path | Notes |
|---|---|---|
| POST | `/auth/login` | `{email, password, organisation?}` → token pair. Rate limited. |
| POST | `/auth/register` | Self-service signup → new organisation on default plan with trial |
| POST | `/auth/refresh` | `{refresh_token}` → new pair (rotation; reuse revokes the family) |
| POST | `/auth/logout` | `{refresh_token}` |
| GET | `/auth/me` | Session profile: user, organisation, subscription, `modules`, `permissions`, `features`, `branches`, `navigation`, `settings` |
| POST | `/auth/change-password` | `{current_password, new_password}`; revokes all sessions |
| POST | `/auth/platform/login` | Super admin |
| GET | `/auth/platform/me` | Super admin profile |

Access tokens last 15 min; refresh tokens 30 days.

## Tenant endpoints

| Method | Path | Permission |
|---|---|---|
| GET | `/dashboard` | `dashboard.view` |
| GET | `/help/manuals` | signed in — role manuals this user may download (own roles; all roles with `role.view`) |
| GET | `/help/manuals/mine` · `/help/manuals/{role}` | signed in — PDF: personal guide (permissions + enabled modules) / one role's manual |
| GET | `/organisation` | `organisation.view` |
| PUT | `/organisation` | `organisation.update` |
| PUT | `/organisation/branding` | `organisation.branding` |
| POST | `/organisation/logo` | `organisation.branding` (multipart `logo`; PNG/JPG/WEBP ≤ 2 MB) |
| POST/DELETE | `/organisation/hero` | `organisation.branding` — public page header image (multipart `hero`; PNG/JPG/WEBP, ≥ 1000 px wide, ≤ 4 MB) / remove it. Profiles expose `hero_image_url` (upload → `banner_url` → default) |
| GET/POST | `/organisation/domains` | `organisation.domains` — list (with DNS instructions) / add `{domain}`; needs the `custom_domains` feature |
| POST | `/organisation/domains/{id}/verify` · `/primary` | `organisation.domains` — check the TXT record now / make a verified domain primary |
| DELETE | `/organisation/domains/{id}` | `organisation.domains` |
| GET/POST | `/branches` | `branch.view` / `branch.create` |
| GET/PUT/DELETE | `/branches/{id}` | `branch.view` / `branch.update` / `branch.delete` |
| GET/POST | `/users` | `user.view` / `user.create` — filters `status`, `role_id`, `branch_id` |
| GET/PUT/DELETE | `/users/{id}` | `user.view` / `user.update` / `user.delete` |
| GET/POST | `/roles` | `role.view` / `role.manage` |
| GET/PUT/DELETE | `/roles/{id}` | `role.view` / `role.manage` |
| GET | `/permissions` | `role.view` — catalog grouped by enabled module |
| GET | `/modules` | `module.view` |
| POST | `/modules/{key}/enable` | `module.manage` — `{with_dependencies?}` |
| POST | `/modules/{key}/disable` | `module.manage` — `{cascade?}` |
| PUT | `/modules/{key}/configuration` | `module.manage` |
| GET | `/features` · PUT `/features/{key}` | `feature.manage` |
| GET | `/subscription` · `/subscription/plans` | `subscription.view` |
| GET | `/audit-logs` | `audit.view` — filters `action`, `entity`, `entity_id`, `user_id`, `from`, `to` |
| GET/POST | `/customers` | `customer.view` / `customer.create` — filters `type`, `status`, `source` |
| GET/PUT/DELETE | `/customers/{id}` | `customer.view` / `customer.update` / `customer.delete` |
| GET | `/customers/duplicates` | `customer.merge` — groups sharing an email, phone (last 8 digits) or name |
| GET | `/customers/{id}/merge/{sourceId}` | `customer.merge` — preview: both records and the per-table record counts that will move |
| POST | `/customers/{id}/merge` | `customer.merge` — `{source_id, fields?}`; repoints every `customer_id` reference to `{id}`, fills blank fields, soft-deletes the duplicate with `merged_into_id` |
| GET/POST | `/resource-types` | `resource.view` / `resource.manage` |
| GET/PUT/DELETE | `/resource-types/{id}` | `resource.view` / `resource.manage` |
| GET/POST | `/amenities` | `resource.view` / `resource.manage` |
| PUT/DELETE | `/amenities/{id}` | `resource.manage` |
| GET/POST | `/resources` | `resource.view` / `resource.manage` — filters branch, type, status, booking mode, public flag |
| GET/PUT/DELETE | `/resources/{id}` | `resource.view` / `resource.manage` |
| POST/DELETE | `/resources/{id}/images[/{index}]` | `resource.manage` |
| GET/POST | `/resources/{id}/price-rules` | `resource.view` / `resource.manage` |
| PUT/DELETE | `/resource-price-rules/{id}` | `resource.manage` |
| GET/POST/PUT/DELETE | `/resource-closures[/{id}]` | view or `resource.availability.manage` for mutations |
| POST | `/availability/check` · `/availability/series` | `resource.view` |
| GET | `/availability/slots` · `/resource-calendar` | `resource.view` |
| POST | `/pricing/quote` | `resource.view` |
| GET/POST | `/bookings` | `booking.view` / `booking.create` — filters branch, customer, status, source, `series_id` and date range |
| GET/POST | `/booking-series` | `booking.view` / `booking.create` — booking payload plus `recurrence {frequency, interval, by_weekday?, count \| until}`, `skip_unavailable?`, `submit?`; needs the `recurring_bookings` feature; up to 104 occurrences |
| POST | `/booking-series/preview` | `booking.create` — expands the series and checks every occurrence without saving |
| GET | `/booking-series/{id}` | `booking.view` — series with its bookings |
| POST | `/booking-series/{id}/cancel` | `booking.cancel` — `{reason, from?}`; cancels open occurrences from `from` (default now); without `from` the series is closed |
| GET/PUT | `/bookings/{id}` | `booking.view` / `booking.update` |
| POST | `/bookings/{id}/submit` | `booking.update` — optional `{hold_expires_at}`; locks and rechecks every resource |
| POST | `/bookings/{id}/confirm` | `booking.approve` — locks/rechecks and clears tentative hold |
| POST | `/bookings/{id}/cancel` | `booking.cancel` — `{reason}` |
| POST | `/bookings/{id}/check-in` · `/start` · `/complete` · `/no-show` | `booking.checkin` |
| GET | `/booking-calendar` | `calendar.view` — availability calendar including booking occupancy |
| GET/PUT | `/booking-settings` | `booking.approve` — public policy and tentative-hold duration |
| GET/PUT | `/marketplace/profile` | `marketplace.manage` — separate marketplace and direct-public-profile opt-ins, public listing copy and `review_moderation` |
| GET | `/marketplace/reviews` | `marketplace.reviews.manage` — filters `status`, `rating`; `meta.summary` has the average and distribution |
| POST | `/marketplace/reviews/{id}/status` | `marketplace.reviews.manage` — `{status: published\|hidden}` |
| PUT | `/marketplace/reviews/{id}/response` | `marketplace.reviews.manage` — public reply (empty clears it) |
| GET | `/accommodation/dashboard` · `/accommodation/search` | Operational totals and date/guest/room availability with nightly pricing |
| GET/POST/PUT/DELETE | `/accommodation/room-types[/{id}]` | Room-category inventory; granular room-type permissions |
| GET/POST/PUT/DELETE | `/accommodation/rooms[/{id}]` | Physical units linked to generic Resources; granular room permissions |
| GET/POST/PUT/DELETE | `/accommodation/rate-plans[/{id}]` · `/accommodation/rates[/{id}]` | Rate plan and precedence-based nightly pricing configuration |
| GET/POST/PUT/DELETE | `/accommodation/extras[/{id}]` | Per-stay/night/person/unit extras |
| GET/POST | `/accommodation/stays` | Filtered stays / atomic generic Booking + Stay creation |
| GET | `/accommodation/stays/{id}` | Stay, customer, requirements, guests, extras and allocation history |
| POST | `/accommodation/stays/{id}/allocate` | Allocate or move a physical room |
| PUT | `/accommodation/stays/{id}/guests/{guestId}` | Assign a guest to a room requirement or physical allocation |
| POST | `/accommodation/stays/{id}/check-in` · `/check-out` · `/cancel` · `/no-show` | Coordinated accommodation and generic Booking transitions |
| GET/PUT | `/accommodation/settings` | Property times, booking ages, public booking and allocation policy |
| GET | `/housekeeping/dashboard` | Today summary, room counts, urgent turnarounds and staff workload |
| GET | `/housekeeping/rooms` | Branch-aware room board; filters include room type, floor and housekeeping state |
| PUT | `/housekeeping/rooms/{roomId}/status` | Validated room cleanliness/readiness transition |
| GET/POST | `/housekeeping/tasks` | Filtered task list / manual task creation |
| GET | `/housekeeping/tasks/{id}` | Task, room, assignee and snapshotted checklist |
| POST | `/housekeeping/tasks/{id}/assign` · `/start` · `/complete` · `/inspect` · `/reject` · `/cancel` | Controlled task lifecycle |
| PUT | `/housekeeping/tasks/{id}/checklist/{itemId}` | Record checklist item completion |
| GET/POST/PUT | `/housekeeping/checklists[/{id}]` | Cleaning checklist templates |
| GET/POST/PUT | `/housekeeping/issues[/{id}]` | Room maintenance, damage and cleaning issues |
| POST/GET | `/housekeeping/issues/{id}/photo` | Optional PNG/JPG/WEBP evidence upload / authenticated download |
| GET/POST/PUT | `/housekeeping/lost-found[/{id}]` | Lost-property tracking |
| GET | `/housekeeping/staff` | Active assignable staff visible in the caller's branches |
| GET/PUT | `/housekeeping/settings` | Inspection, checklist, stay-over, task priority and turnaround policy |

### Finance — `/finance/*`

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/finance/summary` | Outstanding, overdue, invoiced this month, open quotations |
| GET/PUT | `/finance/settings` | Deposit policy, payment terms, tax, document defaults |
| GET/POST | `/finance/quotations` | List / create (from lines or `booking_id` → booking + module lines; package lines priced server-side) |
| GET/PUT | `/finance/quotations/{id}` | Detail with lines and version history / edit (draft only) |
| POST | `/finance/quotations/{id}/send` · `revise` · `accept` · `reject` · `cancel` | Lifecycle (send snapshots a version) |
| POST | `/finance/quotations/{id}/convert-to-invoice` · `convert-to-booking` | Idempotent conversions |
| GET | `/finance/quotations/{id}/pdf` | Branded PDF |
| GET/POST | `/finance/invoices` | List (filters incl. `outstanding`) / manual draft |
| POST | `/finance/invoices/from-booking/{bookingId}` | Generate once (accepted quotation lines take precedence) |
| GET/PUT | `/finance/invoices/{id}` | Detail / edit draft |
| POST | `/finance/invoices/{id}/issue` · `cancel` · `credit-notes` | Issue (numbers, deposit, due date), cancel (no net payments), credit |
| GET | `/finance/invoices/{id}/pdf`, `/finance/credit-notes`, `/finance/credit-notes/{id}/pdf` | Documents |

### Payments — `/payments/*`

| Method | Endpoint | Purpose |
|---|---|---|
| GET/POST | `/payments` | Ledger / record a staff payment (`Idempotency-Key` header or `idempotency_key`) |
| GET | `/payments/methods`, `/payments/{id}` | Enabled providers / detail with refunds |
| POST/GET | `/payments/{id}/proof` | Upload proof (PDF/PNG/JPG/WEBP) / protected download |
| POST | `/payments/{id}/approve` · `reject` · `refund` | Review and refunds |
| GET | `/payments/receipts`, `/payments/receipts/{id}/pdf`, `/payments/refunds` | Receipts and refunds |
| GET/PUT | `/payments/settings` | Enabled / customer-facing methods, bank details |

### Events and ticketing

| Method | Endpoint | Purpose |
|---|---|---|
| GET/POST/GET/PUT | `/events`, `/events/{id}` | Events (optional `booking_id`, `customer_id`) |
| POST | `/events/{id}/publish` · `unpublish` · `open-registration` · `close-registration` · `start` · `complete` · `cancel` | Status machine |
| POST/PUT/DELETE | `/events/{id}/tracks|speakers|sessions[/{childId}]` | Programme |
| GET/POST/PUT | `/events/{id}/attendees[/{attendeeId}]` | Attendees and manual check-in |
| GET/POST/PUT | `/events/{id}/ticket-types[/{typeId}]` | Ticket types |
| GET/POST | `/ticket-orders` | Orders / box-office sale (`payment.provider` optional) |
| GET | `/ticket-orders/{id}`; POST `/ticket-orders/{id}/cancel` | Detail / cancel or cancel-and-refund |
| GET | `/tickets`, `/tickets/{id}` (signed QR), `/tickets/{id}/pdf` | Tickets |
| GET | `/scannable-events`; POST `/events/{id}/scan`; GET `/events/{id}/scan-stats` | Door scanning (`ticket.scan` only) |

### Catering, operations, documents, notifications, reports

| Endpoint | Purpose |
|---|---|
| `/catering/menus`, `/catering/packages`, `/catering/orders[/{id}]`, `POST /catering/orders/{id}/confirm|start|complete|cancel|reopen|invoice` | Catering |
| `GET /catering/kitchen?date&branch_id&meal_type&event_id`, `PUT /catering/kitchen/items/{id}` | Kitchen schedule |
| `/booking-packages[/{id}]` | Reusable packages |
| `/operations/tasks[/{id}]`, `POST …/assign|start|complete|block|resume|cancel`, `PUT …/checklist/{itemId}` | Tasks |
| `/operations/teams[/{id}]`, `/operations/templates[/{id}]`, `POST /operations/templates/{id}/generate` | Teams and templates |
| `/documents` (multipart upload), `PUT/DELETE /documents/{id}`, `GET /documents/{id}/download` | Private documents |
| `GET /notifications` (inbox, `meta.unread`), `POST /notifications[/{id}]/read`, `/notifications/templates`, `/notifications/history`, `/notifications/settings` | Notifications |
| `GET /reports`, `GET /reports/{key}?from&to&branch_id…`, `GET /reports/{key}/export?format=csv|pdf` | Reports (`bookings`, `accommodation`, `finance`, `events`, `ticketing`, `catering`, `housekeeping`) |
| `GET /marketplace/commissions`, `GET /marketplace/promotions` | Organisation's commission statement and promotions (read-only) |

Every module route is additionally behind `auth`, `tenant` (status) and `module:<key>`.

## Customer portal — `/portal/*`

Bearer token of type `customer` obtained from `POST /public/{slug}/portal/session {token}` (link from `POST /public/{slug}/portal/request-link {email}` or from a public booking/ticket response). Record-scoped sessions see only that record.

`GET/PUT me` · `GET bookings`, `bookings/{id}`, `POST bookings/{id}/cancel` · `GET stays[/{id}]` · `GET events` · `GET tickets[/{id}]`, `tickets/{id}/pdf`, `ticket-orders` · `GET quotations[/{id}]`, `quotations/{id}/pdf`, `POST quotations/{id}/accept|reject` · `GET invoices[/{id}]`, `invoices/{id}/pdf` · `GET payment-methods`, `POST invoices/{id}/pay`, `POST payments/{id}/proof`, `GET payments`, `GET receipts/{id}/pdf` · `GET/POST documents`, `GET documents/{id}/download` · `GET notifications` · `GET reviews` (own reviews plus completed bookings awaiting a review), `POST reviews {booking_id, rating 1–5, title?, body?}`

Each section is registered by its module, so it exists only when that module is enabled.

## Public endpoints

| Method | Endpoint | Behaviour |
|---|---|---|
| GET | `/public/home` | Aggregated opted-in tenants, public venues/stays, categories, locations and scheduled adverts |
| GET | `/public/domains/resolve?host=` | Organisation slug and name for a verified custom domain (404 otherwise) |
| GET | `/public/search` | Marketplace results filtered by intent/location/category and dates; stay searches accept `adults`, `children`, `rooms` and return resolved total/night pricing. Also `near_lat`/`near_lng`/`radius_km` (adds `distance_km`), `min_rating` and `sort` (`recommended`, `rating`, `distance`, `price`). Items carry `rating` and `coordinates` |
| GET | `/public/{slug}/profile` | Public organisation profile (operational tenants only), with branch `locations` that have coordinates |
| GET | `/public/{slug}/reviews` | Published reviews, newest first; `meta.summary` = average, count, distribution |
| GET | `/public/{slug}/resources` | Public active/bookable resource catalog |
| GET | `/public/{slug}/booking-options` | Public policy, guest-checkout availability and currency |
| POST | `/public/{slug}/availability` | Availability check for one publicly bookable resource |
| POST | `/public/{slug}/pricing/quote` | Server-calculated public price quote |
| POST | `/public/{slug}/bookings` | Guest booking request; disposition follows organisation/resource policy |
| GET | `/public/{slug}/catering/packages` | Fixed-price meal packages a customer can add to a package (custom-priced packages are never public) |
| POST | `/public/{slug}/package-bookings/quote` | `{items?: [{resource_id, start, end, quantity}], stay?: {branch_id, check_in, check_out, adults, children, rooms[], extras[]}, catering?: [{meal_package_id, quantity, days?, service_date, service_time?}]}` → priced lines and total; checks availability of every part |
| POST | `/public/{slug}/package-bookings` | Same body plus `customer`, `title?`, `attendee_count?`, `notes?`: **one** booking holding the spaces and the stay, with a catering order on it; all-or-nothing under the availability lock. Package catering confirms and cancels with the booking |
| GET | `/public/{slug}/stays/search` | Public room-type availability and server-calculated nightly quotes |
| GET | `/public/{slug}/stays/room-types/{id}` | Public-safe room-type detail |
| GET | `/public/{slug}/stays/extras` | Active public-safe accommodation extras |
| POST | `/public/{slug}/stays/quote` | Availability-checked room/rate/extras quote |
| POST | `/public/{slug}/stays/book` | Public customer + generic Booking + Stay request; returns a safe confirmation summary |
| GET | `/public/{slug}/events`, `/public/{slug}/events/{eventSlug}` | Published public events and programme |
| GET/POST | `/public/{slug}/events/{eventSlug}/tickets` · `/orders` | On-sale ticket types / reserve tickets (invoice + scoped portal link) |
| POST | `/public/{slug}/payments/callback/{provider}` | Webhook for gateways implementing `HandlesCallbacks` |
| POST | `/public/{slug}/portal/request-link` · `/portal/session` | Passwordless portal access |
| GET | `/public/{slug}/portal/options` | `{google_client_id}` — set when Google sign-in is offered |
| POST | `/public/{slug}/portal/google` | `{credential}` (Google ID token) → full portal session; finds the customer by verified email or creates one (`created: true`) |
| POST | `/public/adverts/impressions`; GET `/public/adverts/{id}/click` | Advert tracking (click redirects to the stored target) |

Public booking, stay and ticket requests accept an optional `marketplace_ref` (issued in marketplace results); only a valid signature records `source = marketplace`. Responses include a record-scoped `portal_url`.

Public endpoints are tenant-resolved from `{slug}`, module/feature gated and limited by the `public` throttle bucket. Public booking responses expose only the booking reference, disposition, totals and hold expiry.

Accommodation pricing is server-owned. For each date, precedence is promotional date rate, seasonal rate, day-of-week rate, explicit base rate, then the room type base rate; priority breaks ties. Checkout is exclusive and dates remain property-local calendar values.

## Platform (super admin) — `/platform/*`

`GET /platform/help/manual` downloads the super admin manual (PDF); customers download theirs from `GET /portal/help/manual`.

`GET dashboard` (incl. MRR estimate, marketplace bookings, commission, active adverts/promotions) · `GET/POST promotions` · `PUT/DELETE promotions/{id}` · `GET commissions` · `POST commissions/settle` · `POST commissions/{id}/waive` · `GET/POST tenants/{id}/subscription-payments` · `GET/POST tenants` · `GET/PUT tenants/{id}` · `POST tenants/{id}/status` · `POST tenants/{id}/subscription` · `PUT tenants/{id}/limits` · `GET tenants/{id}/modules` · `POST tenants/{id}/modules/{key}/enable` (`{with_dependencies, outside_plan}`) · `POST tenants/{id}/modules/{key}/disable` · `GET/POST plans` · `GET/PUT/DELETE plans/{id}` · `GET modules` · `PUT modules/{key}` (global kill switch) · `GET features` · `GET audit-logs` · `GET/POST adverts` · `PUT/DELETE adverts/{id}` · `POST adverts/{id}/image` · `GET/PUT settings`
