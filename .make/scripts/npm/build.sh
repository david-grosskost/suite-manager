#!/usr/bin/env bash
# Builds the assets into public/build, as in production. Not needed in local,
# where the vite container serves them with hot reload; while public/hot
# exists (Vite running), Laravel keeps loading them from Vite.
#
# @usage make npm@build
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env npm@build
in_app npm run build
