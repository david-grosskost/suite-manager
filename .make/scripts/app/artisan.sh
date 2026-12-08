#!/usr/bin/env bash
# Runs an artisan command in the app container.
#
# @usage make app@artisan ARGS="route:list"
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@artisan
[ -n "${ARGS:-}" ] || die 'app@artisan : préciser la commande, ex. make app@artisan ARGS="route:list"'

# Word splitting wanted: ARGS holds the command and its arguments.
# shellcheck disable=SC2086
in_app php artisan $ARGS
