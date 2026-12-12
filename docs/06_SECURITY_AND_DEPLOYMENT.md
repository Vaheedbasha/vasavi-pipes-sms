# 06 — Security and Deployment Principles

## 1. Environment separation

Maintain separate environments:

- Local development on the developer's Windows computer.
- Hostinger pilot/staging environment.
- Production environment, owned by whoever operates the system, if it is ever put into real use.

Each environment has its own `.env`, database, application key, mail configuration and storage credentials. Never copy a production `.env` into local development or commit secrets to Git.

## 2. Authentication and sessions

- Use Laravel's secure authentication mechanisms (session guard) with the application's own sign-in screen, forced password change and active-account check (`EnsureActiveUser`).
- Hash passwords using Laravel's supported secure password hashing.
- Apply login rate limiting and secure password reset flow. Sign-in is limited **per account, not per address** (a forwarded-for header can be spoofed): 5 failures per minute and 20 per 15 minutes for one email, plus 30 failures per 5 minutes from one address. A correct password clears the account counters.
- **Sign-in help (added 2026-12-12):** "Forgot password?" emails a single-use link that works for 30 minutes, only to active accounts, with the same answer for any address (3 requests per email and 10 per address in 15 minutes). The link is built from `APP_URL`. A reset signs the user out on every device; an Admin can still reset passwords. "Keep me signed in" lasts 30 days and ends on sign-out, disable or password reset. Needs working mail.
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

- The pilot is deployed to the developer's own Hostinger account on a temporary domain, clearly disclosed as a pilot environment.
- For real use, the operating organisation should own the production domain, hosting account, source repository, database, private documents and backup account.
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


## Installable app (PWA)

The application is installable on desktop and phone ("Install app" / "Add to Home screen"). It is still an online-only system: stock is posted live and nothing is available offline.

- `GET /manifest.webmanifest` (route `pwa.manifest`, built from `url()` so it works at a domain root or sub-folder) names the app "Vasavi Pipes Stores Management System" / "Vasavi SMS", opens at `/app`, standalone display, navy `#142b4a` theme colour, icons 192, 512 and maskable 512 in `public/icons/`.
- `public/sw.js` is a deliberately minimal service worker (registered from the shared document layout). Page loads always go to the network; if the network is down only the static `public/offline.html` notice is shown. It caches only public fingerprinted `/build/` files, `/icons/` and the offline page, and never pages, Livewire requests, attachments, exports or any signed-in data. Non-GET requests are never touched. Bump `VERSION` in `sw.js` to drop old caches if the file changes.
- Service workers need HTTPS (or localhost); the Hostinger site is HTTPS, so no extra setup. After deploy, confirm in Chrome DevTools > Application > Manifest that there are no errors and "Installable" is shown.
- Tests: `tests/Feature/PwaTest.php`.

## Security response headers

`App\Http\Middleware\SecurityHeaders` (web group) sends on every web response: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, a restrictive `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`, an enforced `Content-Security-Policy: frame-ancestors 'none'` and, on HTTPS, `Strict-Transport-Security`. The full CSP (`default-src 'self'` …) is sent as `Content-Security-Policy-Report-Only` first because the UI uses inline scripts and Alpine; check the browser console for violations before enforcing it. A header a controller already set (the private attachment download's sandbox CSP) is kept. `X-Powered-By` is removed from application responses.

Proxy trust: `bootstrap/app.php` still trusts every proxy (`trustProxies(at: '*')`) so HTTPS URLs work behind Hostinger's proxy. Narrowing it to Hostinger's proxy addresses needs those addresses from Hostinger; until then the client address in audit rows can be spoofed, which is why sign-in limits no longer depend on it.

## Attachments

An Outward attachment is checked in the browser as soon as it is chosen (type PDF/JPG/PNG; a PDF up to 5 MB, a picture up to 10 MB) and an upload the server rejects shows a message; the server re-validates on save. Nothing is silently dropped.

A JPG/PNG is not stored as uploaded: `App\Services\AttachmentCompressor` (PHP GD, no extra package) turns it upright using its EXIF orientation, flattens transparency onto white, scales the longest side to at most 1600 px, recompresses it as JPEG (quality 80) and embeds it in a one-page PDF. A multi-MB phone photo typically becomes a few hundred KB. The original picture is not kept. If conversion is impossible (GD missing, unreadable image, too many pixels for PHP's memory limit) the original is stored when it is within 5 MB, otherwise the upload is refused with a message. Uploaded PDFs are stored untouched. Server needs PHP's `gd` extension (already in the Hostinger list) and `upload_max_filesize`/`post_max_size` of at least 12 MB.
