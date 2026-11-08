#!/usr/bin/env bash
# Füllt leere Geheimnisse in chat/.env (nur leere Werte, nichts wird überschrieben).
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f .env ] || cp .env.example .env
chmod 600 .env
fill() { # name bytes
  if grep -q "^$1=$" .env; then
    v="$(openssl rand -hex "$2")"
    sed -i.bak "s|^$1=$|$1=$v|" .env && rm -f .env.bak
    echo "gesetzt: $1"
  fi
}
fill CREDS_KEY 32; fill CREDS_IV 16; fill JWT_SECRET 32; fill JWT_REFRESH_SECRET 32
fill KLATXT_GATEWAY_TOKEN 32; fill GATEWAY_ADMIN_TOKEN 32; fill GATEWAY_DB_PASSWORD 24
