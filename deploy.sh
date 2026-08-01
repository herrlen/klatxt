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

echo "==> Nach GitHub pushen"
git push origin "$BRANCH"

# Vor jeder Migration eine Sicherung. Sie ist der einzige Rueckweg: DDL
# laesst sich in MySQL nicht in einer Transaktion zurueckrollen, und
# migrate:rollback hilft nicht bei einer Migration, die Daten umtraegt.
#
# Die Werte werden mit sed aus der .env geholt, nicht mit parse_ini_file:
# das scheitert an Zeilen wie MAIL_FROM_NAME="${APP_NAME}" und liefert
# dann stillschweigend null - mysqldump versucht daraufhin den lokalen
# Socket und bricht ab.
#
# Das Passwort wandert ueber MYSQL_PWD in den Prozess und wird nirgends
# ausgegeben; auf der Kommandozeile stuende es in der Prozessliste.
echo "==> Datenbank sichern"
STAMP="$(date +%Y%m%d-%H%M%S)"
ssh_cmd "cd $REMOTE_DIR && mkdir -p ../backup && \
  envwert() { sed -n \"s/^\$1=//p\" .env | head -1 | tr -d '\\\"'; } && \
  MYSQL_PWD=\"\$(envwert DB_PASSWORD)\" mysqldump \
    --single-transaction --routines --no-tablespaces \
    -h \"\$(envwert DB_HOST)\" -P \"\$(envwert DB_PORT)\" -u \"\$(envwert DB_USERNAME)\" \
    \"\$(envwert DB_DATABASE)\" > ../backup/klatxt-$STAMP.sql && \
  ls -lh ../backup/klatxt-$STAMP.sql && \
  grep -c 'CREATE TABLE' ../backup/klatxt-$STAMP.sql | xargs echo '    Tabellen in der Sicherung:'"

echo "==> Server zieht den neuen Stand"
ssh_cmd "cd $REMOTE_DIR && \
  git fetch origin $BRANCH && \
  git reset --hard origin/$BRANCH && \
  composer install --no-dev --optimize-autoloader --no-interaction && \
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
echo "==> OPcache zuruecksetzen"
ssh_cmd "test -f /tmp/cachetool.phar || curl -sL -o /tmp/cachetool.phar \
  https://github.com/gordalina/cachetool/releases/latest/download/cachetool.phar; \
  php /tmp/cachetool.phar opcache:reset --fcgi=127.0.0.1:9000 >/dev/null 2>&1 || true"

echo "==> Fertig: https://p-dlpp78.project.space"
