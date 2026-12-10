#!/usr/bin/env bash
# Builds the release archive, dist/mada-commerce-<version>.zip, from the working tree.
#
# The admin and public scripts must be built first (npm run build). The archive gets the production
# dependencies only, installed in a copy: the vendor/ folder of the working tree is left as it is.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"

version="$(sed -n 's/^ \* Version: *//p' mada-commerce.php)"
for asset in admin/js/build/index.asset.php public/js/build/selection.asset.php; do
	if [ ! -f "$asset" ]; then
		echo "Missing $asset: run npm run build first." >&2
		exit 1
	fi
done

rm -rf dist
mkdir -p dist/mada-commerce
rsync -a --exclude-from=.distignore --exclude=/vendor ./ dist/mada-commerce/

# Production dependencies only. composer.json stays, to tell where the vendor/ folder comes from, as WordPress.org
# asks; the lock file goes.
cp composer.json composer.lock dist/mada-commerce/
composer install --working-dir=dist/mada-commerce --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
rm dist/mada-commerce/composer.lock

(cd dist && zip -qr "mada-commerce-$version.zip" mada-commerce)
echo "dist/mada-commerce-$version.zip"
