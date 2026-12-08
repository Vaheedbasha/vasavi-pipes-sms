# 06 — Security and Deployment Principles

## 1. Environment separation

Maintain separate environments:

- Local development on the developer's Windows computer.
- Hostinger pilot/staging environment.
- Company-owned production environment after acceptance.

Each environment has its own `.env`, database, application key, mail configuration and storage credentials. Never copy a production `.env` into local development or commit secrets to Git.

## 2. Authentication and sessions

- Use Laravel's secure authentication mechanisms (session guard) with the application's own sign-in screen, forced password change and active-account check (`EnsureActiveUser`).
- Hash passwords using Laravel's supported secure password hashing.
- Apply login rate limiting and secure password reset flow.
- Use HTTPS on hosted environments.
- Use secure, HTTP-only and appropriate SameSite session cookies.
- Disabling an account must revoke active sessions.
- V1 has no 2FA and no inactivity-based forced logout requirement.
- Encourage sign-out on shared factory computers; do not interpret the no-auto-logout decision as permission to use insecure sessions.

## 3. Authorization and data privacy

- Use server-side policies and action authorization.
- Admin-only monetary information must not be sent to the Stores Operator browser, even if it is merely hidden in the UI.
- Stores Operator exports and reports must remain quantity-only.
- Validate ownership, Department/Machine relationship and transaction state on the server.
- Never trust client-supplied role, price, WAC, stock balance or posting status.

## 4. Private files

- Keep private uploaded files outside the public web root using Laravel private storage.
- Outward voucher attachment is mandatory.
- Supporting evidence for returns may be optional subject to the confirmation checkpoints.
- No Supplier Inward invoice image/PDF upload is required.
- Serve private files through authorized controller/routes or an equivalent protected delivery method.
- Validate file type, size and content as appropriate; use safe filenames and do not trust user-supplied paths.
- Back up private files together with the database.

## 5. Database and stock integrity

- Use MariaDB/MySQL-compatible migrations and test on the same database family intended for deployment.
- Use decimal types for monetary values; never use binary floating-point for money.
- Use database transactions for posting multi-line vouchers and applying stock movements.
- Lock or otherwise safely serialize item balance changes to prevent race-condition negative stock.
- Preserve a traceable stock ledger and immutable posted records.
- Do not hard-delete masters referenced by posted movements.
- Backdate handling must follow the confirmed chronological valuation policy.

## 6. Application configuration

### Local

- `APP_ENV=local`
- `APP_DEBUG=true` may be used only in the local development environment.
- Local database is separate from Hostinger.
- Use `php artisan serve` for the initial local testing workflow unless the owner chooses another local server setup.

### Hosted/pilot/production

- `APP_ENV=production`
- `APP_DEBUG=false`
- HTTPS enforced.
- Correct host/domain in `APP_URL`.
- Private storage and `.env` remain outside the public web root.
- Configure secure mail delivery before enabling invitations/password resets.
- Set correct Asia/Kolkata timezone behavior.
- Run migrations with a controlled deployment process and backup first.

## 7. Hosting and ownership plan

- Initial pilot may be deployed to the developer's Hostinger account and temporary domain with clear disclosure that it is a pilot environment.
- If the company accepts the system, move it to company-owned hosting and domain.
- Company should own the production domain, Hostinger account, source repository, database, private documents and backup account.
- Proposed production subdomain: `stores.vasavipipes.com`, subject to company DNS/domain control.
- Keep configuration portable. Do not hardcode host-specific paths or credentials.
- Hostinger Premium may be used for the pilot; monitor resource/disk use before production sizing.

## 8. Backups and disaster recovery

- Daily database and uploaded-document backups are required.
- Cloudflare R2 is the selected independent backup destination.
- Keep backup credentials outside source code and encrypt/protect backup objects.
- Retention is 30 days of daily backups by default (Settings) and the restore test runs monthly and after each database-changing deployment (decision C6, docs/08).
- A backup is not considered verified until a restore test succeeds.

## 9. Deployment rule

Do not begin public deployment merely because the login screen works. Deployment readiness requires functional tests, permission tests, stock integrity tests, backup/restore verification, HTTPS, correct private file delivery and reviewed environment configuration.

## Demo data (Admin-only, Settings page)

Owner decision: Settings has **Load demo data** and **Delete demo data** buttons, visible to Admins only.

- Loading is allowed only into an **empty** system (no categories, items, suppliers, departments, machines or stock records). It runs the real posting services and creates a demo Stores Operator login (`operator@vasavi-demo.test`, password shown once). An optional toggle adds ~2.5 years of history (slower).
- Deleting is allowed only while the data is still the demo set. The moment any business record is created after the demo load finished, deletion is refused permanently, so real posted transactions can never be bulk-deleted.
- Deleting wipes masters, stock, vouchers and attachments plus the demo operator and the audit/notification rows the load generated. Users, UOMs and settings are kept. A typed confirmation (`DELETE DEMO DATA`) is required, and `demo_data.loaded` / `demo_data.deleted` are audited.
- Implemented in `App\Services\DemoDataManager`; the `sms:demo-data*` commands remain local-only on the command line.

## Email

Email is optional. In-app (bell) notifications always work. To also send email, set on the server `.env`: `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. `MAIL_DRIVER` and `MAIL_ENCRYPTION` are ignored by Laravel 13 (port 587 uses STARTTLS automatically; port 465 needs `MAIL_SCHEME=smtps`). Gmail needs an App Password. After editing `.env` run `php artisan config:cache`. Then in Administration > Settings save the notification address, tick "Also send notifications by email" and press **Send test email**; the result is shown and audited.

## Cloudflare R2 backups

In the server `.env`: `BACKUP_DISK=r2`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT` (`https://<account-id>.r2.cloudflarestorage.com`), then `php artisan config:cache`. Create the bucket private, with an API token limited to Object Read & Write on that bucket. `php artisan sms:backup` prints the disk it wrote to; it must say `r2`. Environment values are read through `config/` only (`env()` outside config files returns nothing once the configuration is cached). On shared hosting set `BACKUP_VERIFY_DATABASE` to a pre-created empty scratch database for `sms:backup-verify`.

## One-off: remove legacy Returns / Stock Adjustment ledger rows

Department Returns, Supplier Returns and Stock Verification were removed (docs/08, 2026-12-07), but a database that was used before then still holds the ledger rows they posted (they show in the Stock Ledger as "Department Return", "Supplier Return" and "Stock Adjustment"). To remove them and rebuild stock, WAC and Outward values:

```
php artisan sms:purge-legacy-ledger                      # dry run: reports what would happen, changes nothing
php artisan sms:purge-legacy-ledger --force              # takes a backup first, asks to confirm, then applies
php artisan sms:purge-legacy-ledger --force --drop-uncovered
```

- Run it only from the server shell by an Admin/owner, after checking the dry-run report. It is not scheduled and no screen runs it.
- If an Outward can no longer be covered once the returns/adjustments are gone (it was only possible because of them), the command stops and lists those lines. `--drop-uncovered` removes exactly those Outward lines (and a voucher whose last line goes); attachment files stay on disk and are listed. Review the list before using it.
- It runs in one database transaction, never leaves negative stock, and writes an audit entry `ledger.legacy_purged`.
