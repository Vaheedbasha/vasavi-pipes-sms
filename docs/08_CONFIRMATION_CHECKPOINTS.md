# 08 — Confirmation Checkpoints Before Affected Features

Most core business requirements are already established. The items below are deliberately separated because their exact implementation policy is not fully settled in the project notes. Claude Code must not silently invent answers. These checkpoints do not block unrelated foundation work.

## C1. Additional landed costs on Inward

Established: each Inward line records quantity and item total; the system derives effective unit cost. WAC is used.

Confirm before implementing final cost allocation:

- Are freight, transport, loading/handling and other directly attributable costs entered separately and allocated to item lines?
- How are recoverable GST, non-recoverable taxes and discounts treated in inventory valuation?

Earlier discussion considered landed costs, but the later simplified entry design did not fully settle the detailed fields/allocation method.

## C2. Supplier invoice with one combined total and no item-wise prices

Established: multi-item invoices are supported and each item line has an item total from which unit cost is derived.

Confirm the operator workflow when the supplier invoice provides only one combined total for multiple item lines. A manual allocation across lines was proposed; do not automatically divide equally or invent item costs.

## C3. Backdated Inward and WAC recalculation

Established: backdated transaction dates are allowed and actual entry timestamps are recorded. Outward valuation is snapshotted at posting time.

Confirm how the system handles a backdated Inward that changes chronological WAC and whether later Outward valuations/stock value must be recalculated or preserved as originally posted. This is a critical valuation/accounting policy. Do not implement silent retroactive valuation changes.

## C4. Supplier Return against Opening Stock

Established: Supplier Return normally references the original Inward transaction.

Confirm whether Admin may authorize an exception for legacy Opening Stock where no original Supplier/Inward reference exists, and what mandatory reason/evidence should be recorded.

## C5. Supporting evidence on returns

Established: Outward voucher attachment is mandatory. Supplier Inward invoice image/PDF capture is not required.

Confirm whether attachments for Department Returns and Supplier Returns are optional, mandatory or not required. Do not add a requirement for invoice capture on Inward.

## C6. Backup retention

Established: daily database and uploaded-document backups; Cloudflare R2 as independent backup destination; restore tests required.

Confirm retention duration (for example daily/weekly/monthly retention windows) and the approved restore-test frequency before production sign-off.

## C7. Item UOM change after stock activity

The working design is one fixed UOM per Item with no automatic conversion. A proposed safeguard was to lock UOM changes after the first stock movement. Confirm whether the system should block a UOM change permanently after movement, or allow only an Admin-controlled migration/correction process.

**CONFIRMED (2026-12-06, owner delegated the choice; recommended option adopted):** an Item's UOM is locked permanently once the Item has any stock movement. A wrong UOM after movement is corrected by deactivating the Item and creating a new one with an Admin-recorded opening/transfer adjustment, not by editing the UOM.

## C8. Final required Supplier fields

Supplier Code and Supplier Name are established. Contact Person, Phone, Email, Address and GSTIN were proposed as supporting fields. Confirm which are required versus optional before enforcing mandatory validation.

**CONFIRMED by the project author (2026-12-06):** Required: Contact Person, Phone, Address. Optional: Email, GSTIN.

## C9. Department/Machine master permissions

**CONFIRMED by the project author (2026-12-06):** Admin manages Department and Machine masters; Stores Operator only selects active records in transactions.

## C10. Recycle Bin permanent deletion safeguards

Established: Admin-only Recycle Bin; manual retention until Admin permanently deletes. Masters used by transactions should be deactivated, not deleted. Confirm any retention/audit restrictions for permanently deleting unreferenced records and soft-deleted attachments.

## How to resolve

When a phase reaches one of these items, Claude Code should ask the project author one focused question at a time, record the approved answer in this file and the relevant module document, then continue. Do not ask the owner to reconfirm decisions that are already established elsewhere in this documentation.

## Decision log

- **C2 — CONFIRMED (project author, 2026-12-06): allowed.** When the supplier invoice shows only one combined total for several item lines, the operator enters that invoice total and allocates it manually across the item lines. The system never divides it automatically. At posting, the line totals must add up exactly to the entered invoice total; any difference blocks posting and is shown to the user.
- **C1 — CLOSED for V1 (owner delegated the choice, 2026-12-07; recommended option adopted):** an Inward line's value is the line total as entered, and that is the final V1 rule. Freight, tax and discount are not separate fields; if the invoice total includes them, the operator allocates them into the line totals (C2). Landed-cost fields can be added later as an approved change. _Earlier interim note:_ the valuation amount of an Inward line is the line total as entered. There are no separate freight/landed-cost, tax or discount fields yet. Final cost allocation must be confirmed before any such fields are added.
- **C3 — OPEN. Interim behaviour (Phase 4):** an Inward may be backdated (transaction date), but WAC is applied in the order movements are posted (entry order). Posting a backdated Inward does NOT retroactively recalculate earlier Outward valuations or stock value; those stay as originally posted. The owner must confirm or change this policy before Outward (Phase 5) relies on it.
- **C3 — interim rule ACCEPTED by the project author for Phase 5 (2026-12-06):** keep entry-order WAC with no retroactive recalculation. Outward valuation is snapshotted at posting and never changes. Revisit only if the owner asks for chronological recalculation.
- **C3 — CLOSED, FINAL (owner delegated the choice, 2026-12-07):** the entry-order rule above is the final V1 policy. A wrongly dated or wrongly valued posted Inward is corrected by Admin reversal and re-entry, never by silent recalculation.
- **Outward attachment (owner-approved defaults, 2026-12-06; amended 2026-12-08 by the project author: a JPG/PNG may be up to 10 MB and is shrunk and stored as a small PDF, the original picture is not kept, PDFs stay at 5 MB):** PDF, JPG or PNG, max 5 MB per PDF, up to 5 files per voucher, stored privately and served only through an authorised route. At least one attachment is mandatory to post; a draft may be saved without one.
- **C5 — OPEN. Interim behaviour (Phase 6):** Department Returns have no attachment field yet (nothing is mandatory). The owner must confirm optional / mandatory / not required before an upload is added to Department or Supplier Returns.
- **Department Return rules applied (from docs 02 §2.5, no new decisions):** a return references a posted Outward voucher and its lines; received = accepted + rejected; total received over all posted returns cannot exceed the issued quantity; only accepted quantity re-enters stock, valued at the original Outward unit cost; an Outward with a posted return cannot be reversed until that return is reversed.
- **C11 — OPEN (new). Stock adjustment valuation. Interim behaviour (Phase 6B):** docs 02 §3 says adjustment valuation must follow an approved policy, but none is recorded. Interim: an approved shortage is issued at the current WAC; an approved surplus is received at the current WAC (so WAC does not change). Adjustments are never Department Consumption. The owner must confirm or change this.
- **Stock Verification workflow (from docs 02 §2.7 and 04 §3, applied):** Draft → Submitted for approval (system quantity and variance are snapshotted at submission) → Admin approves (the adjustment is posted in the same action) or rejects with a mandatory reason. The approved adjustment is the recorded variance (counted − system quantity at submission), applied to current stock; it is refused if it would make stock negative. A rejected verification is final; a new count is entered instead. Admin may approve a verification they submitted themselves.
- **C4 — CONFIRMED (project author, 2026-12-06): no legacy exception.** A Supplier Return must always reference a posted Inward line. Stock that came only from Opening Stock cannot be returned through Supplier Returns (use a stock adjustment instead).
- **C5 — CONFIRMED (project author, 2026-12-06): attachments on Department Returns and Supplier Returns are OPTIONAL.** Same file rules as Outward (PDF/JPG/PNG, 5 MB, up to 5 files, private storage). The "no attachment field yet" interim note above is superseded.
- **Supplier Return workflow (docs 02 §2.6, 04 §3, applied):** Draft → Submitted for Admin approval → Approved (no stock change) or Rejected (reason mandatory, final) → a Stores Operator (or Admin) performs the separate Post Return action after physical dispatch, choosing the dispatch date → stock is issued at the ORIGINAL Inward unit cost. Quantity held by pending/approved/posted returns counts against the Inward line. Admin may reverse a posted return with a reason.
- **Cost Centre rules applied (docs 02 §4, no new decisions; Phase 7):** consumption = posted Outward issue values − posted Department Return accepted values (original Outward valuation). Reversed vouchers/returns are excluded. Period attribution: Outward by its transaction date, a return by its own transaction date (so a return in a later period reduces that later period). Opening Stock, Inward, Supplier Returns and Adjustments never enter. Lines with no Machine are shown as "Machine Not Specified" under their Department. Admin-only.

- **Return period attribution (decided):** Department Returns reduce consumption in the period of the return date; valuation stays at the original Outward cost. Applies to Cost Centre and all analytics reports.

- **SCOPE CHANGE (project author, 2026-12-07): Department Returns, Supplier Returns and Stock Verification are removed permanently.** Their code, screens, tests and database tables (migration `2026_12_07_000002`) are deleted. Consequences: checkpoints **C4, C5 and C11 are void** (no returns, no attachments on returns, no adjustment valuation); Cost Centre and all analytics count posted Outward value only; the dashboard has no Supplier Return or Stock Verification queues; the Returns and Verification analysis pages are gone. Ledger rows those modules had posted were purged on 2026-12-08 (stock, WAC and Outward values rebuilt), so the ledger now holds only Opening Stock, Inward, Outward and Reversal rows. Corrections to posted Inward/Outward use the existing Admin reversal with a reason. Stock Management now = Opening Stock, Inward, Outward, Stock Ledger.
- **REPORTS SCOPE (owner, 2026-12-07):** keep only unique analytical reports, with full charts (bar, line, pie): Stock Analysis, Inward Analysis, Consumption Analysis, Financial Year Comparison. Overview and Detailed Reports are dropped from the new UI (the dashboard replaces Overview).
- **DASHBOARD SCOPE (owner, 2026-12-07):** Admin: stock value, items below minimum, pending approvals (Items, Categories, Suppliers) with direct links, this month's Inward vs Outward, consumption by Department (chart; every department, each bar links to its report), recent stock movements. KPI cards link to their reports and the dashboard exports to PDF (owner, 2026-12-08). Stores Operator: the same without any monetary value.
- **C6 — CONFIRMED (owner delegated the choice, 2026-12-07):** a backup runs daily at 02:00 to the configured disk (Cloudflare R2 in production). Backups are kept for 30 days by default (Admin can change it in Settings, 1 to 365 days). A restore test (`sms:backup-verify`) is run monthly and after every deployment that changes the database, and a backup is not considered verified until it succeeds. Off-site (R2) storage still needs the R2 credentials in the server environment.
- **C10 — CONFIRMED (owner delegated the choice, 2026-12-07):** only deleted *draft* vouchers go to the Recycle Bin (posted records can never be deleted; masters are deactivated, not deleted). Admin can restore a draft or permanently delete it; untouched items are purged automatically after the retention setting (30 days by default). Every capture, restore, permanent deletion and automatic purge is written to the Audit Trail. Attachments of a deleted draft are not kept.
- **Dark theme — APPROVED (owner delegated the choice, 2026-12-07):** the navy-tinted dark palette implemented in `resources/css/sms.css` is the approved dark theme. Light stays the default.
- **Theme preference — DECIDED (2026-12-07):** the light/dark choice is saved on the user's account (`users.theme`) and also in the browser, so it follows the user to any device.
- **CUSTOM ROLES (project author, 2026-12-23):** replaces the fixed two-role rule. An Admin creates roles and ticks permissions per module and action (View, Create / draft, Edit any, Post, Reverse, Approve / reject, Activate / deactivate, Export) plus a separate Money permission. Built-in Admin is locked; built-in Stores Operator is editable; one role per user. Users, Roles, Settings, Audit Trail, Recycle Bin and backups stay Admin-only. Data scope (limit by department or category) was considered and left for later. Master approvals keep working as before.
