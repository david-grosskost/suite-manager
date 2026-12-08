#!/usr/bin/env bash
# Stops the containers. Data (database volume) is kept.
#
# @usage make app@stop
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

load_env app@stop
compose down
