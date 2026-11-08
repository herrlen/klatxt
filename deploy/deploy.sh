#!/usr/bin/env bash
# Rollt den klatxt-Stack auf mittwald aus:  deploy/deploy.sh <gateway-tag> <web-tag>
#   z. B. deploy/deploy.sh sha-9ed6a86 sha-9e578e8   (Tags aus der CI; „latest“ zieht mittwald nicht zuverlässig neu)
# Voraussetzungen: mw angemeldet (mw login token oder MITTWALD_API_TOKEN), deploy/.env vorhanden.
set -euo pipefail
cd "$(dirname "$0")"
[ -f .env ] || { echo "deploy/.env fehlt (Vorlage: deploy/env.example)"; exit 1; }
[ $# -eq 2 ] || { echo "Aufruf: deploy/deploy.sh <gateway-tag> <web-tag>"; exit 1; }
STACK="$(grep -E '^STACK=' .env | cut -d= -f2-)"
tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT
chmod 600 "$tmp"
{ grep -v -E '^(PROJECT|STACK|GATEWAY_TAG|WEB_TAG)=' .env; echo "GATEWAY_TAG=$1"; echo "WEB_TAG=$2"; } > "$tmp"
mw stack deploy -s "$STACK" -c compose.mittwald.yml --env-file "$tmp" -q
echo "Ausgerollt: gateway $1, web $2"
