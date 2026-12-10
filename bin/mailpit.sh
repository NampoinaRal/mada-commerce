#!/usr/bin/env bash
# Catches the emails of the wp-env sites (development and tests) in Mailpit.
#
# Usage: bin/mailpit.sh start | stop
#
# Mailpit joins the Docker network of the wp-env sites under the name "mailpit", where dev/mailpit.php sends the
# emails. Its inbox is at http://localhost:8025 (MAILPIT_PORT). Start the sites first; after "wp-env stop" or
# "destroy", start Mailpit again: the network is created anew.
set -euo pipefail

name=madacommerce-mailpit
image=axllent/mailpit:v1.21
port="${MAILPIT_PORT:-8025}"

case "${1:-}" in
start)
	project="$(docker ps --filter label=com.docker.compose.service=wordpress \
		--format '{{.Label "com.docker.compose.project"}}' | grep '^wp-env-mada-commerce-' | head -1 || true)"
	if [ -z "$project" ]; then
		echo 'The wp-env sites are not running: start them first (npm run env:start).' >&2
		exit 1
	fi
	docker rm -f "$name" >/dev/null 2>&1 || true
	docker run -d --name "$name" --network "${project}_default" --network-alias mailpit \
		-p "127.0.0.1:$port:8025" "$image" >/dev/null
	echo "Mailpit catches the emails of the sites. Inbox: http://localhost:$port"
	;;
stop)
	docker rm -f "$name" >/dev/null 2>&1 || true
	echo 'Mailpit stopped: the sites can no longer send emails.'
	;;
*)
	echo 'Usage: bin/mailpit.sh start | stop' >&2
	exit 1
	;;
esac
