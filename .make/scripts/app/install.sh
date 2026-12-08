#!/usr/bin/env bash
# Installs the suite-manager from scratch. Safe to re-run: done steps are skipped.
# Creates .env from .env.example (address, generated passwords), builds the
# image, installs the PHP and JavaScript dependencies, starts the containers
# and creates the database tables.
#
# @usage make app@install [APP_HOST=suite-manager.dev.localhost]
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@install
"$SCRIPTS/app/check.sh"

if [ ! -f "$ENV_FILE" ]; then
  run cp "$ENV_EXAMPLE" "$ENV_FILE"
  if [ -n "${APP_HOST:-}" ]; then
    set_env_value "$ENV_FILE" APP_HOST "$APP_HOST"
  fi
  # Passwords: every key left as change-me in .env.example.
  while IFS='=' read -r key _; do
    if [[ $key =~ ^[A-Za-z_][A-Za-z0-9_]*$ ]] && grep -q "^$key=change-me\$" "$ENV_FILE"; then
      set_env_value "$ENV_FILE" "$key" "$(secret)"
    fi
  done < "$ENV_EXAMPLE"
  info "$ENV_FILE créé : mots de passe générés, à ne jamais commiter."
  read_env_file "$ENV_FILE"
fi

if [ "$APP_ENV" = local ]; then
  "$SCRIPTS/git/hooks.sh"
fi

compose build
"$SCRIPTS/composer/install.sh"
"$SCRIPTS/npm/install.sh"

if [ "$APP_ENV" = local ]; then
  # Laravel Boost: guidelines in CLAUDE.md and skills in .claude/skills, from .ai/.
  in_app php artisan boost:update --no-discover
fi

if ! grep -q '^APP_KEY=base64:' "$ENV_FILE"; then
  in_app php artisan key:generate --ansi
fi

"$SCRIPTS/app/start.sh"
"$SCRIPTS/db/migrate.sh"
