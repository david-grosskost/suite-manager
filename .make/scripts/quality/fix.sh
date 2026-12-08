#!/usr/bin/env bash
# Fixes what can be fixed automatically: PHP style (Pint), then ESLint and
# Prettier on resources/js. Review the changes before committing.
#
# @usage make quality@fix
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env quality@fix
in_app vendor/bin/pint
in_app npm run --silent lint:fix
in_app npm run --silent format
