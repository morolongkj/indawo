# Completion report

Date: 17 October 2026

Indawo now operates as a modular, multi-tenant hospitality, accommodation, venue, events and booking SaaS. Each organisation enables only the modules it needs. Customers can find and book businesses publicly and manage everything in a self-service portal. The platform earns from subscriptions, marketplace commissions, paid promotions and adverts.

## 1. Modules completed in this continuation

| Module | What exists now |
|---|---|
| Finance | Quotations with an immutable version per send; conversion to invoice and booking; invoices built from booking pricing snapshots and module lines; deposits (none/resource/fixed/percentage/full); credit notes; tenant-scoped numbering (QT/INV/CRN/PAY/RCT/RFD/TKO/CAT-YYYY-NNNN); branded PDFs; overdue and expiry jobs |
| Payments | Provider abstraction (`initiatePayment`, `verifyPayment`, `getPaymentStatus`, `refundPayment`) with Cash, Bank transfer and Manual; customer proof of payment with staff review; allocation ledger capped at balance; receipts (PDF) with balance after payment; refunds that reverse allocations; idempotency keys; webhook entry point |
| Events | Events linked to bookings; tracks, speakers, sessions and attendees; draft → published → registration open ⇄ sold out → in progress → completed / cancelled; private/draft events never public |
| Ticketing | Ticket types (price, capacity, sale window, per-order and per-customer limits); online and box-office orders invoiced through Finance; tickets issued on payment; random codes with HMAC-signed QR; mobile scanner (native detector with jsQR fallback); atomic single-use check-in with VALID / ALREADY USED / INVALID / CANCELLED / WRONG EVENT / NOT PAID |
| Catering | Menus with dietary tags, meal packages (fixed / per person / per serving / per day / custom), booking- and event-linked orders, dietary requirements, kitchen schedule with status progression, flow into the booking invoice |
| Booking packages | Reusable Wedding/Conference/Retreat packages priced server-side on quotations |
| Operations | Teams, tasks with checklists, assignee/team work rules, templates that generate a booking's or event's tasks on confirmation/publication (idempotent) |
| Documents | Private storage, MIME/extension/content checks, protected downloads, customer sharing, audit of upload/download/delete |
| Notifications | Central service, in-app inbox, branded email with escaped template variables, tenant template overrides, event toggles, communication history and retrying outbound queue; SMS/push/WhatsApp provider slots |
| Reporting | Bookings, accommodation (occupancy, available/occupied room nights, ADR, RevPAR, average stay), finance, events, ticketing, catering and housekeeping reports; CSV and PDF |
| Customer portal | Passwordless access (emailed single-use link, or record-scoped link from public flows); bookings, stays, events, tickets with QR, quotations (accept/decline), invoices, payments (start payment, upload proof, receipts), documents, profile |
| Marketplace monetisation | Stays/venues/events search modes; events and promoted listings on home; signed referral → `source = marketplace`; commission ledger (pending/earned/waived/settled/reversed) with configurable rates; promotions; adverts with impression/click tracking and billing fields |
| SaaS billing | Manual subscription payments that renew the period and reactivate past-due or suspended organisations; renewal expiry; configurable public-page behaviour while suspended; MRR estimate and marketplace metrics on the super-admin dashboard |
| Navigation and dashboards | Grouped as Front office → Hospitality → Operations → Finance → Insights; dashboard cards contributed only by enabled modules; notification bell |

## 2. Acceptance scenarios (automated)

All three run end to end in `tests/Feature/EndToEndScenarioTest.php`:

1. **Leadership Conference 2026 for ABC Leadership Institute.** One customer and **one primary booking** (Main Hall, PA, two projectors, 20–22 November 2026). A 60-guest, 2-night stay (25 standard + 5 deluxe) is attached to the same booking. Catering: breakfast × 60, morning tea × 100, lunch × 100, dinner × 60. The event has General Admission and VIP tickets. A quotation is built from all of these, accepted, converted to an invoice, and the 50% deposit confirms the booking and generates hall, AV, room, kitchen and cleaning tasks. The balance is paid, with a receipt for each payment. A VIP buys a ticket online, pays, and is scanned in. 30 rooms go dirty after checkout with 30 cleaning tasks.
2. **Individual guest.** A guest searches and books a deluxe room with breakfast for 20–23 November. The booking is confirmed, the confirmation email is queued and the invoice includes breakfast. The guest pays by EFT through the portal and uploads proof; staff approve it and a receipt is issued. The guest checks in and out, and housekeeping receives the dirty room and a cleaning task.
3. **Venue-only organisation.** A plan with Resources, Bookings, Customers and Finance only. Every other module's routes return `MODULE_DISABLED`, navigation shows only what is enabled, and booking → invoice works normally.

Integration reviews #93–#96 (accommodation + housekeeping, public booking + finance, event + ticket + payment, catering + booking → M18,000 lunch line) are covered by these scenarios plus the module suites.

The demo seeders create the same conference scenario for *Indawo Demo Lodge & Conference Centre*, plus the venue-only *Maseru Civic Hall*.

## 3. Tests executed

| Suite | Result |
|---|---|
| Backend PHPUnit (SQLite) | 185 tests, 2,507 assertions, all passing (up from 140 tests / 1,506 assertions at the start) |
| MySQL 8.4 concurrency (6 parallel processes per test) | 5 tests, all passing |
| Frontend Vitest | 19 files, 58 tests, all passing (up from 13 / 41) |
| PHP lint | 451 files clean |
| Route registration | 352 API routes |

The new backend suites cover: tenant and branch isolation, permissions, module-disabled routes, quotation versioning and conversion, invoice totals and tax, deposit calculation, partial payment, overpayment, allocation, refunds, credit notes, idempotency, event publishing and visibility, ticket purchase and issue, overselling, duplicate and forged scans, catering totals and booking integration, kitchen schedule, operational task rules and template generation, document permissions and file validation, notification events and escaping, commission calculation and lifecycle, promotions, advert tracking, subscription renewal and suspension, portal scope isolation, report formulas, and demo-seed idempotency.

## 4. Build results

* `ng build` (production): passes, no warnings.
* Backend migrations: applied forward on the development MySQL database without any reset; the seeders are additive and idempotent.

## 5. Remaining optional enhancements

Booking.com, Airbnb or channel-manager integration · AI pricing · loyalty points · advanced POS · payroll · full accounting ERP / general ledger · offline mobile sync · map-based marketplace · ratings and reviews · native mobile apps (the API is ready for them).

## 6. Known limitations

* **Authentication:** no staff forgot/reset password or email verification yet. Administrators reset staff passwords.
* **Payments:** offline providers only. Online gateways need a provider class (the interface, registry and webhook endpoint exist).
* **SaaS billing:** subscriptions are paid manually and recorded by the platform team; no recurring card billing.
* **Commissions:** settlement is recorded manually; there is no automated collection or tenant invoicing for commissions.
* **Notifications:** SMS, push and WhatsApp messages are skipped (and logged) until a provider is configured. Email needs SMTP settings.
* **Recurring booking series:** not implemented (recurrence availability checks exist).
* **Documents UI:** staff attach documents by record ID from the Documents page. In-context attachment from booking/event screens would be friendlier.
* **Frontend tests:** cover services and pure logic for every new workflow; full component-interaction tests remain limited.
* **Storage:** private files sit on the server filesystem (`writable/uploads`). Object storage is not integrated.

## 7. Production deployment requirements

See [deployment.md](deployment.md). In short:

* PHP 8.2+ with `intl`, `mbstring`, `mysqli`, `gd`, `fileinfo`, `sodium`; MySQL 8 (InnoDB, utf8mb4); HTTPS.
* `.env`: `CI_ENVIRONMENT=production`, `indawo.jwtSecret` and `indawo.signingSecret` (≥ 32 random characters each), `indawo.frontendUrl`, `indawo.corsAllowedOrigins`, database credentials, SMTP (`email.*`).
* Only `public/` is web-served. `writable/` must be writable and private, and backed up together with the database.
* Each deploy: `composer install --no-dev -o`, `php spark migrate --all`, `php spark indawo:sync`, `php spark cache:clear`. Seed production with `PlatformSeeder` only, and create the super admin with `php spark indawo:admin`.
* Cron jobs: `indawo:subscriptions` (daily), `indawo:jobs` (every 15 minutes), `indawo:notifications` (every minute).
* Frontend: set `apiUrl` in `environment.prod.ts`, run `npx ng build` and serve `dist/frontend/browser` with SPA rewrites.
