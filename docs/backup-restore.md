# Wiederherstellung der Datenbank

Sprint 6 verlangt als P0, die Wiederherstellung zu **testen**, nicht sie zu
konfigurieren. Der Grund steht in einem Satz: eine Sicherung, die nie
zurückgespielt wurde, ist keine Sicherung, sondern eine Datei. Dieses Dokument
hält fest, was es an Sicherungen gibt, wie der Test läuft, was er ergeben hat
und was er ausdrücklich **nicht** beweist.

Das Setup lässt keine Probe auf halber Strecke zu: es gibt kein Staging, der
Anwendungsbenutzer darf keine zweite Datenbank anlegen, und DDL ist in MySQL
nicht transaktional. Die Sicherung ist damit der einzige Rückweg, den eine
misslungene Migration offenlässt.

## Was es an Sicherungen gibt

Zwei Wege mit verschiedenen Zwecken. Sie ersetzen einander nicht.

| | Plattformsicherung mittwald | Dump vor der Migration |
|---|---|---|
| Auslöser | Zeitplan `9 2 * * *`, täglich gegen 02:09 | jeder Lauf von `deploy.sh` |
| Umfang | ganzes Projekt | nur die Datenbank |
| Ablage | mStudio, außerhalb des Dateisystems | `/home/p-dlpp78/html/backup/klatxt-<stempel>.sql` |
| Aufbewahrung | 30 Tage, `expiresAt` je Sicherung | unbegrenzt, siehe Befund 2 |
| Erzeugt von | Plattform | `bin/backup-db.php` über `mysqldump --single-transaction` |

**Wiederherstellungspunkt (RPO):** höchstens 24 Stunden über die
Plattformsicherung, dazu ein Stand unmittelbar vor jedem Schemaeingriff. Ohne
Deployment entsteht kein Dump — der Zeitplan hängt an der Plattform, nicht am
Repo.

## Der Test

**Durchgeführt am 9. August 2026.** Geprüft wurde der Dump-Weg. Die
Plattformsicherung von mittwald hat einen eigenen Mechanismus und ist damit
**nicht** mitgetestet (siehe Grenzen).

Der Test läuft vollständig auf dem Server. Das ist keine Bequemlichkeit: der
Dump enthält 60 Konten mit Adressen und Passwort-Hashes. Ihn auf einen
Arbeitsrechner zu ziehen wäre ein Verarbeitungsort, den weder VVT noch TOM
nennen.

1. Temporäre Datenbank im Projekt anlegen — gleiche MySQL-Version wie die
   Produktion (8.4), Passwort **beim Anlegen** mitgeben (Befund 3).
2. Zugangsdaten in eine Optionsdatei mit Modus 0600 schreiben, nie auf die
   Kommandozeile. Den Wert in Anführungszeichen setzen (Befund 1).
3. `mysql --defaults-extra-file=<datei> <zieldb> < <dump>`.
4. Zeilenzahlen je Tabelle gegen die Produktion halten.
5. `CHECKSUM TABLE` je Tabelle in beiden Datenbanken vergleichen. Das prüft den
   Inhalt, ohne eine einzige Personenangabe auszugeben — Zeilenzahlen allein
   würden eine vertauschte Spalte nicht bemerken.
6. Eine zweite Laravel-Verbindung zur Kopie zur Laufzeit setzen und lesen. Die
   zwischengespeicherte Konfiguration bleibt dabei unangetastet; ein
   `DB_DATABASE=… php artisan …` würde sie **nicht** überschreiben, weil
   `config:cache` `env()` ausschaltet — der Befehl liefe still gegen die
   Produktion.
7. Temporäre Datenbank löschen und die Löschung durch Auflisten bestätigen.

## Ergebnis vom 9. August 2026

Grundlage: `klatxt-20260809-172949.sql`, 85.020 Bytes, erzeugt vor dem
Deployment um 17:29:53, endet mit `-- Dump completed`.

- Import fehlerfrei, Rückgabewert 0, **204 ms**. Ziel vorher leer, danach 20
  Tabellen und 17 Fremdschlüssel.
- **Zeilenzahlen identisch** in allen 20 Tabellen: 60 Konten, 410 Stimmen,
  13 Kommentare, 5 Beiträge, 18 Themen, 28 Migrationen, 3 Zustimmungen,
  2 Einträge im Moderationsprotokoll, 2 im Löschprotokoll, 1 Meldung, 1 Folge.
- **Prüfsummen identisch in 19 von 20 Tabellen.** Die eine Abweichung ist
  `jobs` und ist der Beweis dafür, dass der Test echt war: die Kopie hält den
  Warteschlangenstand von 17:29 (Aufträge 21362 und 21363), die Produktion war
  zum Vergleichszeitpunkt bei Auftrag 21771. Eine Warteschlange steht nicht
  still, während man sie sichert.
- Laravel verbindet sich gegen die Kopie, liest die letzte Migration
  (`2026_08_09_180000_beitraege_lassen_sich_zurueckziehen`, Stapel 14) und
  liefert Beiträge mit Slug und Zählständen zurück.
- Temporäre Datenbank gelöscht, Projekt enthält wieder genau eine Datenbank.

**Bewertung:** Der Dump-Weg trägt. Aus dieser Datei entsteht in unter einer
Sekunde ein vollständiger, von der Anwendung lesbarer Stand.

## Was der Test nicht beweist

- **Die Plattformsicherung ist ungetestet.** Sie ist der einzige Weg zurück,
  wenn das Dateisystem oder die Datenbank als Ganzes verlorengeht. Eigener
  Test, eigener Termin.
- **Kein Point-in-Time-Recovery.** Es gibt keinen Zugriff auf Binlogs. Was
  zwischen der letzten Sicherung und dem Zwischenfall passiert ist, ist weg.
- **Das Umschalten der laufenden Anwendung wurde nicht geprobt.** Getestet ist,
  dass die Daten zurückkommen — nicht, wie lange es dauert, klatxt auf einen
  wiederhergestellten Stand zu zeigen, und wer das im Ernstfall tut. Das gehört
  in den Incident-Response-Plan, der noch fehlt.
- **Kein zweiter Aufbewahrungsort.** Beide Wege liegen bei einem Anbieter. Ein
  Fehler auf dessen Seite trifft Sicherung und Produktion zugleich.

## Befunde

**1. Ein `#` im Datenbankpasswort bricht die Optionsdatei.** In einer
MySQL-Optionsdatei beginnt `#` einen Kommentar; `password=abc#def` kommt als
`abc` an. `bin/backup-db.php` schreibt den Wert unquoted. Das derzeitige
Produktionspasswort enthält ein `$` und ist unkritisch — ein `#` bei der
nächsten Rotation wäre es nicht. Der Fehler wäre laut, aber irreführend:
`Access denied`, obwohl das Passwort stimmt. Ein Anführungszeichen um `%s`
räumt das aus. **Offen.**

**2. Die Dumps häufen sich unbegrenzt an.** Am 9. August 2026 lagen 40 Dateien
mit zusammen 2,9 MB in `html/backup/`, die älteste vom 1. August — eine pro
Deployment, ohne Rotation. Platz ist kein Problem (373 MB von 50 GB). Die
Löschfrist ist eines: jede Spalte mit Personenbezug trägt laut A10 eine Frist,
und jede dieser Dateien enthält sämtliche Konten. Die Kopie erbt die Frist
nicht, die das Original hat. **Offen** — sinnvoll wäre, im Deploy-Skript alles
zu löschen, was älter als 30 Tage ist, passend zur Aufbewahrung der
Plattformsicherung.

Geprüft und unkritisch: `html/backup/` liegt außerhalb des Document Root. Ein
Abruf von `https://klatxt.de/backup/<datei>.sql` beantwortet Laravel mit 404.

**3. Die mittwald-API meldet Erfolge, die keine sind.** Beim Anlegen einer
Datenbank kam ein `404 No MySQLDatabase found with id …`, obwohl sie angelegt
war — das erzeugte Passwort ging mit der Fehlermeldung verloren. Der
anschließende Aufruf zum Setzen eines neuen Passworts meldete
`passwordChanged: true`, ohne es zu ändern; erkennbar daran, dass
`passwordUpdatedAt` auf der Anlagezeit stehen blieb. Nach jedem schreibenden
Aufruf den Zustand auflisten, nicht der Antwort glauben. Das Passwort deshalb
**beim Anlegen** mitgeben.

**4. Für den Test ist eine temporäre Datenbank nötig.** Der Anwendungsbenutzer
hat `GRANT ALL` nur auf seine eine Datenbank und kein `CREATE DATABASE`. Die
temporäre Datenbank wird über die API angelegt und nach dem Test wieder
gelöscht — sie kostet für die Dauer des Tests einen Datenbankplatz.

## Wiederholung

Quartalsweise, und zusätzlich vor jeder Migration, die Daten umträgt. Nächster
Termin: **November 2026**. Ergebnis jeweils hier eintragen, mit Datum — ein
Protokoll ohne Verlaufsspur ist eine Behauptung.
