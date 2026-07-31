#!/usr/bin/env bash
#
# Deployment klatxt -> mittwald (Projekt p-dlpp78, App a-zkvh08)
#
# Voraussetzung: Assets sind lokal gebaut (npm run build), da auf dem
# Server kein Node installiert ist.
#
# Die .env liegt ausschliesslich serverseitig und wird nie uebertragen.

set -euo pipefail

SSH_KEY="${SSH_KEY:-$HOME/.ssh/mittwald_vouchmi}"
SSH_USER="len.messerschmidt@gmail.com@p-dlpp78"
SSH_HOST="ssh.schmalge.project.host"
REMOTE_DIR="/home/p-dlpp78/html/klatxt"

ssh_cmd() {
  ssh -o BatchMode=yes -o ConnectTimeout=30 -i "$SSH_KEY" -l "$SSH_USER" "$SSH_HOST" "$@"
}

echo "==> Arbeitsverzeichnis pruefen"
if [ -n "$(git status --porcelain)" ]; then
  echo "    Warnung: uncommittete Aenderungen werden mit deployt."
fi

echo "==> Assets bauen"
if [ -f package.json ] && [ -d node_modules ]; then
  npm run build
else
  echo "    uebersprungen (kein node_modules) - vor dem ersten Deploy: npm install && npm run build"
fi

echo "==> Dateien uebertragen"
rsync -az --delete --human-readable \
  -e "ssh -o BatchMode=yes -o ConnectTimeout=30 -i $SSH_KEY -l $SSH_USER" \
  --exclude '.git/' \
  --exclude 'node_modules/' \
  --exclude '.env' \
  --exclude '.claude/' \
  --exclude 'storage/app/' \
  --exclude 'storage/logs/' \
  --exclude 'storage/framework/cache/' \
  --exclude 'storage/framework/sessions/' \
  --exclude 'storage/framework/views/' \
  --exclude 'database/database.sqlite' \
  --exclude 'tests/' \
  --exclude 'deploy.sh' \
  ./ "$SSH_HOST:$REMOTE_DIR/"

echo "==> Abhaengigkeiten und Caches auf dem Server"
ssh_cmd "cd $REMOTE_DIR && \
  composer install --no-dev --optimize-autoloader --no-interaction && \
  php artisan migrate --force && \
  php artisan config:cache && \
  php artisan route:cache && \
  php artisan view:cache && \
  php artisan event:cache"

# opcache.validate_timestamps=0: FPM liest geaenderte Dateien sonst nicht neu.
# In dieser Umgebung wird der FPM-Master zwar haeufig erneuert, verlassen
# wir uns aber nicht darauf.
echo "==> OPcache zuruecksetzen"
ssh_cmd "test -f /tmp/cachetool.phar || curl -sL -o /tmp/cachetool.phar \
  https://github.com/gordalina/cachetool/releases/latest/download/cachetool.phar; \
  php /tmp/cachetool.phar opcache:reset --fcgi=127.0.0.1:9000 >/dev/null 2>&1 || true"

echo "==> Fertig: https://p-dlpp78.project.space"
