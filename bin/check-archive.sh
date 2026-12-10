#!/usr/bin/env bash
# Checks a release archive: its contents, then a clean installation on a new WordPress site with WooCommerce.
#
# Usage: bin/check-archive.sh dist/mada-commerce-<version>.zip
#
# The site is a separate wp-env environment on port 8890 (ARCHIVE_SITE_PORT), without a tests site, destroyed at the
# end (KEEP_SITE=1 keeps it). WordPress and WooCommerce are those of .wp-env.json; CORE and WOOCOMMERCE (a zip URL) override them.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
archive="$(realpath "${1:?Usage: bin/check-archive.sh <archive.zip>}")"
port="${ARCHIVE_SITE_PORT:-8890}"
site="http://localhost:$port"
wp_env="$root/node_modules/.bin/wp-env"
work="$root/dist/site"

fail() {
	echo "FAILED: $*" >&2
	exit 1
}
step() {
	echo "== $*"
}

# --- Contents -------------------------------------------------------------------------------------------------

step 'Contents of the archive'
files="$(unzip -Z1 "$archive")"
for required in mada-commerce/mada-commerce.php mada-commerce/readme.txt mada-commerce/LICENSE mada-commerce/uninstall.php \
	mada-commerce/vendor/autoload.php mada-commerce/composer.json mada-commerce/admin/js/build/index.asset.php \
	mada-commerce/public/js/build/selection.asset.php mada-commerce/languages/mada-commerce.pot; do
	grep -qx "$required" <<<"$files" || fail "missing $required"
done
forbidden='^mada-commerce/(tests|node_modules|\.git|\.github|artifacts|dist|coverage)/|^mada-commerce/vendor/(phpunit|squizlabs|wp-coding-standards|yoast|dealerdirect)/|^mada-commerce/(composer\.lock|package(-lock)?\.json|\.wp-env[^/]*\.json|phpunit\.xml\.dist|phpcs\.xml\.dist|\.distignore|\.phpunit\.result\.cache)$'
if found="$(grep -E "$forbidden" <<<"$files")"; then
	fail "development files in the archive:"$'\n'"$(head -20 <<<"$found")"
fi
echo "$(wc -l <<<"$files") files, no development file."

# --- A new site -------------------------------------------------------------------------------------------------

core="${CORE:-$(jq -r .core "$root/.wp-env.json")}"
plugin_check="${PLUGIN_CHECK:-2.2.0}"
woocommerce="${WOOCOMMERCE:-$(jq -r '.plugins[] | select(test("woocommerce"))' "$root/.wp-env.json")}"

rm -rf "$work"
mkdir -p "$work"
unzip -q "$archive" -d "$work/plugin"
cat >"$work/.wp-env.json" <<JSON
{
	"core": "$core",
	"phpVersion": "$(jq -r .phpVersion "$root/.wp-env.json")",
	"plugins": [ "$woocommerce", "https://downloads.wordpress.org/plugin/plugin-check.$plugin_check.zip" ],
	"mappings": { "wp-content/plugins/mada-commerce": "./plugin/mada-commerce" },
	"port": $port,
	"testsEnvironment": false
}
JSON

cd "$work"
cleanup() {
	if [ -n "${KEEP_SITE:-}" ]; then
		echo "The site stays at $site: (cd $work && npx wp-env destroy) removes it."
		return
	fi
	(cd "$work" && "$wp_env" destroy --force >/dev/null 2>&1) || true
}
trap cleanup EXIT

step "New site: $core, $woocommerce"
"$wp_env" start >/dev/null
wp() {
	"$wp_env" run cli wp "$@" 2>"$work/wp-error.log" || {
		status=$?
		grep -E 'Error|Warning|Fatal' "$work/wp-error.log" >&2 || true
		return $status
	}
}
api() {
	curl -sS -o "$work/response.json" -w '%{http_code}' "$@"
}

wp option update woocommerce_currency MGA >/dev/null
wp option update woocommerce_price_num_decimals 0 >/dev/null
wp plugin is-installed mada-commerce || fail 'the plugin is not found'

step 'Activation'
wp plugin activate mada-commerce >/dev/null || fail 'the activation failed'

step "Plugin Check $plugin_check: the WordPress.org review checks, experimental and low-severity ones included"
# Any error or warning fails, except load_plugin_textdomain(): WordPress loads the translations of plugins hosted on
# WordPress.org by itself, but MadaCommerce is distributed from GitHub with its own translations.
wp plugin activate plugin-check >/dev/null
findings="$(wp plugin check mada-commerce --include-experimental --include-low-severity-errors \
	--include-low-severity-warnings --ignore-codes=PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound \
	--format=csv --fields=type,code,file,line,message | grep -E '^(ERROR|WARNING),' || true)"
wp plugin deactivate plugin-check >/dev/null
[ -z "$findings" ] || fail "Plugin Check:"$'\n'"$findings"
schema="$(wp eval 'echo \MadaCommerce\Core\Upgrader::SCHEMA_VERSION;')"
[ "$(wp option get madacommerce_db_version)" = "$schema" ] || fail 'the data was not installed'
page="$(wp option get madacommerce_contact_cart_page_id)"
[ "$(wp post get "$page" --field=post_status)" = publish ] || fail 'no contact cart page'

step 'First Owner and the API, through Apache'
owner="$(wp user create owner owner@example.com --role=subscriber --user_pass=Archive-Check-2026 --porcelain)"
wp eval "\\MadaCommerce\\Plugin::instance()->members()->save( $owner, 'owner', 'active' );" >/dev/null
[ "$(api "$site/?rest_route=/madacommerce/v1/auth/login" -H 'Content-Type: application/json' \
	-d '{"email":"owner@example.com","password":"Archive-Check-2026","device_type":"android","device_name":"Archive check"}')" = 200 ] ||
	fail "sign-in: $(cat "$work/response.json")"
token="$(jq -r .data.access_token "$work/response.json")"
bearer=(-H "Authorization: Bearer $token" -H 'Content-Type: application/json')
[ "$(api "$site/?rest_route=/madacommerce/v1/users/me" "${bearer[@]}")" = 200 ] ||
	fail "the access token does not reach WordPress: $(cat "$work/response.json")"
[ "$(jq -r .data.role "$work/response.json")" = owner ] || fail 'wrong role'
[ "$(api "$site/?rest_route=/madacommerce/v1/products" "${bearer[@]}" \
	-d '{"type":"simple","name":"Lamba","regular_price":"15000","status":"publish"}')" = 201 ] ||
	fail "product creation: $(cat "$work/response.json")"
product="$(jq -r .data.id "$work/response.json")"

step 'Public product page'
[ "$(api -L "$site/?p=$product")" = 200 ] || fail 'the product page does not open'
grep -q 'madacommerce-add-to-selection' "$work/response.json" || fail 'no "Add to my selection" button'
grep -q '15[^0-9]\{1,12\}000' "$work/response.json" || fail 'no price in ariary'
! grep -qE '<(button|a|input)[^>]*class="[^"]*single_add_to_cart_button' "$work/response.json" ||
	fail 'the WooCommerce purchase button is shown'

step 'Deactivation keeps the data'
wp plugin deactivate mada-commerce >/dev/null
[ "$(wp option get madacommerce_db_version)" = "$schema" ] || fail 'the data was lost on deactivation'
wp plugin activate mada-commerce >/dev/null || fail 'the reactivation failed'

step 'Uninstallation with "Delete all data"'
wp option update madacommerce_delete_data_on_uninstall 1 >/dev/null
# The plugin folder is mounted into the container and cannot be deleted from inside: uninstall.php runs all the same.
wp plugin uninstall mada-commerce --deactivate --skip-delete >/dev/null || fail 'the uninstallation failed'
left="$(wp option list --search='madacommerce_*' --field=option_name)"
[ -z "$left" ] || fail "options left: $left"
meta="$(wp eval "echo count( preg_grep( '/^_madacommerce_/', array_keys( get_user_meta( $owner ) ) ) );")"
[ "$meta" = 0 ] || fail "member data left: $meta keys"
[ "$(wp post get "$product" --field=post_type)" = product ] || fail 'the product was deleted'
[ "$(wp post get "$page" --field=post_status)" = publish ] || fail 'the contact cart page was deleted'

echo 'The archive installs, works and uninstalls cleanly.'
