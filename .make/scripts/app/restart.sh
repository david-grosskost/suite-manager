#!/usr/bin/env bash
# Restarts the containers (e.g. after changing .env).
#
# @usage make app@restart
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

"$SCRIPTS/app/stop.sh"
"$SCRIPTS/app/start.sh"
