# Incident-Response-Plan

**Verletzung des Schutzes personenbezogener Daten — Art. 33 und 34 DSGVO.**
Stand: 11. August 2026.

Die 72-Stunden-Frist gewinnt man nicht im Ernstfall, sondern jetzt. Dieses
Dokument existiert, damit im Fall der Fälle niemand erst herausfinden muss,
wer zuständig ist, wohin gemeldet wird und welche Spuren es überhaupt gibt.

> Operativer Rahmen, keine Rechtsberatung. Ob eine Meldung im Einzelfall
> erforderlich ist, ist eine juristische Bewertung.

## Wer

**Verantwortlicher:** Len Messerschmidt e.K., Inhaber Len Messerschmidt, Norderreihe 21, 22767 Hamburg (Amtsgericht Hamburg, HRA 131627).

**Meldet und entscheidet:** der Betreiber selbst. Ein Einzelunternehmen hat
keine zweite Instanz, an die etwas eskaliert werden könnte.

**Erreichbar:** `hello@klatxt.de`, ohne Einschränkung auf Geschäftszeiten.

**Vertretung: keine.** Das ist keine Nachlässigkeit, sondern die Folge der
Rechtsform, und es steht hier, damit es niemand für geregelt hält. Fällt der
Betreiber aus, läuft die Frist trotzdem.

## Wohin gemeldet wird

Zuständig ist die Behörde am Sitz des Verantwortlichen, also Hamburg.

**Der Hamburgische Beauftragte für Datenschutz und Informationsfreiheit**
Ludwig-Erhard-Str. 22, 20459 Hamburg
Telefon (040) 428 54 - 4040
`mailbox@datenschutz.hamburg.de`
Meldeformular über `datenschutz-hamburg.de`

Das Formular quittiert den Eingang mit einer PDF-Zusammenfassung samt
Zeitstempel. **Diese Quittung aufbewahren** — sie ist der Nachweis, dass die
Frist gewahrt wurde.

Angaben zuletzt geprüft am 11. August 2026. Vor einer Meldung kurz gegen die
Website abgleichen; Behördenkontakte ändern sich.

## Wie überhaupt Kenntnis entsteht

Die Frist läuft ab **Kenntnis**, nicht ab dem Vorfall. Deshalb steht dieser
Abschnitt vor der Checkliste — und er ist die schwächste Stelle des ganzen
Plans.

| Quelle | Was sie meldet | Grenze |
|---|---|---|
| **Fehlerbericht per Mail** (`klatxt:fehlerbericht`) | alle Einträge ab Stufe `error`, alle 15 Minuten zusammengefasst an den Betreiber | meldet nur, was die Anwendung selbst als Fehler bemerkt |
| Cronjob-Alarm bei mittwald | schlägt ab dem **ersten** fehlgeschlagenen Lauf an (`failedExecutionAlertThreshold: 1`) | trifft nur Scheduler, Queue und Matomo-Archivierung |
| Hinweis per E-Mail an `hello@klatxt.de` | alles, was Dritten auffällt | setzt voraus, dass jemand schreibt und jemand liest |
| `storage/logs/laravel-*.log` | Fehler der Anwendung ab Stufe `warning` | niemand sieht hinein, solange niemand hineinsieht |

**Seit dem 16. August 2026 gibt es einen Fehlerbericht.** Er löst die
Einschränkung der letzten Zeile auf: was ab Stufe `error` ins Log geht, kommt
seitdem von selbst per Mail, statt dort auf einen Blick zu warten. Damit ist
die erste Zeile der Tabelle die praktisch wichtigste geworden.

Zwei Grenzen bleiben, und sie gehören hierher statt in eine Erfolgsmeldung:

- **Der Bericht meldet nur, was die Anwendung als Fehler bemerkt.** Ein
  Datenabfluss über gültige Zugangsdaten erzeugt keine Exception und steht
  deshalb in keinem Bericht. Für diesen Fall bleibt es bei den Zeilen zwei
  und drei der Tabelle.
- **Es gibt weiterhin kein Uptime-Monitoring.** Steht die Anwendung ganz still,
  schreibt sie auch nichts ins Log. Der Cronjob-Alarm bei mittwald deckt den
  Fall teilweise ab, weil der Scheduler dann ebenfalls scheitert. Der Punkt
  steht in Sprint 6 als P2 und ist offen.

Das ist die ehrliche Lage. Sie zu kennen ist mehr wert, als sie im Plan
schönzuschreiben.

## Die ersten Schritte

**1. Festhalten, wann es aufgefallen ist.** Datum und Uhrzeit notieren, bevor
irgendetwas anderes passiert. Ab diesem Zeitpunkt läuft die Frist, und später
lässt er sich nicht mehr rekonstruieren.

**2. Eindämmen, ohne Spuren zu vernichten.** Zugang schließen, Passwörter
wechseln, betroffene Konten sperren — aber **keine Logs löschen und keine
Datenbank neu aufsetzen**, bevor gesichert ist, was noch da ist. Der Reflex,
schnell aufzuräumen, kostet die Beweise.

**3. Sofort sichern.** `php bin/backup-db.php ../backup/vorfall-<datum>.sql`
und die betroffenen Logdateien beiseitelegen. Der Ablauf und seine Grenzen
stehen in [`backup-restore.md`](backup-restore.md).

**4. Umfang bestimmen.** Welche Daten, wie viele Personen, welcher Zeitraum.
Die Übersicht der verarbeiteten Daten steht in
[`dsfa-schwellwertanalyse.md`](dsfa-schwellwertanalyse.md).

**5. Bewerten, ob zu melden ist.** Meldepflicht besteht, außer die Verletzung
führt **voraussichtlich nicht** zu einem Risiko für Rechte und Freiheiten.
Im Zweifel melden: eine Meldung zu viel ist folgenlos, eine zu wenig nicht.

**6. Melden, innerhalb von 72 Stunden.** Unvollständig und fristgerecht ist
besser als vollständig und zu spät — Art. 33 Abs. 4 erlaubt ausdrücklich,
Informationen nachzureichen.

**7. Betroffene benachrichtigen, wenn ein hohes Risiko besteht** (Art. 34).
Unverzüglich, in klarer und einfacher Sprache, mit denselben Angaben wie
gegenüber der Behörde. Adressen liegen vor; der Weg ist eine E-Mail an die
betroffenen Konten.

**8. Dokumentieren — auch wenn nicht gemeldet wird.** Art. 33 Abs. 5 verlangt
die Dokumentation **jeder** Verletzung, samt der Begründung, warum nicht
gemeldet wurde. Diese Begründung ist der Nachweis; ohne sie sieht ein
Unterlassen aus wie ein Versäumnis.

## Was in die Meldung gehört

Nach Art. 33 Abs. 3, in dieser Reihenfolge:

1. Art der Verletzung, soweit möglich mit Kategorien und ungefährer Zahl der
   betroffenen Personen und Datensätze.
2. Name und Kontaktdaten der Anlaufstelle: `hello@klatxt.de`.
3. Wahrscheinliche Folgen.
4. Ergriffene oder vorgeschlagene Maßnahmen, einschließlich Maßnahmen zur
   Abmilderung.

## Was sich im Nachhinein auswerten lässt

Wer nicht weiß, welche Spuren es gibt, sucht im Ernstfall an der falschen
Stelle. Stand 11. August 2026:

| Quelle | Inhalt | Reicht zurück |
|---|---|---|
| `/var/log/http/access.log` (+ `.gz`) | Zugriffe mit **gekürzter IP** (letztes Oktett auf 0), Zeit, Anfrage | tägliche Rotation, Archive ab 2. August 2026 |
| `/var/log/http/error.log` | Fehler des Webservers | dito |
| `storage/logs/laravel-*.log` | Anwendungsfehler ab `warning` | tägliche Rotation, 14 Tage |
| `/var/log/sshd.log` | Anmeldungen am Server | tägliche Rotation |
| `moderation_audit_log`, `deletion_log` | Moderationsentscheidungen, Kontolöschungen | dauerhaft |
| Datenbanksicherungen | vollständiger Stand | 30 Tage, siehe `backup-restore.md` |

Wie lange mittwald die Webserver-Logs vorhält, lässt sich aus dem Bestand noch
nicht ablesen: das Projekt ist jünger als jede plausible Aufbewahrungsfrist,
es ist also noch nichts herausgefallen. Vor dem nächsten Durchgang klären.

**Nirgends steht eine vollständige IP-Adresse.** Die Anwendung hasht mit einem
geheimen Pepper, bevor etwas in die Datenbank gelangt, und mittwald kürzt im
Zugriffslog das letzte Oktett bereits beim Schreiben — geprüft am
11. August 2026 über den vollen Bestand: 698 Zeilen im laufenden Log und
5.889 im ältesten Archiv, ausnahmslos auf `.0` endend, kein einziger
IPv6-Eintrag.

Für den Datenschutz ist das die gute Nachricht. **Für eine Untersuchung ist es
eine harte Grenze**, und sie gehört hierher, damit im Ernstfall niemand Zeit
darauf verwendet: Aus dem Zugriffslog lässt sich ein einzelner Besucher nicht
bestimmen. Ein `/24`-Netz umfasst bis zu 256 Adressen. Wer wirklich wissen
muss, ob zwei Anfragen von derselben Herkunft kamen, kann das nur über die
IP-Hashes der Anwendung — und die stehen ausschließlich in der
Sitzungstabelle und am Einwilligungsnachweis, letztere nur sieben Tage lang.

## Bekannte Lücken

Damit sie nicht in Vergessenheit geraten, sondern abgearbeitet werden:

- **Kein Uptime- und kein Error-Monitoring.** Kenntnis hängt daran, dass
  jemand hinsieht. Sprint 6, P1 und P2.
- **Keine Vertretung** des Betreibers.
- **Kein Point-in-Time-Recovery**, keine Binlogs.
- **Ein Anbieter für alles** — Anwendung, Datenbank, Sicherung, Mail.
- **Die Plattformsicherung ist ungetestet.** Nur der Dump-Weg ist geprobt.

## Wiederholung

Einmal jährlich durchlesen und die Angaben der Aufsichtsbehörde nachprüfen.
Nächster Termin: **August 2027**. Nach jedem echten Vorfall zusätzlich, mit
der Frage, was der Plan hätte enthalten müssen, damit es schneller gegangen
wäre.
