# 07 — Implementation Plan

> **Scope change 2026-12-07 (owner decision, see `docs/08` decision log):** Department Returns, Supplier Returns and Stock Verification are **removed from the product** (code, screens and tables deleted). Any section below that describes them, their approvals, stock adjustments from counts, or "net of returns" consumption is **superseded**: consumption is now posted Outward value only, and stock changes only through Opening Stock, Inward and Outward. The Stock Management menu is: Opening Stock, Inward, Outward, Stock Ledger.

> **UI technology (owner decision 2026-12-07, completed Milestone 9):** this plan was written for Filament. The UI was rebuilt on TallStackUI + Livewire under `/app` and Filament was removed; read every "Filament" mention below as "the application's Livewire screens". The migration record is `docs/09` and `docs/10`.

Build the application locally in small, testable increments. Do not ask Claude Code to generate every module at once.

## Phase 0 — Repository and environment verification

Tasks:

- Inspect the existing project folder and Git status.
- Confirm PHP, Composer, Node/npm, Git and MariaDB versions.
- Confirm Laravel 13 and Filament 5 are installed in the local project.
- Configure a dedicated local database.
- Confirm `.env` is ignored by Git.
- Review all project documentation.

Acceptance checks:

- Local app boots without errors.
- Database connection succeeds.
- Filament panel route is registered.
- Frontend assets can be built.
- No Hostinger credentials are present in the local environment or repository.

## Phase 1 — Application foundation and access control

Tasks:

- Inspect Filament's current panel provider and authentication setup.
- Establish the two roles: Admin and Stores Operator.
- Implement role/permission checks using a clear, maintainable approach.
- Create the first Admin account through a controlled setup process.
- Implement user administration foundations and account Active/Disabled state.
- Implement secure invitation lifecycle only after mail configuration is available.
- Establish audit logging primitives for security-sensitive actions.
- Implement light/dark theme configuration and base application navigation.

Acceptance checks:

- Admin can access Admin-only pages/actions.
- Stores Operator cannot access Admin-only pages/actions by direct URL or crafted request.
- Disabled account cannot continue using an active session.
- Passwords are securely hashed.
- Sensitive actions produce audit events.
- No employee login or Employee Master exists.

## Phase 2 — Master Management

Suggested build order:

1. UOM Master
2. Categories and approval lifecycle
3. Departments
4. Machines and Department-Machine relationship
5. Suppliers and approval lifecycle
6. Items and approval lifecycle

Acceptance checks:

- Generated codes are unique.
- Stores Operator-created Category/Item/Supplier records require Admin approval.
- Admin-created records can be directly approved.
- Only approved masters are available in normal transactions.
- Item UOM is selected from UOM Master.
- A Machine can be associated with multiple Departments.
- No Employee Master or unwanted technical Item fields are present.

## Phase 3 — Stock ledger foundation and Opening Stock

Tasks:

- Design and implement immutable posted stock movement architecture.
- Define quantity precision and monetary decimal precision.
- Implement Opening Stock single entry and bulk import with template/preview/validation.
- Implement item balance calculation and Admin-only valuation access.

Acceptance checks:

- Draft opening data does not affect stock.
- Posted Opening Stock changes stock quantity and establishes value/WAC.
- Ledger entries are traceable to their source.
- Invalid rows in bulk import are reported without silently corrupting accepted rows.

## Phase 4 — Inward

Tasks:

- Build multi-item Inward form and header/line workflow.
- Record Supplier, invoice number/date and notes.
- Capture quantity and item total per line; calculate effective unit cost.
- Implement Draft and Save & Post.
- Implement WAC for normal chronological receipts.

Acceptance checks:

- Draft does not change stock.
- Posted Inward changes stock and valuation exactly once.
- Multi-line voucher posts atomically.
- No invoice file upload is required.
- Stores Operator cannot see monetary unit cost/WAC.

## Phase 5 — Outward

Tasks:

- Build multi-item Outward voucher.
- Department mandatory; Requested By is plain text; Issued By is authenticated user.
- Machine optional but, when selected, must be associated with Department.
- Require voucher attachment.
- Implement Draft and Save & Post.
- Prevent negative stock and snapshot issue valuation.

Acceptance checks:

- Draft does not change stock.
- Missing voucher attachment blocks posting.
- Insufficient stock blocks the whole voucher.
- Machine/Department mismatch blocks saving/posting.
- Posting creates correct ledger movements and audit records.

## Phase 6 — Returns and Physical Stock Verification

Tasks:

- Department Return with original Outward reference and accepted/rejected quantities.
- Supplier Return with original Inward reference, Admin approval and separate dispatch posting.
- Physical count entry, Admin approval and adjustment posting.

Acceptance checks:

- Department Return accepted + rejected equals received.
- Return quantity cannot exceed remaining eligible quantity.
- Only accepted Department Return quantity restores usable stock.
- Supplier Return does not deduct stock until separate posting.
- Stock Verification does not change stock until Admin-approved posting.

## Phase 7 — Cost Centre Management

> Delivered inside Reports → Consumption Analysis (charts and filters; the table-grouping selector was dropped 2026-12-08); the standalone Cost Centre screen was removed 2026-12-08.

Tasks:

- Department consumption.
- Machine consumption.
- Machine Not Specified reporting bucket.
- Item/category/time analysis.

Acceptance checks:

- Department net consumption equals Outward value less accepted Department Return value.
- Supplier Returns, Opening Stock and adjustments are excluded from Department Consumption.
- Machine allocations remain inside the selected Department.
- Cost Centre pages and monetary values are Admin-only.

## Phase 8 — Reports and Dashboard

Tasks:

- Current Stock, Inward, Outward, ledger, returns, verification/adjustment and consumption reports.
- Month-wise, year-month-wise and financial-year summaries.
- Custom date range and relevant filters.
- Excel/PDF exports with Export Filtered and Export All.
- Role-specific dashboards.

Acceptance checks:

- Report values reconcile with posted ledger movements.
- Date filters and other filters apply consistently to screen, chart and export.
- Stores Operator exports contain no monetary data.
- Dashboard remains operational and does not duplicate the detailed Reports module.

## Phase 9 — Administration completion

Tasks:

- Notifications and configurable notification email.
- Full audit trail views and filtering.
- Admin-only Recycle Bin with safe restore/permanent-delete controls.
- System settings.
- Daily database/document backup to Cloudflare R2.
- Backup restore test.

Acceptance checks:

- All required events create audit records.
- Masters referenced by posted transactions cannot be hard-deleted.
- Notifications go to configured recipients.
- Backup can be restored in a test environment.

## Phase 10 — Quality review and deployment

Tasks:

- End-to-end test scenarios for both roles.
- Permission and data-leak review.
- Stock concurrency and negative-stock tests.
- WAC and returns valuation reconciliation.
- File access/security review.
- Performance and hosting resource check.
- Production deployment checklist and migration/rollback plan.

Only after approval should the application move to Hostinger pilot/production.

## Working rule

After each phase, demonstrate the completed workflow and obtain the owner's review before starting a dependent phase. Unrelated work may proceed while a confirmation checkpoint remains open, but do not code behavior that depends on an unconfirmed financial or stock policy.
