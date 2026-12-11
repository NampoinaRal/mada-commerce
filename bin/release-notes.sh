#!/usr/bin/env bash
# Prints the release notes of a version: its section of CHANGELOG.md, without the heading.
#
# Usage: bin/release-notes.sh 0.1.0
#
# Fails when the section is missing or empty, or when its heading has no date ("## [0.1.0] - YYYY-MM-DD").
set -euo pipefail

version="${1:?Usage: bin/release-notes.sh <version>}"
root="$(cd "$(dirname "$0")/.." && pwd)"
changelog="$root/CHANGELOG.md"

if ! grep -qE "^## \[${version//./\\.}\] - [0-9]{4}-[0-9]{2}-[0-9]{2}$" "$changelog"; then
	echo "CHANGELOG.md has no dated section for ${version}: \"## [${version}] - YYYY-MM-DD\"." >&2
	exit 1
fi

# From the heading of the version to the next version heading or the link references, both left out.
notes="$(awk -v heading="## [${version}] - " '
	index($0, heading) == 1 { inside = 1; next }
	inside && (/^## \[/ || /^\[[^]]+\]: /) { exit }
	inside { print }
' "$changelog" | sed -e '/./,$!d' | sed -e ':a' -e '/^\n*$/{$d;N;ba' -e '}')"

if [ -z "$notes" ]; then
	echo "The section of ${version} in CHANGELOG.md is empty." >&2
	exit 1
fi

printf '%s\n' "$notes"
