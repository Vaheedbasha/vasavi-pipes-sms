#!/usr/bin/env bash
# Update the Hostinger install from git. Run over SSH from the app folder:
#   cd ~/domains/<site>/vasavi-sms && bash deploy/deploy.sh
#
# Layout:  DOMAIN/vasavi-sms (this git checkout, not web accessible)  ->  DOMAIN/public_html (web root)
# Override the PHP binary if SSH's default is older than 8.4:  PHP=/opt/alt/php84/usr/bin/php bash deploy/deploy.sh
set -euo pipefail

PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB_DIR="${WEB_DIR:-$(dirname "$APP_DIR")/public_html}"

cd "$APP_DIR"
[ -f .env ] || { echo "No .env in $APP_DIR — create it first (see deploy/DEPLOY.md)."; exit 1; }
[ -d "$WEB_DIR" ] || { echo "Web root $WEB_DIR not found."; exit 1; }

echo "==> Taking the site offline briefly"
"$PHP" artisan down --retry=60 || true
trap '"$PHP" artisan up' EXIT

echo "==> Pulling latest code"
git pull --ff-only

echo "==> Installing PHP dependencies (no dev packages)"
"$PHP" "$(command -v "$COMPOSER")" install --no-dev --optimize-autoloader --no-interaction

echo "==> Database migrations"
"$PHP" artisan migrate --force

echo "==> Publishing assets to the web root"
"$PHP" artisan filament:assets
"$PHP" artisan storage:link >/dev/null 2>&1 || true
cp -R public/. "$WEB_DIR"/
# The web root needs the production entry point (app lives outside it), not the stock Laravel one.
cp deploy/public_index.php "$WEB_DIR/index.php"

echo "==> Rebuilding caches"
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan event:cache
"$PHP" artisan filament:cache-components || true

echo "==> Done. Revision: $(git rev-parse --short HEAD)"
