#!/usr/bin/env bash
# Opens a shell in the app container (php, composer, npm available), in /app.
#
# @usage make app@shell
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@shell
in_app bash
