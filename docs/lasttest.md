# Lasttest

**Sprintziel aus Sprint 6:** 500 gleichzeitige Leser auf einem Thread.

Das Werkzeug ist [`bin/lasttest.sh`](../bin/lasttest.sh), ein Mantel um
ApacheBench. Keine neue Abhängigkeit — `ab` liegt auf jedem macOS und in
jedem gängigen Linux.

```bash
./bin/lasttest.sh                                   # 20 gleichzeitig, 200 Anfragen
./bin/lasttest.sh -c 50 -n 500 https://klatxt.de/…  # eigene Werte
./bin/lasttest.sh --voll                            # 500 gleichzeitig, 5000 Anfragen
```

Der User-Agent enthält `monitor` und fällt damit in die Bot-Erkennung von
`TrackPageView`. Ohne das zählte jeder Lauf als tausende Lesende — und
erfundene Zahlen gibt es hier nicht.

## Messung vom 16. August 2026

Gegen `https://klatxt.de/das-ist-ein-test`, von einem Anschluss in
Deutschland, also **inklusive Netzweg** — die Zahlen sind das, was ein
Mensch erlebt, nicht das, was der Server intern schafft.

| Gleichzeitig | Anfragen | Fehler | Anfragen/s | Median | p95 | p99 |
|---|---|---|---|---|---|---|
| 20 | 200 | **0** | 58,0 | 304 ms | 451 ms | 494 ms |
| 50 | 500 | **0** | 83,0 | 563 ms | 714 ms | 938 ms |

**Lesart:** kein einziger Fehler, keine Nicht-2xx. Der Durchsatz steigt von
20 auf 50 Gleichzeitige noch an (58 → 83 Anfragen/s), die Antwortzeit wächst
dabei ungefähr proportional mit. Das ist das Bild einer Anwendung, die bei 50
Gleichzeitigen ihre Sättigung erreicht, aber nicht bricht: die Warteschlange
wird länger, es geht nichts verloren.

Bei rund 80 Anfragen pro Sekunde sind 500 gleichzeitige Leser, die im Schnitt
alle 30 Sekunden eine Seite aufrufen, rechnerisch abgedeckt — das wären
17 Anfragen pro Sekunde. Der Engpass wäre also nicht das Lesen, sondern ein
gleichzeitiger Ansturm auf dieselbe Sekunde.

## Warum 500 nicht gelaufen ist

Nicht aus Vorsicht vor dem Ergebnis, sondern vor dem Weg dorthin: 500
parallele Verbindungen aus einer einzigen Quelle sehen von außen genau so aus
wie das, wogegen der Missbrauchsschutz eines Hosters gebaut ist. Das gehört
angekündigt und beobachtet, nicht nebenbei gestartet — deshalb fragt
`--voll` vor dem Start nach.

Dazu kommt: ein einzelner Rechner mit `ab` ist bei 500 Verbindungen selbst
der Engpass. Wer die Zahl wirklich braucht, misst verteilt.

## Was der Test nicht misst

- **Schreiben.** Bewertungen und Antworten laufen über andere Wege, mit
  Rate-Limits aus `config/klatxt.php`. Sie unter Last zu messen hieße, die
  eigenen Limits zu messen.
- **Den Kaltstart.** Gemessen wurde gegen warme Caches (`config:cache`,
  `route:cache`, `view:cache`, OPcache). Das ist der Produktionszustand, aber
  nicht die erste Anfrage nach einem Deployment.
- **Die Datenbank unter Schreiblast.** Ein Thread, auf den gleichzeitig
  gelesen *und* bewertet wird, sieht anders aus.

## Wann erneut messen

- Nach einer Änderung an der Beitragsseite, die Abfragen hinzufügt.
- Wenn ein Thread über einige hundert Antworten hinauswächst — die
  Kommentar-Paginierung hält das jetzt in Grenzen, aber die Schwelle steht
  bei 50 Wurzelkommentaren je Seite.
- Vor einem absehbaren Zulauf.
