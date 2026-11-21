#!/usr/bin/env bash
# Rollt den klatxt-Stack auf mittwald aus:  deploy/deploy.sh <gateway-tag> <web-tag> [<searxng-tag>]
#   z. B. deploy/deploy.sh sha-9ed6a86 sha-9e578e8   (Tags aus der CI; „latest“ zieht mittwald nicht zuverlässig neu)
#   Der dritte Tag ist nur nötig, wenn sich deploy/searxng/ geändert hat; sonst gilt SEARXNG_TAG aus .env.
# Voraussetzungen: mw angemeldet (mw login token oder MITTWALD_API_TOKEN), deploy/.env vorhanden.
set -euo pipefail
cd "$(dirname "$0")"
[ -f .env ] || { echo "deploy/.env fehlt (Vorlage: deploy/env.example)"; exit 1; }
[ $# -eq 2 ] || [ $# -eq 3 ] || { echo "Aufruf: deploy/deploy.sh <gateway-tag> <web-tag> [<searxng-tag>]"; exit 1; }
# Ein vertippter Tag ginge sonst ungeprüft an mittwald und der Dienst stünde ohne Image da.
for tag in "$@"; do
  [[ "$tag" =~ ^sha-[0-9a-f]{7}$ ]] || { echo "Ungültiger Tag „$tag“ – erwartet sha-<7 Hex-Zeichen> aus der CI"; exit 1; }
done
STACK="$(grep -E '^STACK=' .env | cut -d= -f2- || true)"
[ -n "$STACK" ] || { echo "STACK fehlt in deploy/.env"; exit 1; }
tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT
chmod 600 "$tmp"
if [ $# -eq 3 ]; then
  { grep -v -E '^(PROJECT|STACK|GATEWAY_TAG|WEB_TAG|SEARXNG_TAG)=' .env; echo "GATEWAY_TAG=$1"; echo "WEB_TAG=$2"; echo "SEARXNG_TAG=$3"; } > "$tmp"
else
  { grep -v -E '^(PROJECT|STACK|GATEWAY_TAG|WEB_TAG)=' .env; echo "GATEWAY_TAG=$1"; echo "WEB_TAG=$2"; } > "$tmp"
fi
mw stack deploy -s "$STACK" -c compose.mittwald.yml --env-file "$tmp" -q
echo "Ausgerollt: gateway $1, web $2${3:+, searxng $3}"
