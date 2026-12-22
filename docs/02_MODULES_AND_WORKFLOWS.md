# 02 — Modules and Workflows

> **Scope change 2026-12-07 (owner decision, see `docs/08` decision log):** Department Returns, Supplier Returns and Stock Verification are **removed from the product** (code, screens and tables deleted). Any section below that describes them, their approvals, stock adjustments from counts, or "net of returns" consumption is **superseded**: consumption is now posted Outward value only, and stock changes only through Opening Stock, Inward and Outward. The Stock Management menu is: Opening Stock, Inward, Outward, Stock Ledger.

This document describes the expected behavior of the application. Critical stock and valuation rules must be enforced on the server and, where suitable, by database constraints—not only by hiding or disabling UI controls.

## 1. Master Management

### 1.1 Categories

- Initial examples: Pneumatic, Hydraulic, Mechanical, Electrical and Lubricants.
- Category Code is system-generated.
- Category Name is required.
- Description is optional only if the final UI needs it; do not add a large set of unnecessary fields.
- A Stores Operator may create a Category and submit it for Admin approval.
- An Admin may create and approve a Category directly.
- Only approved Categories can be selected when creating Items or recording stock transactions.

### 1.2 UOM Master

- UOM values are managed centrally by Admin.
- Stores Operators can select UOM values but cannot create free-text UOM values.
- Initial examples: Nos, Kg, Ltr, Mtr, Box, Set, Pair, Roll, Packet and Pcs.
- An Item has one fixed UOM in V1.
- Do not implement automatic conversion between UOMs.

### 1.3 Items

- Item Code is system-generated.
- Item Name is required.
- Category must be an approved Category.
- UOM must be selected from the UOM Master.
- Minimum Stock / reorder threshold is maintained per item.
- Current Stock is calculated from posted stock movements.
- WAC is calculated from stock valuation movements.
- Item records created by Stores Operators require Admin approval; Admin-created items may be approved directly.
- Do not add manufacturer, model, part number, technical specification or similar fields unless explicitly requested by the owner.
- Prevent duplicate items using an agreed uniqueness/duplicate-check rule; do not rely solely on a warning shown in the UI.

### 1.4 Suppliers

- Supplier Code is system-generated.
- Supplier Name is required.
- Candidate supporting details include Contact Person, Phone, Email, Address and GSTIN. Confirm the final required/optional status before treating each as mandatory.
- Stores Operators can create and submit Suppliers for Admin approval.
- Admin can create/manage Suppliers directly.
- Only approved Suppliers should be selectable for normal Inward and Supplier Return workflows.

### 1.5 Departments

Keep the Department master minimal:

- Department Code
- Department Name

Do not add Department Head, employee mapping, complex hierarchy or unnecessary metadata without approval.

### 1.6 Machines

- Machine Code
- Machine Name
- Department association
- One Machine may be associated with more than one Department.
- Machine is used only as a material-consumption reference in V1. Do not add maintenance/breakdown features.

## 2. Stock Management

### 2.1 General transaction rules

- Every transaction has a transaction date and an actual system-entry timestamp.
- Transaction date may be backdated; system-entry timestamp must reflect when the record was actually entered.
- Draft transactions do not change stock.
- Save & Post creates the stock movement after server-side validation.
- Posted transactions cannot be silently edited or deleted.
- Corrections to posted transactions must be recorded as reversals/corrections with a reason and audit history.
- Posting a multi-line voucher must be atomic: all lines post successfully or none do.
- Prevent negative stock at posting time, including when two users attempt to issue the same stock concurrently.

### 2.2 Opening Stock

- Admin and Stores Operator may enter Opening Stock.
- Opening Stock records quantity and total opening value; the system calculates initial unit cost/WAC from total value divided by quantity.
- Support single-entry and Excel/CSV bulk import using a downloadable template, validation preview and row-level error feedback.
- Opening Stock affects quantity and stock valuation, but is not Department Consumption.
- Opening Stock corrections after posting must preserve original history and use an authorized correction process.

### 2.3 Inward

- One supplier invoice/receipt reference may include one or multiple item lines.
- Header records Supplier, invoice number, invoice date and optional notes.
- Each line records Item, quantity, fixed UOM and item total amount.
- The system derives the effective per-unit cost from item total divided by quantity; do not require the operator to enter a separate unit price.
- Invoice total is calculated from the item line totals when those line totals are entered.
- No supplier invoice photo/PDF upload is required.
- Draft and Save & Post are supported. Drafts do not affect stock.
- Normal Inward posting does not require Admin approval.
- Posted Inward movements update quantity and WAC.

### 2.4 Outward

- One Outward voucher may contain multiple item lines.
- Header fields include voucher number, transaction date, Department, manual `Requested By` text and system-derived `Issued By` user.
- Department is mandatory.
- Each line records Item, quantity, fixed UOM and optional Machine.
- A selected Machine must be associated with the selected Department.
- Machine is optional. If omitted, reporting assigns the line to `Machine Not Specified` for that Department.
- An Outward voucher attachment is mandatory.
- Draft and Save & Post are supported. Drafts do not affect stock.
- Normal Outward posting does not require Admin approval.
- Validate available quantity for every line and prevent negative stock.
- Use a single atomic posting transaction for the voucher.
- Store the issue-time valuation snapshot for historical reporting and Department Consumption.

### 2.5 Department Returns

- Included in V1.
- A Department Return must reference the original Outward voucher/item line.
- The total returned quantity cannot exceed the remaining returnable quantity from the original issue.
- Stores Operator records received quantity, accepted quantity and rejected quantity.
- Validate: accepted quantity + rejected quantity = received quantity.
- Partial acceptance is supported.
- Only accepted quantity returns to usable stock.
- Rejected quantity does not increase usable stock.
- Reason and inspection remarks are required.
- Accepted return quantity uses the original Outward valuation when reducing Department net consumption and when valuing the return movement.

### 2.6 Supplier Returns

- Included in V1.
- Supplier Return references the Supplier and original Inward movement wherever possible.
- Capture item, quantity, return reason and debit/credit note reference when available.
- A Store Operator creates the return for approval.
- Admin approval is required before dispatch.
- After the material physically leaves the factory, a Store Operator performs a separate Post Return action.
- Stock is reduced only at the physical-dispatch posting step, not when the draft is created or merely approved.
- The return uses the original inward valuation for the returned quantity.
- A legacy Opening Stock exception may be needed when no original Inward exists; see confirmation checkpoints.

### 2.7 Physical Stock Verification

- Included in V1.
- Admin or Stores Operator may enter a physical count.
- Show system quantity, actual physical quantity, variance and reason.
- Submission does not itself change stock.
- Admin approval is required before the resulting adjustment is posted to the ledger.
- Preserve the count, reason, approver, timestamp and adjustment reference.

### 2.8 Stock Ledger and Item Details

Ledger quantity formula:

`Opening Stock + Inward + accepted Department Returns - Outward - posted Supplier Returns +/- posted Stock Adjustments`

The Stock Ledger must provide a traceable movement history for each Item, including transaction reference, transaction date, entry timestamp, movement type, quantity in/out, resulting balance and the responsible user. Monetary columns and valuation details are Admin-only.

Item Details should provide current stock, minimum stock status and the complete movement history. Do not expose monetary costs to Stores Operators.

## 3. WAC valuation rules

Use Moving Weighted Average Cost (WAC) as the approved valuation approach.

For an ordinary current-dated Inward:

`New WAC = (Existing Stock Value + Incoming Stock Value) / (Existing Quantity + Incoming Quantity)`

- Keep adequate decimal precision internally; round only for display/export as specified by the application.
- Outward captures the valuation at the time it is posted. Historical Outward values must not drift because of later receipts.
- Department Returns use the original Outward issue valuation.
- Supplier Returns use the original Inward valuation.
- Opening Stock value establishes the initial valuation.
- Stock adjustment valuation behavior must follow the approved adjustment policy.
- Backdated transactions require a chronological recalculation policy; see `08_CONFIRMATION_CHECKPOINTS.md` before implementing backdated valuation behavior.

## 4. Cost Centre Management

> **Merged (2026-12-08):** there is no separate Cost Centre screen or engine. The rules below are delivered by **Reports → Consumption Analysis**, whose charts, KPIs, filters, detail table and Excel/PDF export give the department, machine, item, category and month views (the "Group table by" selector was dropped, 2026-12-08: charts and filters already cover it). `/app/cost-centre/consumption` redirects there. Year-on-year comparison lives only in Financial Year Comparison.

- Department is the primary cost centre.
- Machine is the secondary/sub-cost-centre.
- Machines can be shared across Departments, but an Outward line may select only a Machine associated with that transaction's Department.
- When no Machine is selected, assign the line to a system-generated `Machine Not Specified` reporting bucket under the Department.
- Department net consumption value:

  `Outward Value - Accepted Department Return Value`

- Use the original Outward value for the accepted return quantity.
- Rejected Department Return quantity does not reduce consumption.
- Supplier Returns do not form part of Department Consumption.
- Opening Stock and stock adjustments are excluded from Department Consumption.
- Analyze Department/Machine consumption by item, category and selected period.
- Cost-centre (value) analysis is Admin-only because it contains monetary analysis; Operators see quantity-only consumption.

## 5. Reports

Provide a separate Reports module. Do not overload the Dashboard with detailed analytics.

Required report families:

- Current Stock
- Inward
- Outward
- Department Consumption
- Machine Consumption
- Item Consumption
- Month-wise consumption
- Year-month-wise consumption
- Financial-year consumption
- Department Returns
- Supplier Returns
- Stock Adjustments / Verification
- Stock Ledger

Filters should include relevant combinations of custom date range, Category, Item, Department and Machine.

Financial year defaults to 1 April through 31 March. The financial-year setting should be configurable by Admin if confirmed in system settings.

Exports:

- Excel and PDF exports are required.
- Support both `Export Filtered` and `Export All`, subject to the user's permissions.
- Admin may see monetary fields and valuation reports.
- Stores Operator sees permitted quantity-focused operational reports only.
- Charts must use the selected/custom date range and the same filters as the underlying report.
- List exports (implemented 2026-12-08): the Inward, Outward, Opening Stock and Stock Ledger screens each have an Export menu with Excel and PDF, as the current filters/search or all records. One row per voucher line (or ledger movement), including draft and reversed vouchers with their status. Stores Operator files carry no cost or value columns (they are never selected from the database). Excel holds every row; the PDF is a printable first 300 rows with a note pointing to Excel. Every export is written to the audit log (`register.exported`).

## 6. Dashboard

### Admin dashboard

Show a useful operational overview:

- Total item count
- Stock valuation
- Reorder/low-stock alerts
- Pending Category, Item and Supplier approvals
- Pending Supplier Returns
- Pending stock-verification approvals
- Recent transactions, adjustments and approvals
- Useful quick actions

### Stores Operator dashboard

Show operational information:

- Stock quantities
- Low-stock/reorder list
- Draft transactions
- Recent stock movements
- Pending master submissions/status
- Quick actions

Keep detailed charts and comparisons in Reports. Enforce the monetary-data restriction server-side.

## 7. Administration & Control

### User invitations

- Multiple Admin and Stores Operator accounts are supported.
- An existing Admin can create either role.
- Use a secure, single-use email invitation.
- Invitation expires after 24 hours.
- Invitee sets their own password.
- User account can be Active or Disabled.
- Disabling an account must revoke its active sessions.
- No Two-Factor Authentication in V1.
- No automatic inactivity logout requirement in V1; this does not remove the need for secure sessions and users signing out on shared computers.

### Approval rules

- Store Operator-created Category, Item and Supplier records require Admin approval.
- Any one Admin can approve or reject; the system records the decision-maker and timestamp.
- Rejection reason is mandatory. Operator corrects and resubmits.
- Admin-created master records can be approved directly.
- Normal daily Inward/Outward does not require approval.
- Supplier Return requires Admin approval and a separate Stores Operator posting step after physical dispatch.
- Stock Verification adjustment requires Admin approval before ledger posting.

### Audit trail

Maintain a permanent, append-only audit trail for significant actions, including:

- Login/logout and account status changes
- User creation/invitations/role changes
- Master create/update/submit/approve/reject/deactivate actions
- Stock transaction draft/post/reversal actions
- Returns, verification and adjustment approvals/posts
- Report exports
- System settings and backup configuration changes

Store actor, action, record reference, timestamps and before/after values where appropriate. Normal users must not be able to edit or delete audit entries.

### Recycle Bin

- Admin-only access.
- Manual retention: records remain until an Admin permanently deletes them.
- Masters referenced by transactions should be deactivated/archived rather than physically deleted.
- Permanent deletion must be blocked when historical integrity or foreign-key references would be damaged.

### Notifications

Required notifications include:

- New Category/Item/Supplier submission to Admin
- Approval/rejection result to the submitting Stores Operator
- Low-stock/reorder alert to Admin by email
- Supplier Return awaiting approval to Admin
- Stock Verification submitted for approval to Admin
- Adjustment approval/rejection status to Stores Operator

Admin configures the preferred notification email in System Settings; do not hardcode a company email address.

### System settings and backups

- Currency: INR
- Time zone: Asia/Kolkata
- Company profile and financial year settings
- Reorder/low-stock settings
- Notification email configuration
- Daily database and uploaded-document backups
- Cloudflare R2 is the selected independent backup destination.
- Backups must be private and encrypted in transit; backup credentials must be stored securely.
- A restore test should be performed periodically.
- Backup retention: 30 days by default (Admin-adjustable); restore test monthly (decision C6, docs/08).

## 8. Implemented behaviour notes

### Opening Stock bulk import (Phase 3)

- Upload `.csv` or `.xlsx` (max 2 MB, 1000 rows) using the downloadable template: Item Code, Quantity, Total Value. Items are identified by their system-generated Item Code.
- The file is validated row by row and previewed. Valid rows become ONE draft voucher; rejected rows are listed with the reason and are never imported. Nothing posts: stock changes only when the draft is posted.
- Rules per row: item exists, is approved/active and has no existing stock; no duplicate item in the file; quantity > 0 and total value >= 0, both plain numbers with at most 2 decimals. Formulas are never evaluated and are rejected.
- The draft is created from a fresh server-side re-read and re-validation of the uploaded file, not from the on-screen preview.


## Item Details (added 2026-12-16)

Stock Management > Item Details. Lists all items until one is picked through the Category and Item dropdowns (both roles). For the chosen item it shows the photo, category, UOM, description and min stock against current stock (red at or below minimum), a stock card for a date range (default: current financial year) with one row per ledger movement linking to its voucher, and graphs by month or financial year: quantity issued, quantity issued per department, and the average purchase rate (Admin only). Items have an optional description and one optional photo, maintained in the Items master and stored privately. The dashboard, Items list and Stock Ledger link item names to this page.

Item Details can also be narrowed by Supplier, offers All data / This FY / Last FY / Custom date ranges, shows the current stock value (Admin only) and the suppliers the item was received from, and links to Edit item, New inward and New outward. Each supplier has a details page (contact details, items supplied, posted inward vouchers; rates and values Admin only).

On Item Details the Category, Supplier and Item dropdowns follow each other (choosing an item sets its category and offers only its suppliers). Adding or editing an item, creating Inward / Outward drafts, viewing a voucher and viewing a supplier all open as pop-ups on the same page, so the person never loses their place; each pop-up has an "Open full page" link, and saving a draft shows the voucher with its Post button.

## Clickable rows instead of Actions columns (2026-12-17)

List screens no longer have an Actions column. A row is clickable: the name (or voucher number) is the real link or button, and clicking anywhere else on the row does the same.

- **Master screens** (Items, Suppliers, Categories, Departments, Machines, Units of Measure): the row opens a pop-up with the record's details and every action the user's role allows (Edit, Submit for approval, Approve, Reject, Deactivate/Activate). Items and Suppliers also offer "Open Item Details" / "Open supplier page". Records waiting on a person keep a small Submit / Approve / Reject link on the row.
- **Users** (Admin): the pop-up holds Change role, Reset password, Disable/Enable.
- **Recycle Bin** (Admin): the pop-up lists the deleted voucher's lines with Restore as draft and Delete permanently.
- **Inward, Outward and Opening Stock registers**: the row opens the voucher page; Edit and the other actions are on that page.
- Permissions are unchanged (still decided by the policies), and the Item pop-up shows stock value and average cost to Admin only.

## Reports and registers: table first, searchable filters, pop-up links (2026-12-17)

- Report pages show the headline figures, then the table, then the graphs.
- Item, Supplier, Category, Department and Machine filters on the report pages are type-to-search dropdowns.
- Inward register: searchable Supplier and Item filters (a voucher matches when any of its lines is that item). Outward register: searchable Department and Item filters. Exports follow the same filters.
- Item and supplier names in report tables, and the supplier name on the Inward register, open a pop-up (read-only Item Details, or the supplier page) with an "Open full page" link and a Back link when opened from inside another pop-up.

## Universal search (2026-12-19)

The top-bar search (Ctrl K) now finds records as well as pages. After two typed characters it lists, grouped by type: Items (name, code or category), Suppliers (name or code), Inward vouchers (number or invoice number), Outward vouchers (number or requested-by), Opening Stock vouchers (number) and, where the user may open those screens, Categories, Departments and Machines. Visibility follows each screen's own rules (an Operator never sees other people's unapproved records or the Admin-only masters), and results never include money. Choosing a result opens its page (Item Details, supplier page, voucher page, or the master's list already searched).

## Several notification addresses (2026-12-22)

Settings > Notifications accepts more than one email address (up to 10, separated by commas, semicolons or new lines). They are saved as a tidy comma-separated list. Every email notification, low-stock alert and "Send test email" goes to all of them. The existing single address keeps working unchanged.

## Item Details list: table, low-stock filter and export (2026-12-22)

The Item Details list is a table: Sl no, Item name, Item code, Category, Price per item (Admin only), UOM, Qty, Value (Admin only) and Min stock. Qty shows a red badge when it is equal to or below the item's minimum stock. The filters read Category, Item, Supplier, and a toggle "Equal to or below minimum stock" narrows the list to low items. Export (Excel or PDF, current filters or all) has the same columns; a Stores Operator's file never contains price or value. Clicking a row opens the item.

## Item risk (2026-12-22)

Every item carries a Risk: High (red), Medium (green) or Low (blue). It is a mandatory choice on the Add / Edit item form (Items master and the Item Details pop-up) and is stored on the item (`items.value_tag`, checked by the database; the column keeps its first name). It is shown as a Risk column in the Item Details table and its Excel/PDF export, and as a small tag icon beside the item name on the item card ("High risk", "Medium risk" or "Low risk" appears on hover). Items entered before it existed show a dash until someone edits them and chooses a Risk. It is a classification only; it does not change any stock or value calculation.
