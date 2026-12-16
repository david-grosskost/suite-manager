# Shared helpers for every make script. Sourced, never executed.
# shellcheck shell=bash
# Variables below are used by the scripts that source this file.
# shellcheck disable=SC2034

# Laravel's .env: settings and secrets of this machine, never committed.
ENV_FILE=".env"
ENV_EXAMPLE=".env.example"
NETWORK="proxy"
# Service the Laravel commands (artisan, composer, npm…) run in.
APP_SERVICE="app"
APP_CONTAINER="suite-manager-app"
SCRIPTS="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Lints the Dockerfile (make quality@lint). Pinned: same version everywhere.
HADOLINT_IMAGE="hadolint/hadolint:v2.14.0"

# Scans the production image (make security@image). Same version as the
# devkit's, pinned by digest.
TRIVY_IMAGE="aquasec/trivy:0.76.2@sha256:8f6bb947dbc528902e11f2f5be52f7b519f6a39d5d148f41166f2040499768fb"

# Git Bash would turn the /app of docker commands into a Windows path.
export MSYS_NO_PATHCONV=1

# Prints an error and exits.
#
# @param string $* Message
die () { printf '%s\n' "$*" >&2; exit 1; }

# Prints an indented message.
#
# @param string $* Message
info () { printf '  %s\n' "$*"; }

# Prints a command, then runs it.
#
# @param string $@ Command and arguments
run () {
  local arg shown=()
  for arg in "$@"; do
    case $arg in *[[:space:]]*) shown+=("\"$arg\"") ;; *) shown+=("$arg") ;; esac
  done
  printf '  \033[2m%s\033[0m\n' "${shown[*]}"
  "$@"
}

# Reads a KEY=value file into the environment, without executing it.
# A variable already set (command line, or a file read before) is kept.
# ${VAR} references inside values are left as they are.
#
# @param string $1 File (skipped if missing)
read_env_file () {
  local key value
  [ -f "$1" ] || return 0
  while IFS='=' read -r key value || [ -n "$key" ]; do
    key="${key%$'\r'}"; value="${value%$'\r'}"
    [[ $key =~ ^[A-Za-z_][A-Za-z0-9_]*$ ]] || continue
    value="${value#\"}"; value="${value%\"}"
    [ -n "${!key:-}" ] || export "$key=$value"
  done < "$1"
}

# Resolves the settings: command-line parameters, then .env. APP_ENV
# defaults to local.
#
# @param string $1 Command name, for error messages
load_env () {
  read_env_file "$ENV_FILE"

  export APP_ENV="${APP_ENV:-local}"

  case "$APP_ENV" in
    local|production) ;;
    *) die "$1 : APP_ENV doit valoir local ou production (actuellement « $APP_ENV »)" ;;
  esac
}

# Exits unless .env exists.
#
# @param string $1 Command name, for error messages
require_env_file () {
  [ -f "$ENV_FILE" ] || die "$1 : $ENV_FILE absent — lancer « make app@install »"
}

# Sets KEY=value in an env file, replacing the existing line.
#
# @param string $1 File
# @param string $2 Key
# @param string $3 Value
set_env_value () {
  awk -v k="$2" -v v="$3" 'index($0, k "=") == 1 { $0 = k "=" v } { print }' \
    "$1" > "$1.tmp"
  mv "$1.tmp" "$1"
}

# Runs docker compose with the base file and the APP_ENV overlay, if any
# (compose.local.yaml; production: compose.production.yaml).
#
# @param string $@ docker compose arguments
compose () {
  local args=(-f compose.yaml)
  if [ -f "compose.$APP_ENV.yaml" ]; then args+=(-f "compose.$APP_ENV.yaml"); fi
  run docker compose "${args[@]}" "$@"
}

# @return 0 if the app container is running
app_running () {
  [ -n "$(docker ps -q --filter "name=^${APP_CONTAINER}\$" --filter status=running 2>/dev/null)" ]
}

# Runs a command in the app image, in /app (the project): inside the running
# container if there is one, else in a throwaway container without the
# database (CI, or before the first start). Interactive when a terminal is
# attached.
#
# @param string $@ Command and arguments, e.g. php artisan migrate
in_app () {
  local tty=()
  [ -t 0 ] && [ -t 1 ] || tty=(-T)
  if app_running; then
    compose exec "${tty[@]}" "$APP_SERVICE" "$@"
  else
    compose run --rm --no-deps "${tty[@]}" "$APP_SERVICE" "$@"
  fi
}

# Project directory as Docker Desktop understands it: F:/projects/... under Git Bash.
host_pwd () { pwd -W 2>/dev/null || pwd; }

# @return 0 if the reverse proxy's shared network exists
network_exists () { docker network inspect "$NETWORK" >/dev/null 2>&1; }

# Generates a random secret: hexadecimal only, safe in any file.
secret () { openssl rand -hex 24; }

# Path of a tool: the project's pinned copy in .tools/bin/, else the system one.
#
# @param string $1 Tool name
# @return 1 if the tool is not found
tool () {
  if [ -x ".tools/bin/$1.exe" ]; then
    echo ".tools/bin/$1.exe"
  elif [ -x ".tools/bin/$1" ]; then
    echo ".tools/bin/$1"
  elif command -v "$1" >/dev/null; then
    echo "$1"
  else
    return 1
  fi
}
