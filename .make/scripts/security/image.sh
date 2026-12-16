#!/usr/bin/env bash
# Scans the production image for known vulnerabilities (Trivy), like the
# devkit's security@image: fails if the packages of its system (Debian) have
# a critical one with a fix available (rebuilding the image on an updated base
# image fixes it). The PHP and JavaScript libraries are listed too, from high
# severity, but never fail: make security@deps watches them.
#
# The CI runs it on each pull request, scan.yml every week on the latest
# version. Build the image first:
#   docker build -f .docker/Dockerfile --target production -t suite-manager:production .
#
# @usage make security@image [IMAGE=suite-manager:production]
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

image="${IMAGE:-suite-manager:production}"
docker image inspect "$image" >/dev/null 2>&1 \
  || die "security@image : image $image absente de cette machine (docker build -f .docker/Dockerfile --target production -t $image .)"

# Trivy reads the image from the local Docker; its vulnerability database is
# kept in a volume between runs.
trivy () {
  run docker run --rm \
    -v /var/run/docker.sock:/var/run/docker.sock \
    -v trivy-cache:/root/.cache/trivy \
    "$TRIVY_IMAGE" image --no-progress --skip-version-check --ignore-unfixed "$@" "$image"
}

info "Bibliothèques de l'application (pour information) :"
trivy --pkg-types library --severity HIGH,CRITICAL --exit-code 0

info "Paquets du système (bloquant si critique) :"
if trivy --pkg-types os --severity CRITICAL --exit-code 1; then
  info "Image $image : aucune faille critique corrigeable dans le système."
else
  die "security@image : faille critique corrigeable dans $image → reconstruire l'image sur une image de base à jour"
fi
