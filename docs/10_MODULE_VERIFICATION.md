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
| Visual inspection at 1440, 1366, 768, 390 | **Blocked** | The Browser pane is ~334 px wide, so larger emulated viewports are downscaled to an unreadable screenshot. Needs a wider pane or the Playwright dev harness (decision pending, see below) |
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
- Install Playwright (dev dependency plus a Chromium download) for repeatable five-viewport screenshots, or widen the pane. Needs owner OK before downloading.
- Six interactive elements are under 24 px tall (xs buttons and theme-switch segments): review touch-target sizes when the shell is built (M1).
