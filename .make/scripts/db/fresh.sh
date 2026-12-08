#!/usr/bin/env bash
# Drops every table, recreates them and fills them again (db@seed).
# Local only: everything in the database is lost.
#
# @usage make db@fresh
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env db@fresh
[ "$APP_ENV" = local ] || die "db@fresh : réservé au local (APP_ENV=$APP_ENV)"
in_app php artisan migrate:fresh --seed
