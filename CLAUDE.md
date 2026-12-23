# Claude Code Project Instructions — Vasavi Pipes SMS

## 1. Project identity

You are working on **Vasavi Pipes Stores Management System (SMS)**, a private, browser-based internal business application for the stores and inventory operations of a pipe-manufacturing factory. It is a personal portfolio project; all demo data is fictional.

This is a **web application**, not a public marketing website. Do not build public-facing pages, a customer portal, an employee self-service portal, or a mobile-native app unless the project author explicitly requests one.

Before making changes, read these files in order:

1. `README.md`
2. `docs/01_PROJECT_REQUIREMENTS.md`
3. `docs/02_MODULES_AND_WORKFLOWS.md`
4. `docs/03_DATA_MODEL.md`
5. `docs/04_AUTHORIZATION_AND_APPROVALS.md`
6. `docs/05_UI_UX_GUIDE.md`
7. `docs/06_SECURITY_AND_DEPLOYMENT.md`
8. `docs/07_IMPLEMENTATION_PLAN.md`
9. `docs/08_CONFIRMATION_CHECKPOINTS.md`

Treat these files as the project's source of truth. If code, an old comment, a generated scaffold, or a previous assumption conflicts with them, stop and explain the conflict instead of silently changing the business rule.

## 2. Technology stack — do not change without approval

- PHP 8.3 or later
- Laravel 13
- TallStackUI 4 for the application UI (approved by the project author 2026-12-07, replacing Filament 5; see `docs/09_TALLSTACKUI_MIGRATION_PLAN.md`)
- Filament has been removed (Milestone 9). Do not reinstall it or add Filament screens; every screen is a Livewire component under `/app`.
- Livewire 4
- Alpine.js 3
- Chart.js behind a single styled wrapper component for analytical charts
- Tailwind CSS 4 with the approved Vasavi design tokens
- MariaDB (MySQL-compatible)
- Vite for frontend asset compilation
- Composer for PHP dependencies
- Node.js/npm for frontend asset tooling

Build the UI as Livewire components using TallStackUI components wrapped in the project's `<x-sms.*>` design-system components, with Laravel Policies for authorization. Business logic stays in services/models, never in UI classes. Every page follows the page-purpose-first design process and the module acceptance gate in `docs/09_TALLSTACKUI_MIGRATION_PLAN.md` (design reviewed before coding; tested at 1440x900, 1366x768, 768x1024, 390x844 and 360x800 in light and dark). Do not create a React/Next.js frontend.

Do not introduce Docker, Redis, microservices, a Node.js backend, or other infrastructure without explicit approval. Keep V1 practical for a small factory stores team and the planned Hostinger deployment.

## 3. Core business rules that must not be violated

- There are two built-in roles, `Admin` (full access, locked) and `Stores Operator` (editable), plus any custom roles an Admin creates under Administration > Roles (project author decision 2026-12-23; see `docs/04`). A custom role is a set of module/action permissions and a Money permission; it can never reach the Admin-only areas (Users, Roles, Settings, Audit Trail, Recycle Bin, backups).
- There is no Employee Master and no employee login/self-service module.
- `Requested By` on an Outward voucher is a manual text field, not an Employee relation.
- Department is mandatory on Outward; Machine is optional.
- One Machine may be associated with multiple Departments.
- Stock is changed only by successfully posted stock movements. Drafts never affect stock.
- Do not allow negative stock.
- Posted transactions must not be silently edited or deleted. Corrections use a recorded reversal/adjustment process.
- Every stock movement records the user and timestamps, including transaction date and actual system-entry timestamp.
- Item UOM is selected from the centrally maintained UOM Master; do not allow free-text UOM entry on transactions.
- An Item has one fixed UOM. Do not implement automatic UOM conversion in V1.
- Item current stock and WAC are calculated from the ledger; they are not ordinary manually editable item fields.
- **Removed from the product (author decision 2026-12-07, `docs/08`):** Department Returns, Supplier Returns and Stock Verification. Do not rebuild them. Stock changes only through Opening Stock, Inward and Outward (and Admin reversals of posted vouchers). Their old ledger rows were purged (2026-12-08); the ledger holds only Opening Stock, Inward, Outward and Reversal movements.
- Wrong posted Inward/Outward entries are corrected by an Admin reversal with a reason, then re-entry. Nothing posted is silently edited or deleted.
- Department consumption value = posted Outward value (valued at the Outward WAC). Opening Stock and Inward are not consumption.
- Cost Centre, analytics and the dashboard therefore read Outward only.
- Admin can view monetary valuation and consumption information. Stores Operator operational screens are quantity-focused and must not expose monetary cost reports or item cost values.
- Admin approval is required for Store Operator-created Category, Item and Supplier records; any one Admin approval is sufficient.
- Normal daily Inward and Outward transactions do not require Admin approval.
- Do not add invoice image/PDF capture for Supplier Inward. Supplier name/details and invoice number/date are recorded, but invoice document capture is not required.
- Outward voucher attachment is mandatory.

## 4. Working method

- Work in small, testable phases. Do not generate the entire system in one response or one large code change.
- At the start of a task, state which requirement and phase you are implementing.
- Inspect the existing project before changing files. Do not overwrite working files or scaffold a second Laravel project.
- Propose a short implementation plan, then implement only the approved scope.
- Use migrations, models, relationships, policies, validation, services/actions and automated tests where appropriate.
- Make database constraints enforce critical integrity rules in addition to UI validation.
- Prefer explicit, readable code over clever abstractions.
- Use database transactions for multi-line stock posting and valuation changes.
- Never trust a submitted total, balance, role or ownership value from the browser; recalculate and authorize on the server.
- Do not put secrets, credentials, private keys, real company records or production database details in source control or Markdown files.
- Do not run destructive commands, reset databases, drop tables, delete uploads or rewrite Git history without asking the project author first.
- Do not use production/Hostinger data for local development. Local development must use a separate local database.
- Never expose `.env`, `vendor`, `storage`, `bootstrap`, source code or private documents through the web root.

## 5. UI implementation principles

Follow `docs/05_UI_UX_GUIDE.md`. Build a professional, compact business application with persistent/collapsible navigation, a useful top bar, clear page headings, dense but readable tables, filters, search, pagination, useful empty/error/loading states and responsive layouts. Support light and dark themes with a persisted user preference.

Use the approved design tokens. Do not invent a new color system or radically change the interface style from one module to another.

## 6. Handling unresolved requirements

Read `docs/08_CONFIRMATION_CHECKPOINTS.md`. If a feature depends on a checkpoint that is not confirmed, do not guess. Implement only the parts that do not depend on the open decision, and ask the project author a concise question before implementing the affected behavior.

Do not turn a confirmation checkpoint into a blocker for unrelated work. For example, the authentication foundation and basic master screens can be built while the final backdated-WAC policy is still being confirmed.

## 7. Completion criteria for every task

Before calling a task complete:

1. Run the relevant automated tests.
2. Run Laravel's relevant checks (for example migrations/status, route checks, Pint if installed, and frontend build when applicable).
3. Report files created/changed, commands run, test results and any remaining issue.
4. Update the relevant Markdown documentation if an approved requirement or decision changes.
5. Do not claim a feature is complete merely because its screen renders; verify permissions, validation, data integrity and workflow behavior.

## 8. First instruction

Start by inspecting the repository and installed package versions. Do not write application code until the project author has reviewed the project plan and the local environment is confirmed. Then implement Phase 1 in `docs/07_IMPLEMENTATION_PLAN.md` in small steps.
