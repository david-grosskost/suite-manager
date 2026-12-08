#!/usr/bin/env bash
# Fills the database with the roles, accounts and demonstration data of
# database/seeders/. Local only.
#
# @usage make db@seed
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env db@seed
[ "$APP_ENV" = local ] || die "db@seed : réservé au local (APP_ENV=$APP_ENV)"
in_app php artisan db:seed
