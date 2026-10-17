# Database

MySQL 8 (InnoDB, utf8mb4) in production; SQLite in tests. Conventions:

* Primary keys: `CHAR(36)` **UUIDv7** (time-ordered → good index locality, not guessable). Registry tables use natural keys (`module_key`, `permission_key`, `feature_key`, `setting_key`).
* Every tenant-owned table has `tenant_id` (FK → `tenants.id`, indexed) and is accessed only through `TenantScopedModel`.
* `created_at`, `updated_at`; `deleted_at` (soft delete) where history matters (tenants, users, branches, plans).
* JSON columns are `JSON` on MySQL, `TEXT` on SQLite (decoded automatically by `BaseModel::$jsonFields`).
* Migrations live with their module and run with `php spark migrate --all`.

## Kernel tables (`app/Database/Migrations`)

| Table | Purpose | Key columns / indexes |
|---|---|---|
| `tenants` | Organisations | `slug` unique, `status` (trial/active/past_due/suspended/cancelled), `status_changed_at`, `trial_ends_at`, `branding` JSON, `address` JSON, `settings` JSON |
| `tenant_domains` | Future custom domains | `domain` unique, `tenant_id` |
| `modules` | Module catalog (synced from manifests) | PK `module_key`, `is_core`, `dependencies` JSON, `status` (active/disabled/planned) |
| `permissions` | Permission catalog | PK `permission_key`, FK `module_key` |
| `features` | Feature-flag catalog | PK `feature_key`, FK `module_key`, `default_enabled` |
| `subscription_plans` | Plans (data, not code) | `code` unique, prices, `trial_days`, `max_users`/`max_branches`/`max_storage_mb`/`max_monthly_transactions` (NULL = unlimited), `is_public`, `is_active` |
| `subscription_plan_modules` | Modules in a plan | unique (`plan_id`,`module_key`) |
| `subscription_plan_features` | Feature flags per plan | unique (`plan_id`,`feature_key`) |
| `tenant_subscriptions` | Subscription history | (`tenant_id`,`status`), `plan_id`, `status` (trialing/active/past_due/cancelled), periods, `limit_overrides` JSON |
| `tenant_modules` | Module switches per tenant | unique (`tenant_id`,`module_key`), `enabled`, `plan_override`, `enabled_at`, `disabled_at`, `configuration` JSON |
| `tenant_features` | Feature overrides per tenant | unique (`tenant_id`,`feature_key`) |
| `platform_admins` | Super admins (separate from tenant users) | `email` unique |
| `platform_settings` | Platform configuration | PK `setting_key`, JSON value |
| `refresh_tokens` | Rotating refresh tokens (hashed) | `family_id`, (`subject_type`,`subject_id`), `tenant_id`, `revoked_at`, `replaced_by` |
| `audit_logs` | Append-only audit trail | (`tenant_id`,`created_at`), (`entity`,`entity_id`), `action`, `user_id`, `old_values`/`new_values`/`metadata` JSON, `ip_address` |

## Module tables

| Table | Module | Notes |
|---|---|---|
| `branches` | branches | unique (`tenant_id`,`code`), `is_main`, `is_active`, `operating_hours` JSON, soft delete |
| `users` | users | unique (`tenant_id`,`email`) — same email may exist in different organisations; `all_branches`; soft delete |
| `roles` | users | unique (`tenant_id`,`slug`), `is_system` |
| `role_permissions` | users | (`role_id`,`permission_key`) unique; keys may be wildcards `*` / `prefix.*` |
| `user_roles` | users | (`user_id`,`role_id`) unique |
| `user_branches` | users | (`user_id`,`branch_id`) unique; used when `all_branches = 0` |
| `resource_types` | resources | tenant-configurable type, booking mode and custom-field definitions |
| `amenities` | resources | tenant amenity catalog |
| `resources` | resources | branch-scoped generic inventory; unique (`tenant_id`,`code`), booking/pricing/buffer/hours JSON fields |
| `resource_amenities` | resources | resource-to-amenity links |
| `resource_closures` | resources | resource/branch/tenant blackouts and maintenance windows; range indexes |
| `resource_price_rules` | resources | seasonal/day-of-week override or percentage rules |
| `customers` | customers | unique (`tenant_id`,`customer_number`); type, contact/organisation/tax data, address JSON, source/status; soft delete |
| `bookings` | bookings | branch/customer reservation header, lifecycle, source, server totals, tentative hold and cancellation fields |
| `booking_items` | bookings | independently timed/priced resources; indexed by tenant/resource/start/end; pricing snapshot JSON |
| `booking_status_history` | bookings | append-only lifecycle history and actor/reason |
| `accommodation_room_types` | accommodation | branch-scoped sellable room categories, occupancy, bed configuration, stay limits and aggregate inventory resource link |
| `accommodation_rooms` | accommodation | physical units linked to generic resources and room types; operational status remains separate from housekeeping state |
| `accommodation_rate_plans` | accommodation | tenant/optional-branch plans, meal and cancellation terms, stay limits |
| `accommodation_rates` | accommodation | dated/day-of-week room-type rates with explicit kind and priority |
| `accommodation_stays` | accommodation | accommodation lifecycle linked one-to-one to the commercial booking |
| `accommodation_stay_rooms` | accommodation | room-type quantities, guest allocation and immutable pricing snapshots |
| `accommodation_room_allocations` | accommodation | physical room assignments and release history |
| `accommodation_guests` | accommodation | minimal guest/identity details, optionally assigned to a stay room/allocation |
| `accommodation_extras` | accommodation | configurable per-stay/night/person/unit extras |
| `accommodation_stay_extras` | accommodation | immutable booked-extra quantities and prices |
| `housekeeping_room_statuses` | housekeeping | one current cleanliness/readiness state per physical room |
| `housekeeping_room_status_history` | housekeeping | append-only room status transitions, actor, task and notes |
| `housekeeping_checklists` / `housekeeping_checklist_items` | housekeeping | tenant, branch, room-type or task-type cleaning templates |
| `housekeeping_tasks` | housekeeping | branch-scoped cleaning/inspection lifecycle, assignment, priority and timings |
| `housekeeping_task_checklist_items` | housekeeping | immutable checklist snapshot and completion evidence for each task |
| `housekeeping_issues` | housekeeping | room maintenance/damage/cleaning reports with optional image evidence |
| `housekeeping_lost_found` | housekeeping | room/stay-linked lost property and return tracking |
| `marketplace_profiles` | marketplace | explicit tenant listing/profile opt-ins, public copy, business types and featured/promoted scheduling |
| `marketplace_promotions` | marketplace | featured tenant/resource/event, homepage spotlight, search boost; schedule, priority, status, price, billing reference, payment status |
| `adverts` | marketplace/platform | platform-managed creatives, placement, schedule, priority, status, targeting JSON, price/billing fields, impression and click counters |
| `marketplace_commissions` | marketplace | one row per commissionable booking/ticket order (unique source); rate snapshot, gross, commission, platform fee, status pending/earned/waived/settled/reversed |
| `document_sequences` | core | per tenant/prefix/year counter (`issued_count`) for QT/INV/CRN/PAY/RCT/RFD/TKO/CAT numbers; atomic upsert on MySQL |
| `subscription_payments` | platform | manual SaaS payments; renew the subscription period; unique reference per tenant |
| `customer_portal_tokens` | portal | SHA-256 token hashes, purpose (login/record), optional record scope, expiry, single-use marker |
| `quotations` / `quotation_items` | finance | header (status, version, validity, totals) and current lines |
| `quotation_versions` | finance | immutable snapshot (lines JSON + totals) written on every send |
| `invoices` / `invoice_items` | finance | issued lines are frozen; settlement fields (`amount_paid`, `amount_refunded`, `amount_credited`, `balance_due`, `deposit_amount`); unique `generation_key` makes generation idempotent |
| `credit_notes` | finance | numbered corrections against an invoice |
| `payments` | payments | provider, channel, status, amounts allocated/refunded, proof file metadata (private path), unique idempotency key |
| `payment_allocations` | payments | allocation ledger; negative rows record refund reversals |
| `receipts` | payments | one per payment, balance-after and display snapshot |
| `refunds` | payments | numbered refunds with provider reference and idempotency key |
| `events`, `event_tracks`, `event_speakers`, `event_sessions`, `event_attendees` | events | event (optional booking/customer link, slug, visibility, status) and programme/attendance |
| `ticket_types`, `ticket_orders`, `tickets`, `ticket_checkins` | ticketing | capacity with atomic `sold_count`, orders invoiced through finance, random ticket codes, append-only scan log |
| `menus`, `menu_items`, `meal_packages` | catering | menus with dietary tags; sellable packages with pricing type |
| `catering_orders`, `catering_order_items`, `dietary_requirements` | catering | booking/event-linked orders, dated/timed meals with price snapshot, dietary counts |
| `booking_packages`, `booking_package_items` | bookings | reusable packages and their components |
| `teams`, `team_members`, `task_checklists`, `task_checklist_templates`, `operational_tasks`, `task_checklist_items` | operations | teams, task templates (with trigger), tasks (unique generation key) and per-task checklists |
| `documents` | documents | polymorphic owner, resolved customer, category, visibility, private storage path, checksum |
| `notification_templates`, `notifications`, `notification_messages` | notifications | tenant template overrides, in-app inbox, outbound queue / communication history |

## Money, numbering and concurrency

* Money is `DECIMAL(12,2)`; services calculate in integer cents (`App\Core\Support\Money`) and never trust client totals.
* Public document numbers come from `document_sequences` (tenant-scoped, gapless per year). Database primary keys remain UUIDv7 and are not used as public identifiers.
* Financial writes run in `App\Core\Support\Transaction`, which retries the outermost transaction on InnoDB deadlocks. Invoice, payment, quotation and resource rows are locked (`FOR UPDATE`) where balances or inventory change. These guarantees are exercised by `tests/Concurrency/MysqlConcurrencyTest.php` against real MySQL.
* Booking `source` is recorded at creation (`internal`, `walk_in`, `phone`, `public_booking_page` = tenant public page, `marketplace` via signed referral, `api`).

Accommodation sells an aggregate nightly Resource per room type, with its quantity synchronised to operational physical rooms. A generic Booking reserves that aggregate inventory atomically; `accommodation_stay_rooms` records the requested categories and physical units can be assigned later. Stay intervals are half-open (`check_in <= night < check_out`), so a checkout and new check-in on the same property date do not overlap.

Housekeeping reuses `accommodation_rooms` rather than creating duplicate room inventory. Checkout changes each released room to `dirty` and, when configured, creates an idempotent `checkout_clean` task. Allocation and check-in consult the enabled Housekeeping readiness provider; disabled Housekeeping leaves Accommodation behaviour unchanged.
