#!/usr/bin/env bash
#
# Deployment klatxt -> mittwald (Projekt p-dlpp78, App a-zkvh08)
#
# Ablauf: Assets lokal bauen -> committen -> nach GitHub pushen ->
# der Server zieht per git pull und baut seine Caches neu.
#
# Auf dem Server ist kein Node installiert, deshalb wird public/build
# mit committet (siehe .gitignore).
#
# Die .env liegt ausschliesslich serverseitig und ist nie im Repo.

set -euo pipefail

SSH_KEY="${SSH_KEY:-$HOME/.ssh/mittwald_vouchmi}"
SSH_USER="len.messerschmidt@gmail.com@p-dlpp78"
SSH_HOST="ssh.schmalge.project.host"
REMOTE_DIR="/home/p-dlpp78/html/klatxt"
BRANCH="main"

ssh_cmd() {
  ssh -o BatchMode=yes -o ConnectTimeout=30 -i "$SSH_KEY" -l "$SSH_USER" "$SSH_HOST" "$@"
}

echo "==> Assets bauen"
if [ -f package.json ] && [ -d node_modules ]; then
  npm run build
  if [ -n "$(git status --porcelain public/build)" ]; then
    git add public/build
    git commit -m "Assets neu gebaut"
  fi
else
  echo "    uebersprungen (kein node_modules) - vorher: npm install"
fi

echo "==> Uncommittete Aenderungen pruefen"
if [ -n "$(git status --porcelain)" ]; then
  echo "    Abbruch: es gibt uncommittete Aenderungen." >&2
  git status --short >&2
  exit 1
fi

echo "==> Nach GitHub pushen"
git push origin "$BRANCH"

echo "==> Server zieht den neuen Stand"
ssh_cmd "cd $REMOTE_DIR && \
  git fetch origin $BRANCH && \
  git reset --hard origin/$BRANCH && \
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
