# Deploying Vasavi SMS to Hostinger (pilot) — via Git

Layout on the server (`DOMAIN` = `/home/<account-id>/domains/<your-domain>`):

```
DOMAIN/public_html/   <- web root: index.php, .htaccess, build/, css/, js/, fonts/ (copied by deploy.sh)
DOMAIN/vasavi-sms/    <- git checkout of the application (.env, vendor, storage, source) — NOT web accessible
```

Repository: `https://github.com/Vaheedbasha/vasavi-pipes-sms`. If the repository is private, the server needs a read-only deploy key (step 2); if it is public, skip step 2 and clone over HTTPS.

## 1. hPanel (browser) — once
1. Websites > this site > PHP Configuration: choose **PHP 8.4 or higher**; enable extensions
   `mbstring, xml, zip, gd, intl, bcmath, pdo_mysql, fileinfo, openssl, curl`.
2. Databases > MySQL: create a database + user. Note the full names (they start with `<account-id>_`).
3. Advanced > SSH Access: enable and note host/port/user.
4. File Manager: back up or delete the old files inside `public_html`.

## 2. Let the server read the private repo — once (SSH)
```
ssh-keygen -t ed25519 -C "hostinger-vasavi-sms" -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub
```
Copy that line into GitHub > repo > Settings > Deploy keys > Add deploy key (leave "Allow write access" OFF).
Then check: `ssh -T git@github.com`.

## 3. First install — once (SSH)
```
cd ~/domains/<your-domain>
git clone git@github.com:Vaheedbasha/vasavi-pipes-sms.git vasavi-sms
cd vasavi-sms
cp deploy/env.production.template .env
nano .env            # fill DB_DATABASE / DB_USERNAME / DB_PASSWORD
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
chmod -R u+rwX storage bootstrap/cache
php artisan migrate --force
php artisan db:seed --class=UomSeeder --force
php artisan sms:create-admin     # prompts for the first Admin's name, email and password
bash deploy/deploy.sh            # publishes assets into public_html and builds caches
```
If `php` is older than 8.4 on SSH, prefix with `PHP=/opt/alt/php84/usr/bin/php` (or the path Hostinger shows)
for `deploy.sh`, and call that binary directly for the artisan/composer commands above.

## 4. Scheduler (backups, recycle-bin purge)
hPanel > Advanced > Cron Jobs, every minute:
`cd /home/<account-id>/domains/<your-domain>/vasavi-sms && /opt/alt/php84/usr/bin/php artisan schedule:run >> /dev/null 2>&1`

Use the full PHP 8.4 path: a bare `php` in a cron job (and over SSH) is the server default, PHP 8.2, which this app refuses to run on. After saving, `/opt/alt/php84/usr/bin/php artisan schedule:list` shows the two jobs (`sms:backup` 02:00, `sms:recycle-purge` 03:00); the next morning `sms:backup` should have written a new backup.

## 5. Check
Open the site URL, sign in as the Admin, then Settings > "Run backup now". Demo data: use Settings > "Load demo data" only on an empty system, and "Delete demo data" before real use (it is refused once any real record exists). Never load it after real data is entered.

If demo records can no longer be deleted from Settings, clear the system once before real use with `php artisan sms:reset-data`. It backs up first, asks you to type `DELETE ALL DATA`, then removes all masters, stock and vouchers (users, units, settings and the Audit Trail stay). Never run it on real data.

## Updating later (every release)
On your PC (the build output `public/build` is committed, the server has no Node):
```
npm run build
git add -A && git commit -m "..." && git push
```
On the server, after taking a backup if the release has migrations (Settings > Run backup now):
```
cd ~/domains/<your-domain>/vasavi-sms && bash deploy/deploy.sh
```
`deploy.sh` puts the site in maintenance mode, pulls, installs PHP dependencies, migrates, copies assets
to `public_html`, rebuilds caches and brings the site back up. `.env` and `storage/` are never touched.
