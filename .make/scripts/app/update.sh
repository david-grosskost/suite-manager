#!/usr/bin/env bash
# After a git pull: rebuilds the image, installs the dependencies of the lock
# files, recreates the containers and runs the new migrations.
#
# @usage make app@update
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@update
require_env_file app@update

compose pull --ignore-buildable
compose build --pull

if [ "$APP_ENV" = local ]; then
  # In production, the dependencies and the assets are built into the image.
  "$SCRIPTS/composer/install.sh"
  "$SCRIPTS/npm/install.sh"
  # Laravel Boost: guidelines in CLAUDE.md and skills in .claude/skills, from .ai/.
  in_app php artisan boost:update --no-discover
fi
"$SCRIPTS/app/start.sh"
"$SCRIPTS/db/migrate.sh"

if [ "$APP_ENV" = production ]; then
  # Brings the roles and their permissions in line with the code.
  in_app php artisan db:seed --class=RolesAndPermissionsSeeder --force
fi
