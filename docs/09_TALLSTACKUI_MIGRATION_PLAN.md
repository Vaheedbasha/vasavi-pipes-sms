# 09 — Filament 5 → TallStackUI 4 UI Migration Plan (DRAFT FOR OWNER REVIEW)

Status: **implemented.** Approved 2026-12-07 and completed through Milestone 9 (Filament removed). This file is kept as the record of the plan; the day-to-day rules are in CLAUDE.md and docs 05, and the per-milestone results are in `docs/10_MODULE_VERIFICATION.md`.

## 1. Existing application architecture (audit)

| Layer | What exists | Size |
|---|---|---|
| Stack | PHP 8.4, Laravel 13.17, Filament 5, Livewire 4 (via Filament), Tailwind 4, Vite 8, MariaDB; PhpSpreadsheet, dompdf, Flysystem S3 (R2 backup) | — |
| Business services (UI-independent) | `InwardService`, `OutwardService`, `DepartmentReturnService`, `SupplierReturnService`, `StockVerificationService`, `OpeningStockService/Importer`, `StockLedger` (WAC), `ConsumptionReport`, `AuditLogger`, `BackupService`, `RecycleBin`, `DashboardData`, `DemoDataManager`, `ReportExporter`, 5 analytics services + `AnalyticsFilters/Context` | ~4,050 lines |
| Report definitions | `app/Reports/*` (13 detailed reports via `ReportRegistry`) | ~860 lines |
| Models / policies / enums / concerns | 26 models, 18 policies, 6 enums, 4 concerns (`HasApprovalWorkflow`, `GeneratesCode`, `Recyclable`, `Auditable`) | — |
| Database | 34 migrations; schema has **no Filament-specific tables** (only Laravel `notifications`, `sessions`, `cache`, `jobs`) | — |
| Non-Filament routes | `/` redirect, 2 private attachment routes, `/up` | — |
| Filament UI | 16 Resources (3,251 lines), 11 custom Pages (873), 52 analytics widget/chart classes (2,806), 8 dashboard widgets (392), support/concerns/auth (264), 11 Blade views, 343-line theme CSS | ~7,600 lines |
| Tests | 276 test methods, PHPUnit (no Pest, no Playwright). **245 of them drive Filament/Livewire pages**; ~31 are pure service/model/command tests | — |
| Deployment | Git → Hostinger, `deploy/deploy.sh`; built assets committed (no Node on server); runs `filament:assets` and `filament:cache-components` | — |

Finding: **the approved business rules already live in services and models, not in Filament.** Posting, reversal, WAC valuation, approvals, audit, backups, reports and exports are UI-agnostic. The Filament layer is largely adapter code.

## 2. Filament dependency and migration-impact report

### 2.1 Filament-coupled code outside `app/Filament/`
| File | Coupling | Action |
|---|---|---|
| `Models/User.php` | `FilamentUser::canAccessPanel` | Replace with a plain `canAccessApp()` + middleware |
| `Services/Notifier.php` | `Filament\Notifications` database notifications | Rewrite on Laravel Notifications (same `notifications` table); new bell component |
| `Services/AnalyticsExporter.php` | Instantiates Filament `ChartWidget`/`StatsOverviewWidget` classes to read chart data | **Largest extraction:** move chart data/options into UI-agnostic `ChartDefinition` classes |
| `Providers/AppServiceProvider.php` | Filament table defaults | Delete at removal |
| `Http/Middleware/ForcePasswordChange.php` | Filament panel URL | Point at new profile route |
| `Services/StockVerificationService`, `SupplierReturnService` | Import Filament Notification/Action for notifications | Move to `Notifier` |
| `Providers/Filament/AdminPanelProvider.php` | Panel registration | Delete at removal |

### 2.2 Logic embedded in Filament classes that must be extracted first
1. **Validation**: ~96 rule/required/min/max calls inside form schemas → Livewire 4 Form objects / `FormRequest`-style rule classes, one per document type.
2. **Derived-field behaviour** (item → category/UOM autofill, line defaults, read-only totals) → form-object methods.
3. **Status-conditional action visibility and authorisation** (Post, Reverse, Approve, Reject, Submit, Deactivate) → policy methods + model/service `can*()` helpers (policies already exist; visibility rules need centralising).
4. **Chart/analytics shaping** in 52 widget classes: data building, `relevantFor()` filter-awareness, chart type/options, descriptions, "Showing: …" context → `ChartDefinition` classes + shared Chart.js options.
5. **Table definitions** (columns, searchable/sortable, filters, eager loads, record actions) in each Resource → per-screen Livewire table classes using a shared `DataTable` concern.
6. **Attachment handling** (`SavesOutwardAttachments`, `SavesReturnAttachments`, `ReturnAttachmentField`) → `AttachmentService` (validation: PDF/JPG/PNG, 5 MB, ≤5 files; private storage unchanged).
7. **System Settings / Reports Hub / Report Viewer** page logic → plain Livewire components.

Service methods called by these actions (`OutwardService::post`, `$record->approve()`, etc.) are reused unchanged.

### 2.3 Filament features with **no direct TallStackUI equivalent** (must be built)
| Filament feature | Replacement |
|---|---|
| Resource/Panel routing, auth, SPA mode | Explicit Livewire routes, `auth` + role middleware, `wire:navigate` |
| Table engine: filters form, active-filter chips, column manager, bulk actions, per-page, URL-bound state | Reusable `DataTable` Livewire concern + `<x-sms.filter-bar>` + chips; TallStackUI `<x-table>` as the presentation layer |
| Repeater (line items) | Custom `LineItems` Livewire/Alpine component (add/remove/duplicate, server-side item lookup, live totals) |
| Database-notification bell, global search | Custom Livewire bell; TallStackUI Command Palette for search |
| Login / profile / forced password change pages | Custom pages with TallStackUI `Input`, `Password`, `Button` |
| Filament Notification (toasts) / confirm actions | TallStackUI `Toast` and `Dialog` via the `Interactions` trait |
| Dashboard widgets | Livewire components with `Stats`, `Card`, Chart.js |

## 3. TallStackUI compatibility assessment

Verified (not assumed):
- `composer require tallstackui/tallstackui:^4 --dry-run` resolves **v4.9.0** on this project with no conflicts. Requirements: PHP ^8.1, Laravel 10–13, **Livewire ^4.3** (already installed via Filament), Tailwind 4 stylesheet (`css/v4.css`).
- TallStackUI MCP documentation shows 80+ components, including those we need: **Layout, Sidebar (collapsible), Header, Table, Select Styled (searchable/server-side), Date Picker, Currency, Number, Password (strength + caps-lock), Textarea, Upload (Livewire), Modal, Slide, Dialog, Toast, Dropdown, Tab, Step, Badge, Card, Stats, Breadcrumbs, Command Palette, Theme Switch, Skeleton states.**
- Soft customisation via `TallStackUi::customize()` lets the approved tokens be applied centrally.

Gaps / risks:
- **Table**: sorting, search, pagination, row selection and expandable rows exist; filters-with-chips, column visibility and bulk-action framework do not → built by us (see 2.3). *Largest UI engineering item.*
- **Chart**: TallStackUI's `<x-chart>` is a dependency-free SVG chart (area, line, bar, pie, donut, stacked, secondary axis, tooltip, legend). It does **not** offer horizontal bars, waterfall/floating bars or on-bar value labels, all used in our Top-N and Stock Bridge charts, and our PDF export snapshots a canvas. **Recommendation: keep Chart.js** (one engine, one visual language, one export path) wrapped in a single `<x-sms.chart>` Blade component styled to the design tokens. `<x-chart>` may be used for trivial sparkline-type visuals only if it stays visually consistent.
- **No Repeater**: line-item forms are the highest-risk screens (Inward/Outward/Returns/Verification/Opening Stock). They get their own design review and tests.
- Tailwind: coexistence of Filament's compiled theme and TallStackUI's Tailwind 4 build is feasible with separate Vite entries.
- Deployment: no change to the Hostinger model (assets built locally and committed).

Verdict: **feasible.** Cost is dominated by rebuilding table behaviour, line-item forms, notification bell and charts' integration, not by business logic.

## 4. Proposed UI architecture

- **Build beside, not over.** New UI lives under a separate route group and Vite entry while Filament keeps serving `/admin` and stays deployable. Both share models, services, policies and the session guard. Filament is removed only at the final gate (Milestone 9) after verification.
- **Branch:** `feature/tallstackui-ui` (main stays releasable for urgent fixes).
- **Namespaces:** `App\Livewire\{Auth,Admin,Masters,Stock,Reports,Dashboard}`; `App\View\Components\Sms\*` (design-system wrappers); `App\Support\Charts\*` (ChartDefinitions); `App\Forms\*` (Livewire Form objects).
- **Design system (`<x-sms.*>` wrappers over TallStackUI):** `page-header`, `data-table` + `filter-bar` + `filter-chips`, `status-badge` (text + icon, never colour alone), `line-items`, `document-header`, `confirm-action`, `chart-card`, `kpi`, `empty-state`, `form-section`. Tokens set once through `TallStackUi::customize()` and Tailwind `@theme` (Deep Navy #142B4A, Primary Blue #2457C5, Accent Orange #F28C28, background #F4F7FB, text #172B4D, success #15803D, warning #B45309, danger #B42318). **No token changes without approval. Dark palette is still unapproved and will be proposed in the design-system milestone.**
- **Authorisation:** policies remain the single source of truth; every Livewire action calls `$this->authorize()`; nav items filtered by the same policies; admin-only data never loaded for Operators (current "money columns replaced by 0 in SQL" rule is preserved in the services).
- **Quantity-only rule for Operators** stays enforced in services, not in Blade.

### 4.1 Global navigation and application shell
- Left sidebar (TallStackUI Layout/Sidebar), Deep Navy, collapsible to an icon rail; mobile = slide-over.
- Groups (existing six): Dashboard · Stock Management (Opening Stock, Inward, Outward, Department Returns, Supplier Returns, Stock Verification, Stock Ledger) · Master Management (UOM, Categories, Departments, Machines, Suppliers, Items) · Cost Centre Management · Reports (Overview, 6 analyses, Detailed Reports) · Administration & Control (Users, Audit Trail, Recycle Bin, Settings; Admin only).
- Top bar: sidebar toggle, breadcrumbs, command-palette search (Ctrl K), theme switch (persisted per user), notification bell, user menu showing role.
- Page header pattern: title + one-line purpose + one primary action; secondary actions in a menu.
- Wireframes: see the preview shown with this plan (sign-in and shell).

## 5. Page-by-page UX methodology (applies to every screen)
1. **Purpose brief** (who, goal, decisions, key actions) — written from docs 01–04, not from the old Filament layout.
2. **Information architecture** (first / secondary / emphasised; card vs table vs chart vs form vs modal).
3. **Interaction spec** (primary/secondary actions, search/filter/sort/paginate, validation, confirmations, toasts, loading/empty/error/disabled states).
4. **Wireframe/preview shown to the owner → approval gate.** No code before approval.
5. **Implementation** with automated tests written alongside.
6. **Acceptance gate** (section 7). Screens are **not** forced into one template: e.g. a document screen (Outward voucher) uses a header + line-items + totals + action bar; a master screen uses table + slide-over form; analytics uses filter bar + one chart per row; administration uses compact tables with audited actions.

## 6. Testing strategy
**Functional**
- Keep all service/model/command tests unchanged (≈31). Re-express the ~245 Filament-bound tests as Livewire component tests against the new screens, written per module (permissions, validation, persistence, calculations, state transitions, exports).
- Add: route-smoke test for every new page × both roles (pattern already proven in `PanelSmokeTest`), role-matrix tests, Operator-never-receives-cost-data tests.
- Test tooling: PHPUnit (Pest not installed; adding it is optional and only if approved).

**Visual / browser**
- Viewport matrix per screen: 1440×900, 1366×768, 768×1024, 390×844, 360×800, in light and dark. Checks: no overflow/clipping/overlap, nav and modals intact, tables scroll in a controlled container, chart labels legible, console clean, no failed network requests, Laravel log clean, build output clean.
- Tooling: the in-app browser (resizable viewport, screenshots, console/network readers) is available now. **Playwright is not installed**; automated cross-viewport regression would need `@playwright/test` + a Chromium download (needs your approval). Recommended, because it makes the matrix repeatable instead of manual.
- Rule: a screen is only reported "visually tested" if I have inspected its rendered output at each size; unverifiable items are reported as **Blocked**, not Passed.

## 7. Module acceptance gate
Per module: relevant tests green → functional browser pass → visual pass at 5 sizes (light+dark) → defects fixed and re-tested → Admin and Operator permission check → docs + checklist (`docs/10_MODULE_VERIFICATION.md`) updated with evidence. Statuses: Passed / Failed / Blocked / Not Applicable. No module closes with a critical open defect.

## 8. Migration plan (protects logic and data)
**Guarantees:** no deletion of Filament code, migrations or data until Milestone 9; no schema change is required by the UI swap (any needed one would be additive and approved); services, policies and models remain the source of truth; existing 276 tests keep running on the Filament UI until removal.

| # | Milestone (your sequence) | Content | Gate |
|---|---|---|---|
| 0 | Foundations (no visible change) | Install TallStackUI beside Filament; Tailwind/Vite entry; design tokens; `<x-sms.*>` kit + living style-guide page; extract Filament-coupled code (Notifier, User contract, ChartDefinitions skeleton, attachment service); Playwright/visual harness | Existing suite green; style guide approved |
| 1 | Authentication + application shell | Login, force-change/profile, sidebar, top bar, theme, bell, toasts/dialogs | **First screen design review (this document)** |
| 2 | Roles and permissions | Role/policy middleware, nav filtering, Livewire authorisation helpers, tests | Role-matrix tests |
| 3 | Administration | Users (create/reset/role/disable), Audit Trail, Recycle Bin, Settings (backups, demo data) | Per page |
| 4 | Master Management | UOM, Categories, Departments, Machines, Suppliers, Items + approvals; establishes `DataTable` pattern | Per page |
| 5 | Stock Management | Stock Ledger first (read-only table), then Opening Stock (+import), Inward, Outward; establishes `LineItems` pattern. (Returns and Stock Verification removed 2026-12-07.) | Per document type |
| 6 | Cost Centre | Consumption screen | — |
| 7 | Analytical Reports | `<x-sms.chart>` system (bar, line, pie), 4 analytics pages: Stock, Inward, Consumption, Financial Year Comparison, Excel/PDF exports on `ChartDefinition`s. (Overview, Returns, Verification and Detailed Reports dropped 2026-12-07.) | Per page + export checks |
| 8 | Dashboard | Operational summary: stock value, low stock, pending approvals (Items, Categories, Suppliers) with links, month Inward vs Outward, consumption by Department (all departments), recent movements; every figure links to its report and the page exports to PDF; Operator view has no money | — |
| 9 | Integration, security, cutover | Full regression, security tests, remove Filament (code, assets, deploy steps), amend CLAUDE.md/docs, deploy | Owner sign-off |

Deployment: new UI is not deployed to the live site until you approve a milestone; the live Filament system keeps working meanwhile.

## 9. Decisions requested from the owner
1. **Approve the "build beside, remove at the end" strategy** (vs. big-bang replacement).
2. **Charts:** keep Chart.js behind one styled wrapper (recommended) or restrict to TallStackUI `<x-chart>` (drops horizontal bars, waterfall and canvas-based PDF capture).
3. **URLs:** keep the `/admin` prefix at final cutover, or move to the site root.
4. **Playwright:** approve installing `@playwright/test` + Chromium as a dev-only dependency for the viewport/regression matrix.
5. **First screens:** approve the sign-in page and application shell wireframes (or request changes).
6. **Dark palette:** I will propose a dark palette derived from the light tokens in Milestone 0 for approval (open item since Phase 1).
7. CLAUDE.md §2 and docs 05 §10 currently mandate Filament; confirm I should amend them as part of Milestone 0.
