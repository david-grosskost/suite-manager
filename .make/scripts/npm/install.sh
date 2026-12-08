#!/usr/bin/env bash
# Installs the JavaScript dependencies exactly as in package-lock.json.
# Packages' install scripts are never run (.npmrc: ignore-scripts).
#
# @usage make npm@install
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env npm@install
in_app npm ci --no-fund
