#!/usr/bin/env bash
#
# Lasttest: gleichzeitige Leser auf einem Thread.
#
# Sprint 6 nennt als Ziel 500 gleichzeitige Leser. Das ist bewusst NICHT die
# Voreinstellung: klatxt liegt auf Managed Hosting, und 500 parallele
# Verbindungen aus einer Quelle sehen von aussen aus wie das, wogegen ein
# Missbrauchsschutz gebaut ist. Der volle Lauf gehoert angekuendigt und
# beobachtet, nicht nebenbei gestartet.
#
#   ./bin/lasttest.sh                      # 20 gleichzeitig, 200 Anfragen
#   ./bin/lasttest.sh --voll               # 500 gleichzeitig, 5000 Anfragen
#   ./bin/lasttest.sh -c 50 -n 500 <url>   # eigene Werte
#
# Gemessen wird der Leseweg: eine Beitragsseite ohne Anmeldung. Das ist die
# Seite, auf der ein geteilter Link landet, und die einzige, bei der
# Gleichzeitigkeit realistisch ist.

set -euo pipefail

ZIEL="${KLATXT_LASTTEST_URL:-https://klatxt.de/}"
GLEICHZEITIG=20
ANFRAGEN=200

while [ $# -gt 0 ]; do
  case "$1" in
    --voll) GLEICHZEITIG=500; ANFRAGEN=5000; shift ;;
    -c) GLEICHZEITIG="$2"; shift 2 ;;
    -n) ANFRAGEN="$2"; shift 2 ;;
    -*) echo "unbekannte option: $1" >&2; exit 2 ;;
    *) ZIEL="$1"; shift ;;
  esac
done

command -v ab >/dev/null || { echo "ab (ApacheBench) fehlt." >&2; exit 1; }

# Der User-Agent enthaelt "monitor" und faellt damit in die Bot-Erkennung von
# TrackPageView. Ohne das zaehlte jeder Lastlauf als tausende Lesende - und
# erfundene Zahlen gibt es hier nicht.
AGENT="klatxt-lasttest-monitor"

echo "==> Ziel:          $ZIEL"
echo "==> Gleichzeitig:  $GLEICHZEITIG"
echo "==> Anfragen:      $ANFRAGEN"

if [ "$GLEICHZEITIG" -ge 200 ]; then
  echo
  echo "    ACHTUNG: ab $GLEICHZEITIG gleichzeitigen Verbindungen kann der"
  echo "    Missbrauchsschutz des Hosters anspringen. Angekuendigt? Jemand da,"
  echo "    der abbricht? Weiter mit Enter, Abbruch mit Strg-C."
  read -r _
fi

echo

# -l: wechselnde Antwortlaenge nicht als Fehler werten. Die Seite traegt
#     Zeitangaben ("vor 3 minuten"), damit schwankt die Laenge zwischen zwei
#     Antworten - ohne -l zaehlte ab das als "Non-2xx".
# -k: Keep-Alive, weil echte Leser das auch tun.
ab -l -k -c "$GLEICHZEITIG" -n "$ANFRAGEN" -H "User-Agent: $AGENT" "$ZIEL" \
  | grep -E 'Complete requests|Failed requests|Non-2xx|Requests per second|Time per request|Transfer rate|50%|95%|99%|longest request'

echo
echo "==> Zu lesen:"
echo "    Failed/Non-2xx > 0     -> unter Last gehen Anfragen verloren."
echo "    95% deutlich ueber 1s  -> die Seite ist da, aber niemand wartet so lange."
echo "    Requests per second    -> gegen die erwartete Spitze halten, nicht gegen einen Wunschwert."
