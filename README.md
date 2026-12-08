# Vasavi Pipes — Stores Management System

A web-based **stores and inventory management system** for a manufacturing plant, built with **Laravel 13, Livewire 4 and TallStackUI**. Stock is driven entirely by an immutable movement ledger, items are valued at **moving weighted average cost (WAC)**, and every action is role-controlled and audited.

![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB-MySQL--compatible-003545?logo=mariadb&logoColor=white)

> A personal project that models the stores workflow of a pipe-manufacturing factory: receiving material from suppliers, issuing it to production departments and machines, and knowing at any moment what is in stock, what it is worth and where it went. All demo data is fictional.

## Why this project

Factory stores are a classic place where spreadsheets break down: stock goes negative, entries get edited after the fact, and nobody can say who issued what to which machine. This project tackles that with a ledger-based design:

- stock changes **only** through posted movements, never by editing a number;
- posted records are **never edited or deleted** — mistakes are corrected by a recorded reversal;
- every movement records who did it, the transaction date and the real system-entry time.

## Features

**Stock management**
- Opening Stock (with Excel bulk import), Inward (supplier receipts with invoice details), Outward (issues to a department and optional machine, with a mandatory voucher attachment; photos are automatically shrunk and stored as small PDFs) and a full Stock Ledger.
- Draft → Post workflow: drafts never touch stock; posting is transactional and concurrency-safe (two people posting the same voucher produce exactly one ledger entry).
- Negative stock is impossible; over-issuing is refused with a clear message.
- Admin-only reversal of a posted voucher, with a reason, which writes a counter-entry instead of deleting anything.

**Masters and approvals**
- Items, Categories, Suppliers, Departments, Machines (one machine can serve several departments) and a central UOM master.
- Records created by a Stores Operator wait for an Admin's approval before they can be used.

**Costing and analytics**
- Moving weighted average cost computed from the ledger in posting order. Back-dated transactions are allowed and recorded with their real entry time, and earlier valuations are never silently rewritten.
- Department and machine consumption valued at the issue-time cost.
- Interactive Chart.js analytics — Stock, Inward, Consumption and Financial-Year comparison reports — whose charts follow the active filters and click through to the underlying data.
- Export to PDF and Excel; a dashboard that can be downloaded as a PDF.

**Administration and control**
- Two roles — **Admin** and **Stores Operator** — enforced with Laravel Policies. Operators work quantity-only and never see monetary values.
- Audit trail, Recycle Bin with retention, in-app and optional e-mail notifications (for example low stock), database backups with verification, and system settings.

**User experience**
- Compact, responsive layout (desktop to phone), light and dark themes saved per user, command palette (`Ctrl K`), SPA-style navigation, and an **installable PWA** with an offline notice.

## Engineering highlights

- **Ledger as the source of truth.** Current stock and WAC are derived from posted movements; they are not editable fields.
- **Integrity in the database, not just the UI.** Foreign keys and CHECK constraints back the application rules; model hooks make posted movements immutable; multi-line posting runs inside database transactions with row locking.
- **Server-side authorisation everywhere.** Every Livewire action is re-authorised on the server; submitted totals, roles and ownership values are never trusted.
- **Security hardening.** Per-account login throttling (not bypassable with spoofed proxy headers), security response headers with a report-only CSP, private attachment storage served through authorised routes with type/size/MIME checks, hashed passwords and CSRF protection.
- **Accessibility and performance.** Audited with axe-core (no violations on the scanned pages in light and dark themes), tuned for keyboard use and touch targets, and query counts cut by memoising settings per request.
- **280+ automated feature tests** covering workflows, permissions, valuation, reports, exports and security behaviour.

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.3+, Laravel 13 |
| UI | Livewire 4, Alpine.js 3, TallStackUI 4 wrapped in project `<x-sms.*>` components |
| Styling | Tailwind CSS 4 with a custom design-token system (light and dark) |
| Charts | Chart.js 4 behind one styled wrapper component |
| Database | MariaDB (MySQL-compatible) |
| Reports | DomPDF (PDF), PhpSpreadsheet (Excel) |
| Tooling | Vite, Composer, npm, PHPUnit, Laravel Pint, Playwright and axe-core for browser checks |

## Getting started (local)

**Requirements:** PHP 8.3+, Composer 2, Node.js (LTS) with npm, and a local MariaDB/MySQL server.

```bash
# 1. Install dependencies
composer install
npm install

# 2. Configure the environment
cp .env.example .env            # PowerShell: Copy-Item .env.example .env
php artisan key:generate
```

Create an empty database (for example `vasavi_sms`) and set it in `.env`:

```ini
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=vasavi_sms
DB_USERNAME=<your local user>
DB_PASSWORD=<your local password>
```

```bash
# 3. Create the tables and the initial units of measure
php artisan migrate
php artisan db:seed --class=UomSeeder

# 4. Create the first Admin (the password is prompted, never passed as an argument)
php artisan sms:create-admin

# 5. Optional: load fictional demo data (local environment only, empty system only)
php artisan sms:demo-data

# 6. Run it
php artisan serve               # then open http://127.0.0.1:8000/app
```

The compiled front-end assets are committed in `public/build`, so `npm run build` is only needed after changing CSS or JavaScript (`npm run dev` for live reload).

### Running the tests

Tests use a separate, empty database named `vasavi_sms_test` (see `phpunit.xml`). Create it, then:

```bash
php artisan test
```

Note: the PDF/Excel exporter raises PHP's execution time limit, so on a slow machine run the suite in a few batches (for example `php artisan test tests/Feature/Stock`).

## Project structure

```text
app/
  Livewire/        Screens (Stock, Masters, Reports, Admin, Auth, Shell)
  Services/        Posting, WAC valuation, ledger, analytics, exports, backups
  Reports/         Analytics report definitions (stock, inward, consumption, financial year)
  Models/ Policies/ Enums/ Http/Middleware/
database/          Migrations (with DB-level constraints) and seeders
resources/         Blade views, <x-sms.*> design-system components, CSS tokens, chart wrapper
tests/Feature/     Workflow, permission, valuation, report, export and security tests
deploy/            Notes and script for shared-hosting deployment
docs/              Requirements, workflows, data model, authorization, UI guide, security
```

## Documentation

- [`docs/01_PROJECT_REQUIREMENTS.md`](docs/01_PROJECT_REQUIREMENTS.md) — scope and business requirements
- [`docs/02_MODULES_AND_WORKFLOWS.md`](docs/02_MODULES_AND_WORKFLOWS.md) — module behaviour and workflows
- [`docs/03_DATA_MODEL.md`](docs/03_DATA_MODEL.md) — entities, relationships and calculations
- [`docs/04_AUTHORIZATION_AND_APPROVALS.md`](docs/04_AUTHORIZATION_AND_APPROVALS.md) — roles, permissions and approvals
- [`docs/05_UI_UX_GUIDE.md`](docs/05_UI_UX_GUIDE.md) — visual language and interaction rules
- [`docs/06_SECURITY_AND_DEPLOYMENT.md`](docs/06_SECURITY_AND_DEPLOYMENT.md) — security, headers, PWA and deployment
- [`docs/07_IMPLEMENTATION_PLAN.md`](docs/07_IMPLEMENTATION_PLAN.md) — build phases and acceptance checks

## Security note

Never commit `.env`, database passwords, API keys, production exports, private attachments or backups. Uploaded documents live outside the web root and are served only through authorised routes.

## Status and licence

Actively developed as a personal project. No licence has been specified, so all rights are reserved by default; please ask before reusing the code.

Author: [@Vaheedbasha](https://github.com/Vaheedbasha)
