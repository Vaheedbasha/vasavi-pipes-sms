# 10. Module Verification Log (TallStackUI migration)

Evidence for the module acceptance gate in `docs/09_TALLSTACKUI_MIGRATION_PLAN.md`.
Statuses: **Passed**, **Failed**, **Blocked**, **Not applicable**. A visual check is only recorded as Passed
when the rendered page was actually inspected; structural checks (layout measurement) are recorded as such.

## Milestone 0: Foundations and design system (2026-12-07)

Branch `feature/tallstackui-ui`. Filament (`/admin`) untouched and still working; new UI lives under `/app`.

### What was built
- TallStackUI 4.9 installed; Vasavi tokens in `resources/css/sms.css` (approved light palette; dark values are a **proposal pending approval**).
- Layout `layouts/sms`, design-system components `<x-sms.page-header|panel|status-badge|kpi|empty-state>`.
- Living style guide at `/app/style-guide` (Admin only) showing tokens, type, KPI cards, buttons, form controls, badges, table, toast, confirm dialog, empty state, chart container.
- `auth` + `active` middleware group for `/app`; `admin-only` gate; guests redirect to `/admin/login` until the new login (M1).
- TallStackUI colour override `app/View/Components/TallStackUi/Colors/DialogColors.php` (neutral Cancel, solid Primary Blue confirm).

### Gate results

| Check | Status | Evidence |
| --- | --- | --- |
| Automated tests | Passed | Full suite 283/283 (276 existing + 7 `StyleGuideTest`); Pint clean |
| Frontend build | Passed | `npm run build` succeeds; `public/build` regenerated |
| Authorization | Passed | `StyleGuideTest`: guest redirected, Stores Operator forbidden (403), Admin allowed |
| Filament regression | Passed | All Filament tests green; `/admin` dashboard loaded in the browser after the rebuild with its theme intact (cards, top bar, dark theme) |
| Theme switch (light / dark / system) | Passed | Browser: class toggles on `<html>`, choice stored in `localStorage['dark-theme']`, survives reload, default is light |
| Console errors | Passed | No errors after fixes (see defects 1-2) |
| Toast, confirm dialog, server callback | Passed | Browser: toast appears; dialog opens; confirm ran the Livewire method and showed its toast |
| Horizontal overflow, 5 viewports x light/dark | Passed (structural) | 1440x900, 1366x768, 768x1024, 390x844, 360x800: `scrollWidth == clientWidth` in all 10 combinations; the sample table scrolls inside its own container |
| Visual inspection at ~334 px wide (phone), light and dark | Passed | Screenshots reviewed: header, tokens, type, KPIs, buttons, forms, badges, table, dialog, empty state |
| Visual inspection, full page, 1440x900 / 1366x768 / 768x1024 / 390x844 / 360x800, light and dark | Passed | Playwright harness (`npm run visual`): all 10 full-page captures were opened and reviewed. 0 px horizontal overflow, 0 console errors, 0 failed requests in every capture |
| Colour contrast | Passed (measured) | Dark secondary/primary outline text raised to 4.9:1 and 8:1+ on the dark surface |
| Stores Operator view | Not applicable | The style guide is Admin-only |
| Business-rule impact | Not applicable | No business logic touched |

### Defects found and fixed during M0
1. `mode is not defined` console errors: TallStackUI's theme switch needs an ancestor `x-data="tallstackui_darkTheme()"`; the `dark` class must be bound by the app. Fixed on `<html>`.
2. Buttons rendered indigo instead of Primary Blue: the library stylesheet loaded after ours and redefined `--color-primary-*`. Fixed by loading the library CSS first.
3. Header action buttons overflowed at 360 px (`shrink-0`). Fixed.
4. Outline secondary and primary buttons illegible in dark (2.6:1). Lifted shades 500/600 in `.dark` only. Note: avoid *filled* secondary buttons.
5. Dialog Cancel was a loud red filled button. Replaced by a neutral Cancel and a solid Primary Blue confirm.

### Open items carried forward
- Dark palette approval (proposal in `sms.css`).
- Cosmetic nits from the full-size review (not blocking): in dark mode the Deep Navy and Primary Text swatches are faint against the surface (add a light ring); the sample table's first column sits ~4 px left of the panel padding; on phones the table scrolls sideways with no visible cue (the shared data-table in M4 will own this).
- Six interactive elements are under 24 px tall (xs buttons and theme-switch segments): review touch-target sizes when the shell is built (M1).

## Milestone 1: Authentication and application shell (2026-12-07)

Branch `feature/tallstackui-ui`. Designs (sign-in card, sign-in error, forced password change, shell with Deep Navy sidebar, top bar) approved by the owner before coding. Filament `/admin` still has its own login and screens.

### What was built
- New sign-in `/app/login` (Livewire): active users only, generic error ("Email or password is incorrect. Try again."), rate limit 5 attempts per minute per email+IP, session regeneration, intended-URL redirect. Forgot-password text points users to an Admin (no email reset in V1).
- Forced password change `/app/password` for accounts with `must_change_password` (no current password asked, minimum 12 characters with letters and numbers, live checklist, audit entry `user.password_changed`); voluntary change from the account menu asks for the current password.
- Shell (`layouts/app`): Deep Navy sidebar built from `App\Support\Navigation` (filtered by Laravel Policies), collapsible groups, icon rail on desktop (state in `localStorage`), slide-over drawer on phones and tablets, top bar with breadcrumbs, command palette (Ctrl/Cmd+K, client-side, only pages the user may open), light/dark switch, notification bell (reads the existing database notifications, same-site links only), account menu (Change password, Sign out).
- `EnsureActiveUser` middleware: inactive users get 403; users who must change their password are redirected to `/app/password` until they do.
- Home `/app` is a placeholder with an empty state and a link to the current dashboard until Milestone 8.
- Navigation items not yet migrated link to their existing `/admin/...` screens (marked `legacy`).

### Gate results

| Check | Status | Evidence |
| --- | --- | --- |
| Automated tests | Passed | Full suite 307/307 (includes `AuthAndShellTest`); Pint clean; `npm run build` succeeds |
| Authorization and navigation by role | Passed | Tests: guest redirects per UI (`/app` to `/app/login`, `/admin` to Filament login), disabled account gets the same generic message, Operator sees no Cost Centre or Administration. Browser: Admin nav lists 6 groups, Operator nav lists Dashboard, Stock Management, Master Management, Reports |
| Sign-in security | Passed | Tests: generic error for wrong email and wrong password, throttle after 5 attempts, sign-in and sign-out are audited (no password recorded), logout ends the session |
| Forced password change | Passed | Tests: redirect until changed, validation rules, `must_change_password` cleared, user released to the home page. Browser: page captured at 5 sizes, light and dark |
| Shell interactions (browser, Playwright `shell-interactions.mjs`) | Passed | Admin and Operator, 18 checks each: group toggle, rail collapse (240px to 64px) and persistence across reload, Ctrl+K palette open/filter/Esc, theme switch and persistence, bell panel, account menu, `wire:navigate` without full reload, phone drawer open and backdrop close, no console errors or failed requests |
| Horizontal overflow, 5 viewports x light/dark | Passed (structural) | Admin `/app`, `/app/style-guide`, `/app/password`; Operator `/app`; forced-change page: 0 px overflow, 0 console errors, 0 failed requests in every capture |
| Visual inspection | Passed | Screenshots opened and reviewed: Admin `/app` at 1440x900 light and dark, 768x1024 light, 390x844 light, 360x800 dark; collapsed rail; open palette; account menu; bell panel; phone drawer; Operator `/app` at 1366x768 and its account menu; forced change page at 1440x900 light and 360x800 dark. The remaining size/theme captures were checked structurally only |
| Stores Operator view | Passed | No monetary values on the shell; no Admin navigation; palette lists only permitted pages |
| Business-rule impact | Not applicable | Only authentication and layout; the two roles and all policies are unchanged |

### Defects found and fixed during M1
1. Inputs had no inner padding (the forms plugin was registered class-only). Enabled `@tailwindcss/forms` in default strategy.
2. Filled primary button looked lighter than the brand blue. Shifted the light primary scale (500 `#2457c5`, 600 `#1d47a1`).
3. Sidebar chevron `@js()` inside a component tag was not compiled and broke Alpine ("Invalid or unexpected token"). Replaced with `Js::from`.
4. Icons passed an explicit `class` lost their `sm` size and rendered huge (command palette search icon, account menu, sign-in error). All now carry explicit `size-4`.
5. Rules appended inside layered CSS blocks were dropped by the build; kept unlayered.

### Decisions made by the developer (changeable on request)
- The theme choice is stored in the browser only. A per-account preference would need a database change and is not yet approved.
- The bell shows in-app notifications only (no email).

### Open items carried forward
- Dark palette approval (proposal in `sms.css`); the first-column and dark-swatch nits from M0 remain.
- Six small touch targets (< 24 px) from M0 are still to review: the top bar controls are 36 px; the remaining ones are inside style-guide samples.
- Mail is not configured, so there is no emailed password reset; Admin reset remains the process.

## Milestone 3: Administration (2026-12-07)

### What was built
Users, Audit Trail, Recycle Bin and Settings under `/app/admin/*` (Admin only, `can:admin-only`), on a shared list foundation: the `HasDataTable` trait and `<x-sms.data-table>` (search, sort, pagination, empty state, scroll-edge shadows).
`User::adminChangeBlockedFor()` stops an Admin changing their own role/status and stops demoting or disabling the last active Admin. Restore from the Recycle Bin has its own policy ability.

### Gate results
| Check | Result |
|---|---|
| Automated tests (UsersPageTest, AdminScreensTest) and full suite 273/273 | Passed |
| Functional: create/edit user, reset password, enable/disable, last-Admin and self-change guards | Passed (tests + browser) |
| Functional: audit filters and detail, recycle restore/permanent delete, settings validate/save/audit | Passed (tests) |
| Visual: 1440x900, 1366x768, 768x1024, 390x844, 360x800 x light and dark, 30 captures | Passed: no overflow, no console or network errors; representative screenshots inspected |
| Role check: Stores Operator receives 403 on every `/app/admin/*` route | Passed (tests) |

### Defects found and fixed during M3
1. Restore did nothing: the page asked for the policy's `update` ability, which is deliberately false. Added a `restore` ability.
2. Role select displayed "Admin" while the model was empty; added an explicit "Choose a role" option.

## Milestone 4: Master Management (2026-12-07)

### What was built
Units of Measure, Categories, Departments, Machines, Suppliers and Items under `/app/masters/*`, all on `HasDataTable` plus the new `ManagesMasterRecords` trait (one add/edit modal, activate/deactivate with confirmation, and for Category, Item and Supplier the submit / approve / reject workflow). Shared pieces: `<x-sms.master-actions>`, `<x-sms.reject-modal>`, `<x-sms.filter-select>`, a sticky Actions column in wide tables.
Authorisation is the existing model policies (UOM, Department and Machine are Admin-only; Operators receive 403). `toggleActive` was added to those three policies. Operators see approved records plus their own and never receive WAC or stock value.
Business rules carried over unchanged: unique names, machine linked to at least one active department, item name unique per category, item UOM locked once stock movements exist, only approved and active categories/UOMs selectable, supplier phone/GSTIN validation.

### Gate results
| Check | Result |
|---|---|
| Automated tests (MasterScreensTest, 14 tests) | Passed |
| Functional: add/edit/deactivate each master; Operator draft, submit, Admin reject with reason, resubmit, approve | Passed (tests) |
| Functional: modals, validation messages and the deactivate confirmation in the browser, 1440 light and 390 dark | Passed |
| Visual: 6 pages x 5 viewports x light and dark as Admin (60 captures) | Passed after fix 1 below; representative screenshots inspected |
| Visual: Categories, Suppliers, Items as Stores Operator (30 captures) | Passed; no cost columns shown |
| Role check: Operator 403 on UOM, Departments, Machines; Operator 200 on Categories, Suppliers, Items | Passed |

### Defects found and fixed during M4
1. Items page scrolled sideways on phones: an absolutely positioned screen-reader span inside the table was widening the page. The scroll container is now `position: relative`.
2. Admin Actions column was off-screen on 1366 px: it now stays pinned at the right edge.
3. "Items below minimum" now counts approved items that have no ledger balance yet as zero stock.

## Milestone 5: Stock Management (2026-12-07)

### What was built
Stock Ledger, Opening Stock (list, form, detail, file import), Inward and Outward (list, form, detail) under `/app/stock/*`. Posting, reversal and every stock rule are unchanged: the screens call the existing `OpeningStockService`, `InwardService` and `OutwardService`; no business logic lives in the UI classes.
Shared pieces: `ManagesVoucherActions` (post, reverse with reason, delete draft, each re-authorised through the voucher policy), `<x-sms.voucher-header>`, `<x-sms.fact>`, `<x-sms.data-table-lite>`, `<x-sms.reverse-modal>`, `<x-sms.date-filter>`.
Rules kept: a draft never changes stock; Operators may post only their own drafts and cannot reverse; only Admin sees WAC, unit cost, values and totals (they are never loaded for Operators); Outward needs an attachment (PDF/JPG/PNG, 5 MB, 5 files) before posting; machines offered per department; supplier invoice number unique per supplier; Inward line totals must equal an entered invoice total; deleting a draft goes to the Recycle Bin.
Legacy ledger rows from the removed Returns and Verification modules were displayed until the purge of 2026-12-08 (see "Legacy ledger rows" below).

### Gate results
| Check | Result |
|---|---|
| Automated tests (OpeningStockScreensTest 11, InwardOutwardScreensTest 14) | Passed |
| Functional in a real browser as Stores Operator: new Outward, searchable item picker with availability, department-filtered machine, file upload, save draft, post with confirmation, ledger entry | Passed |
| Visual: 12 Admin screens and 10 Operator screens x 5 viewports x light and dark (220 captures) | Passed: no overflow, no console or network errors; representative screenshots inspected (form, detail, confirmation, picker, phone) |
| Role check: Operator sees no cost or value on list, detail or ledger (also asserted on the loaded columns) | Passed |

### Defects found and fixed during M5
1. TallStackUI's native select renders its label without linking it to the control (screen readers and label clicks failed). A small script in the shell now links label and select and keeps doing so after Livewire re-renders.
2. The Staff-facing "Edit" link on lists is shown only when the policy allows it (own draft or Admin), so no dead links.

### Notes
- A file named `.pdf` whose content is plain text is accepted as a PDF, because the type check falls back to the extension for text content. It is served with `nosniff`, a sandboxing CSP and a private cache header, so the risk is low; a stricter signature check can be added if wanted.

## Milestone 6: Cost Centre Consumption (`/app/cost-centre/consumption`) and the chart component

Admin-only. Consumption is the value of posted Outward vouchers (valued at the Outward WAC), read through the unchanged `ConsumptionReport` service. Filters (View by, From, To, Department, Machine incl. "Machine Not Specified", Category, Item) are kept in the URL. The page shows three headline figures, a top-10 bar chart (a time-ordered bar chart when viewed by month), a share-of-consumption doughnut (top six plus "All others"), and a paged detail table with a total.

`<x-sms.chart>` is the single Chart.js wrapper for the product (bar, line, pie, doughnut; number, integer and currency formats; horizontal and stacked options). Colours come from the `--sms-chart-*` tokens, so charts follow light and dark (including a live theme switch). It redraws when the data changes, shows "No data for the selected filters." when empty, and carries an `aria-label` summary.

### Gate results
| Check | Result |
|---|---|
| Automated tests (ConsumptionScreenTest 7 + updated AuthAndShellTest) | Passed: Admin totals and chart, Operator 403 on the page and on the component, guest redirect, every grouping and filter, date range, invalid grouping |
| Functional in a real browser: change View by (month, item), apply a department filter, toggle theme | Passed: chart redrawn each time, total changed with the filter, no console errors |
| Visual: 5 viewports x light and dark (10 captures, plus scrolled captures of the lower page) | Passed: no overflow or console errors; screenshots inspected |

### Defects found and fixed during M6
1. Horizontal bar axis showed 0 to 9 instead of names (an explicit `undefined` tick callback overrode Chart.js's default). Axis options are now built without it.
2. Doughnut legend truncated long names on the right; the legend now sits below the chart.
3. Long "Department → Machine" axis labels were clipped at 360px; labels are shortened to fit the chart width and the tooltip keeps the full name.

## Milestone 7: Reports (`/app/reports/*`)

Four analytical pages for both roles, each with bar, line and pie charts, headline figures, a supporting table and exports: Stock Analysis, Inward Analysis, Consumption Analysis, Financial Year Comparison. Filters are kept in the URL.

Each page is defined once in `app/Reports/Analytics/*` (headline figures, charts, table) on top of the existing `Analytics` services. The screen and the Excel/PDF exports are both drawn from that definition, so a file always matches the screen. Admin sees value (₹); a Stores Operator sees quantities within one UOM, and the services never select money for them. Export offers Excel with native charts and PDF with chart pictures (drawn in a light palette whatever the screen theme), for the filtered view or everything.

### Gate results
| Check | Result |
|---|---|
| Automated tests (AnalyticsPagesTest 9) | Passed: both roles open all four pages; Operator receives no money on screen, in the data, in the table columns or in the exported workbook; every page has bar, line and pie for both roles; filters, junk filters, search, sort, paging; compare-years is Admin only; exports |
| Functional in a real browser: Excel and PDF downloads from the Export menu, department filter, table search and sort, from dark mode | Passed: valid .xlsx and %PDF files; PDF charts light-themed; no console errors |
| Visual: 4 pages x 5 viewports x light and dark as Admin (40 captures) plus 4 pages x 5 viewports x light and dark as Operator (40); scrolled captures of the lower sections | Passed: no overflow or console errors; screenshots inspected (both roles, desktop, tablet, phone) |

### Defects found and fixed during M7
1. Pies with more than eight slices repeated colours; the first fix folded the small slices into "All others". Superseded (2026-12-08): nothing is folded or cut to a Top N any more, every slice is shown and the palette repeats lighter/darker after the eighth colour.
2. Out-of-stock items drew an invisible (0%) bar in the reorder chart; they are now labelled "(out of stock)".
3. PDF charts would have carried dark-theme (light-on-white) text when exported from dark mode; they are now redrawn off screen in the light palette.

### Notes
- The old Filament analytics pages and their widgets were removed in Milestone 9, together with the exporter's old entry point.
- The first PDF page holds only the headline figures when the first chart does not fit beneath them (template behaviour carried over from the old export).

## Milestone 8: Dashboard (`/app`)

Only what matters for the day. **Admin:** stock value, items below minimum (links to the filtered list), this month's Inward against Outward (value, by week), pending approvals for Items, Categories and Suppliers (each links to its list filtered to Pending Approval, with the newest names), consumption by Department (every department; this month or this financial year; each bar opens that department in Consumption Analysis) and the latest stock movements. KPI cards open their reports, and "Download PDF" exports the figures and both charts. **Stores Operator:** the same without any money: voucher counts instead of values, quantity in one UOM for the department chart, a "Running low" list instead of the approval queue, and their own pending submissions. Quick actions: New outward, New inward.

Operator figures are counts or quantities in SQL (no value column is selected for them), and the movements list uses an explicit column list.

### Gate results
| Check | Result |
|---|---|
| Automated tests (DashboardScreenTest 7, RouteAccessMatrixTest 5) | Passed: Admin and Operator content, no money for Operator on screen or in the data, approvals links, period switch, empty system, quick actions; every `/app` screen x both roles (Admin opens all; Operator refused the Admin-only screens; guests never served) |
| Visual: 5 viewports x light and dark, Admin and Operator (20 captures) | Passed: no overflow or console errors; screenshots inspected (desktop, tablet, phone, both roles, both themes) |

### Defects found and fixed during M8
1. "1 vouchers" on the Operator tiles now reads "1 voucher".

## Milestone 9: Filament removed, cutover

The Filament panel, its resources, pages, widgets, theme and package (with the 33 packages only it needed) are gone. Everything runs from `/app`; `/` and every old `/admin/...` address redirect to the matching `/app` screen (`App\Support\LegacyUrl`), including links inside notifications already stored in the database.

What changed:
- `User` no longer implements `FilamentUser`; `AppServiceProvider` and `bootstrap/providers.php` drop the Filament provider and table defaults; `ForcePasswordChange` (Filament middleware) is deleted because `EnsureActiveUser` already confines a temporary-password user on `/app`.
- Notifications are written by `App\Notifications\InAppNotification` (same stored shape the bell reads), so no Filament class is needed to raise or show an alert.
- `AnalyticsExporter` keeps only the report-based entry point; `Navigation` loses its "legacy link" concept; `vite.config.js`, `.gitignore` and `deploy/deploy.sh` no longer mention Filament (`filament:assets` and `filament:cache-components` steps removed).
- Unused `welcome` view, `app.css` and `app.js` removed; `public/build` rebuilt.

### Gate results
| Check | Result |
|---|---|
| Full automated suite | Passed: 265/265. 75 tests that drove the Filament screens were deleted because the same rules are now covered by the `/app` screen tests (Masters, Stock, Admin, Reports, Dashboard, Cost Centre, RouteAccessMatrix); the service-level tests (posting, WAC, reversal, ledger, approvals, analytics services) are untouched |
| Rules carried over from deleted tests | Redirects (`/`, `/admin`, `/admin/items` ...), guests sent to sign-in, no registration or employee routes, disabled account refused, notification links from the old panel, ledger rows of removed modules still render, Excel native charts / PDF validity / export audit / chart data equals the ledger / filter text in file name and Summary / no money in Operator builds, item-only trend charts, out-of-stock reorder labelling |
| Role and security scan | Passed: every Livewire component either authorizes its actions or is account-scoped (password change, notification bell, sign-in); Admin-only screens are guarded by route middleware and re-checked in the component; `RouteAccessMatrixTest` covers every `/app` route for Admin, Operator and guest |
| `composer validate`, `composer install --no-dev` (dry run), `route:cache` | Passed; no Filament package or provider remains |
| Visual after removal (Admin: dashboard, Items, Stock Analysis; 5 viewports; light and dark) | Passed: no overflow, console errors or failed requests; screenshots inspected (desktop and phone, light and dark) |

### Defect found and fixed during M9
1. The reorder chart disappeared when every low item was completely out of stock (an all-zero chart is normally dropped). Charts can now keep their zeros when the zeros are the message.

### Follow-up decisions applied after M9 (owner said to go with the best options, 2026-12-07)
- **C1, C3, C6, C10 and the dark palette are closed** (decision log in docs/08). Backup retention default is now 30 days; the Recycle Bin's automatic purge is written to the Audit Trail.
- **Theme preference per account:** new `users.theme` column (migration `2026_12_07_000003`), saved by `POST /app/theme` when the user toggles light/dark and applied before first paint on any browser. Checked in a real browser: toggling dark in one browser opened dark in a brand-new browser profile for the same account. `ThemePreferenceTest` (5 tests).
- **Unused report code removed:** `ReportExporter` and the Outward, Stock Ledger and consumption-group detail reports no longer exist; the registry keeps only the Current Stock and Inward detail tables the analytics pages use.

### Simplification of the master lists (after live review, 2026-12-08)
The live Items list had 11 columns; two of them (Approval and In use) both showed a green badge, the "In use" badge was cut off, and on a phone the Actions column hid the item name. Items, Categories and Suppliers now show:
- **Item/Category/Supplier** with its code (and category, GSTIN or description) under the name instead of separate Code, Category, UOM, Min. stock, WAC and GSTIN columns;
- **In stock** with the unit and the minimum underneath (Items); **Stock value** with the WAC underneath (Admin only, Items);
- **one Status** badge: Draft, Pending approval or Rejected until approved, then Active or Disabled;
- **Actions**.
On phones the status, value and actions sit under the name, so nothing needs sideways scrolling. Checked as Admin and Operator at 1440x900, 768x1024, 390x844 and 360x800 in light and dark: no overflow; the Operator sees no money.

### Reports verification pass (2026-12-08)
Tested on a dedicated local database seeded with about 33 months of ledger history (273 inward and 923 outward vouchers, 32 items, 8 departments, 6 suppliers, low and out-of-stock items) as Admin and as Stores Operator. Every filter on all four pages (financial year, from, to, department, machine, supplier, category, item, UOM, compare years, Reset) was driven in a real browser, and each chart total was compared with the ledger. Excel (with charts), PDF (with charts) and "all periods" exports were downloaded for every page.
- **Defect fixed:** the Consumption "Outward vouchers" figure ignored the machine, category and item filters (it counted every voucher of the period). It now counts the vouchers that contain matching lines.
- **Defect fixed:** the Financial Year page showed store-wide Inward, Opening and Closing stock next to a department- or machine-filtered Outward. With a department or machine chosen it now shows only the issues for that selection and says why.
- **Defect fixed:** the Stock valuation trend ran to the end of the running financial year (future months drawn flat). It now ends today.
- **Defect fixed:** the Operator UOM filter narrowed KPIs and charts but not the detail table, and a UOM with no items silently showed another unit. The Stock and Inward tables now follow the UOM, and an unused UOM gives empty charts.
- **Chart design:** value labels on ranking and column bars, rank-faded ranking bars, gradient area under lines with the peak highlighted, share percentages on pie slices, the Stock Status chart is a doughnut with the item total in the middle, share in every pie tooltip, "0% - out" marker for out-of-stock reorder bars, tilted labels and no clipping on phones.
- Seed data note: the November 2026 spike in consumption comes from the extra demo data (it is in the ledger), not from a report calculation.

### List exports and approval-status fix (2026-12-08)
- Inward, Outward, Opening Stock and Stock Ledger gained an Export menu (Excel/PDF, current filters or all records); see docs/02 Exports. Excel is written by a small streaming writer so a ledger of tens of thousands of rows stays within the shared-hosting memory limit; PDF is capped at 300 rows. Checked in a browser against the 33-month dataset: ledger export 2,649 rows and outward 1,696 lines, equal to the database; the Operator files contain no money columns.
- Deactivate/Activate on Categories, Items and Suppliers is now offered only on approved records (a pending record is decided with Approve/Reject).

### Cost Centre merged into Consumption Analysis; report overlap audit (2026-12-08)

Cost Centre Consumption and Consumption Analysis computed the same Outward-value figures with two engines, so they were merged. Consumption Analysis now carries the department, machine, item, category and month breakdowns in its charts (an Admin-only "Group table by" selector was added and then dropped on 2026-12-08 as redundant with the charts and filters), with search, sort, paging and export; Operators keep the quantity-only detail table. Removed: the Cost Centre Livewire page, view, `ConsumptionReport` service, nav group and tests; `/app/cost-centre/consumption` redirects to `/app/reports/consumption`. Year-on-year comparison was removed from Consumption Analysis because Financial Year Comparison owns it. Verified in the browser (all seven groupings, Operator sees no selector, redirect works, no console errors) and by tests (grouped rows/columns, Operator ignores grouping, redirect, no compare on Consumption; full suite 264 passed).

Overlaps reviewed and deliberately kept: Stock "Received and Issued by Month" (the only combined flow chart Operators see); per-measure category pies and top-item bars (different measures); Items master stock columns vs Stock Analysis; Inward Analysis table vs Inward Register export.

### Legacy ledger rows (2026-12-08)

The Stock Ledger still held Department Return / Supplier Return / Stock Adjustment rows posted before those modules were removed. A one-off tool (`sms:purge-legacy-ledger`, commit `4bbe804`) deleted them, replayed the ledger so stock, WAC and Outward values stayed consistent, and was run on the dev and reports databases and on the live site (80 rows; 7 Outward lines for ITM-0018 that only existed because of returns/adjustments, and voucher OUT-0112, were dropped). Live check afterwards: the three types return no rows and are gone from the Type filter; all four report pages load. The tool, the `LegacySource` stand-in, the three legacy `MovementType` cases and their badge labels were then removed from the code (movement types are now Opening Stock, Inward, Outward, Reversal). Audit Trail entries about the removed modules were left as history.

### Theme lost on navigation (2026-12-08)

In dark mode the page went light after the second sidebar click: wire:navigate replaces the <html> attributes with the new page's, which dropped the `dark` class (and the collapsed-sidebar flag) while Alpine still believed dark was on. The layout script now re-applies both on every `livewire:navigated`. Reproduced on the live site and locally, fixed and covered by two new checks in `tests/Visual/shell-interactions.mjs`.

### Before deploying
- The migration `2026_12_07_000002_drop_returns_and_verification_tables` drops the Returns, Supplier Returns and Stock Verification source tables on the live database (ledger rows stay). Take a backup first.
- Run `composer install --no-dev` on the server so the removed packages are removed there too; the deploy script already does this.
- Notifications already in the live database keep working: their old `/admin/...` links are translated when opened.

## Visual regression harness

Dev-only Playwright (`@playwright/test`, Chromium headless shell downloaded to the user profile, approved by the owner 2026-12-07).
Captures full-page screenshots at the five approved viewports in light and dark and reports overflow, console errors and failed requests.
It refuses any base URL that is not localhost and takes credentials only from environment variables (local development accounts only).

```powershell
$env:SMS_EMAIL = "<local admin email>"; $env:SMS_PASSWORD = "<local password>"
npm run visual -- /app/style-guide /app/other-page
```

`npm run` is not needed for the interaction checks: `node tests/Visual/shell-interactions.mjs` (same env variables, optional `SMS_EXPECT=operator`) exercises the shell controls and prints PASS/FAIL per check.

Output goes to `tests/Visual/output/` (git-ignored). In Git Bash prefix the command with `MSYS_NO_PATHCONV=1` so `/app/...` is not rewritten.

## Charts follow the filters (2026-12-08)

Owner request: charts must show only what the filters ask for, say what they are about, show all the data (no Top N) and the dashboard must lead somewhere. Implemented in `AnalyticsReport::chart()` (subject/scope labelling, degenerate single-bar/pie charts dropped, zero slices removed, long bar lists horizontal, no folding), the Top-N limits removed from every report and from the dashboard, `sms-charts.js` (extended palette, per-point links, taller export snapshots), `<x-sms.chart :links>`, dashboard KPI/bar links and `Home::exportPdf()` (via `AnalyticsExporter::exportData`).

Verified: `tests/Feature/Reports/ChartFiltersTest.php` (15 items/departments/suppliers: nothing truncated; each filter narrows each report and the series total equals the posted data; titles/scope name the subject; Operator payloads hold no money; dashboard lists every department, links and PDF); the full suite; and a Playwright sweep of all four reports for Admin and Operator across every filter (department, machine, category, item, supplier) plus the dashboard at 1440 and 390 wide (chart count = canvases = scope chips, no "Top 10"/"All others", every title names the pinned subject, no `₹` for the Operator, no console errors, KPI cards are links, PDF downloads, department bar click opens the filtered report).
