#!/usr/bin/env bash
# Installs the PHP dependencies exactly as in composer.lock.
#
# @usage make composer@install
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env composer@install
in_app composer install --no-interaction
