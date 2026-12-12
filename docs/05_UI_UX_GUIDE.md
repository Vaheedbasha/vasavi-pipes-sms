# 05 — UI/UX Design Guide

## 1. Product experience

Create a premium, professional factory/business management application. The interface should feel like a modern SaaS operations console: clear hierarchy, dense but readable data tables, predictable interactions, consistent status communication and minimal visual clutter.

This is a desktop-first operational application that must remain usable on tablets and mobile browsers. Do not design it like a marketing landing page.

## 2. Application shell

- Persistent left sidebar, collapsible where appropriate.
- Sidebar groups for the six primary modules. One group is open at a time, and the group of the current page opens on load. On desktop the menu button sits in the top-left corner of the sidebar; on narrower screens it sits in the top bar.
- Compact top navigation with global search where useful, notifications, theme control and current-user menu.
- Clear page title and optional short description.
- Breadcrumbs for deeper resource pages.
- Entry forms have a back link above the title and warn before unsaved input is lost.
- On phones, list rows show as labelled cards (no sideways scrolling) and filters sit behind a "Filters" button.
- Keep primary actions easy to discover and secondary actions in menus.
- Keep filters and key table actions close to the data they affect.

## 3. Approved design tokens

### Light theme

| Token | Value | Intended use |
|---|---|---|
| Deep Navy | `#142B4A` | Navigation, strong headings, key brand areas |
| Primary Blue | `#2457C5` | Primary actions, selected states, links |
| Accent Orange | `#F28C28` | Highlights and limited attention cues |
| Light Background | `#F4F7FB` | Main application background |
| Primary Text | `#172B4D` | Main readable text |
| Success | `#15803D` | Success/approved/healthy state |
| Warning | `#B45309` | Warning/pending/reorder state |
| Danger | `#B42318` | Error/rejected/destructive state |

### Dark theme

Implement a cohesive dark theme using the approved v0.4 dark tokens if that design guide is available in the project. If it is not present, propose a dark palette derived from the light tokens and ask for approval before finalizing it. Do not invent a conflicting brand palette.

## 4. Typography and spacing

- Use a clean sans-serif font with clear distinction between page titles, section headings, table labels and helper text.
- Prioritize readability over decorative typography.
- Use a consistent spacing scale and alignment system.
- Avoid oversized hero headings, decorative illustrations and excessive gradients.
- Use subtle borders and restrained shadows to separate surfaces.

## 5. Data table standards

Where appropriate, provide:

- Search
- Sortable columns
- Advanced filters
- Visible active-filter chips
- Pagination and page-size selection
- Row selection and authorized bulk actions
- Column visibility controls where useful
- Clear empty, loading and error states
- Consistent date, quantity and currency formatting
- View/detail actions and safe confirmation for destructive or irreversible actions

Build tables from the shared `<x-sms.data-table>` (TallStackUI Table plus the project's filter bar, chips, column control and bulk actions) so behaviour is identical on every screen.

## 6. Forms and transactions

- Group related fields into clear sections.
- Use repeatable line-item forms for multi-item Inward and Outward vouchers.
- Auto-fill derived fields such as Category and UOM from the selected Item where appropriate.
- Make required fields visibly clear.
- Show field-level validation errors.
- Display a clear distinction between Save Draft and Save & Post.
- Warn users before irreversible posting.
- Show calculated totals and quantities as read-only derived information.
- Never expose cost values to Stores Operators through hidden frontend fields; do not send Admin-only cost data to their browser.

## 7. Statuses and feedback

Use consistent labels and visual treatments for Draft, Pending Approval, Approved, Rejected, Posted, Reversed, Active, Disabled and low-stock alerts. Do not rely on color alone; include readable text/icons. Show confirmations and success/failure feedback after actions.

## 8. Dashboard principles

- Dashboard is an operational summary, not a reporting warehouse.
- Admin dashboard may show valuation and approval/alert counts.
- Stores Operator dashboard is quantity-focused.
- Detailed chart comparisons belong in Reports.
- Every dashboard figure leads somewhere: KPI cards open the matching report (month or financial-year range applied), the Items-below-minimum card opens the low-stock list, and each department bar opens Consumption Analysis filtered to that department and period. The "Download PDF" button exports the headline figures and both charts (picture plus data table); an Operator's file never contains money.

## 8a. Chart rules (dashboard and Reports)

- **Charts follow the filters.** A chart that would break the data down by a dimension the user has already pinned (for example a department breakdown when one department is chosen) is not drawn; a breakdown of a single thing, or a pie with a single slice, is dropped because a headline figure already says it.
- **Every chart names its subject.** The title carries the pinned filters ("Monthly Consumption Trend — Extrusion · ITM-0007 – Ball Bearing") and a chip row under it states the period, the filters and "All N shown". The same title is used in PDF/Excel exports.
- **Show what the data has.** No "Top 10", no `take(N)` and no folding into "All others": every department, machine, item, supplier or category with data is drawn. Long lists run as horizontal bars inside a scrollable panel (the PDF/Excel export holds every row); pies keep every slice with a palette that repeats lighter/darker after the eighth colour.
- Bars and slices may carry a link (`links`) that opens the page holding those records.
## 9. Light/dark mode

- Support both themes.
- Provide an obvious theme toggle.
- Persist the user's preference on their account (`users.theme`) and in the browser, so it follows them to any device. The dark palette is approved (docs/08).
- Check contrast, table readability, status colors and form controls in both themes.

## 10. TallStackUI implementation (owner-approved 2026-12-07; supersedes "Filament-first")

Build UI with Livewire components and TallStackUI, wrapped in the project's `<x-sms.*>` design-system components so every screen shares one visual language. The approved tokens in section 3 are the single source of colour; no token changes without approval. Each page is designed for its own purpose (not forced into one template), reviewed before coding, and verified at 1440x900, 1366x768, 768x1024, 390x844 and 360x800 in light and dark before it is accepted. See `docs/09_TALLSTACKUI_MIGRATION_PLAN.md`. Filament stays only until the final cutover milestone.
