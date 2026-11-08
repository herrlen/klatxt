#!/usr/bin/env bash
# Rollt den Stack auf mittwald aus: scripts/deploy.sh [TAG]   (Standard: latest)
# Voraussetzungen: mw angemeldet (mw login token oder MITTWALD_API_TOKEN), deploy/.env vorhanden.
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f deploy/.env ] || { echo "deploy/.env fehlt (Vorlage: deploy/env.example)"; exit 1; }
set -a; . deploy/.env; set +a
TAG="${1:-latest}"
tmp="$(mktemp)"; trap 'rm -f "$tmp"' EXIT; chmod 600 "$tmp"
{ grep -v -E '^(PROJECT|STACK)=' deploy/.env; echo "TAG=$TAG"; } > "$tmp"
mw stack deploy -s "$STACK" -c deploy/compose.mittwald.yml --env-file "$tmp" -q
echo "Ausgerollt: ai-gateway:$TAG"
