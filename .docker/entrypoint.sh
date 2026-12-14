#!/usr/bin/env bash
# Entry point of the production image: caches the configuration (read from the
# container's environment), the routes and the views, then runs the command.
set -euo pipefail

php artisan optimize --quiet

exec "$@"
