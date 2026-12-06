# 03 — Logical Data Model

This is a logical design guide, not a demand to create every table in one migration. Inspect Laravel/Filament conventions and propose the concrete schema before implementation. Preserve stock traceability and monetary visibility restrictions.

## 1. Core entities

### Authentication and governance

- `users` — name, email, password hash, account status, invitation/activation metadata and timestamps.
- Role assignment — exactly Admin and Stores Operator. Use a well-maintained role/permission approach compatible with Filament; obtain approval before adding a role/permission package.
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

## 6. Confirmed Phase 3 decisions (project owner, 2026-12-06)

- **Precision:** quantities 2 decimal places; monetary amounts 2 decimal places. Unit cost, WAC and the running stock value are kept at 6 decimal places internally (shown rounded to 2) so repeated rounding cannot drift. All arithmetic uses decimal strings (bcmath), never floats.
- **Ledger:** `stock_movements` rows are immutable and written only by `App\Services\StockLedger` inside a DB transaction with a row lock on `item_balances`. `item_balances` is a projection of the ledger (quantity, stock value, WAC) and is never edited from a screen.
- **Corrections:** an Admin-only reversal books an opposite ledger row with a mandatory reason; the original stays visible. An Opening Stock reversal is blocked if later movements exist for the item (use an adjustment instead).
- **Opening Stock:** allowed only for an item with no active stock history (an item whose opening was reversed may be re-entered). Transaction date may be backdated but not future; the actual entry timestamp is always recorded. Operators may enter the opening value as input but never see monetary values after saving.

### Phase 5 — Outward (implemented)

- `outward_vouchers` (code `OUT-0001`…), `outward_lines`, `outward_attachments`. Status Draft → Posted → Reversed; `created_by` is the Issued By user; `requested_by` is free text.
- `outward_lines.department_id` is a server-set copy of the voucher's Department. A composite foreign key `(department_id, machine_id)` → `department_machine` makes the database itself refuse a Machine not associated with the Department. A Machine association with Outward history cannot be removed.
- Posting issues each line at the current WAC via `StockLedger::issue()`, in one transaction (item id order). The per-line `unit_cost`, `issue_value` and `stock_movement_id` snapshot is written once and never recalculated (C3 interim: entry-order WAC, owner-accepted).
- Reversal (Admin, reason mandatory) returns the quantity at exactly the original issue value through a `Reversal` ledger row; the original voucher stays visible.
- Attachments: PDF/JPG/PNG, max 5 MB, max 5 files, on the private `local` disk, type re-checked from file content, served only by `outward-attachments.show` for active signed-in users. Required to post (drafts may be saved without).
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

- No new tables: `App\Services\ConsumptionReport` reads posted `outward_lines` (issue snapshot) and posted `department_return_lines` (accepted quantity at the original Outward cost) directly. Net consumption = Outward value − accepted return value; reversed vouchers/returns, Opening Stock, Inward, Supplier Returns and Adjustments are never read.
- Period rule: an Outward counts in the period of its transaction date, a return in the period of its own date (a later return can make a later period negative).
- Views: Department → Machine, Department, Machine, Item, Category, Month. Filters: date range (default current financial year from 1 April), Department, Machine (including "Machine Not Specified"), Category, Item. A shared machine is always allocated inside the Department of each Outward line.
- Admin only: the page, its navigation entry and the service itself refuse Stores Operators.

### Phase 8A — Role-specific dashboards (implemented)

- No new tables. `App\Services\DashboardData` supplies the figures; valuation and approval queues refuse non-Admins at the service layer.
- Admin: active items, stock valuation, low-stock alerts, pending master approvals (by type), pending Supplier Returns and Stock Verifications, approval queues with links, all drafts, low-stock list, recent movements, quick actions.
- Stores Operator: active items, low-stock count, own drafts, own pending/rejected submissions (with rejection reason), low-stock list, recent movements, quick actions. No monetary value is computed or rendered for Operators.
- Low stock = approved, active item with a minimum stock above zero whose on-hand quantity is at or below it (no ledger balance counts as zero).
