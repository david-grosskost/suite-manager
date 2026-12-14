#!/usr/bin/env bash
# Installs the suite-manager from scratch. Safe to re-run: done steps are skipped.
# Creates .env from .env.example (address, generated passwords), builds the
# image, installs the PHP and JavaScript dependencies, starts the containers
# and creates the database tables. In production, the dependencies and the
# assets are built into the image.
#
# @usage make app@install [APP_HOST=suite-manager.dev.localhost]
# @usage make app@install APP_ENV=production APP_HOST=suite-manager.example.com
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@install
"$SCRIPTS/app/check.sh"

if [ ! -f "$ENV_FILE" ]; then
  if [ "$APP_ENV" = production ] && [ -z "${APP_HOST:-}" ]; then
    die "app@install : préciser l'adresse, ex. « make app@install APP_ENV=production APP_HOST=suite-manager.exemple.fr »"
  fi
  run cp "$ENV_EXAMPLE" "$ENV_FILE"
  if [ "$APP_ENV" = production ]; then
    set_env_value "$ENV_FILE" APP_ENV production
    set_env_value "$ENV_FILE" APP_DEBUG false
    # Journals read with make app@logs. No e-mail goes out until an SMTP account
    # is set: they are written there too (level debug), invitation links included.
    set_env_value "$ENV_FILE" LOG_STACK stderr
    set_env_value "$ENV_FILE" MAIL_MAILER log
  fi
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

if ! grep -q '^APP_KEY=base64:' "$ENV_FILE"; then
  # Same format as artisan key:generate, which cannot write in production.
  set_env_value "$ENV_FILE" APP_KEY "base64:$(openssl rand -base64 32)"
fi
# Holds secrets: for its owner only.
chmod 600 "$ENV_FILE"

compose build

if [ "$APP_ENV" = local ]; then
  "$SCRIPTS/composer/install.sh"
  "$SCRIPTS/npm/install.sh"
  # Laravel Boost: guidelines in CLAUDE.md and skills in .claude/skills, from .ai/.
  in_app php artisan boost:update --no-discover
fi

"$SCRIPTS/app/start.sh"
"$SCRIPTS/db/migrate.sh"

if [ "$APP_ENV" = production ]; then
  # Roles and hosting providers; no account outside local.
  in_app php artisan db:seed --force
fi
