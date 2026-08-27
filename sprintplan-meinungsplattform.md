# Sprintplanung: Meinungsplattform (Laravel + Mittwald)

**Stack:** Laravel 11 · PHP 8.3 · MySQL · Livewire · Mittwald (AgenturServer/proSpace)
**Team:** 1 Entwickler (du), Teilzeit
**Sprintlänge:** 2 Wochen
**Angenommene Kapazität:** ~30 h/Sprint, geplant auf 22 h (75 %) — Rest ist Puffer
**Ziel:** öffentlich nutzbarer MVP nach Sprint 6, DSGVO- und DSA-konform ab Tag 1

> **Rechtlicher Hinweis:** Ich bin kein Anwalt. Die Rechtsposten unten sind der technische und organisatorische Umsetzungsrahmen, nicht die Rechtsberatung. Datenschutzerklärung, AGB und Community-Richtlinien vor Launch von einem Fachanwalt für IT-Recht prüfen lassen — bei nutzergenerierten Inhalten ist das keine optionale Ausgabe.

---

## Abgleich mit den Entwicklerregeln (Stand 1. August 2026)

`docs/entwicklerregeln.md` ist nach diesem Sprintplan entstanden und ist an den
Stellen, an denen beide etwas sagen, **die neuere und verbindliche Fassung**.
Was auseinanderläuft, steht hier — nicht damit es jemand später als Fehler
diagnostiziert.

**Der Sprintplan ist überholt:**

| Stelle | Sprintplan sagt | Regeln sagen | Umgesetzt ist |
|---|---|---|---|
| Links in Beiträgen | Markdown-Subset mit Links, `rel="nofollow ugc noopener"`, `target="_blank"` (Sprint 2) | A3: **keine klickbaren Links**, URLs bleiben roher Text | Regeln. `x-body-text` escapet und verlinkt nichts. |
| Markdown / HTMLPurifier | commonmark + HTMLPurifier als zweite Stufe | kein Markup in Nutzertext | Regeln — beide Pakete werden nicht gebraucht und sind nicht installiert. |
| Kein Bild-Upload | „Post-MVP" | A12: Uploads existieren nicht; wer sie einbaut, öffnet einen eigenen Rechtsraum | identisch |
| Betroffenenrechte | Sprint 1 | A9: Pflicht ab Tag 1 | identisch, erledigt |

**Die Regeln sind an einer Stelle überholt:**

- Teil B nennt **Livewire 3** als Frontend. Gebaut ist serverseitig gerendertes
  Blade mit klassischen Controllern. Das ist kein Rückstand, sondern für F7 der
  bessere Zustand: Inhalt, der erst per `wire:`-Nachladen erscheint, ist für
  viele Crawler nicht vorhanden. Livewire kommt erst dazu, wo es einen echten
  Grund gibt. Teil B ist entsprechend anzupassen, nicht der Code.
- Teil B nennt Laravel 11 / PHP 8.3. Installiert ist Laravel 12.

**Offene Widersprüche — Entscheidung nötig:**

1. ~~**Standardsortierung.**~~ **Entschieden am 2. August 2026:** `umstritten`
   ist der Ausgangszustand, „neu" ist ersatzlos entfallen — aus dem Menü, aus
   `Post::scopeSorted` und aus der Konfiguration. Zusätzlich wählbar sind
   `zustimmung` und `widerspruch`. Dass eine Sortierung nach Zustimmung eine
   Beliebtheitssortierung ist, ist als dokumentierte Lockerung in A1
   vermerkt: zulässig als Option, nie als Standard.

   **Seit dem 8. August 2026 gilt das so nicht mehr:** `neu` ist zurück und
   ist die Voreinstellung, `umstritten` bleibt wählbar und steht im Wähler an
   erster Stelle. Das ist die fünfte dokumentierte Lockerung in A1.
   Verbindlich steht sie dort, nicht hier.

2. ~~**API-first.**~~ **Entschieden und gebaut, 26./27. August 2026.** Die
   Regel hat sich gegen den Sprintplan durchgesetzt, nicht umgekehrt: es gibt
   `routes/api.php` mit 36 Endpunkten unter `/api/v1/`, Sanctum-Token und
   `DELETE /api/v1/account`. Der Satz „ein nachträglich aufgesetzter
   API-Vertrag wird teuer" hat sich bestätigt — die Arbeit hat vier Fehler
   zutage gefördert, die im Web nicht sichtbar waren. Einzelheiten unter
   *Stand 27. August 2026*.

3. **Trainings-Crawler.** Siehe `docs/drittdienste.md`. Gesetzt ist derzeit
   „gesperrt", weil sich diese Richtung später öffnen lässt und die umgekehrte
   nicht. Die Entscheidung gehört in die Nutzungsbedingungen (Sprint 5).

4. **Zählspalten `agree_count` / `dissent_count`.** Die gespeicherten
   Stimmwerte heißen seit dem 2. August `like` und `dislike`, die Zählspalten
   auf `posts` und `comments` heißen unverändert `agree_count` und
   `dissent_count`. Das war die getroffene Entscheidung — sie hält die
   Migration von den Produktionsdaten fern —, aber die Namen laufen damit
   auseinander. Wer das auflöst, schreibt eine eigene Migration.

5. ~~**Cursor-Paginierung.**~~ **Entschieden am 26. August 2026.** Nicht
   global umgestellt, sondern getrennt: `feedCursor()` blättert für die API
   mit `?cursor=`, `feed()` behält die nummerierten Seiten für das Web, an
   denen auch `/{slug}/seite/2` aus F1 hängt. Die Abfrage dahinter teilen
   sich beide über `PostService::listQuery()` — vorher stand sie doppelt, und
   eine Filteränderung hätte nur eine Seite erreicht. Ein Test liest Web-Feed
   und API-Liste im selben Durchgang.

6. **Lighthouse CI und die übrigen Gates aus E8.** Larastan Level 6 läuft
   seit dem 2. August. Lighthouse CI braucht eine erreichbare URL und einen
   GitHub-Actions-Aufbau, den es noch nicht gibt (`.github/` fehlt). Gehört
   zu Sprint 6, zusammen mit dem Kontrast-Check und dem Migrationstest als
   CI-Schritte.

**Vom Sprintplan gar nicht erfasst:** Teil F (SEO und KI-Sichtbarkeit) kommt in
keinem der sechs Sprints vor — ebenso wenig das Performance-Budget aus E1, der
Kontrast-Check und Lighthouse CI aus E8. Der erste Punkt ist als **Sprint 7**
unten nachgetragen und in Teilen bereits umgesetzt; die Gates aus E8 gehören in
Sprint 6.

---

## Stand 16. August 2026

Der Plan darüber ist vom Juli. Was seither passiert ist, steht hier, damit die
nächste Sitzung nicht mit einer veralteten Karte beginnt.

**klatxt ist live.** `klatxt.de` liefert aus, mit echten Konten, Beiträgen und
Stimmen. Sprint 0 bis 5 sind durch: Accounts mit Export und Löschung, Beiträge
und verschachtelte Kommentare, Bewertung und Sortierung, Moderation mit
DSA-Meldeverfahren, Rechtstexte mit versionierter Zustimmung und Re-Consent,
Cookie-Audit.

**Sprint 6 wurde dabei teilweise übersprungen.** Sein Ziel heißt „abgesichert,
überwacht, wiederherstellbar — und geht live". Live war zuerst. Zwischen dem
9. und dem 16. August ist der Rückstand aufgeholt worden: **alle P0 aus
Sprint 6 sind erledigt.**

| P0 aus Sprint 6 | Stand |
|---|---|
| Security-Header | ✅ CSP, `X-Frame-Options`, `Referrer-Policy` und `nosniff` stehen in `config/security.php`. **HSTS setzt die Plattform**, mit einem Jahr und `includeSubDomains` — nachgeprüft am 23. August 2026. Die Entscheidung vom 10. August, ihn wegzulassen, hatte nie eine Wirkung: der Header lag längst an, nur wusste es niemand. Der Verlauf und was jetzt offen ist, stehen als Kommentar über `headers` in derselben Datei |
| Backup-Wiederherstellung **testen** | ✅ am 9. August durchgeführt, Protokoll in [`docs/backup-restore.md`](docs/backup-restore.md). Getestet ist der Dump-Weg; die Plattformsicherung von mittwald hat einen eigenen Mechanismus und bleibt offen |
| `composer audit` clean | ✅ keine Advisories |
| Log-Retention, IP-Hashing prüfen | ✅ Der Log-Kanal steht seit dem 10. August auf `daily` und räumt nach 14 Tagen auf; `klatxt:ip-hashes-leeren` löst die zugesagte 7-Tage-Frist nachts um 3:20 Uhr tatsächlich ein. Beides war vorher eine Zusage ohne ausführenden Code |
| Incident-Response-Plan (72 h, Art. 33) | ✅ [`docs/incident-response.md`](docs/incident-response.md), mit benannter Aufsichtsbehörde (Hamburg) und der ehrlichen Notiz, wodurch Kenntnis überhaupt entsteht |
| DSFA-Schwellwertanalyse dokumentieren | ✅ [`docs/dsfa-schwellwertanalyse.md`](docs/dsfa-schwellwertanalyse.md) |

**Die CI steht.** [`.github/workflows/ci.yml`](.github/workflows/ci.yml) läuft seit
dem 9. August bei jedem Push und jedem Pull Request; die Gates aus E8 hängen
nicht mehr an der Disziplin des einzelnen Laufs. Die Suite zählt 486 Tests
(Stand 23. August 2026).

**Das Error-Monitoring steht seit dem 16. August 2026** und schließt die Lücke,
die der Incident-Response-Plan selbst als seine schwächste Stelle benannt hat.
`klatxt:fehlerbericht` liest die Logdateien alle 15 Minuten ab der zuletzt
gelesenen Byte-Position, fasst alles ab Stufe `error` zusammen und schickt es
an den Betreiber; ist nichts passiert, kommt nichts. Bewusst ohne Dienst eines
Dritten — die Abwägung steht über dem Block `monitoring` in
`config/klatxt.php`, die verbleibenden Grenzen in
[`docs/incident-response.md`](docs/incident-response.md).

**Offen aus Sprint 6 sind damit nur noch Lasttest (P1) und Uptime-Monitoring
(P2).** Letzteres ist die verbliebene echte Lücke: steht die Anwendung ganz
still, schreibt sie auch nichts ins Log, das der Fehlerbericht lesen könnte.
Nie gebaut wurden außerdem `security:selfcheck` und `docs/go-live.md` aus dem
Sprint-6-Prompt; die Deploy-Checkliste ist nach dem Launch weitgehend
gegenstandslos, der Rollback-Weg darin nicht.

**Sprint 7** steht bei 12 von 17. Die beiden P0, die je an einer
Entscheidung hingen, sind erledigt:

- ~~**OG-Bilder**~~ — **entschieden und umgesetzt am 16. August 2026.** Der
  angenommene Blocker gab es nicht: „GD und Imagick brauchen TTF" ist für
  diese Umgebung falsch. FreeType liest WOFF2 seit 2.10.2, und auf dem
  Produktionsserver wie lokal wurde das mit echten Glyphen nachgeprüft. Die
  Grafik entsteht deshalb aus derselben Schriftdatei, die auch der Browser
  lädt — keine zweite Kopie, kein zusätzliches Gewicht, keine Datei, die beim
  nächsten Schriftwechsel vergessen wird.
- ~~**410 für gelöschte Beiträge**~~ — **entschieden und umgesetzt am
  16. August 2026.** Der Konflikt bestand darin, dass ein entfernter Beitrag
  als Notiz stehen blieb, damit die Antworten darunter nachvollziehbar
  bleiben. Aufgelöst nach Löschweg statt nach Antwortzahl: eine
  **Moderationsentscheidung** nimmt den ganzen Strang endgültig mit, ohne
  Frist, und die Adressen liefern dauerhaft 410. Das **Zurückziehen durch das
  eigene Konto** bleibt wie bisher — dort gehören die Antworten anderen. Damit
  ist auch ein bestehender Verstoß gegen F6 geschlossen: die Notiz war ein
  Soft-404, den die Regeln seit jeher ausschließen.

**Sprint 7 ist abgeschlossen** — bis auf das Anlegen der Konten bei Search
Console und Bing Webmaster Tools. Der Verifikationsweg dafür steht; es fehlt
nur je ein Wert in der Server-`.env`.

**Aus Sprint 6 bleibt ein halber Punkt:** die Erreichbarkeitssonde läuft alle
fünf Minuten über den öffentlichen Namen und schlägt über den Fehlerbericht
Alarm. Steht die Maschine ganz still, läuft sie allerdings selbst nicht mehr.
Dieser Fall braucht eine Sonde außerhalb — ein Dienst, ein Konto, fünf
Minuten Arbeit; welcher und warum nicht GitHub Actions, steht in
[`docs/go-live.md`](docs/go-live.md).

**Der Nachzug hat einen Befehl:** Beiträge, die vor dem 16. August 2026 als
Notiz stehengeblieben sind, räumt `klatxt:notizen-raeumen` weg — mit
`--trocken` zum Ansehen, mit `--force` ohne Rückfrage. Ausdrücklich kein
geplanter Auftrag und keine Migration: beides liefe beim nächsten Deployment
von selbst und löschte Inhalte, ohne dass jemand in dem Moment daran gedacht
hätte. Eine unumkehrbare Löschung gehört an einen Befehl, den jemand tippt.

**Themen lassen sich seit dem 23. August 2026 abonnieren.** Ein Konto hakt
Themen an und bekommt morgens um sieben eine Mail mit dem, was dort
dazugekommen ist - nach Strittigkeit sortiert, mit einem Abmeldelink, der
ohne Anmeldung funktioniert. Bewusst kein Newsletter: eine Redaktion muesste
auswaehlen, und die naheliegende Auswahl waere "die meistdiskutierten
Beitraege der Woche", also Beliebtheit ueber Strittigkeit. Der Schalter
dafuer stand seit jeher in `config/klatxt.php`
(`notifications.new_in_subscribed_topic`), bis dahin ohne Code, der ihn
gelesen haette. Die Grenzen stehen in A3.

**Die Obergrenze dafuer ist der Hoster, nicht die Anwendung:** mittwald laesst
400 Mails in 24 Stunden je Postfach zu, und aus demselben Kontingent gehen
Adressbestaetigung, Passwort-Zuruecksetzung und Moderationsbescheide. Ein
Lauf verschickt deshalb hoechstens 300 Zusammenfassungen, sortiert nach dem
laengsten Warten, und meldet den Abbruch ins Log. Ab ungefaehr 300 taeglich
belieferten Konten braucht es einen Versanddienst - keinen groesseren Wert in
der Konfiguration.

**Was jetzt offen ist, kann Code nicht erledigen** — es sind drei Konten.
Seit dem 23. August meldet `klatxt:selfcheck` sie in der Produktion selbst,
als offene Punkte ohne Exit-Code, damit sie nicht nur hier stehen:

1. **Uptime-Dienst** einrichten, `https://klatxt.de/up` prüfen lassen,
   Benachrichtigung an `hello@klatxt.de`. Der einzige verbliebene echte
   blinde Fleck in der Überwachung.
2. **Google Search Console** und **Bing Webmaster Tools** anlegen, den
   Verifikationswert in die Server-`.env` eintragen
   (`KLATXT_VERIFY_GOOGLE`, `KLATXT_VERIFY_BING`), Sitemap einreichen.
3. **IndexNow-Schlüssel** erzeugen (`php artisan klatxt:indexnow-schluessel`)
   und in die Server-`.env` legen. Ohne ihn ist die Funktion gebaut, aber
   still.

---

## Stand 27. August 2026

Was seit dem 23. August passiert ist. Der Abschnitt darüber bleibt stehen — er
beschreibt einen Zustand, den es gab.

**klatxt hat eine API.** 36 Endpunkte unter `/api/v1/`, Version im Pfad,
Sanctum mit Bearer-Token, ein einheitliches Fehlerformat auch für 404 und 500,
Rate Limits je Konto und je IP. `DELETE /api/v1/account` löscht wirklich,
`GET /api/v1/account/export` liefert die Auskunft nach Art. 15 und 20.
[`docs/api-v1.md`](docs/api-v1.md) beschreibt jeden Endpunkt mit Beispiel und
ist die Vorlage, gegen die eine App gebaut wird.

Damit ist Punkt 2 des Regelabgleichs erledigt, und zwar zugunsten von A9: der
Sprintplan führte „öffentliche API" unter *Bewusst nicht im MVP*, die Regel
verlangte sie ab Tag 1. Gebaut ist keine öffentliche API, sondern die
Grundlage für eine App — derselbe Vertrag, ein anderer Zweck.

**Web und App können dasselbe.** Jede Handlung, die im Browser geht, geht auch
über die API. `tests/Feature/ApiParitaetTest.php` bildet jede Webroute auf
ihren Endpunkt ab und fällt, sobald eine ohne die andere auftaucht; was in
einer App keine Entsprechung hat, steht dort namentlich mit Grund. Die Regel
dazu steht in A9 und in `CLAUDE.md`, samt dem Satz, der die drei schlimmsten
Lücken beschrieben hat: **ein Fehlercode braucht einen Ausgang.** Wer sein
Passwort vergessen hatte, kam ohne Browser nicht mehr ins Konto.

**Der Meldeweg ist zurück im Web.** Am 8. August war das Formular entfernt
worden, Meldungen liefen über die Kontaktadresse. Entschieden wurde die
Rückkehr am 26. August, auf `main` liegt sie seit dem 27. — weil die API einen
Meldeendpunkt braucht (Art. 16 Abs. 1 DSA
verlangt einen leicht zugänglichen elektronischen Weg, und ein Verweis auf ein
Postfach ist in einer App keiner). Die damalige Begründung ist nicht widerlegt,
sondern überstimmt: sie galt für ein Web ohne App. Beide Wege führen in
dasselbe Verfahren.

**Blockieren ist zugelassen, in engen Grenzen.** Apples Guideline 1.2 verlangt
es für Apps mit nutzergenerierten Inhalten; ohne das gibt es keine iOS-App.
Der Widerspruchsbalken bleibt unberührt — die Stimme eines blockierten Kontos
zählt weiter, in jeder Zahl. Keine Benachrichtigung, keine Zahl, keine Liste,
keine Sortierung darauf; es blendet aus, es löscht nicht, und es ersetzt keine
Meldung. Der Preis steht offen in A3: klatxt bekommt damit ein
Personen-Feature, und die Liste darunter beginnt mit dem Satz, dass es keine
geben soll.

**Ein Beitrag kann sagen, wie er entstanden ist.** `digital_source_type` ist
eine Selbstauskunft der schreibenden Person — freiwillig, nie vorbelegt, ohne
Prüfung durch die Plattform. Anlass ist Art. 50 Abs. 4 KI-VO; die
Offenlegungspflicht trifft die schreibende Person, klatxt stellt das Feld
bereit. Das ist **nicht** der KI-Faktencheck weiter unten: der hätte klatxt
über einen fremden Text urteilen lassen, hier sagt jemand etwas über den
eigenen. Die Abgrenzung steht als eigener Absatz in A3.

**Vier Fehler, die scharf waren, sind geschlossen:**

- Der Datenexport wies **jede** Stimme als „widerspruch" aus — auch jede
  Zustimmung. Der Vergleich lief gegen `'agree'`, die Werte heißen seit dem
  1. August `like` und `dislike`. Eine falsche Auskunft nach Art. 15, keine
  unvollständige.
- `GET /api/v1/posts/{slug}/comments` gab den Wortlaut entfernter Kommentare
  heraus, an jeden, ohne Token. Damit war jede Entfernung von jedem rückgängig
  zu machen, der einen öffentlichen Slug kannte.
- Das Meldeformular gab zurück, was die Moderation genommen hatte — es
  wiederholt die Fundstelle und war damit eine zweite Leseansicht.
- Die Kontolöschung **über die Website** ließ die App-Token stehen. `tokenable`
  ist polymorph und hat keinen Fremdschlüssel, also räumt niemand hinterher
  auf: personenbezogene Gerätenamen haben eine Löschung überlebt.

Drei davon haben dieselbe Bauart: **die Schutzschicht lag im Web in einer
Blade-View, und die API hat keine View.** Wer den nächsten Endpunkt baut,
sucht zuerst danach.

**Die Suite zählt 591 Tests** (2.864 Assertions). Pint, Larastan Level 6 und
der Kontrast-Check laufen in der CI bei jedem Push.

**Was offen ist, kann Code weiterhin nicht erledigen** — es sind dieselben drei
Konten wie am 23. August: Uptime-Dienst, Search Console und Bing, IndexNow-
Schlüssel. Dazu kommt ein `npm run build`, um den mitgelieferten CSS-Stand
gegenzuprüfen; auf der Arbeitsmaschine fehlt `npm` im `PATH`.

**Der nächste große Schritt ist die App selbst.** Der Vertrag steht, und er
deckt ab, was Apple verlangt — Blockieren nach Guideline 1.2 und die
In-App-Kontolöschung nach 5.1.1. Das ist ein eigenes Projekt mit eigenem Repo,
kein Sprint hier.

**Offen im Regelabgleich bleibt Punkt 4:** die Zählspalten heißen
`agree_count` und `dissent_count`, die gespeicherten Werte `like` und
`dislike`. Das war eine bewusste Entscheidung — sie hält die Migration von den
Produktionsdaten fern —, und sie kostet weiterhin eine Übersetzung an jeder
Stelle, die beides sieht. Genau dort steckte der Fehler im Datenexport.

---

## Sprint 0 — Fundament: Hosting, Repo, Rechtsrahmen

**Sprintziel:** Eine leere Laravel-App läuft per Git-Deploy auf Staging und Produktion, und der datenschutzrechtliche Papierkram existiert, bevor der erste Datensatz entsteht.

| Prio | Item | Schätzung |
|------|------|-----------|
| P0 | Mittwald-Projekt anlegen, PHP 8.3 aktivieren, MySQL-DB + eigener DB-User | 1 h |
| P0 | SSH-Key hinterlegen, `mw` CLI lokal installieren, Verbindung testen | 1 h |
| P0 | Domain verbinden, Let's Encrypt SSL, HTTPS-Redirect erzwingen | 1 h |
| P0 | Git-Repo (privat), Laravel 11 lokal via Sail/Herd, `.env` **nie** im Repo | 2 h |
| P0 | Deploy-Skript: `git pull` → `composer install --no-dev` → `migrate --force` → `optimize` | 3 h |
| P0 | Easy Staging einrichten, separate DB + separate `.env` | 2 h |
| P0 | AVV mit Mittwald abschließen (Art. 28 DSGVO) — über mStudio verfügbar | 0,5 h |
| P0 | Verzeichnis von Verarbeitungstätigkeiten (VVT, Art. 30) als Dokument anlegen | 2 h |
| P0 | TOM-Dokument (Art. 32): Verschlüsselung, Zugriffskontrolle, Backup, Löschkonzept | 2 h |
| P1 | `CLAUDE.md` im Repo mit Projektregeln (siehe Prompt unten) | 1,5 h |
| P1 | Fonts lokal einbinden — **kein** Google-Fonts-CDN | 1 h |
| P2 | Pint + Larastan + Pest als Dev-Dependencies, GitHub Action für Tests | 3 h |

**Warum lokale Fonts P1 sind:** Das LG München I hat am 20.01.2022 (3 O 17493/20) Schadensersatz zugesprochen, weil eine Website Google Fonts dynamisch nachlud und dabei die IP-Adresse des Besuchers in die USA übertrug. Danach folgte eine Abmahnwelle. Alles, was extern nachgeladen wird — Fonts, CDN-Skripte, Karten, eingebettete Videos — ist ein Datenschutzvorgang. Selbst hosten ist billiger als jede Diskussion darüber.

**Definition of Done:** Push auf `main` landet automatisch auf Staging. VVT und TOM existieren als versionierte Dateien. Keine externen Requests im Netzwerk-Tab.

### Claude-Code-Prompt (Sprint 0)

```
Wir starten ein neues Laravel-11-Projekt: eine Meinungsplattform mit
threaded Kommentaren, gehostet bei Mittwald (Managed Hosting, PHP 8.3,
MySQL, SSH + Git, kein Docker in Produktion).

Erstelle mir zuerst eine CLAUDE.md im Projektroot, die folgende
verbindlichen Projektregeln festhält:

- Datenschutz by Design: keine externen Ressourcen (Fonts, CDNs,
  Analytics, Maps) ohne explizite Freigabe. Alles selbst hosten.
- Datenminimierung: Wir speichern nur, was funktional zwingend ist.
  Jede neue Spalte mit personenbezogenem Bezug braucht in der
  Migration einen Kommentar mit Zweck und Löschfrist.
- IP-Adressen nur für Security-Zwecke, gehasht, max. 7 Tage Retention.
- Jede Migration braucht eine funktionierende down()-Methode.
- Tests mit Pest, Feature-Tests für alles was HTTP-Requests annimmt.
- Code-Style: Laravel Pint, Standard-Preset. Larastan Level 6.
- Keine Business-Logik in Controllern — Actions oder Service-Klassen.
- Antworte immer auf Deutsch, Code und Kommentare auf Englisch.

Danach: erstelle ein Deploy-Shellskript deploy.sh für Mittwald, das
über SSH ausgeführt wird und folgende Schritte macht: Wartungsmodus an,
git pull, composer install --no-dev --optimize-autoloader,
php artisan migrate --force, config/route/view cache neu bauen,
Wartungsmodus aus. Mit sauberem Fehlerabbruch (set -euo pipefail) und
Rollback-Hinweis im Kommentarkopf.

Stelle mir Fragen, wenn dir Angaben zur Verzeichnisstruktur bei
Mittwald fehlen — rate nicht.
```

---

## Sprint 1 — Accounts: Auth mit Betroffenenrechten von Anfang an

**Sprintziel:** Nutzer können sich pseudonym registrieren, einloggen, ihre Daten exportieren und ihr Konto löschen.

| Prio | Item | Schätzung |
|------|------|-----------|
| P0 | Laravel Breeze (Livewire-Stack), Registrierung mit Pseudonym + E-Mail | 3 h |
| P0 | Double-Opt-in für E-Mail-Verifizierung | 2 h |
| P0 | Consent-Log: Zeitpunkt + Versionsnummer der akzeptierten AGB/DSE speichern | 2 h |
| P0 | **Auskunft (Art. 15) + Datenexport (Art. 20)** als JSON-Download im Profil | 4 h |
| P0 | **Kontolöschung (Art. 17)** mit definiertem Verhalten für Inhalte | 4 h |
| P0 | Passwort-Hashing auf Argon2id, Rate-Limiting auf Login/Registrierung | 2 h |
| P1 | E-Mail-Versand über Mittwald-SMTP statt externem Dienst | 2 h |
| P2 | Optionale 2FA (TOTP) | 3 h |

**Die eine Entscheidung, die du jetzt treffen musst:** Was passiert bei Kontolöschung mit den Kommentaren? Wenn du sie mitlöschst, zerfallen Diskussionsthreads. Der gangbare Weg ist Anonymisierung — Autorenbezug wird entfernt, der Beitragstext bleibt als `[gelöscht]`-Autor stehen. Das ist zulässig, wenn du es auf ein berechtigtes Interesse an der Integrität öffentlicher Diskussionen stützt (Art. 6 Abs. 1 lit. f) **und** es in der Datenschutzerklärung sowie bei der Löschung transparent machst. Wichtig: echte Anonymisierung, nicht nur `user_id = null` bei erhaltenem Klarnamen-Feld.

Betroffenenrechte nachträglich einzubauen ist teurer als sie mitzubauen. Deshalb stehen sie in Sprint 1 und nicht in Sprint 6.

**Definition of Done:** Ein Testnutzer kann sich registrieren, exportieren und löschen. Feature-Tests decken alle drei Wege ab. Löschung ist im VVT dokumentiert.

### Claude-Code-Prompt (Sprint 1)

```
Sprint 1: Auth-System mit eingebauten Betroffenenrechten.

Lies zuerst CLAUDE.md.

Aufgaben:
1. Laravel Breeze mit Livewire-Stack installieren und auf Deutsch
   lokalisieren.
2. Registrierung anpassen: Feld "Pseudonym" (uniq, 3-30 Zeichen,
   Slug-fähig) statt Klarname. Kein Vor-/Nachname, keine Adresse,
   kein Geburtsdatum. Nur Pseudonym, E-Mail, Passwort.
3. Migration für eine Tabelle consents: user_id, document_type
   (terms|privacy), document_version, accepted_at, ip_hash.
   IP als SHA-256 mit App-Pepper, nicht im Klartext.
4. Argon2id als Hashing-Treiber konfigurieren.
5. Eine Action ExportUserData, die alle personenbezogenen Daten eines
   Nutzers als strukturiertes JSON zurückgibt (Art. 20 DSGVO),
   erreichbar über eine authentifizierte Route im Profilbereich.
6. Eine Action DeleteUserAccount, die: Nutzerdatensatz löscht,
   Sessions invalidiert, Kommentare/Beiträge NICHT löscht sondern
   anonymisiert (author_id auf null + author_label "[gelöscht]"),
   und den Vorgang in einer deletion_log-Tabelle protokolliert
   (nur Zeitstempel und anonyme Vorgangs-ID, kein Personenbezug).
   Vor dem Löschen: Passwortbestätigung und Hinweistext, dass
   Beiträge anonymisiert erhalten bleiben.
7. Rate-Limiting: Login 5 Versuche/Minute pro IP, Registrierung
   3/Stunde pro IP.
8. Pest-Feature-Tests für Registrierung, Verifizierung, Export,
   Löschung inkl. Anonymisierungsverhalten.

Arbeite die Punkte einzeln ab und zeige mir nach jedem Punkt die
Diffs, bevor du weitermachst.
```

---

## Sprint 2 — Kerninhalt: Beiträge und verschachtelte Kommentare

**Sprintziel:** Nutzer können einen Meinungsbeitrag veröffentlichen und darauf verschachtelt antworten.

| Prio | Item | Schätzung |
|------|------|-----------|
| P0 | Migration `posts`: title, body, author_id, published_at, soft deletes | 2 h |
| P0 | Migration `comments`: post_id, parent_id, **path** (Materialized Path), depth | 3 h |
| P0 | Beitrag erstellen/bearbeiten/löschen mit Policies | 4 h |
| P0 | Kommentar-Thread-Rendering, Antworten bis Tiefe 8, danach „weiter"-Link | 5 h |
| P0 | Input-Sanitizing: Markdown-Subset, HTML-Purifier, keine Bilder-Uploads im MVP | 3 h |
| P1 | Rate-Limiting pro Nutzer: X Beiträge/Tag, Y Kommentare/Stunde | 2 h |
| P2 | Bearbeitungs-Historie (Transparenz „bearbeitet am") | 2 h |

**Zur Datenstruktur:** `parent_id` allein zwingt dich zu rekursiven Queries, die ab Tiefe 5 spürbar langsam werden. Mit einer zusätzlichen `path`-Spalte (`0001.0007.0023`) holst du einen kompletten Thread mit einem einzigen `WHERE path LIKE '0001%' ORDER BY path` — sortiert und in der richtigen Reihenfolge. Der Preis ist Schreibaufwand beim Anlegen. Bei einer Kommentarplattform ist Lesen 50× häufiger als Schreiben, der Tausch lohnt sich.

**Kein Bild-Upload im MVP:** Sobald Nutzer Dateien hochladen können, brauchst du Virenscanning, Missbrauchserkennung und ein Verfahren für rechtswidrige Bildinhalte. Das ist ein eigener Sprint, kein Nebenfeature.

**Definition of Done:** 100 Kommentare in einem Thread rendern unter 300 ms. XSS-Testfälle schlagen fehl. Policies verhindern Fremdbearbeitung.

### Claude-Code-Prompt (Sprint 2)

> ⚠️ **Punkt 4 dieses Prompts ist überholt.** Er verlangt ein Markdown-Subset mit Links, `rel="nofollow ugc noopener"` und `target="_blank"`. A3 der Entwicklerregeln verbietet klickbare Links vollständig: URLs bleiben roher Text, sichtbar und kopierbar, aber nicht anklickbar. Umgesetzt ist die Regel, nicht dieser Prompt — `x-body-text` escapet den Text und schickt ihn durch keinen Parser. Der Prompt bleibt hier als Protokoll stehen, nicht als Anleitung.

```
Sprint 2: Beiträge und verschachtelte Kommentare.

Lies CLAUDE.md.

1. Migrations + Eloquent-Models für:
   - posts: id, author_id (nullable, für Anonymisierung),
     author_label, title, body, published_at, timestamps, softDeletes
   - comments: id, post_id, parent_id (nullable), author_id (nullable),
     author_label, body, path (string 255, indexed), depth (tinyint),
     timestamps, softDeletes
   Jede Spalte mit personenbezogenem Bezug bekommt einen
   Migrations-Kommentar mit Zweck und Löschfrist (siehe CLAUDE.md).

2. Implementiere Materialized Path für comments: beim Anlegen wird
   path aus dem parent-path + zero-padded Sequenz gebildet.
   Eine Methode Post::threadedComments() lädt den gesamten Thread mit
   EINER Query (WHERE path LIKE, ORDER BY path) und baut den Baum in
   PHP zusammen. Kein N+1, keine rekursiven Queries.

3. Livewire-Komponenten: PostShow (Beitrag + Thread), CommentForm
   (Antworten, inline unter dem Zielkommentar), PostForm.
   Rendering-Tiefe max 8, tiefere Ebenen als "Weitere Antworten
   anzeigen"-Link auf eine eigene Ansicht.

4. Sanitizing: erlaubtes Markdown-Subset = Absätze, fett, kursiv,
   Links, Blockquote, Listen, Code. Keine Bilder, keine iframes,
   kein rohes HTML. Nutze league/commonmark mit restriktiver
   Konfiguration plus HTMLPurifier als zweite Stufe. Links bekommen
   rel="nofollow ugc noopener" und target="_blank".

5. Policies für Post und Comment: nur Autor darf bearbeiten/löschen,
   Bearbeiten nur innerhalb 15 Minuten nach Erstellung.

6. Rate-Limiting: 10 Beiträge/Tag, 60 Kommentare/Stunde pro Nutzer.

7. Pest-Tests: Thread-Aufbau bei 3 Ebenen, Query-Count-Assertion
   (max 3 Queries für einen 100-Kommentar-Thread), XSS-Payloads
   (script-Tag, onerror, javascript:-URL, data:-URL) werden
   neutralisiert.

Punkt für Punkt, Diffs zeigen.
```

---

## Sprint 3 — Bewertung und Sortierung

**Sprintziel:** Beiträge und Kommentare sind bewertbar, das Frontend hat eine nachvollziehbare Sortierung.

| Prio | Item | Schätzung |
|------|------|-----------|
| P0 | Migration `votes` polymorph (votable_type, votable_id, user_id, value) | 2 h |
| P0 | Voting-UI mit optimistischem Update, ein Vote pro Nutzer pro Objekt | 4 h |
| P0 | Score-Denormalisierung auf posts/comments (Counter-Spalten) | 3 h |
| P0 | Feed-Sortierung: Neu, Top (Zeitraum), Aktiv — **deterministisch, kein Profiling** | 4 h |
| P1 | Kommentarsortierung innerhalb eines Threads (Top/Neu/Alt) | 3 h |
| P2 | Pagination bzw. Cursor-Pagination im Feed | 2 h |

**Bewusste Entscheidung gegen den personalisierten Algorithmus:** Ein Feed, der auf Basis von individuellem Verhalten sortiert, ist eine automatisierte Profilbildung. Das zieht Informationspflichten nach Art. 13 Abs. 2 lit. f DSGVO, DSA-Transparenzpflichten zum Empfehlungssystem (Art. 27) und ein deutlich komplexeres VVT nach sich. Eine rein zeit- und score-basierte Sortierung, die für alle Nutzer identisch ist, kostet dich beim MVP praktisch keine Nutzerqualität und spart dir eine ganze Compliance-Ebene.

**Definition of Done:** Doppelvotes sind auf DB-Ebene unmöglich (Unique-Index). Feed-Sortierung ist für alle Nutzer identisch und nachvollziehbar dokumentiert.

> ⚠️ **Zur Sortierung offen:** Dieser Sprint plant „Neu, Top, Aktiv". A1 der Entwicklerregeln setzt `Umstritten` als Standard und nennt das nicht verhandelbar. `config/klatxt.php` steht heute auf `neu` mit `['neu', 'positiv', 'negativ']`. Siehe den Abgleich am Anfang dieser Datei — die Entscheidung steht aus.

### Claude-Code-Prompt (Sprint 3)

```
Sprint 3: Voting und Sortierung.

Lies CLAUDE.md.

1. Migration votes: user_id, votable_type, votable_id, value
   (tinyint, nur -1 oder 1), timestamps. Unique-Index über
   (user_id, votable_type, votable_id) — Doppelvotes müssen auf
   DB-Ebene unmöglich sein.

2. Counter-Spalten score und vote_count auf posts und comments.
   Aktualisierung über ein Model-Observer oder eine Action, in einer
   DB-Transaktion. Kein Live-COUNT() beim Rendern.

3. Livewire-Voting-Komponente: Klick togglet/wechselt den Vote,
   optimistisches UI-Update, Rollback bei Fehler. Nur für
   authentifizierte Nutzer, für Gäste ein Login-Hinweis.

4. Feed-Sortierungen als benannte Query-Scopes:
   - newest: published_at desc
   - top: score desc, gefiltert auf Zeitraum (24h/7d/30d/all)
   - active: letzte Kommentaraktivität desc
   WICHTIG: keine nutzerindividuelle Personalisierung, kein
   Verhaltens-Tracking, keine Profilbildung. Alle Nutzer sehen bei
   gleicher Sortierung das gleiche Ergebnis. Das ist eine bewusste
   Datenschutzentscheidung — bitte nicht "verbessern".

5. Cursor-Pagination für den Feed (keine OFFSET-Pagination).

6. Pest-Tests: Doppelvote wird abgelehnt, Vote-Wechsel korrigiert
   den Score richtig, Sortierungen liefern erwartete Reihenfolge,
   Gast kann nicht voten.

Punkt für Punkt, Diffs zeigen.
```

---

## Sprint 4 — Moderation und DSA-Meldeverfahren

**Sprintziel:** Rechtswidrige Inhalte können gemeldet, geprüft und mit begründeter Entscheidung entfernt werden — protokolliert und nachweisbar.

| Prio | Item | Schätzung |
|------|------|-----------|
| P0 | Meldeformular nach Art. 16 DSA (Begründung, Fundstelle, Kontaktdaten optional) | 4 h |
| P0 | Bestätigung des Eingangs an den Melder (falls E-Mail angegeben) | 2 h |
| P0 | Moderations-Backend: Meldungen-Queue, Inhalt sichten, Entscheidung treffen | 6 h |
| P0 | **Begründete Entscheidung (Art. 17 DSA)** an Melder und Betroffenen | 4 h |
| P0 | Audit-Log für alle Moderationsentscheidungen, unveränderlich | 3 h |
| P1 | Nutzersperren (temporär/permanent) mit Begründung | 3 h |
| P2 | Interne Notizen und Kategorisierung von Meldungen | 2 h |

**Was hier oft falsch verstanden wird:** Das Meldeverfahren nach Art. 16 DSA (Notice and Action) gilt für **alle** Hostingdiensteanbieter, also auch für deine Ein-Personen-Plattform. Die aufwendigeren Pflichten aus Kapitel III Abschnitt 3 — internes Beschwerdemanagementsystem, außergerichtliche Streitbeilegung, Trusted Flagger, Transparenzberichte — sind nach Art. 19 DSA für Kleinst- und Kleinunternehmen ausgenommen. Du musst also melden und begründet entscheiden können, brauchst aber kein zweistufiges Beschwerdeverfahren, solange du unter der Schwelle bleibst.

**Und die wichtigste Konstruktionsregel:** Das Haftungsprivileg für Hostingdienste (Art. 6 DSA) greift nur, solange du keine tatsächliche Kenntnis von rechtswidrigen Inhalten hast und nach Kenntniserlangung zügig handelst. Wenn du Inhalte redaktionell auswählst, kuratierst oder dir zu eigen machst, verlierst du es. Ein neutraler, chronologischer oder score-basierter Feed ist also nicht nur datenschutzfreundlicher, sondern auch haftungsrechtlich der sicherere Weg.

**Definition of Done:** Eine Meldung durchläuft den vollständigen Weg von Eingang bis begründeter Entscheidung. Das Audit-Log ist per Test gegen Manipulation abgesichert.

### Claude-Code-Prompt (Sprint 4)

```
Sprint 4: Meldeverfahren und Moderation nach DSA Art. 16/17.

Lies CLAUDE.md.

Kontext: Wir sind Hostingdiensteanbieter im Sinne des Digital
Services Act. Art. 16 DSA verlangt ein leicht zugängliches
Meldeverfahren für rechtswidrige Inhalte, Art. 17 eine begründete
Entscheidung an die Betroffenen. Als Kleinunternehmen sind wir von
den Pflichten aus Kapitel III Abschnitt 3 ausgenommen — wir bauen
also KEIN internes Beschwerdemanagementsystem, aber ein
vollständiges Notice-and-Action-Verfahren.

1. Migration reports: reportable_type, reportable_id, reporter_id
   (nullable, Meldung auch ohne Konto möglich), reporter_email
   (nullable, verschlüsselt), category (enum: illegal_content,
   hate_speech, harassment, copyright, personal_data, other),
   reason (text, Pflichtfeld), status (enum: open, in_review,
   upheld, rejected), decision_reason (text, nullable),
   decided_at, decided_by, timestamps.

2. Öffentliches Meldeformular, erreichbar von jedem Beitrag und
   Kommentar. Pflichtangaben: Kategorie und Begründung. Optional:
   E-Mail für Rückmeldung. Rate-Limiting gegen Missbrauch.
   Hinweistext, dass die Meldung geprüft wird und bei Angabe einer
   E-Mail eine begründete Entscheidung erfolgt.

3. Bestätigungs-Mail an den Melder bei Eingang (nur wenn E-Mail
   angegeben), mit Vorgangsnummer.

4. Moderations-Backend hinter einer Gate/Policy "moderate":
   Queue offener Meldungen, gemeldeten Inhalt im Kontext anzeigen,
   Entscheidung "Inhalt entfernen" oder "Meldung abweisen" mit
   Pflicht-Begründungsfeld.

5. Bei Entscheidung: begründete Mitteilung an Melder UND an den
   Autor des Inhalts, mit Angabe der Rechtsgrundlage der
   Entscheidung und Hinweis auf Rechtsbehelfsmöglichkeiten.
   Als Mailable-Klassen, Texte auf Deutsch.

6. Migration moderation_audit_log: append-only. Kein update, kein
   delete auf Model-Ebene (Model wirft Exception bei update/delete).
   Felder: action, subject_type, subject_id, actor_id, payload
   (json), created_at.

7. Pest-Tests: Meldung durch Gast möglich, Pflichtfelder werden
   erzwungen, Entscheidung ohne Begründung wird abgelehnt,
   Audit-Log-Eintrag lässt sich nicht ändern oder löschen,
   Nicht-Moderator kommt nicht ins Backend.

Punkt für Punkt, Diffs zeigen.
```

---

## Sprint 5 — Rechtstexte, Consent-Strategie, Transparenz

**Sprintziel:** Alle Pflichtinformationen sind da, korrekt verlinkt und versioniert — und die Seite braucht keinen Cookie-Banner.

| Prio | Item | Schätzung |
|------|------|-----------|
| P0 | Impressum nach § 5 DDG (leicht erkennbar, unmittelbar erreichbar) | 2 h |
| P0 | Datenschutzerklärung (Art. 13), abgestimmt mit VVT — nicht Copy-Paste | 4 h |
| P0 | Nutzungsbedingungen inkl. Angaben nach Art. 14 DSA (Moderationsgrundsätze) | 3 h |
| P0 | Community-Richtlinien in verständlicher Sprache | 2 h |
| P0 | Versionierung der Rechtstexte + Re-Consent bei Änderung | 3 h |
| P0 | Cookie-Audit: nachweisen, dass nur technisch notwendige Cookies gesetzt werden | 2 h |
| P1 | Altersgrenze 16 Jahre bei Registrierung abfragen und begründen | 2 h |
| P1 | Kontaktstelle für Meldungen und Behördenanfragen benennen (Art. 11/12 DSA) | 1 h |

**Zum Cookie-Banner:** § 25 Abs. 2 TDDDG nimmt Speicherungen von der Einwilligungspflicht aus, die unbedingt erforderlich sind, damit der Dienst funktioniert. Session-Cookie, CSRF-Token und ein Cookie für die gewählte Sortierung fallen darunter. Wenn du kein Tracking, kein Google Analytics und keine externen Einbettungen hast, brauchst du **keinen** Consent-Banner. Das ist einer der wenigen Fälle, in denen Datenschutzkonformität die Nutzererfahrung verbessert statt verschlechtert. Der Preis: du verzichtst auf handelsübliches Web-Analytics. Falls du Zahlen brauchst, ist serverseitiges, IP-loses Zählen oder ein selbst gehostetes Matomo mit anonymisierter Erfassung der Weg.

**Zur Altersgrenze:** Art. 8 DSGVO setzt die Grenze für einwilligungsbasierte Verarbeitung bei 16 Jahren und erlaubt den Mitgliedstaaten eine Absenkung bis 13. Deutschland hat nicht abgesenkt, es bleiben also 16. Eine Selbstauskunft beim Registrieren ist der übliche pragmatische Umgang damit.

**Definition of Done:** Impressum ist von jeder Seite mit einem Klick erreichbar. Netzwerk-Tab zeigt null Third-Party-Requests. Rechtstexte liegen versioniert im Repo.

### Claude-Code-Prompt (Sprint 5)

```
Sprint 5: Rechtstexte, Versionierung, Cookie-Audit.

Lies CLAUDE.md.

1. Statische Seiten mit eigenem Controller und Views:
   /impressum, /datenschutz, /nutzungsbedingungen, /richtlinien.
   Inhalte als Markdown-Dateien in resources/legal/ mit
   Frontmatter (version, effective_date), damit ich die Texte ohne
   Deployment-Änderung pflegen kann. Rendering über commonmark.
   ACHTUNG: Schreibe KEINE Rechtstexte selbst. Lege die Dateien mit
   klar markierten Platzhaltern und einer Gliederung an, die ich
   und mein Anwalt füllen. Die Gliederung der Datenschutzerklärung
   soll sich an Art. 13 DSGVO orientieren und alle
   Pflichtinformationen als Abschnitte vorsehen.

2. Footer-Partial mit Links zu allen vier Seiten, von jeder Seite
   erreichbar.

3. Versionierungslogik: aktuelle Version der Rechtstexte wird aus
   dem Frontmatter gelesen. Wenn ein eingeloggter Nutzer eine
   ältere Version akzeptiert hat, wird ihm beim nächsten Login ein
   Re-Consent-Dialog gezeigt (mit Diff-Hinweis "was hat sich
   geändert", Text von mir gepflegt). Neuer consents-Eintrag.

4. Registrierung: Checkbox-Bestätigung "Ich bin mindestens 16 Jahre
   alt" als Pflichtfeld, mit Begründungslink auf die
   Datenschutzerklärung. Speichern im consents-Log.

5. Cookie-Audit: schreibe mir ein Artisan-Command
   legal:cookie-audit, das die Session-Konfiguration und alle im
   Code gesetzten Cookies auflistet und pro Cookie ausgibt: Name,
   Zweck, Lebensdauer, Einordnung als technisch notwendig ja/nein.
   Ziel ist ein Nachweis, dass wir nach § 25 Abs. 2 TDDDG ohne
   Einwilligungsbanner auskommen. Das Ergebnis als Markdown-Datei
   nach docs/cookie-audit.md schreiben.

6. Ein Test, der fehlschlägt, sobald irgendwo im Blade- oder
   CSS-Code eine externe Domain referenziert wird (fonts.googleapis,
   cdn., unpkg, jsdelivr, google-analytics etc.).

Punkt für Punkt, Diffs zeigen.
```

---

## Sprint 6 — Härtung, Betriebsbereitschaft, Launch

**Sprintziel:** Die Plattform ist gegen die naheliegenden Angriffe abgesichert, überwacht, wiederherstellbar — und geht live.

| Prio | Item | Schätzung |
|------|------|-----------|
| P0 | Security-Header: CSP, HSTS, X-Frame-Options, Referrer-Policy | 3 h |
| P0 | Backup-Wiederherstellung **testen** (nicht nur konfigurieren) | 3 h |
| P0 | Log-Retention-Policy umsetzen, IP-Hashing prüfen, alte Logs rotieren | 2 h |
| P0 | Incident-Response-Plan: wer, was, wann — 72h-Frist nach Art. 33 | 2 h |
| P0 | `composer audit` + `npm audit` clean, Dependency-Update-Routine | 2 h |
| P0 | Schwellwertanalyse DSFA (Art. 35): dokumentieren, ob eine nötig ist | 2 h |
| P1 | Error-Monitoring — ✅ erledigt am 16. August 2026, aber **anders als hier geplant**: als Fehlerbericht per Mail aus Bordmitteln statt als Sentry-Instanz. Die Abwägung steht über dem Block `monitoring` in `config/klatxt.php` | 3 h |
| P1 | Lasttest — ✅ gemessen am 16. August 2026, Werkzeug `bin/lasttest.sh`, Protokoll in `docs/lasttest.md`. Bei 50 Gleichzeitigen 83 Anfragen/s ohne einen Fehler. Der volle 500er-Lauf bleibt bewusst ein angekündigter Termin | 2 h |
| P2 | Uptime-Monitoring — ⚠️ zur Hälfte: `klatxt:erreichbarkeit` prüft alle 5 Minuten über den öffentlichen Namen. Die Sonde **außerhalb** des Servers fehlt und braucht ein Konto — Anleitung in `docs/go-live.md` | 1 h |
| P1 | Lasttest: 500 gleichzeitige Leser auf einem Thread | 2 h |
| P2 | Uptime-Monitoring und Alerting | 1 h |

**Zur DSFA:** Eine Datenschutz-Folgenabschätzung ist nach Art. 35 nicht automatisch nötig, weil du Nutzerdaten verarbeitest. Sie wird nötig bei hohem Risiko, insbesondere bei systematischer umfangreicher Bewertung, bei Verarbeitung besonderer Kategorien in großem Umfang oder systematischer Überwachung öffentlicher Bereiche. Eine pseudonyme Meinungsplattform ohne Profiling fällt in der Regel nicht darunter — aber du musst die Prüfung durchführen und das Ergebnis dokumentieren. Die Prüfung selbst ist der Nachweis, nicht ihr Ergebnis.

**Zur 72-Stunden-Frist:** Art. 33 verlangt die Meldung einer Datenschutzverletzung an die Aufsichtsbehörde binnen 72 Stunden ab Kenntnis. Diese Frist gewinnst du nicht im Ernstfall, sondern jetzt: mit einer vorbereiteten Checkliste, den Kontaktdaten deiner Landesdatenschutzbehörde und dem Wissen, welche Logs du überhaupt auswerten kannst.

**Definition of Done:** Ein Restore aus dem Backup wurde einmal vollständig durchgeführt. CSP läuft ohne `unsafe-inline`. Alle P0-Punkte aus Sprint 0–5 abgeschlossen.

### Claude-Code-Prompt (Sprint 6)

```
Sprint 6: Security-Härtung und Betriebsbereitschaft.

Lies CLAUDE.md.

1. Security-Header-Middleware:
   - Content-Security-Policy, so streng wie möglich. Wenn Livewire
     oder Alpine unsafe-eval/unsafe-inline brauchen, sag es mir
     explizit und schlage Nonce-basierte Lösungen vor, statt die
     Policy einfach aufzuweichen.
   - Strict-Transport-Security mit einem Jahr max-age
   - X-Content-Type-Options, X-Frame-Options DENY,
     Referrer-Policy strict-origin-when-cross-origin,
     Permissions-Policy restriktiv
   Konfigurierbar über config/security.php, in Tests abgedeckt.

2. Log-Retention: ein Artisan-Command logs:prune, das Security-Logs
   älter als 7 Tage und Applikationslogs älter als 30 Tage löscht.
   Als Scheduled Task registrieren. Prüfe im gesamten Code, ob
   irgendwo eine IP-Adresse im Klartext geloggt oder gespeichert
   wird, und melde jeden Fund.

3. Ein Artisan-Command security:selfcheck, das prüft:
   APP_DEBUG=false, APP_ENV=production, HTTPS erzwungen,
   Session secure+httpOnly+sameSite, Passwort-Hashing Argon2id,
   keine Default-Credentials, composer audit ohne Findings.
   Ausgabe als Checkliste mit Exit-Code 1 bei Fehlern.

4. Ein Markdown-Dokument docs/incident-response.md mit einer
   praktischen Checkliste für den Fall einer Datenschutzverletzung:
   Sofortmaßnahmen, Beweissicherung, Bewertungsfragen zur
   Meldepflicht nach Art. 33/34 DSGVO, 72-Stunden-Zeitachse,
   Platzhalter für die Kontaktdaten der Aufsichtsbehörde, Vorlage
   für die Betroffenenbenachrichtigung. Keine Rechtsberatung,
   sondern eine operative Checkliste mit klar markierten Stellen,
   an denen ich juristisch prüfen lassen muss.

5. Ein Markdown-Dokument docs/dsfa-schwellwertanalyse.md, das die
   Prüfkriterien aus Art. 35 Abs. 3 DSGVO und der Liste der
   Aufsichtsbehörden als Fragenkatalog abbildet, damit ich die
   Prüfung dokumentiert durchführen und das Ergebnis festhalten
   kann. Vorausfüllen mit dem, was du über dieses Projekt weißt,
   offene Punkte markieren.

6. Deploy-Checkliste docs/go-live.md: alle Schritte vom letzten
   Staging-Test bis zum Produktions-Deploy, inklusive
   Backup-Restore-Test, DNS-Umstellung und Rollback-Weg.

Punkt für Punkt, Diffs zeigen.
```

---

## Sprint 7 — Auffindbarkeit: Suche und KI-Antworten

**Sprintziel:** Ein veröffentlichter Thread ist über Suchmaschinen und Antwortmaschinen auffindbar, eindeutig adressiert und maschinenlesbar ausgezeichnet.

> **Warum das kein Nachgedanke ist:** klatxt hat kaum interne Wachstumsmechanik — kein Folgen, keine Hashtags, keine klickbaren Links (A3). Damit fallen Empfehlungsschleifen, Backlink-Anreize und virale Verbreitung als Kanäle praktisch aus. Was bleibt, ist Suche, KI-Antworten und die geteilte URL. Diese drei Kanäle hängen an denselben technischen Voraussetzungen, und alle drei sind nach dem Launch teurer nachzurüsten als davor — vor allem die URL-Struktur, die sich nach der ersten geteilten Adresse nicht mehr folgenlos ändern lässt.
>
> **Stand der Recherche: August 2026.** Die Vorgaben von Google, OpenAI und Anthropic ändern sich mehrmals im Jahr. Teil F wird quartalsweise geprüft, mit Datum im PR.

| Prio | Item | Schätzung | Status |
|------|------|-----------|--------|
| P0 | Slug-URLs auf Wurzelebene (`/{slug}`), Sperrliste, 301 von `/beitrag/{id}` | 4 h | ✅ erledigt |
| P0 | Slug-Historie (`post_slugs`) für dauerhafte Weiterleitungen | 1 h | ✅ erledigt |
| P0 | Kanonische Form erzwingen: Kleinschreibung, kein Schrägstrich, kein `www` | 1 h | ✅ erledigt |
| P0 | `robots.txt` aus Config, Trainings- und Antwortbots getrennt | 2 h | ✅ erledigt |
| P0 | Sitemap-Index + Teilsitemaps, `lastmod` aus dem letzten Kommentar | 3 h | ✅ erledigt |
| P0 | Metadaten: Title, Description, Canonical, robots-Meta, Open Graph | 2 h | ✅ erledigt |
| P0 | Strukturierte Daten: Microdata für Thread und Kommentare, JSON-LD für den Rest | 5 h | ✅ erledigt |
| P0 | Indexierungshygiene: Thread ohne Antwort, Profilschwelle, leere Themenseite | 2 h | ✅ erledigt |
| P0 | Themenseiten und „verwandte strittige Thesen" — die interne Verlinkung | 3 h | ✅ erledigt |
| P0 | Zitierfähige Aussage weit oben im DOM, `<time datetime>` | 1 h | ✅ erledigt |
| P0 | **OG-Bilder serverseitig erzeugen** (Balken groß, Monospace, ink/paper) | 6 h | ✅ erledigt am 16. August 2026 |
| P0 | **Gelöschte Beiträge liefern `410 Gone`**, nicht 404 und nie 200 mit Hinweis | 2 h | ✅ erledigt am 16. August 2026 |
| P1 | IndexNow-Ping an Bing bei jedem neuen Beitrag (nicht je Kommentar) | 2 h | ✅ erledigt am 16. August 2026 |
| P1 | Search Console und Bing Webmaster Tools einrichten, generative Funktionen freischalten | 2 h | ⚠️ Verifikationsweg gebaut (`KLATXT_VERIFY_GOOGLE`/`_BING`), Konten anlegen bleibt offen |
| P1 | Crawler-Zugang: verifizierte IP-Bereiche statt User-Agent-String, Bot-Traffic getrennt loggen | 3 h | ✅ erledigt am 16. August 2026, über Rückwärts- und Vorwärtsauflösung statt über IP-Listen |
| P2 | Echte Kommentar-Paginierung (`/{slug}/seite/2`), selbst-kanonisch | 3 h | ✅ erledigt am 16. August 2026 |
| P2 | Quartalsweiser Crawler-Audit als wiederkehrender Termin | 0,5 h | ✅ erledigt am 16. August 2026 — als Bericht, der sich selbst schickt, statt als Kalendereintrag |

**Was an den offenen Punkten hängt:**

- **OG-Bilder** sind bei dieser Plattform das zentrale Distributionsasset: Backlinks entstehen fast nur über eine geteilte Balken-Grafik. ✅ Seit dem 16. August 2026 erzeugt, unter `/{slug}/og.png`. Der vermeintliche Blocker — „GD und Imagick brauchen TTF" — hat sich beim Nachmessen aufgelöst: FreeType liest WOFF2 seit 2.10.2, geprüft auf dem Produktionsserver und lokal. Gezeichnet wird mit derselben Schriftdatei, die der Browser lädt, und mit den Farbtoken aus `tokens.css`. Wo es ein Bild gibt, steht `twitter:card` auf `summary_large_image`, sonst weiterhin auf `summary` — eine große Karte ohne Bild sieht kaputt aus.
- **410 statt 404** lässt sich erst sinnvoll bauen, wenn es einen Weg gibt, einen veröffentlichten Beitrag zu entfernen. Den bringt Sprint 4 mit der Moderation. Ein 200 mit Hinweistext („dieser Beitrag wurde entfernt") wäre ein Soft-404 und der schlechteste der drei Wege.
- **IndexNow** ist ein ausgehender Request an einen Dritten und braucht deshalb vorher den Eintrag in `docs/drittdienste.md`. Relevant, weil der Bing-Index in ChatGPT-Suchergebnisse einfließt: ein neuer Thread ist damit in Stunden statt Tagen auffindbar.

**Was ausdrücklich nicht gebaut wird** — damit niemand Zeit darin versenkt:

- `llms.txt` und ähnliche Sonderdateien. Google wertet sie nicht aus. Anlegen nur, wenn ein konkreter anderer Dienst sie nachweislich nutzt.
- Inhalte künstlich in „Chunks" zerlegen oder Texte in einer speziellen „KI-Sprache" umschreiben. Nicht erforderlich, im Übermaß ein Spam-Signal.
- Für jede denkbare Suchvariante eine eigene Seite erzeugen — Themenkombinationen, generierte Frage-Varianten. Das fällt unter die Spam-Richtlinie zu massenhaft erzeugten Inhalten.
- `Review` oder `AggregateRating` auf den Widerspruchsbalken. Falscher Typ, Spam-Risiko, und ausgespielt wären es Sterne unter einer Meinungsäußerung.

**Der eine Punkt, an dem klatxt strukturell im Vorteil ist:** Googles Leitlinie für generative Funktionen stellt auf Erstquellen und eigenständige Standpunkte ab statt auf zusammengefasstes Allgemeinwissen. Eine Plattform, die ausschließlich aus Erstpositionen besteht, produziert genau die Art Inhalt, die in KI-Antworten zitiert wird. Der Kaltstart mit echten Gegenpositionen (E7) ist damit auch eine SEO-Maßnahme — und die einzige, die sich nicht kaufen lässt.

**Definition of Done:** Ein Thread mit mindestens einer Antwort ist über seinen Slug erreichbar, steht in der Sitemap, trägt gültiges Forum-Markup und liefert seine Kommentare im ersten HTML aus. Der Rich Results Test läuft ohne Fehler. `tests/Feature/AuffindbarkeitTest.php` ist grün.

---

## Risiken

| Risiko | Auswirkung | Gegenmaßnahme |
|--------|-----------|---------------|
| Rechtstexte werden zum Blocker | Launch verschiebt sich um Wochen | Anwalt schon in Sprint 1 beauftragen, nicht in Sprint 5 |
| Moderationsaufwand unterschätzt | Meldungen bleiben liegen, Haftungsprivileg wackelt | Vor Launch klären, wer moderiert und in welcher Zeit |
| Solo-Entwicklung, kein Review | Sicherheitslücken bleiben unentdeckt | Larastan Level 6, `composer audit` in CI, externer Security-Check vor Launch |
| Feature Creep (Bilder, DMs, Gruppen) | MVP verschiebt sich unbegrenzt | Alles Genannte ist explizit Post-MVP |
| Missbrauch direkt nach Launch | Reputationsschaden, rechtliche Exposition | Registrierung anfangs mit Einladungscodes oder Freischaltung |

## Bewusst nicht im MVP

Bild- und Dateiuploads · Direktnachrichten · personalisierter Feed · Volltextsuche · Benachrichtigungen per E-Mail · Mobile App · Login über Drittanbieter · öffentliche API · KI-Faktencheck der Kommentare

> **Nachtrag (27. August 2026):** Drei Einträge dieser Zeile stimmen nicht mehr.
> **Volltextsuche** gibt es seit Sprint 7, **Benachrichtigungen per E-Mail** seit
> dem 23. August als Themen-Abo (einmal täglich, nach Strittigkeit sortiert, kein
> Newsletter), und die **API** steht seit dem 27. August — nicht als öffentliche,
> sondern als Grundlage für die App. Die **Mobile App** selbst ist weiterhin
> nicht gebaut; sie ist jetzt der nächste Schritt und ein eigenes Projekt.
> Bilduploads, Direktnachrichten, personalisierter Feed und Drittanbieter-Login
> bleiben draußen — die letzten beiden nicht als Rückstand, sondern nach A1
> und A3.

Der KI-Faktencheck, über den du am Anfang gesprochen hast, gehört bewusst nach dem MVP. Automatisiert generierte Gegendarstellungen auf einer Meinungsplattform werfen eigene Fragen auf — Kennzeichnungspflicht, Haftung für die generierte Aussage, und die Frage, ob du damit die Neutralität als Hostingdienst aufgibst. Das ist ein eigenes Projekt mit eigenem Rechtsrahmen, kein Feature in Sprint 4.

> **Entscheidung (9. August 2026):** Der KI-Faktencheck ist nicht mehr „nach dem MVP", sondern **aus dem Projekt genommen**. Er wird nicht gebaut — auch nicht als stiller Hintergrund-Score. Der Absatz darüber bleibt als Begründung stehen, damit die Überlegung nicht verlorengeht: kommt der Gedanke je wieder, ist er ein eigenes Projekt mit eigenem Rechtsrahmen und beginnt mit einer Änderung von A3 der Entwicklerregeln. Verbindlich steht die Entscheidung dort, nicht hier — dieses Dokument ist ein Planungsstand, keine Regel.
