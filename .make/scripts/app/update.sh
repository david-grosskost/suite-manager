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
"$SCRIPTS/composer/install.sh"
"$SCRIPTS/npm/install.sh"

if [ "$APP_ENV" = local ]; then
  # Laravel Boost: guidelines in CLAUDE.md and skills in .claude/skills, from .ai/.
  in_app php artisan boost:update --no-discover
fi
"$SCRIPTS/app/start.sh"
"$SCRIPTS/db/migrate.sh"
