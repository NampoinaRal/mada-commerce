#!/usr/bin/env bash
# Checks that the translations are complete and up to date. Needs the wp-env sites, the built scripts and gettext.
#
# 1. The template (languages/mada-commerce.pot) holds the strings of the code: line numbers aside.
# 2. Each translation (.po) translates every string of the template.
# 3. The compiled files (.mo for PHP, .json for the scripts) match the translations.
#
# After changing strings: npm run i18n:pot, npm run i18n:update, translate the new strings, npm run i18n:compile.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
work="$root/dist/i18n-check"
rm -rf "$work"
mkdir -p "$work"
fail=0

strings() {
	# The strings and their comments, without line numbers or the creation date.
	msgcat --no-location --sort-output "$1" | grep -v '^"POT-Creation-Date:'
}

cp languages/mada-commerce.pot "$work/committed.pot"
npm run --silent i18n:pot >/dev/null 2>&1
if ! diff -u <(strings "$work/committed.pot") <(strings languages/mada-commerce.pot) >"$work/pot.diff"; then
	echo 'The template does not match the strings of the code. Run npm run i18n:pot, then update the translations:' >&2
	head -40 "$work/pot.diff" >&2
	fail=1
fi

for po in languages/*.po; do
	if ! msgcmp "$po" languages/mada-commerce.pot 2>"$work/msgcmp.log"; then
		echo "$po does not translate every string:" >&2
		head -20 "$work/msgcmp.log" >&2
		fail=1
	fi
done

(cd languages && find . -maxdepth 1 \( -name '*.mo' -o -name '*.json' \) -exec md5sum {} + | sort -k2) >"$work/before.md5"
npm run --silent i18n:compile >/dev/null 2>&1
(cd languages && find . -maxdepth 1 \( -name '*.mo' -o -name '*.json' \) -exec md5sum {} + | sort -k2) >"$work/after.md5"
if ! diff -u "$work/before.md5" "$work/after.md5" >"$work/compiled.diff"; then
	echo 'The compiled translations are out of date. Run npm run i18n:compile and commit the result:' >&2
	cat "$work/compiled.diff" >&2
	fail=1
fi

[ "$fail" = 0 ] && echo 'Translations are complete and up to date.'
exit "$fail"
