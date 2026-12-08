#!/usr/bin/env bash
# Creates or updates the database tables (pending migrations only).
#
# @usage make db@migrate
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env db@migrate
in_app php artisan migrate --force
