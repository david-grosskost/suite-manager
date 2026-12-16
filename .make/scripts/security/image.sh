#!/usr/bin/env bash
# Scans the production image for known vulnerabilities (Trivy), with the rule
# of the devkit's security@image: fails only if the packages of its system
# (Debian) have a critical vulnerability with a fix available (rebuilding the
# image applies the Debian updates, see the Dockerfile). The high ones, and
# the PHP, JavaScript and Go libraries (FrankenPHP's binary included), are
# shown, never blocking: those libraries are fixed by a new version of their
# package or of the base image (Dependabot), make security@deps watches PHP
# and JavaScript.
#
# The CI runs it on each pull request, scan.yml every week on the latest
# version. In GitHub Actions, the counts and the fixable vulnerabilities also
# go to the job's summary. Build the image first:
#   docker build -f .docker/Dockerfile --target production -t suite-manager:production .
#
# @usage make security@image [IMAGE=suite-manager:production]
set -euo pipefail
. "$(dirname "$0")/../lib.sh"

image="${IMAGE:-suite-manager:production}"
docker image inspect "$image" >/dev/null 2>&1 \
  || die "security@image : image $image absente de cette machine (docker build -f .docker/Dockerfile --target production -t $image .)"

# Trivy reads the image from the local Docker; its vulnerability database is
# kept in a volume between runs. Fixable vulnerabilities only.
trivy () {
  run docker run --rm \
    -v /var/run/docker.sock:/var/run/docker.sock \
    -v trivy-cache:/root/.cache/trivy \
    "${extra_volumes[@]}" \
    "$TRIVY_IMAGE" image --no-progress --skip-version-check --ignore-unfixed "$@" "$image"
}
extra_volumes=()

info "Bibliothèques de l'application (pour information) :"
trivy --pkg-types library --severity HIGH,CRITICAL --exit-code 0

info "Paquets du système (critiques : bloquant ; élevées : pour information) :"
trivy --pkg-types os --severity HIGH,CRITICAL --exit-code 0

# The verdict: a critical, fixable vulnerability of the system.
blocked=0
trivy --pkg-types os --severity CRITICAL --exit-code 1 --quiet --format json --output /dev/null || blocked=1

# GitHub Actions: counts and list in the job's summary, as the devkit's scan.yml.
if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
  report_dir="$(mktemp -d)"
  extra_volumes=(-v "$report_dir:/report")
  trivy --severity HIGH,CRITICAL --format json --output /report/trivy.json >/dev/null
  jq -r --arg image "$image" --arg blocked "$blocked" '
    def vulns(c): [.Results[]? | select(.Class == c) | .Vulnerabilities[]?];
    def count(c; s): [vulns(c)[] | select(.Severity == s)] | length;
    "### Scan de l'\''image \($image)", "",
    (if $blocked == "0"
      then "✅ Aucune faille critique corrigeable dans les paquets du système."
      else "❌ Faille critique corrigeable dans les paquets du système : reconstruire l'\''image (mises à jour Debian)." end), "",
    "| | Critiques | Élevées |", "|---|---|---|",
    "| Système | \(count("os-pkgs"; "CRITICAL")) | \(count("os-pkgs"; "HIGH")) |",
    "| Bibliothèques | \(count("lang-pkgs"; "CRITICAL")) | \(count("lang-pkgs"; "HIGH")) |", "",
    ((vulns("os-pkgs") + vulns("lang-pkgs"))[]
      | "- \(.Severity) \(.VulnerabilityID) : \(.PkgName) \(.InstalledVersion) → \(.FixedVersion)")
  ' "$report_dir/trivy.json" >> "$GITHUB_STEP_SUMMARY"
  rm -rf "$report_dir"
fi

if [ "$blocked" = 0 ]; then
  info "Image $image : aucune faille critique corrigeable dans le système."
else
  die "security@image : faille critique corrigeable dans $image → reconstruire l'image (mises à jour Debian, make app@update)"
fi
