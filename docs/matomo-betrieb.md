# Matomo — Betrieb

> Reichweitenmessung für klatxt, selbst gehostet. Diese Datei beschreibt die
> Instanz, nicht die Anbindung: was im Laravel-Repo steht, ist in
> `config/analytics.php`, `app/Http/Middleware/TrackPageView.php` und
> `app/Jobs/SendMatomoPageView.php` dokumentiert.
>
> **Matomo selbst gehört nicht in dieses Repo.** Kein Vendoring, kein
> Composer-Paket, kein Submodul. Es ist eine eigenständige PHP-Anwendung mit
> eigenem Release- und Update-Zyklus.

## Stand dieser Datei

| | |
|---|---|
| Matomo-Version | 5.12.0 |
| Vorgesehene Adresse | `analytics.klatxt.de` |
| Anbindung | serverseitig über die HTTP Tracking API |
| Archiv geprüft | **ja** — GPG-Signatur gültig, siehe „Archiv und Signatur" |
| Installiert | **ja**, 2. August 2026, als Mittwald-App unter `/html/matomo` |
| In Betrieb | **ja** — seit 2. August 2026, Site-ID 2, serverseitig gezählt |
| Erreichbar | `https://analytics.klatxt.de/` — Let's Encrypt, gültig bis 31.10.2026 |
| PHP der Matomo-App | 8.5.6 (klatxt läuft auf 8.3.31 — zwei Versionen im selben Projekt) |

Was hier steht und **nicht** verifiziert werden konnte, ist als offener Punkt
markiert. Eine Installationsanleitung, die geraten ist, ist schlechter als
keine: sie sieht aus wie geprüftes Wissen.

## Warum serverseitig, und was das kostet

Gemessen wird über die Tracking-API aus Laravel heraus, nicht mit `matomo.js`
im Browser.

**Die ursprünglich genannte Begründung trägt nicht.** Gemessen am 2. August
2026:

| | gzip |
|---|---|
| `matomo.js` aus 5.12.0 | 22.162 B |
| klatxt ausgeliefertes JS heute | 1.148 B |
| zusammen | 23.310 B — **57 %** des 40-KB-Budgets aus E1 |

Client-seitiges Tracking würde das Budget also **nicht** reißen. Der Grund
ist, dass Livewire und Alpine — die laut E1 „bereits das Budget" füllen — nie
eingebaut wurden; die Korrektur dazu steht in `docs/entwicklerregeln.md`
Teil B.

Serverseitig bleibt es trotzdem, aus Gründen, die die Messung nicht
widerlegt:

- kein Cookie im Browser
- kein Request vom Gerät zu einem zweiten Host — die CSP bleibt ohne externe
  Quelle
- funktioniert ohne JavaScript
- A11 nennt genau diesen Weg als bevorzugten

**Der Preis, offen benannt:** ohne Cookie und mit auf drei Bytes gekürzter IP
bildet Matomo den Besucherschlüssel aus IP-Rest, User-Agent und Sprache. Die
Unterscheidung von Erst- und Folgeaufrufen ist damit **grob** — zwei Personen
im selben Netz mit demselben Browser sehen für Matomo gleich aus. Für die
Kennzahlen aus F9 (welche Threads Einstiege bekommen, über welchen Kanal)
reicht das; für „wiederkehrende Besucher" nicht.

> **TODO(entscheidung):** Wenn sich die serverseitigen Kennzahlen als zu grob
> erweisen, ist der Wechsel auf `matomo.js` eine bewusste Entscheidung über
> das Budget — keine stille Überschreitung. Die Zahlen dafür stehen oben.

## Installationsort

Eigene Subdomain, eigener Document Root, eigene Datenbank, eigener
DB-Benutzer mit Rechten nur auf diese eine Datenbank.

**Nicht** unter `klatxt.de/analytics`: Beiträge liegen laut F1 auf der
Wurzelebene, ein Unterverzeichnis kollidierte mit der Catch-all-Route und
müsste in die Sperrliste in `config/seo.php`. Die Subdomain umgeht das ganz.

### Was Mittwald dafür braucht — geprüft am 2. August 2026

Der Ist-Zustand des Projekts `p-dlpp78`:

- **eine** App-Installation (`a-zkvh08`, PHP 8.3.31, Document Root
  `/klatxt/public`)
- **eine** MySQL-Datenbank (`mysql_enwml9`, MySQL 8.4.5)
- **ein** VirtualHost: `p-dlpp78.project.space` → App `a-zkvh08`
- im Projekt ist **keine** Domain verwaltet (`domain list` ist leer)

Daraus folgt, geprüft am API-Schema:

1. **Ein VirtualHost ist nötig.** `klatxt.de` funktioniert heute nur, weil die
   DNS auf die IP des einzigen VirtualHosts zeigt und Mittwald diesen
   ausliefert. Zeigt `analytics.klatxt.de` auf dieselbe IP ohne eigenen
   VirtualHost, landet die Anfrage in der Laravel-App, fällt in die
   Catch-all-Route und endet als 404.
2. **Matomo braucht eine eigene App-Installation.** Ein VirtualHost mappt
   einen Pfad auf eine App, einen Container oder eine URL — nicht auf ein
   bloßes Verzeichnis.

Reihenfolge: Domain ins Projekt → zweite PHP-App anlegen → VirtualHost
`analytics.klatxt.de` → `/` auf diese App → zweite MySQL-Datenbank samt
eigenem Benutzer → Matomo hochladen und installieren.

**Stand 2. August 2026, nachgeprüft:** die DNS für `analytics.klatxt.de` ist
gesetzt und löst auf `45.144.186.31` auf — dieselbe IP wie `klatxt.de`. Der
Aufruf erreicht Mittwald und bekommt die Platzhalterseite „Keine Website
hinterlegt": der Hostname trifft auf kein Ziel. Es fehlen also **App und
VirtualHost**, nicht die Domain.

Die App-Installation lässt sich **nicht** über die Mittwald-API anlegen: die
Werkzeugliste kennt `uninstall`, `get`, `update`, `upgrade` und `ssh` — kein
`install` oder `create`. Das ist ein mStudio-Schritt.

### Archiv und Signatur

**Für diese Installation nicht angewendet:** Matomo steht in Mittwalds
App-Katalog und wurde von dort als verwaltete App installiert. Die
Signaturprüfung unten galt dem manuell geladenen Archiv und ist damit ein
Beleg für die Version, nicht für die ausgelieferten Dateien — was Mittwald
installiert hat, ist nicht dasselbe Artefakt.

Der folgende Weg gilt für eine manuelle Installation und für den Fall, dass
die Instanz später aus dem Katalog herausgelöst wird. Immer frisch von
`builds.matomo.org`, nie aus einer herumliegenden Kopie — eine lokale
ZIP-Datei ist eine Drittquelle, und Matomo warnt davor ausdrücklich.

**Den Schlüssel nicht von `builds.matomo.org` holen.** Er liegt dort neben dem
Archiv — wäre der Host kompromittiert, kämen Archiv und Schlüssel aus
derselben Hand und die Prüfung bewiese nichts. Der Schlüssel kommt vom
Keyserver, der Fingerprint aus Matomos eigener Dokumentation:

```
curl -LO https://builds.matomo.org/matomo-5.12.0.zip
curl -LO https://builds.matomo.org/matomo-5.12.0.zip.asc
gpg --keyserver hkps://keyserver.ubuntu.com \
    --recv-keys F529A27008477483777FC23D63BB30D0E5D2C749
gpg --verify matomo-5.12.0.zip.asc matomo-5.12.0.zip
```

### Ergebnis der Prüfung, 2. August 2026

| | |
|---|---|
| Archiv | `matomo-5.12.0.zip`, 26.672.783 B |
| SHA-256 | `2168ba65616afa3863070fa76de531621b5f14d6a54d2e8153d4a05ea4752dda` |
| Signatur | **gültig** — „Korrekte Signatur von Matomo &lt;hello@matomo.org&gt;" |
| Signierschlüssel | `F529A27008477483777FC23D63BB30D0E5D2C749` (RSA) |
| Signaturdatum | 14. Juli 2026 |
| Schlüsselquelle | `keyserver.ubuntu.com`, **nicht** `builds.matomo.org` |

Der Fingerprint ist Matomos aktueller Release-Schlüssel, gültig ab 4.8.0.
Vorher signierte Matthieu Aubry mit `814E346FA01A20DBB04B6807B5DBD5925590A237`
— dieser Schlüssel gilt **nicht** mehr und darf bei 5.12.0 nicht erwartet
werden.

Die Warnung „Dieser Schlüssel trägt keine vertrauenswürdige Signatur" ist
erwartbar und **kein Fehlschlag**: sie sagt nur, dass der Schlüssel im
lokalen Web of Trust nicht unterschrieben ist. Die kryptografische Prüfung
selbst ist bestanden, und der Fingerprint stimmt mit dem dokumentierten
überein.

Matomo veröffentlicht **keine** `.sha256`-Datei (geprüft: 404). Die Prüfsumme
oben ist eine eigene Notiz, kein Abgleich mit einem veröffentlichten Wert —
die Authentizität trägt allein die Signatur.

## Der JavaScript-Schnipsel wird nicht eingebaut

Matomo zeigt unter „Tracking-Code anzeigen" den üblichen `_paq`-Block. **Er
gehört nicht in das Layout.** Er würde genau das zurückholen, was die
serverseitige Anbindung vermeidet:

- `matomo.js` nachladen — 22.162 B gzip, das Zwanzigfache des heutigen Bundles
- ein Cookie setzen, `setCookieDomain "*.klatxt.de"`
- eine externe Quelle in der CSP nötig machen
- ohne JavaScript gar nicht messen

Der `<noscript>`-Teil des Schnipsels wäre ebenfalls falsch: er lädt ein
Zählpixel von `analytics.klatxt.de` und macht die Subdomain damit doch zu
einem Request aus dem Browser.

Ein Test hält das fest: `tests/Feature/ReichweitenmessungTest.php` prüft,
dass weder `matomo.js` noch `_paq` noch `analytics.klatxt.de` im
ausgelieferten HTML stehen.

## Nachgeprüft am Tag der Inbetriebnahme

Vier Aufrufe über die Live-Seite, danach über die Reporting-API gegengelesen:

| Zusage | Ergebnis |
|---|---|
| IP um drei Bytes gekürzt | `94.0.0.0` — gekürzt, wie zugesagt |
| kein Suchbegriff | aufgezeichnet wurde `https://klatxt.de/suche`, ohne `?q=`. `Actions.getSiteSearchKeywords` liefert **0** Einträge |
| kein Skript im Browser | `matomo.js`, `_paq` und `analytics.klatxt.de` kommen im ausgelieferten HTML **nicht** vor |
| CSP ohne externe Quelle | keine `https://`-Quelle im Header |
| Datenschutzerklärung | Abschnitt „reichweitenmessung" erscheint, seit der Schalter an ist |

**Der Auth-Token muss als POST-Parameter gesendet werden.** Matomo weist ihn
im Query-String mit 401 ab („is either invalid, expired or is required to be
sent as a POST parameter"). Der Tracking-Job sendet ohnehin per `asForm()`,
aber wer die Reporting-API von Hand aufruft, stolpert darüber.

**Zur Besucherzusammensetzung:** die ersten Aufrufe kamen überwiegend als
Desktop/Linux/Chrome von wechselnden Adressen — das Muster automatisierter
Zugriffe mit unauffälligem User-Agent. Die Bot-Erkennung in der Middleware ist
absichtlich grob (Substring-Vergleich am User-Agent) und fängt nur das
Offensichtliche. Genau deshalb verlangt F8 die getrennte Auswertung über die
Server-Logfiles: was sich als Browser ausgibt, ist über den User-Agent nicht
zu widerlegen.

## Serverkonfiguration

Alle Werte gehören in `matomo/config/config.ini.php`.

| Einstellung | Wert | Warum |
|---|---|---|
| `force_ssl` | `1` | |
| `browser_archiving_disabled_when_cron_archiving` | `1` | ohne das rechnet Matomo bei jedem Dashboard-Aufruf neu |
| `enable_fingerprinting_across_websites` | `0` | kein Wiedererkennen über Websites hinweg |
| `ip_address_mask_length` | `3` | zweite Sicherung; klatxt kürzt bereits vor dem Senden |
| `enable_do_not_track` | `1` | die Middleware wertet DNT ohnehin aus |
| `delete_logs_enable` | `1` | |
| `delete_logs_older_than` | `180` (Tage) | Rohdaten ein halbes Jahr, aggregierte Berichte bleiben |

Der tägliche Wechsel des Fingerprint-Salt ist Standardverhalten und wird
**nicht** abgeschaltet.

**Dateirechte:** Schreibrechte nur auf `matomo/tmp/` und `matomo/config/`.
Nach abgeschlossener Installation `config/` auf `read-only` setzen.

**Zugang:** Superuser mit starkem Passwort und 2FA. Der Login sollte
zusätzlich eingeschränkt werden (IP-Beschränkung oder Basic-Auth vor
`/index.php?module=Login`).

**Ausdrücklich nicht aktiviert:** Heatmaps und Session Recording. A11
verbietet Session-Recorder auf Seiten mit Eingabefeldern, und klatxt besteht
praktisch nur aus solchen Seiten — Beitrags- und Kommentarfelder enthalten
unveröffentlichte Meinungsäußerungen.

## Cron für `core:archive`

Ohne ihn rechnet Matomo bei jedem Dashboard-Aufruf neu. Im Projekt laufen
bereits zwei Minuten-Cronjobs nach demselben Muster (geprüft):

| Beschreibung | Intervall | Ziel |
|---|---|---|
| `klatxt scheduler` | `* * * * *` | `/bin/bash /html/klatxt/bin/scheduler.sh` |
| `klatxt queue worker` | `* * * * *` | `/bin/bash /html/klatxt/bin/queue.sh` |

Für Matomo analog, aber **stündlich** statt minütlich:

```
0 * * * *   /usr/bin/php /html/<matomo-pfad>/console core:archive --url=https://analytics.klatxt.de/
```

> **Offener Punkt:** Ob sich der Cronjob über die Mittwald-API anlegen lässt,
> ist ungeklärt — aus einer früheren Sitzung ist ein 403 bei `cronjob create`
> notiert. Die beiden bestehenden Cronjobs wurden offenbar in mStudio
> angelegt. Im Zweifel dort.

## Auffindbarkeit: die Subdomain bleibt draußen

`analytics.klatxt.de` darf die Entitätssignale aus F7 nicht verwässern —
klatxt ist ein kleingeschriebenes Kunstwort dicht an einem gebräuchlichen
deutschen Wort, und eine zweite indexierte Subdomain unter demselben Namen
ordnet Aussagen der falschen Sache zu.

Deshalb (F6):

- eigene `robots.txt` auf der Subdomain mit `User-agent: *` / `Disallow: /`
- zusätzlich `X-Robots-Tag: noindex, nofollow` als Header
- kein Eintrag in der Sitemap von klatxt.de

**Matomos mitgelieferte `robots.txt` reicht dafür nicht.** Geprüft am
2. August 2026 an der laufenden Instanz:

- Sie nennt rund 26 Crawler **namentlich** (`Googlebot`, `Bingbot`, `Slurp`,
  `YandexBot`, `AhrefsBot`, `facebookexternalhit` …) und sperrt diese.
- Ein Block für `User-agent: *` **fehlt**. Alles, was nicht in der Liste
  steht, ist damit nicht gesperrt — darunter ausgerechnet `OAI-SearchBot`,
  `Claude-SearchBot`, `PerplexityBot`, `GPTBot`, `ClaudeBot`, `CCBot` und
  `Applebot-Extended`.
- Die Anmeldeseite trägt zwar `<meta name="robots" content="noindex,nofollow">`,
  aber es gibt **keinen** `X-Robots-Tag`-Header.

Das sind genau die Agents, die klatxts eigene `robots.txt` bewusst
unterscheidet — und für F7 die heikelsten: eine zweite indexierbare Subdomain
unter demselben Kunstwort ordnet Aussagen der falschen Sache zu.

> **Offener Punkt:** Ergänzen um einen `User-agent: *` / `Disallow: /`-Block,
> besser zusätzlich um einen `X-Robots-Tag: noindex, nofollow` auf
> Server-Ebene. Eine Änderung an Matomos eigener `robots.txt` überlebt ein
> Update der verwalteten App möglicherweise nicht — der Header ist der
> haltbarere Weg.

## Updates — die Verantwortung, die sonst niemand hat

**Matomo wird von `composer audit` und `npm audit` nicht erfasst.** Es liegt
außerhalb dieses Repos und außerhalb jeder Abhängigkeitsprüfung, die für
klatxt läuft. Eine ungepatchte Matomo-Instanz ist ein Einfallstor in dieselbe
Serverumgebung wie klatxt — dieselbe Maschine, benachbarte Datenbank.

Deshalb verbindlich:

- **Prüfrhythmus: monatlich**, zusätzlich bei jeder Sicherheitsmeldung von
  Matomo.
- Sicherheitsreleases von Matomo werden **innerhalb von sieben Tagen**
  eingespielt.
- Der Matomo-Sicherheits-Newsletter bzw. die GitHub-Releases von
  `matomo-org/matomo` werden abonniert.
- Vor jedem Update: Datenbank sichern. Matomo-Updates führen Migrationen aus.

> **TODO(entscheidung):** Zuständigkeit namentlich festlegen. Ein Prüfrhythmus
> ohne benannte Person ist eine Absichtserklärung.

## Offene Punkte

| Punkt | Stand |
|---|---|
| DNS, VirtualHost, App-Installation | **erledigt** — in mStudio aus dem App-Katalog, nicht über die API: dort gibt es kein Install-Werkzeug (nur uninstall, get, update, upgrade, ssh) |
| `robots.txt` der Subdomain | **offen** — sperrt die Antwort- und Trainings-Crawler nicht, siehe oben |
| Update-Verantwortung | **zu klären** — als Katalog-App könnte Mittwald die Updates übernehmen. Das ändert den Abschnitt unten, ist aber nicht belegt: die API listet die Installation noch nicht |
| `MATOMO_SITE_ID` | **geklärt: `2`** (Site 1 ist die von Matomo selbst angelegte Standardseite) |
| `MATOMO_TOKEN_AUTH` | **offen** — Administration → Persönlich → Sicherheit → Auth-Tokens |
| Standardseite „Matomo" (Site 1) | **offen** — ihre URL ist mit `https://https://analytics.klatxt.de` fehlerhaft angelegt; sie wird nicht getrackt und sollte gelöscht werden |
| Cronjob `core:archive` | offen |
| Datenaufbewahrung auf 180 Tage | offen, in der Matomo-Oberfläche |
| Zweite MySQL-Datenbank + eingeschränkter Benutzer | offen |
| Cronjob `core:archive` | offen, Anlageweg ungeklärt |
| Rechtsgrundlage cookiefreies Tracking | siehe unten |
| Zuständigkeit für Updates | nicht festgelegt |

## Rechtsgrundlage — ausdrücklich nicht entschieden

Die Umsetzung kommt **ohne Einwilligungsbanner** aus: cookiefrei,
serverseitig, mit gekürzter IP. A11 nennt genau diesen Weg als bevorzugten,
weil dann der Consent-Layer entfällt.

> **TODO(entscheidung):** Ob cookiefreies, serverseitiges Zählen § 25 Abs. 1
> TDDDG vollständig entgeht, ist **nicht unumstritten**. Die Norm knüpft an
> das Speichern von Informationen auf dem Endgerät und den Zugriff darauf an —
> hier wird nichts gespeichert, aber der User-Agent wird ausgelesen und
> übermittelt. Wenn § 25 greift, wäre eine Einwilligung nötig; wenn nicht,
> trägt Art. 6 Abs. 1 lit. f DSGVO mit Interessenabwägung.
>
> Die Datenschutzerklärung ist deshalb so formuliert, dass sie den
> **Verarbeitungsvorgang beschreibt** und die Rechtsfrage nicht für
> entschieden erklärt. Die juristische Prüfung, die A11 ohnehin verlangt,
> muss diesen Punkt ausdrücklich mitbeantworten.
>
> Der Widerspruch unter `/einstellungen` ist unabhängig davon gebaut und
> funktioniert in beiden Auslegungen.
