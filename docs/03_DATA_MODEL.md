# 03 — Logical Data Model

> **Scope change 2026-12-07 (owner decision, see `docs/08` decision log):** Department Returns, Supplier Returns and Stock Verification are **removed from the product** (code, screens and tables deleted). Any section below that describes them, their approvals, stock adjustments from counts, or "net of returns" consumption is **superseded**: consumption is now posted Outward value only, and stock changes only through Opening Stock, Inward and Outward. The Stock Management menu is: Opening Stock, Inward, Outward, Stock Ledger.

This is a logical design guide, not a demand to create every table in one migration. Inspect Laravel conventions and propose the concrete schema before implementation. Preserve stock traceability and monetary visibility restrictions.

## 1. Core entities

### Authentication and governance

- `users` — name, email, password hash, account status, invitation/activation metadata and timestamps.
- Role assignment — exactly Admin and Stores Operator. Use a well-maintained role/permission approach compatible with Laravel policies; obtain approval before adding a role/permission package.
- `invitations` (or equivalent) — invited email, assigned role, secure token hash, expiry, used timestamp, inviter and status.
- `audit_logs` — actor, action, subject type/id, timestamp, request metadata where appropriate, before/after snapshots.
- `notifications` — framework notifications and delivery status where needed.

### Masters

- `categories` — generated code, name, description if retained, approval status, creator, approver and timestamps.
- `uoms` — code/name/label and active status; Admin-managed.
- `items` — generated code, name, category, fixed UOM, minimum stock, approval status and lifecycle metadata.
- `suppliers` — generated code, name and owner-approved supplier contact/tax/address fields, approval status and lifecycle metadata.
- `departments` — code and name.
- `machines` — code and name.
- `department_machine` — pivot associating one Machine with one or more Departments.

### Stock transaction headers and lines

Use explicit transaction header/line tables or a consistent, well-justified polymorphic design. Prefer explicit tables when they improve integrity and readability.

- `opening_stock` / opening stock lines — item, quantity, total value, transaction date, entry actor and posting metadata.
- `inward_transactions` — supplier, invoice number/date, notes, transaction date, status, creator, poster and timestamps.
- `inward_lines` — item, quantity, UOM snapshot/reference, item total amount, derived unit cost/value snapshot.
- `outward_vouchers` — voucher number/date, Department, manual Requested By text, Issued By user, status, attachment reference, posting metadata.
- `outward_lines` — item, quantity, UOM snapshot/reference, optional Machine, quantity/value snapshots and original line references.
- `department_returns` — original Outward reference, Department, received/accepted/rejected quantities, reason, inspection remarks and posting metadata.
- `supplier_returns` — supplier, original Inward reference, reason, supporting note reference, approval metadata and separate dispatch/post metadata.
- `stock_verifications` — count session/reference, item, system quantity snapshot, counted quantity, variance, reason, submitted/approved/posted metadata.
- `stock_adjustments` — signed quantity delta, reason, source verification/correction reference, actor and posting metadata.

### Ledger and valuation

- `stock_movements` — immutable posted movement rows with item, movement type, source transaction/line, transaction date, actual entry/post timestamp, quantity in, quantity out, resulting quantity or a reproducible balance reference, actor and valuation fields restricted to Admin.
- `item_valuations` or equivalent — maintain the current WAC/stock value or a reproducible valuation state. Do not allow direct UI editing.
- Posted source transactions must remain traceable to their ledger movements.

### Files and settings

- `media`/attachments or an equivalent private-file metadata table for mandatory Outward voucher attachments and optional approved supporting evidence.
- `system_settings` — company profile, currency, timezone, financial year, reorder/email settings and backup configuration. Avoid storing raw credentials here unless encrypted using an approved secret-management mechanism.

## 2. Important relationships

- Category has many Items.
- UOM has many Items; each Item uses one fixed UOM in V1.
- Supplier has many Inward transactions and Supplier Returns.
- Department has many Outward vouchers and Department Returns.
- Department and Machine have a many-to-many relationship.
- Outward voucher has many Outward lines.
- Inward transaction has many Inward lines.
- Each Outward line references one Item and optionally one Machine.
- Department Return lines reference the original Outward line.
- Supplier Return lines reference the original Inward line where available.
- Each stock movement references the source transaction/line that caused it.
- Users are referenced as creators, submitters, approvers, posters and audit actors.

## 3. Data integrity rules

- Use foreign keys for master and transaction relationships.
- Use unique constraints for generated codes and voucher/reference numbers within the agreed scope.
- Validate quantity > 0 for normal stock movement lines.
- Prevent accepted + rejected Department Return quantity from differing from received quantity.
- Prevent returned Department quantity exceeding remaining returnable quantity.
- Prevent Supplier Return quantity exceeding eligible original Inward quantity, except for an explicitly approved legacy exception.
- Prevent Outward quantity from taking stock below zero.
- Prevent selecting a Machine not associated with the Outward Department.
- A posted transaction's original values and posted ledger movements must be immutable to normal users.
- Use database transactions and suitable locking when posting stock-sensitive multi-line vouchers.
- Store time values consistently and present them in Asia/Kolkata.
- Preserve decimal precision for quantities and monetary calculations according to the final supported UOM and currency precision; do not use binary floating-point for money.

## 4. Derived values

- Item current stock is derived from posted ledger movements.
- WAC/stock value is derived from approved valuation movements.
- Inward effective unit cost is derived from item total divided by quantity, subject to the confirmed landed-cost policy.
- Outward issue value is snapshotted at posting time.
- Accepted Department Return value uses the original Outward issue valuation.
- Supplier Return valuation uses the original Inward valuation.
- Department net consumption equals Outward value less accepted Department Return value.
- `Machine Not Specified` is a reporting bucket, not a user-created Machine master record.

## 5. Lifecycle/status concepts

Use clear, consistently named statuses. Exact enum/string values should be proposed before migrations are created. Expected lifecycle concepts include:

- Draft
- Submitted/Pending Approval
- Approved
- Rejected
- Posted
- Reversed/Corrected
- Active/Inactive
- Invited/Accepted/Expired/Disabled

Do not use one generic status field to represent unrelated state machines if that would make integrity or permissions ambiguous.

## 6. Confirmed Phase 3 decisions (project author, 2026-12-06)

- **Precision:** quantities 2 decimal places; monetary amounts 2 decimal places. Unit cost, WAC and the running stock value are kept at 6 decimal places internally (shown rounded to 2) so repeated rounding cannot drift. All arithmetic uses decimal strings (bcmath), never floats.
- **Ledger:** `stock_movements` rows are immutable and written only by `App\Services\StockLedger` inside a DB transaction with a row lock on `item_balances`. `item_balances` is a projection of the ledger (quantity, stock value, WAC) and is never edited from a screen.
- **Corrections:** an Admin-only reversal books an opposite ledger row with a mandatory reason; the original stays visible. An Opening Stock reversal is blocked if later movements exist for the item (use an adjustment instead).
- **Opening Stock:** allowed only for an item with no active stock history (an item whose opening was reversed may be re-entered). Transaction date may be backdated but not future; the actual entry timestamp is always recorded. Operators may enter the opening value as input but never see monetary values after saving.

### Phase 5 — Outward (implemented)

- `outward_vouchers` (code `OUT-0001`…), `outward_lines`, `outward_attachments`. Status Draft → Posted → Reversed; `created_by` is the Issued By user; `requested_by` is free text.
- `outward_lines.department_id` is a server-set copy of the voucher's Department. A composite foreign key `(department_id, machine_id)` → `department_machine` makes the database itself refuse a Machine not associated with the Department. A Machine association with Outward history cannot be removed.
- Posting issues each line at the current WAC via `StockLedger::issue()`, in one transaction (item id order). The per-line `unit_cost`, `issue_value` and `stock_movement_id` snapshot is written once and never recalculated (C3 interim: entry-order WAC, owner-accepted).
- Reversal (Admin, reason mandatory) returns the quantity at exactly the original issue value through a `Reversal` ledger row; the original voucher stays visible.
- Attachments: PDF (max 5 MB) or JPG/PNG (max 10 MB; a picture is shrunk to at most 1600 px, recompressed and stored as a one-page PDF, the original picture is not kept, see `AttachmentCompressor`), max 5 files, on the private `local` disk, type re-checked from file content, served only by `outward-attachments.show` for active signed-in users. Required to post (drafts may be saved without).
- Operators never receive `unit_cost` / `issue_value` (Admin-only columns, excluded from the Operator view query).

### Phase 6A — Department Returns (implemented)

- `department_returns` (code `DRT-0001`…) and `department_return_lines`. A return references one posted Outward voucher; each line references an Outward line through a composite FK `(outward_voucher_id, outward_line_id)`, so the database rejects a line from another voucher. The original voucher cannot be changed after creation.
- Database check: `accepted + rejected = received`, `received > 0`.
- Returnable quantity = issued quantity − received quantity (accepted + rejected) on posted, non-reversed returns. Enforced under row locks at posting.
- Posting re-adds only the accepted quantity (`MovementType::DepartmentReturn`) at the original Outward unit cost; the final accepted unit takes the remaining issue value so totals never drift. Rejected quantity never touches stock. `unit_cost` / `return_value` are Admin-only.
- Reversal (Admin, reason mandatory) removes exactly what was restocked and is blocked if a later movement exists for the item. An Outward voucher with a posted return cannot be reversed until the return is reversed.
- C5 (attachments on returns) is still open: no upload field exists yet.

### Phase 6B — Physical Stock Verification (implemented)

- `stock_verifications` (code `SVF-0001`…) and `stock_verification_lines`. Status Draft → Pending approval → Posted (approved) or Rejected. The adjustment is not a separate table: each line keeps its `stock_movement_id` and Admin-only `adjustment_value`.
- Submission snapshots `system_quantity` and `variance` (counted − system) and does not change stock. A reason is required for every non-zero variance. Counted figures are frozen after submission.
- Admin approval posts every non-zero variance in one transaction as `MovementType::Adjustment` (shortage issued at WAC, surplus received at WAC — interim policy C11), and is refused if it would make stock negative. Rejection needs a reason and is final.

### Local demo data

`php artisan sms:demo-data` loads fictional data for every module through the real services (local environment only; refuses if items already exist). It creates a demo Stores Operator and prints its generated password once.

### Phase 6C — Supplier Returns (implemented)

- `supplier_returns` (code `SRT-0001`…) and `supplier_return_lines`. Status Draft → Pending approval → Approved → Posted (dispatched) → optionally Reversed; or Rejected (final). Each line references an Inward line through a composite FK `(inward_transaction_id, inward_line_id)`; there is no legacy/Opening Stock exception (C4 confirmed).
- Quantity held by pending, approved and posted returns counts against the Inward line (returnable quantity). Rechecked at submit, approve and post under a lock on the Inward voucher. An Inward with such a return cannot be reversed.
- Submit and Admin approval never change stock. The separate Post Return action (Operator or Admin, with a dispatch date) issues stock at the ORIGINAL Inward unit cost; the last returned unit takes the remaining line value. Insufficient stock refuses the post. Admin may reverse a posted return (reason mandatory), restoring the exact value.
- `return_attachments` (polymorphic) holds optional supporting files for both Department Returns and Supplier Returns (C5 confirmed optional): PDF/JPG/PNG, 5 MB, up to 5, private disk, served by `return-attachments.show`.
- `php artisan sms:demo-data --supplement` adds Supplier Return samples to an already-loaded local demo set.

### Phase 7 — Cost Centre Management (implemented)

> 2026-12-08: `AppServicesConsumptionReport` and the Cost Centre screen were removed; `ConsumptionAnalytics` (Outward-only) is the single consumption engine. The text below is historical.

- No new tables: `App\Services\ConsumptionReport` reads posted `outward_lines` (issue snapshot) and posted `department_return_lines` (accepted quantity at the original Outward cost) directly. Net consumption = Outward value − accepted return value; reversed vouchers/returns, Opening Stock, Inward, Supplier Returns and Adjustments are never read.
- Period rule: an Outward counts in the period of its transaction date, a return in the period of its own date (a later return can make a later period negative).
- Views: Department → Machine, Department, Machine, Item, Category, Month. Filters: date range (default current financial year from 1 April), Department, Machine (including "Machine Not Specified"), Category, Item. A shared machine is always allocated inside the Department of each Outward line.
- Admin only: the page, its navigation entry and the service itself refuse Stores Operators.

### Phase 8A — Role-specific dashboards (implemented)

- No new tables. `App\Services\DashboardData` supplies the figures; valuation and approval queues refuse non-Admins at the service layer.
- Admin: active items, stock valuation, low-stock alerts, pending master approvals (by type), pending Supplier Returns and Stock Verifications, approval queues with links, all drafts, low-stock list, recent movements, quick actions.
- Stores Operator: active items, low-stock count, own drafts, own pending/rejected submissions (with rejection reason), low-stock list, recent movements, quick actions. No monetary value is computed or rendered for Operators.
- Low stock = approved, active item with a minimum stock above zero whose on-hand quantity is at or below it (no ledger balance counts as zero).

## Phase 8B — Reports (viewing)

- `app/Reports/*`: one class per report (`Report` base + `ReportRegistry`). Reports: Current Stock, Inward, Outward, Department Returns, Supplier Returns, Stock Verification, Stock Ledger (all roles; money columns flagged `admin` are never selected for Operators) and Department / Machine / Item / Month-wise / Year-month / Financial-year Consumption (Admin-only; financial year starts 1 April).
- UI: `Reports > All Reports` hub and a generic viewer at `/admin/reports/{report}` with period, category, item, department, machine (incl. "Machine Not Specified"), supplier, status, movement type and low-stock filters, search, sorting and pagination.
- `Report::cursor()` streams every matching row for the Phase 8C Excel/PDF exports (Export Filtered / Export All).

## Phase 8C/8D — Exports, charts and UI polish

- `App\Services\AnalyticsExporter`: Excel (PhpSpreadsheet, native charts) and PDF (dompdf, chart images) for the four analytics pages. Report viewer **Export** menu: *filtered view* (current filters + search) and *export all*. Rows come from `Report::cursor()`, so Operator exports never contain money columns. Text cells are written as explicit strings (no formula injection). PDF is capped at 2,000 rows (Excel has no cap). Every export writes an `report.exported` audit entry.
- Dashboard charts (Chart.js through the `<x-sms.chart>` wrapper): Inward vs Outward activity, Stock health (all roles); Net consumption trend and Consumption by Department (Admin only).
- Theme: hover lift/accent KPI cards, motion, and a navy-tinted dark palette (approved 2026-12-07). The light/dark choice is stored on the account (`users.theme`).

## Phase 9 — Administration

- **Audit Trail** (Admin, read-only, append-only model) with action/user/period filters and before/after detail.
- **Notifications**: in-app bell (database notifications) for master/Supplier Return/Stock Verification submissions (to Admins), decisions (to the creator) and low-stock alerts (once per item per day). Email copy exists but is **off** until mail is configured (pending).
- **Recycle Bin** (Admin): deleting a *draft* voucher stores a header+lines snapshot (`recycle_bin_items`); Admin can restore (as draft) or delete permanently; auto-purge after the retention setting. Attachments of a deleted draft are not kept. Posted records are never deletable; masters are deactivated, not deleted.
- **System Settings** (Admin): company name, low-stock alerts, notification email, email toggle, retention days (`app_settings`).
- **Backups**: `php artisan sms:backup` (pure-PHP SQL dump + uploads zip, to `BACKUP_DISK`: `backups` local by default, `r2` for Cloudflare R2 via `R2_*` env keys), pruned by retention; scheduled daily 02:00. `php artisan sms:backup-verify` restores into a scratch database and compares row counts against the backup manifest (set `BACKUP_VERIFY_DATABASE` to a pre-created empty DB where CREATE DATABASE is not allowed). Hostinger cron: `php artisan schedule:run` every minute.

## Phase 8E — Analytical Reports (Stage 1: consumption analytics)

- Reports menu: **Overview** (`/admin/analytics/overview`), **Consumption Analysis** (`/admin/analytics/consumption`), **Detailed Reports** (the 13 tabular reports with Excel/PDF export).
- One shared filter bar (financial year or custom dates, Department, Machine incl. "Machine Not Specified", Category, Item, UOM for quantity charts, Admin-only "compare financial years"). The same filter state drives the KPI cards, every chart and the detail table.
- `App\Services\Analytics\ConsumptionAnalytics` is the single source for all consumption figures (Outward − accepted Department Return, returns valued at the original Outward cost; Supplier Returns, Opening Stock, Inward and verification adjustments are never read). Money columns are replaced by a constant 0 in SQL for non-Admins.
- Charts (Chart.js): mandatory **Department-wise Material Consumption Value Analysis** (vertical bars, highest first, ₹ value labels, tooltip with quantity per UOM, FY comparison as grouped series — Admin only), Department quantity (single UOM), Machine, Item ranking (horizontal), Category share (donut), Monthly trend (line). Stores Operators get quantity versions within one UOM and no ₹ charts.
- Financial year start month is configurable in Settings (`fy_start_month`, default April). Colours are deterministic per name so a Department keeps its colour across charts.
- Dashboard keeps only the at-a-glance charts (Stock health, Inward vs Outward); consumption charts live in Reports.
- Decision (owner, confirmed): a Department Return reduces consumption in the period of the **return** date (as on the Cost Centre screen), not the original Outward date. The returned quantity is still valued at the original Outward cost.

## Phase 8E — Analytical Reports (Stage 2: Stock, Inward, Returns)

- New pages under Reports: **Stock Analysis**, **Inward Analysis**, **Returns Analysis** (same shared filter bar; each page shows only the filters that apply to it). Services: `StockAnalytics`, `InwardAnalytics`, `ReturnsAnalytics` (next to `ConsumptionAnalytics`).
- Stock: value from `item_balances` (ledger-maintained), category valuation, stock distribution (healthy/low/out), stock by item (every item with stock), reorder analysis (stock as % of minimum, unit-less so UOMs compare fairly), month-end valuation trend from cumulative `stock_movements.value_change` (Admin only).
- Inward: posted lines only; monthly trend, supplier, item, category and per-financial-year views (FY chart ignores the page period).
- Returns: posted Department Returns split into accepted vs rejected (rejected restocks nothing and carries no value) and posted (dispatched) Supplier Returns; monthly trend. Supplier Returns are never counted as consumption.
- Operators receive quantity views in one UOM and no money columns; value fields are replaced by a constant 0 in SQL. Supporting tables reuse the registered Reports so role limits live in one place.

## Phase 8E — Analytical Reports (Stage 3: Verification and Financial Year Comparison)

- **Stock Verification** page (`/admin/analytics/verification`): only POSTED (Admin-approved) verifications count, by count date. Shortage = counted < system quantity, excess = counted > system quantity. Value comes from the stored `adjustment_value` of each line (Admin only); Operators see quantities and line counts. Accuracy % = lines with no difference ÷ lines counted. Verification differences are adjustments, never Department Consumption.
- **Financial Year Comparison** page (`/admin/analytics/financial-year`): defaults to the current and two previous financial years (Admin may pick up to four). Annual inward/issued/net consumption, Department × year bars, month-by-month lines aligned to the financial-year month order, item-wise consumption by year (every item issued), and a Department × year table with % change. Each year's figures are the same `ConsumptionAnalytics`/`InwardAnalytics` results restricted to that year's date range. Operators see voucher counts and single-UOM quantities only.

## Phase 8E — Analytical Reports (Stage 4: Exports)

- Every analytics page has an **Export** menu: Excel with charts (filtered view), PDF with charts (filtered view), Excel (all data), PDF (all data, tables only).
- `App\Services\AnalyticsExporter` builds exports from the SAME KPI/chart widget classes the page renders, driven by the same filters and the signed-in user, so exports always agree with the screen and Operators never receive money (value widgets are Admin-only; quantity widgets are single-UOM). Empty charts are omitted — nothing is fabricated.
- Excel: a Summary sheet (title, generated time, filter summary, KPIs), then one data sheet per chart with a native, editable Excel chart. Text cells are written as explicit strings.
- PDF (filtered view): KPI cards, a picture of each live Chart.js chart captured in the browser (validated server-side as PNG data URLs, size-capped), and each chart's data table. "Export all" PDF contains the tables only because chart pictures always reflect the on-screen filters.
- Each chart has a **PNG** button that downloads that chart as an image.
- Every export is audit logged (`analytics.exported`: page, format, scope, filters, chart count).

## Analytics chart rules (context-aware charts)

- **No duplicates.** A chart appears once across the Reports pages. Reports Overview is a summary (headline numbers plus the Stock Value Bridge) and repeats no chart from another page. Stock Distribution (repeated the KPI cards) and Inward-by-Financial-Year (shown on the Financial Year page) were removed.
- **Filters change the chart set.** `AnalyticsChart::relevantFor(AnalyticsFilters)` hides a chart whose dimension a filter already pins to one value (for example both department charts when one Department is chosen, or the item ranking when one Item is chosen). The page and the Excel/PDF export use the same rule, so exports match the screen.
- **Item-specific charts** appear only when one Item is selected: Stock Level Over Time (all roles, in the item's UOM), Average Cost per Unit Over Time and Purchase Rate Over Time (Admin only).
- **Stock Value Bridge** (Admin only, store-level): Opening + opening stock loaded + Inward + Dept returns − Outward − Supplier returns ± Adjustments = Closing, computed from the ledger at 6-decimal precision and rounded to paise only for display, so the closing value equals the ledger. Outward value in a period may exceed inward value because it draws on opening stock; the Financial Year chart now shows opening and closing stock to make that visible.
- **Labels are never cut.** Long item/machine names wrap over up to three lines on charts (full name in the tooltip); out-of-stock items on the Reorder chart are labelled "Out of stock" instead of showing a blank bar.

### Chart layout, colour and labelling rules (owner feedback, Dec 2026)

- **One chart per row**, full width. Every chart has an explicit height (horizontal bar charts: a row per label plus room for three-line wrapped names), applied through a Chart.js `fixedHeight` plugin, so labels can never overlap.
- **One colour rule**: single-measure bar/line charts are blue; Inward charts are green; red/amber only mean a warning (shortage, out of stock); several colours appear only where colour carries meaning (financial-year series, accepted vs rejected, doughnut slices). No per-chart PNG buttons; the page Export menu (Excel / PDF with charts) is the download route.
- **Every chart and page says what it is showing.** `AnalyticsContext::line()` produces "Period: FY 2026-27 · Item: ITM-0007 – Ball Bearing 6205" (names only, no money); it is shown as the page sub-heading ("Showing: …") and in every chart subtitle.
- **Every download says what it was prepared for**: Excel Summary sheet and both PDFs open with "Prepared for: <report> — <filters in words>" and "Prepared by <user> on <date>"; filenames carry the report, the filters and the timestamp (e.g. `outward-consumption-analysis_fy-2026-27_itm-0007_20261207-101812.pdf`). Detailed Reports resolve filter ids to names.
