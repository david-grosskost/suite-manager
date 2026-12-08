#!/usr/bin/env bash
# Fails if a PHP or JavaScript dependency has a known vulnerability:
# composer audit (Packagist advisories) and npm audit (high and critical).
# Abandoned PHP packages are reported, never failed. The CI runs it too.
#
# @usage make security@deps
set -uo pipefail
. "$(dirname "$0")/../lib.sh"

load_env security@deps
failed=0
in_app composer audit --locked --abandoned=report --no-interaction || failed=1
in_app npm audit --audit-level=high || failed=1
exit "$failed"
