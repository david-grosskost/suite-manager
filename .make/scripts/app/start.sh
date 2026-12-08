#!/usr/bin/env bash
# Starts the suite-manager, after checking what it needs. Waits until every
# service is up (the app answers on its health route).
#
# @usage make app@start
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@start
require_env_file app@start

network_exists \
  || die "app@start : réseau « $NETWORK » absent — démarrer le reverse-proxy (« make app@start » dans son dossier)"

compose up -d --wait

printf '\n  Suite-manager : \033[36mhttps://%s\033[0m\n' "$APP_HOST"
if [ "$APP_ENV" = local ]; then
  printf '  Mailpit       : \033[36mhttps://mail-%s\033[0m\n' "$APP_HOST"
fi
printf '\n'
