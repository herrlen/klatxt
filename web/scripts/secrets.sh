#!/usr/bin/env bash
# Legt .env aus .env.example an und füllt leere Geheimnisse (überschreibt nichts).
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f .env ] || cp .env.example .env
chmod 600 .env
for k in AUTH_SECRET GATEWAY_TOKEN; do
  if grep -q "^$k=$" .env; then sed -i.bak "s|^$k=$|$k=$(openssl rand -hex 32)|" .env && rm -f .env.bak; echo "gesetzt: $k"; fi
done
