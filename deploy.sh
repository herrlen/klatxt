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

# Pflichtwerte, ohne die die Anwendung nach dem Deployment zwar startet,
# aber an der ersten Registrierung abbricht. Lieber hier scheitern als
# in Produktion.
echo "==> Server-.env pruefen"
for KEY in KLATXT_IP_PEPPER APP_KEY; do
  if ! ssh_cmd "grep -qE '^${KEY}=.+' $REMOTE_DIR/.env"; then
    echo "    Abbruch: ${KEY} fehlt oder ist leer in der Server-.env." >&2
    echo "    Pepper erzeugen mit: php artisan klatxt:pepper" >&2
    exit 1
  fi
done

# Seit Oktober 2026 leitet die App jeden fremden Host auf den Host aus
# APP_URL um (CanonicalUrl). Stuende dort der mittwald-Standard-Host,
# leitete klatxt.de auf p-dlpp78.project.space um. Geprueft wird nur, ob
# die Zeile passt - ausgegeben wird nichts aus der .env.
echo "==> APP_URL pruefen"
# .? statt einer Zeichenklasse fuer die Anfuehrungszeichen: die Zeile geht
# durch zwei Shells, und ein Anfuehrungszeichen darin bricht die zweite.
if ! ssh_cmd "grep -qE '^APP_URL=.?https://klatxt\.de/?.?$' $REMOTE_DIR/.env"; then
  echo "    Abbruch: APP_URL in der Server-.env ist nicht https://klatxt.de." >&2
  exit 1
fi

echo "==> Nach GitHub pushen"
git push origin "$BRANCH"

STAMP="$(date +%Y%m%d-%H%M%S)"

# Reihenfolge mit Absicht: erst Code und Abhaengigkeiten, dann die
# Sicherung, dann erst die Migration. Ein git pull laesst die Datenbank
# unberuehrt - gesichert werden muss unmittelbar vor dem einzigen Schritt,
# der sie veraendert. Ausserdem bringt der Pull das Sicherungsskript
# ueberhaupt erst mit.
#
# Die Sicherung ist der einzige Rueckweg: DDL laesst sich in MySQL nicht in
# einer Transaktion zurueckrollen, und migrate:rollback hilft nicht bei
# einer Migration, die Daten umtraegt.
echo "==> Server zieht den neuen Stand"
ssh_cmd "cd $REMOTE_DIR && \
  git fetch origin $BRANCH && \
  git reset --hard origin/$BRANCH && \
  composer install --no-dev --optimize-autoloader --no-interaction"

echo "==> Datenbank sichern"
ssh_cmd "cd $REMOTE_DIR && php bin/backup-db.php ../backup/klatxt-$STAMP.sql"

# Eine Sicherung ist eine Kopie saemtlicher Konten und erbt die Loeschfrist
# des Originals nicht - sie braucht eine eigene. 30 Tage, passend zu dem,
# was die Plattformsicherung aufbewahrt. Ohne das lagen nach neun Tagen
# vierzig vollstaendige Dumps im Dateisystem.
#
# Direkt nach dem Sichern, damit das Verzeichnis sicher existiert, und mit
# -print, damit im Protokoll steht, was verschwunden ist.
echo "==> Sicherungen aelter als 30 Tage entfernen"
ssh_cmd "find $REMOTE_DIR/../backup -maxdepth 1 -name 'klatxt-*.sql' -mtime +30 -print -delete"

# Aeltere Dumps entstanden mit der Standard-umask und sind fuer andere
# Benutzer des Servers lesbar. Idempotent: zieht Verzeichnis und Dateien bei
# jedem Lauf auf 0700/0600 nach.
echo "==> Sicherungen nur fuer den eigenen Benutzer lesbar"
ssh_cmd "chmod 700 $REMOTE_DIR/../backup && find $REMOTE_DIR/../backup -maxdepth 1 -name 'klatxt-*.sql' -exec chmod 600 {} +"

echo "==> Migrieren und Caches bauen"
ssh_cmd "cd $REMOTE_DIR && \
  php artisan migrate --force && \
  php artisan db:seed --class=TopicSeeder --force && \
  php artisan config:cache && \
  php artisan route:cache && \
  php artisan view:cache && \
  php artisan event:cache"

# Der TopicSeeder laeuft bei jedem Deployment mit: er arbeitet ueber
# firstOrCreate und ist damit wiederholbar. Ohne ihn gibt es keine Themen,
# und ohne Thema laesst sich kein Beitrag veroeffentlichen.

echo "==> Nachpruefung"
ssh_cmd "cd $REMOTE_DIR && php -r '
require \"vendor/autoload.php\"; \$a=require \"bootstrap/app.php\";
\$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
printf(\"    themen=%d beitraege=%d kommentare=%d stimmen=%d konten=%d\n\",
  DB::table(\"topics\")->count(), DB::table(\"posts\")->count(),
  DB::table(\"comments\")->count(), DB::table(\"votes\")->count(),
  DB::table(\"users\")->count());
'"

# opcache.validate_timestamps=0: FPM liest geaenderte Dateien sonst nicht neu.
# In dieser Umgebung wird der FPM-Master zwar haeufig erneuert, verlassen
# wir uns aber nicht darauf.
#
# cachetool fest auf 9.2.1: „latest“ (10.x) verlangt PHP >= 8.4, der Server
# laeuft auf 8.3. Bis 2026-10-19 scheiterte der Reset deshalb bei jedem Deploy,
# und das „|| true“ verschwieg es - FPM lieferte weiter den alten Code aus.
# Jetzt bricht ein Fehlschlag laut ab.
echo "==> OPcache zuruecksetzen"
ssh_cmd "test -f /tmp/cachetool-9.2.1.phar || curl -fsSL -o /tmp/cachetool-9.2.1.phar \
  https://github.com/gordalina/cachetool/releases/download/9.2.1/cachetool.phar; \
  php /tmp/cachetool-9.2.1.phar opcache:reset --fcgi=127.0.0.1:9000" \
  || { echo "FEHLER: OPcache-Reset fehlgeschlagen – FPM liefert womoeglich noch den alten Code aus" >&2; exit 1; }

echo "==> Fertig: https://klatxt.de"
