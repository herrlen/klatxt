#!/usr/bin/env bash
#
# Stoesst Matomos Archivierung an. Stuendlich per mittwald-Cronjob.
#
# Ohne diesen Lauf rechnet Matomo bei jedem Dashboard-Aufruf neu - was bei
# wachsenden Datenmengen irgendwann in einen Timeout laeuft, und zwar genau
# dann, wenn jemand hinsieht.
#
# Warum dieser Umweg statt "console core:archive":
#
# Matomo liegt in einem anderen mittwald-Projekt (ursalz) als klatxt. Der
# SSH-Nutzer dieses Projekts sieht das Verzeichnis nicht, ein Wrapper direkt
# neben Matomo laesst sich von hier also nicht anlegen. Der HTTP-Weg
# (misc/cron/archive.php) macht dasselbe und kommt ohne Dateizugriff aus.
#
# Warum kein URL-Cronjob von mittwald: Matomo nimmt den Token nur als
# POST-Parameter an und weist ihn im Query-String mit 401 ab. Ein
# GET-Aufruf, wie mittwald ihn macht, koennte sich nicht anmelden - und der
# Token stuende dann ausserdem in der Cronjob-Konfiguration statt nur in der
# .env.
#
# mittwald uebergibt dem Interpreter nur einen Pfad ohne Argumente, deshalb
# dieser Wrapper - dieselbe Bauart wie queue.sh und scheduler.sh.

set -euo pipefail

cd "$(dirname "$0")/.."

# Aus der .env lesen, nicht aus der Cronjob-Konfiguration. Der Token ist ein
# Geheimnis und gehoert an genau eine Stelle.
lies() {
  grep -E "^$1=" .env | head -1 | cut -d= -f2- | tr -d '"'"'"' \r'
}

AKTIV="$(lies KLATXT_ANALYTICS_ENABLED || true)"
URL="$(lies MATOMO_URL || true)"
TOKEN="$(lies MATOMO_TOKEN_AUTH || true)"

# Ist die Messung aus, gibt es nichts zu archivieren. Kein Fehler.
if [ "$AKTIV" != "true" ]; then
  echo "Reichweitenmessung ist abgeschaltet - nichts zu tun."
  exit 0
fi

# Fehlt die Konfiguration, ist das sehr wohl ein Fehler: der Cronjob laeuft,
# also wird Archivierung erwartet. Exit 1 laesst mittwald Alarm schlagen,
# statt es stillschweigend zu uebergehen (E2).
if [ -z "$URL" ] || [ -z "$TOKEN" ]; then
  echo "MATOMO_URL oder MATOMO_TOKEN_AUTH fehlen in der .env." >&2
  exit 1
fi

# --fail laesst curl bei 4xx/5xx mit einem Fehlercode enden. Ohne das
# meldete ein 401 einen erfolgreichen Lauf.
#
# 55 Sekunden, weil der mittwald-Cronjob nach 60 abbricht. Lieber selbst
# sauber aufhoeren als mittendrin abgeschossen werden. Der erste echte Lauf
# brauchte 2,3 Sekunden; wenn die Archivierung mit wachsenden Daten daran
# stoesst, muss das Cronjob-Timeout in mStudio hoch UND dieser Wert mit.
# Ueber die API liess sich das Timeout nicht setzen: 290000 ms wird mit 400
# abgewiesen.
AUSGABE="$(curl -sS --fail --max-time 55 \
  -X POST "${URL%/}/misc/cron/archive.php" \
  --data-urlencode "token_auth=${TOKEN}")"

# Matomo antwortet mit HTTP 200 auch dann, wenn die Archivierung selbst
# scheitert - der Statuscode allein sagt hier nichts.
if ! printf '%s' "$AUSGABE" | grep -q 'Success:ok'; then
  echo "Archivierung ohne Erfolgsmeldung beendet:" >&2
  printf '%s\n' "$AUSGABE" | tail -20 >&2
  exit 1
fi

echo "Archivierung abgeschlossen."
