# Security

| Concern | Implementation |
|---|---|
| **Tenant isolation** | `TenantScopedModel` scopes every read/write by `tenant_id`, stamps inserts, rejects foreign `tenant_id`, makes it immutable, fails closed without context. Other tenants' records return 404. Covered by `tests/Feature/TenantIsolationTest.php`. |
| **Authentication** | HS256 JWT access tokens (15 min, `typ` user/platform, `tid` tenant). Secret from `indawo.jwtSecret` (≥32 chars, refuses to run otherwise). |
| **Refresh tokens** | Opaque `id.secret`, only SHA-256 hash stored, rotated on every use; reuse of a rotated token revokes the whole family. Revoked on logout, password change, user disable/delete, tenant suspension. |
| **Passwords** | Argon2id (`password_hash`), rehash on login, min length 10. Generic login errors + dummy hash verification to resist account enumeration. Failed logins audited. |
| **RBAC** | Permission keys only (no role-name checks). Permissions of disabled modules are void. Route-level `permission:` filters. Anti-escalation: users can only grant permissions/roles/branch access they hold; Organisation Admin role locked; last admin protected; users cannot change their own roles or disable themselves. |
| **Branch access** | Users have all-branch access or a branch list; branch-scoped models and user management respect it. |
| **Module enforcement** | `module:<key>` filter on every module route, applied centrally by the registry; frontend hiding is cosmetic. |
| **Tenant status** | suspended/cancelled → 403 and sessions revoked; expired trial → 402; super admin cannot be bypassed by tenant tokens and vice versa. |
| **Rate limiting** | Token bucket per IP (`Config\Indawo::$rateLimits`): auth 10/min, public 60/min, API 300/min. |
| **Input validation** | Every write endpoint validates with declared rules; only declared keys reach services (mass-assignment protection, plus model `allowedFields`). Sorting uses whitelisted columns. |
| **SQL injection** | Query Builder with bound parameters throughout; no string-built SQL from input. |
| **XSS** | API returns JSON only; Angular escapes by default (no `innerHTML`). SVG uploads rejected. |
| **File uploads** | Content-sniffed MIME + extension match, `getimagesize`/PDF magic checks, size limits and random file names. Public branding/advert images live under `public/`; private files (documents, proofs of payment, housekeeping evidence) live under `writable/uploads/tenants/<tenant>/…` and are streamed only after tenant, permission and ownership checks (`Cache-Control: private, no-store`, `nosniff`). Paths are re-validated against the tenant prefix before reading. |
| **Customer portal** | Separate `customer` token type (`typ=customer`, `tid`, optional `scp`). Emailed login links: random 256-bit token, hash stored, single use (atomic), 30 min. Links returned by public flows are scoped to that one booking/ticket order (because public flows reuse a customer by email, an unscoped link would let anyone who knows an email see that customer's records). Staff tokens are rejected on portal routes and vice versa. Requesting a link never reveals whether an email exists. |
| **Payments** | Amounts validated and capped at the balance; allocation and refunds under row locks; idempotency keys on record/refund/ticket orders; only staff-approved proofs affect balances; webhooks require a provider that authenticates the callback (`HandlesCallbacks`). |
| **Tickets** | Codes are random (100 bits) and the QR adds an HMAC bound to the tenant, so forged or cross-tenant codes fail before lookup; check-in is a single conditional UPDATE (no replay); every scan is logged. |
| **Commissions** | `source = marketplace` only with a valid signed referral token; rates are super-admin settings snapshotted per row; tenants have read-only access. |
| **Notifications** | Template text and variables are HTML-escaped; unknown variables are rejected; no secrets/tokens stored in history (portal links are scoped and expire). |
| **Reports / CSV** | Reports are tenant- and branch-scoped; text cells starting with `= + - @` are prefixed to prevent spreadsheet formula injection. |
| **Adverts** | Click tracking redirects only to the stored `http(s)` or same-site target (no open redirect from query input). |
| **Marketplace discovery** | Cross-tenant reads use an explicit trusted context per operational tenant. Only tenants with the module enabled and an explicit marketplace opt-in are traversed; only active/public resources and scheduled active adverts are returned. Direct public profiles have a separate opt-out. |
| **Booking races** | Internal and public placement, pending edits and confirmation lock resource rows in a transaction, then re-check occupancy before writing. MySQL uses deterministic `SELECT … FOR UPDATE` locking. Prices and totals are recalculated server-side. Public conflicts roll back their customer/draft records. |
| **CSRF** | Not applicable: the API is stateless and uses Bearer tokens, not cookies. If cookie auth is ever added, enable CI's CSRF filter for those routes. |
| **CORS** | Explicit allow-list from `indawo.corsAllowedOrigins`. |
| **Headers** | CodeIgniter `secureheaders` after-filter; `.htaccess` adds nosniff / frame options for the SPA. |
| **Errors** | Uniform envelope; stack traces only in `development`. |
| **Audit** | Logins, user/role/permission, module/feature, subscription/plan/status, branch, resource and customer changes; plus quotations (create/send/revise/accept/reject/convert), invoices, credit notes, payments/approvals/refunds/receipts, event publishing, ticket orders and every scan, catering changes, operational tasks, documents (upload/download/delete), notification templates, promotions, commissions and subscription payments. Secrets masked. |
| **Signing keys** | `indawo.signingSecret` (falls back to a key derived from `indawo.jwtSecret`) signs ticket QR payloads and marketplace referrals; rotating it invalidates outstanding QR codes and referrals. |

## Known trade-offs

* Refresh tokens are stored in `localStorage` by the web app (needed for cross-origin hosting and mobile parity). Mitigations: short access-token TTL, rotation with reuse detection, strict CSP recommended at the web server. Capacitor builds should use native secure storage via `TokenStorageService`.
* Password reset by email requires SMTP configuration; administrators can set a new password for staff in the meantime.
