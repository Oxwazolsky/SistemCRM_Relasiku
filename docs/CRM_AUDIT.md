# Internal CRM presentation and workflow audit

## Scope and safety

Reviewed routed internal shell, role dashboard, shared resource renderer (contacts, orders, users, services and legacy modules), WhatsApp inbox, inquiry detail, reports, FAQ and customer-transfer templates. Existing ticket screens receive the shared internal design treatment; existing ticket workflow coverage was rerun. Login/public templates were not redesigned.

No application database was deleted, reset, migrated or seeded. No secrets were inspected. Data deletion remains pending explicit scope confirmation. Tests use the configured `relasiku_crm_test` database; the added tests require a `_test` database name, use transactions and roll back. No live WhatsApp sending or external delivery test was performed.

## Implemented

- Rebuilt internal shell with Sistem CRM branding, inline SVG navigation, role-specific groups, no empty CS settings group, inquiry-detail inbox highlighting and meaningful current-page semantics.
- Added internal-only design tokens and styling for cards, metrics, responsive tables, forms, detail lists, toolbars, empty states, focus outlines and reduced motion. Shared styles apply to FAQ, transfers and tickets as well as resource screens, without restyling login.
- Added skip navigation and mobile menu expanded state, Escape dismissal, close button, focus return, focus cycling and inert hidden navigation. Matched behavior to the existing 760px layout breakpoint.
- Replaced sparse dashboard with database-derived role metrics: CS-scoped customer/order totals and pending work; admin active users/staff/services and unassigned inquiries; owner operational totals and active-CS workload. Metrics explicitly describe their all-period/current-position scope.
- Removed task cards from primary dashboard. No primary task/opportunity navigation. Direct legacy routes remain compatible and display a legacy notice; backend opportunity conversion and historical records remain intact.
- Existing confirmed inquiries link directly to their order, avoiding the mandatory price/consent form when simply opening an existing order. New confirmations retain their existing validation and authorization.
- Inbox uses readable intent/status text and inquiry assignee names; handoff assignment selects the current assignee. Assignment of conversation and inquiry remains explicitly separate.
- Shared detail fields resolve owner/assignee/order/opportunity relations rather than displaying raw foreign keys. Static creation timestamp is honestly labeled as creation information, not an audit log.
- Removed dead `inquiries.link-contact` form reference; fallback renderer links to the supported inquiry verification screen.
- Report sales value excludes cancelled orders. UI documents creation/closure/resolution date semantics and that stage filtering applies to the historical table only. Removed task metric and standalone opportunity detail links from report presentation.

## Validation

- `php artisan test`: **54 passed, 761 assertions** (final run).
- `npm run build`: **passed**, Vite 6.4.4, production assets rebuilt.
- `npm test` in `baileys-demo`: **4 passed, 0 failed**.
- Added `tests/Feature/InternalPresentationTest.php`: role/route rendering, primary legacy-link absence, CS sidebar groups, existing-order reopen presentation, inquiry active navigation, contact owner display, creation-label honesty, contact transfer/order detail/edit rendering, and cancelled report value regression.
- An initial new test incorrectly assumed admin contact reads were forbidden. Inspection and existing behavior establish read-only admin access; corrected the test rather than changing authorization. Final suite is green.

## Residual limitations and follow-up

- No visual browser, device, screen-reader or end-to-end keyboard verification was performed. Responsive styling and menu logic require browser acceptance testing at narrow widths, zoom, long names and long table content.
- FAQ and transfer screens retain their existing page structure and receive shared styling; they are not wholesale feature rewrites. No claim of every individual populated form permutation being newly tested.
- Legacy task/opportunity CRUD routes remain accessible under existing authorization, explicitly marked legacy. Dashboard still prepares legacy task data for compatibility with existing tests/contracts, although it is not rendered as primary work. Removing the legacy backend requires separate migration planning.
- Reporting retains historical opportunity-based conversion semantics. It is not payment, recognized revenue or profit reporting. Cancelled orders are excluded from value but do not rewrite historical won/lost counts. The table uses creation dates while conversion metrics use closure dates; labels now explain this distinction.
- Existing admin read access is preserved; sidebar hiding is not an authorization mechanism. Backend policies and regression tests remain authoritative.
- Conversation and inquiry assignments are separate operations; no implicit synchronization was introduced. Dashboard WA workload is handed-off conversation count, not unread message count.
- Static creation metadata is not a complete audit timeline. A comprehensive activity viewer was not added.
- Some legacy/shared templates remain compressed and contain old terminology in historical contexts. Backend naming and existing route contracts were intentionally preserved.
- Existing confirmed-order navigation is fixed in the UI; the POST confirmation endpoint still requires price and consent, preserving its conversion contract.
- Data cleanup is **not performed**. Confirm entities, retention, backups and exact deletion scope before any destructive operation.

## Follow-up audit and fixes (2026-11-27)

Systematic re-audit (structure, functional/E2E HTTP probes, role matrix, database and dependency checks) produced these code fixes. No migration was run and no production data or credentials were changed.

- **Critical — public complaint dead end:** website complaints created an inquiry without a ticket, so handling could never reach `resolved`. `PublicInquiryController::store()` now creates a linked ticket in the same transaction; `CrmAccess` lets CS read/claim unassigned complaint tickets from both WhatsApp and website intake.
- **Medium — owner verification of an unassigned inquiry returned 404:** verification now returns a validation error with an explicit assignment instruction, and the form is hidden until an active CS is assigned.
- **Medium — order cancellation was not atomic with opportunity stage:** both writes now run in one transaction with a row lock; a repair migration for past divergence already exists.
- **Medium — contact transfer left WhatsApp conversation assignee stale:** linked conversations are included in the signed preview and reassigned with the inquiry.
- **Medium — report owner filter dropped inquiries without a contact:** it now falls back to `assigned_to` and the monthly lead chart pre-fills zero months.
- **Low — dead attachment route returned 500:** the endpoint now returns a stable 404 until attachment storage exists.
- **Low — stale presentation tests:** the login hash and obsolete illustration-copy assertions were refreshed; all other accessibility/auth assertions retained.
- **Low — WhatsApp webhook had no rate limit:** added `throttle:60,1`.
- **Low — legacy opportunity win accepted out-of-range prices:** added the same `max:9999999999999` rule used by order confirmation.

Verification: `php artisan test` **82 passed / 1115 assertions** (includes 7 new `AuditRegressionTest` cases), `npm run build` passed, `php artisan crm:audit-ownership` reports 0 integrity issues.

Not changed / accepted risk: dependency advisories (`composer audit`: 15 advisories across 7 packages; `npm audit`: 1 moderate in Vite devDependency), proxy-sensitive Baileys loopback check, IP-only auth throttling, dead `CrmPolicy`, N+1/perf findings, irreversible migration rollbacks, and concurrency races that need database-level or infrastructure changes. Meta Cloud integration remains disabled/unconfigured (`whatsapp:check`). Browser/screen-reader acceptance testing was not available in this environment.

## Playwright role simulation (2026-11-28)

Executed 81 browser cases with Python Playwright + headless Chromium against a dedicated `php artisan serve` instance using `relasiku_crm_test` (production database untouched). Scenarios covered login/logout, dashboard, every permitted sidebar menu, create/edit/detail, search, stage/status filters, pagination, flash notifications, reports, forbidden pages, and the negative matrix (empty input, bad email, bad phone, duplicate phone, XSS, overlong input, missing record, session expiry, refresh, back/forward, two users editing one record).

New bugs found by the browser run and fixed:

- **Medium — blank optional selects blocked saves:** `Rule::in` / `boolean` rejected the empty option from create/edit forms (contacts stage, admin services active). `CrmController::pruneEmptySelects()` and `AdminController::pruneEmptySelects()` now remove null/empty select values before validation.
- **Low — phone numbers accepted any text:** contacts phone validation now enforces `/^[0-9+()\s-]{6,40}$/`.

Results: 79/81 PASS in the full matrix; the two apparent failures (duplicate-phone create and two-user edit) were reproduced in clean isolated sessions and passed. Their matrix failures were caused by test-harness state and Laravel's IP login throttle (`throttle:5,1`), not application defects. Negative-test 403/404 console entries are expected; no unexpected console errors were recorded.

Final automated suite: `php artisan test` **85 passed / 1124 assertions**, `npm run build` passed. One intermittent `InboxAuthorizationTest` failure was observed in a single full run and did not reproduce on rerun; treat as flaky test isolation worth monitoring.

## Follow-up fixes: QA data, confirmation, inbox state, consent/schema (2026-11-28)

- **Point 3:** `ServiceFaqSeederTest` no longer uses `RefreshDatabase`; it runs in a rolled-back transaction on a dedicated `*_test` DB and asserts count deltas, so running the suite no longer wipes QA data. `InboxAuthorizationTest` badge assertion was made relative to the pre-existing badge count for the same reason.
- **Point 4:** repeated `confirmOrder()` now reports “Pesanan ini sudah dikonfirmasi sebelumnya. Nilai pesanan tidak diubah.” instead of claiming a new confirmation; price remains idempotent.
- **Point 5:** `HandlingWorkflow::state()` treats an inquiry whose order is `dibatalkan` as `cancelled`, so it leaves the unresolved inbox instead of showing `converted`.
- **Point 6:** `Inquiry` no longer auto-stamps `consent_at`; only customer-consent paths (WhatsApp bot, website, public form) set it, staff-created inquiries stay null. New migration `2026_11_28_000001_qa_followup_schema` makes `inquiries.consent_at` nullable, adds `inquiries.submitted_phone` index, and adds the missing `whatsapp_bot_messages.media_id` column to match the model. Verified up/down on the test DB.

**Deployment note:** the new migration is **Pending** on the configured production database. Apply it together with this code deployment — the code no longer fills `consent_at` for staff-created inquiries, so a code-only deploy against the old NOT NULL column would fail. Production data was not migrated or modified during this work.

Verification after fixes: `php artisan test` **88 passed / 1134 assertions** (10 new regression cases in total across this audit), `npm run build` passed, migration rollback/reapply on the test DB passed.
