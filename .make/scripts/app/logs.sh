#!/usr/bin/env bash
# Follows the logs of every container, or of one (SERVICE). Ctrl+C to quit.
# Laravel's own log is in storage/logs/laravel.log.
#
# @usage make app@logs [SERVICE=app|queue|scheduler|db|vite|mailpit]
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@logs
args=(logs -f --tail=100)
if [ -n "${SERVICE:-}" ]; then args+=("$SERVICE"); fi
compose "${args[@]}"
