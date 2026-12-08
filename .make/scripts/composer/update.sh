#!/usr/bin/env bash
# Updates the PHP dependencies (all, or PACKAGES) within the versions allowed
# by composer.json, and rewrites composer.lock. Commit composer.lock afterwards.
#
# @usage make composer@update [PACKAGES="laravel/framework inertiajs/inertia-laravel"]
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env composer@update
# Word splitting wanted: PACKAGES is a list.
# shellcheck disable=SC2086
in_app composer update --no-interaction ${PACKAGES:-}
