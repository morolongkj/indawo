# Implementation status

Last verified: 17 October 2026 — after the continuation that delivered Finance, Payments, Events, Ticketing, Catering, Operations, Documents, Notifications, Reporting, the customer portal and marketplace monetisation.

Classification rule: a module is **COMPLETE** only when its migrations run (SQLite and MySQL 8), its API, permissions, module guard and tenant isolation are covered by tests, its SPA exists and the production build passes. A manifest alone never counts.

## 1. Summary

| Area | State | Notes |
|---|---|---|
| Authentication | **PARTIAL** | Login, JWT, rotating refresh with reuse detection, logout, change password, separate platform and customer token types. *Missing:* staff forgot/reset password and email verification. |
| Multi-tenancy | **COMPLETE** | Fail-closed `TenantScopedModel` on every new table; raw aggregate queries add `tenant_id` explicitly; isolation tests in every module suite. |
| Organisations | **COMPLETE** | Profile, branding, public slug. Custom domains are schema-only. |
| Branches | **COMPLETE** | Branch columns on all branch-owned business tables (quotations, invoices, payments, receipts, refunds, credit notes, events, ticket orders, catering, tasks). |
| Users | **COMPLETE** | |
| RBAC | **COMPLETE** | New granular permissions per module; new role-template grants (`operations.task.work` for Staff). Scanner role needs only `ticket.scan`. |
| Subscriptions | **COMPLETE (manual billing)** | Trial, activation, renewal by manual payment, renewal expiry → past_due, suspension, cancellation, reactivation on payment. No recurring card gateway. |
| Module management | **COMPLETE** | All 20 modules available; disabling preserves data; re-enabling restores it (tested). |
| Audit logs | **COMPLETE** | All new financial, event, ticket-scan, catering, task, document, notification-template, promotion, commission and subscription-payment actions are audited. |
| Resources / Availability | **COMPLETE** | Nightly same-day (walk-in) arrivals fixed to use property dates. |
| Customers | **COMPLETE** | Public flows now reuse a customer by email (one customer across bookings, tickets, invoices). Duplicate-merge UI not implemented. |
| Bookings | **COMPLETE** (recurring series excluded) | Commercial transitions for quotations/payments, `appendItems` for one primary booking, packages, status event. Recurring series creation is not implemented. |
| Public booking | **COMPLETE** | Policy dispositions now backed by Finance; marketplace referral; scoped portal link. |
| Accommodation | **COMPLETE** | Stays can attach to an existing booking; stays follow booking confirmation/cancellation (bug fix); extras flow into invoices. |
| Housekeeping | **COMPLETE** | Assignment notifications; turnaround/inspection reporting. |
| Quotations | **COMPLETE** | Versions, conversion to invoice and booking, PDF, portal acceptance. |
| Finance | **COMPLETE** | Invoices, deposits, credit notes, numbering, PDF, overdue job. |
| Payments | **COMPLETE (offline providers)** | Cash, bank transfer, manual; proof review; receipts; refunds; webhook entry point. Online gateways (M-Pesa, EcoCash, Stripe…) are integration points only. |
| Events | **COMPLETE** | |
| Ticketing | **COMPLETE** | Atomic inventory and check-in proven on MySQL. |
| Catering | **COMPLETE** | |
| Operations | **COMPLETE** | |
| Documents | **COMPLETE** | Staff upload screen asks for the record ID; attaching from inside booking/event screens is a UX enhancement. |
| Notifications | **COMPLETE (in-app + email)** | SMS, push and WhatsApp are provider slots that skip and log until configured. |
| Reporting | **COMPLETE** | Seven reports, CSV and PDF. |
| Marketplace | **COMPLETE** | Stays/venues/events search modes, events and promoted listings on home. Ratings/reviews and maps not implemented. |
| Advertising | **COMPLETE** | All eight placements, impressions/clicks, price/billing reference/payment status. |
| Promotions | **COMPLETE** | Five promotion types affecting discovery ordering; super-admin managed. |
| Marketplace commissions | **COMPLETE (manual settlement)** | Configurable rates per source, ledger, settle/waive, tenant statement. Automatic collection from tenants is not implemented. |
| Customer portal | **COMPLETE** | Bookings, stays, events, tickets, quotations, invoices, payments, documents, profile; sections follow enabled modules. |

## 2. Verification baseline

| Check | Result |
|---|---|
| Backend migrations | All module migrations run forward on MySQL 8.4 (dev DB migrated without reset) and on SQLite (tests) |
| Backend syntax | 451 PHP files pass `php -l` |
| Route table | 352 `api/v1` routes registered; every module route carries `auth` + `tenant` + `module:<key>` (+ `permission:`) |
| Backend tests (SQLite) | **185 tests, 2,507 assertions — all passing** (`composer test`) |
| MySQL concurrency tests | **5 tests passing** on a real InnoDB database with 6 parallel processes each: last room, double ticket scan, payment over-allocation, document numbering, commission creation (`composer test:mysql`) |
| Frontend tests | **19 files, 58 tests — all passing** |
| Frontend production build | Passes with no warnings |
| Shortcut scan | No TODO/FIXME, debug output, dumps, auth bypasses or hard-coded tenant IDs in application code |

## 3. Bugs found and fixed during this continuation

* Stays were never confirmed when their booking was confirmed later (e.g. by a deposit) — guests could not check in. Accommodation now follows `booking.statusChanged`.
* Same-day nightly arrivals after the standard check-in time were rejected as "in the past"; nightly windows now compare property dates.
* Public stay/booking flows created duplicate customers per booking; they now reuse the customer by email (portal links are record-scoped to keep this safe).
* Under real MySQL contention, races were correct but surfaced InnoDB deadlocks as server errors; transactions now retry deadlock victims and document numbers use an atomic upsert.

## 4. Known gaps (see completion report)

Staff password reset / email verification · recurring booking series · online payment gateways · automatic SaaS card billing · SMS/push/WhatsApp providers · customer duplicate merge · ratings/reviews and maps · deeper frontend component tests (current specs cover services and pure logic).

## 5. Keeping this file current

Update this file whenever a module changes state, and re-run the verification commands in [deployment.md](deployment.md#local-development).
