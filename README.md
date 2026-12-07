# Vasavi Pipes Stores Management System (SMS)

## Project overview

Vasavi Pipes SMS is a private, browser-based internal business application for managing factory stores, stock movements, approvals, cost-centre consumption and operational reports at Vasavi Pipes Private Limited.

It is not a public company website. Authorized Admins and Stores Operators use individual accounts to perform their permitted work through a web browser.

## Main application modules

1. Dashboard
2. Stock Management
3. Master Management
4. Cost Centre Management
5. Reports
6. Administration & Control

## Technology

| Layer | Technology |
|---|---|
| Backend framework | Laravel 13 |
| Application UI | TallStackUI 4 (wrapped in `<x-sms.*>` components) |
| PHP | 8.3+ |
| Reactive UI layer | Livewire 4 + Alpine.js 3 |
| Styling | Tailwind CSS 4 |
| Database | MariaDB / MySQL-compatible |
| Frontend build | Vite + npm |
| PHP dependencies | Composer |

Do not change this stack without the project owner's approval. See `CLAUDE.md` for implementation rules.

## Development approach

Development starts locally on Windows. Hostinger deployment happens only after the application has been implemented and tested locally. The local database must be separate from the Hostinger database.

The anticipated local project location is:

```text
C:\xampp\htdocs\vasavi-sms
```

The anticipated local browser address during development is:

```text
http://127.0.0.1:8000
```

The application lives under `/app` (sign-in at `/app/login`). The earlier `/admin` addresses redirect to the matching `/app` screen, so old bookmarks keep working.

## Local setup checklist

Confirm these tools are available before creating or modifying the project:

- [ ] PHP 8.3+
- [ ] Composer 2.x
- [ ] Node.js LTS and npm
- [ ] Git
- [ ] XAMPP MariaDB/MySQL service (Apache is not required when using `php artisan serve`)
- [ ] VS Code
- [ ] Claude Code

Example version checks in PowerShell:

```powershell
php -v
composer --version
node -v
npm -v
git --version
```

Do not copy credentials from the Hostinger `.env` into the local `.env`. Configure a separate local database, for example `vasavi_sms`, using the actual local database username/password from XAMPP/phpMyAdmin.

## Repository documentation

- `CLAUDE.md` — mandatory Claude Code instructions
- `docs/01_PROJECT_REQUIREMENTS.md` — scope and business requirements
- `docs/02_MODULES_AND_WORKFLOWS.md` — detailed module behavior
- `docs/03_DATA_MODEL.md` — logical entities, relationships and calculations
- `docs/04_AUTHORIZATION_AND_APPROVALS.md` — roles, permissions and approval rules
- `docs/05_UI_UX_GUIDE.md` — visual language and interaction requirements
- `docs/06_SECURITY_AND_DEPLOYMENT.md` — security and deployment principles
- `docs/07_IMPLEMENTATION_PLAN.md` — build phases and acceptance checks
- `docs/08_CONFIRMATION_CHECKPOINTS.md` — items requiring owner confirmation before affected behavior is coded

## Important safety note

Never commit `.env`, database passwords, API keys, private certificates, production exports, private attachments or backup files. Keep private uploaded documents outside the public web root and serve them only through authorized application routes.
