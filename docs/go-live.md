# Deployment und Rückweg

**Stand: 16. August 2026.**

Das Dokument war für den Launch vorgesehen und ist dafür zu spät — klatxt
läuft seit Ende Juli. Was daran nicht gegenstandslos geworden ist, ist der
**Rückweg**: die Frage, was zu tun ist, wenn ein Deployment die Produktion
zerlegt. Die beantwortet man nicht in dem Moment, in dem es passiert.

> Der Ablauf selbst steht in `deploy.sh` und ist dort ausführbar. Dieses
> Dokument erklärt, was der Ablauf tut, in welcher Reihenfolge das wichtig
> ist, und wie man es rückgängig macht.

## Vor dem Deployment

- [ ] `php artisan test` grün
- [ ] `./vendor/bin/pint` sauber, `./vendor/bin/phpstan` ohne Befunde
- [ ] `php artisan klatxt:contrast` ohne Unterschreitung
- [ ] `php artisan klatxt:selfcheck` — lokal melden `APP_DEBUG`, `APP_ENV`
      und `APP_URL` erwartbar Befunde; alles andere muss `ok` sein
- [ ] PR-Checkliste aus E9 der Entwicklerregeln durchgegangen
- [ ] Bei geänderten Migrationen: `down()` vorhanden und einmal gedacht,
      was sie bei echten Daten tut
- [ ] Bei geändertem CSS oder JS: `npm run build`, `public/build` committet
      — auf dem Server ist kein Node

## Was `deploy.sh` tut, und warum in dieser Reihenfolge

1. **Assets bauen und committen.** Muss vor dem Push passieren, sonst zieht
   der Server Quelltext ohne das gebaute Bündel.
2. **Uncommittete Änderungen abweisen.** Ein Deployment aus einem unsauberen
   Arbeitsverzeichnis lässt sich hinterher nicht rekonstruieren.
3. **Server-`.env` prüfen** (`KLATXT_IP_PEPPER`, `APP_KEY`). Lieber hier
   scheitern als bei der ersten Registrierung. Seit Oktober 2026 außerdem
   `APP_URL=https://klatxt.de`: die App leitet jeden anderen Host dorthin um,
   ein falscher Wert leitete `klatxt.de` weg.
4. **Nach GitHub pushen**, dann zieht der Server per `git reset --hard`.
5. **`composer install --no-dev`.**
6. **Datenbank sichern** — vor den Migrationen, nicht danach. Das ist die
   Zeile, an der der Rückweg hängt.
7. **Alte Sicherungen ab 30 Tagen entfernen.** Eine Sicherung ist eine Kopie
   sämtlicher Konten und erbt die Löschfrist des Originals nicht.
8. **Migrieren, `TopicSeeder`, Caches bauen.**
9. **Nachprüfung** — Zeilenzahlen aus der Datenbank, damit ein leerer
   Datenbestand sofort auffällt.
10. **OPcache zurücksetzen.**

## Der Rückweg

**Zuerst feststellen, was kaputt ist.** Code oder Daten? Davon hängt alles
Weitere ab.

### Nur der Code ist kaputt, die Daten sind unversehrt

Der schnellste Weg, und in den meisten Fällen der richtige.

```bash
ssh -i ~/.ssh/mittwald_vouchmi len.messerschmidt@gmail.com@p-dlpp78@ssh.schmalge.project.host
cd /home/p-dlpp78/html/klatxt
git log --oneline -5                 # den letzten guten Stand suchen
git reset --hard <commit>
composer install --no-dev --optimize-autoloader --no-interaction
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
```

Danach OPcache zurücksetzen, sonst liest FPM die alten Dateien weiter:

```bash
php /tmp/cachetool.phar opcache:reset --fcgi=127.0.0.1:9000
```

**Achtung bei Migrationen.** Wurde beim kaputten Deployment migriert, passt
das ältere Schema nicht mehr zum Code. Dann entweder die Migration gezielt
zurückrollen (`php artisan migrate:rollback --step=1`) — nur wenn ihr `down()`
das wirklich kann — oder den Weg unten nehmen.

### Die Daten sind beschädigt

```bash
ls -la /home/p-dlpp78/backup/          # die Sicherung von vor dem Deployment
```

Der Dump entstand in Schritt 6, heißt `klatxt-<zeitstempel>.sql` und trägt
den Zeitpunkt unmittelbar **vor** den Migrationen. Das Einspielen ist in
[`backup-restore.md`](backup-restore.md) beschrieben und dort einmal
tatsächlich durchgeführt worden — deshalb ist es eine Sicherung und keine
Vermutung.

**Reihenfolge:** erst den Code auf den passenden Stand zurücksetzen, dann die
Datenbank einspielen. Umgekehrt migriert der neue Code das alte Schema sofort
wieder nach vorn.

### Wenn personenbezogene Daten betroffen sind

Dann ist es kein Deployment-Problem mehr, sondern womöglich eine
Datenschutzverletzung: weiter mit [`incident-response.md`](incident-response.md).
Die 72-Stunden-Frist nach Art. 33 DSGVO läuft ab Kenntnis.

## Was nach dem Deployment zu prüfen ist

- [ ] `https://klatxt.de` antwortet mit 200
- [ ] Ein Beitrag ist unter seinem Slug erreichbar
- [ ] `https://klatxt.de/sitemap.xml` und `/robots.txt` antworten
- [ ] `php artisan klatxt:selfcheck` auf dem Server ohne harten Befund.
      Offene Punkte (`offen`) sind zulässig — sie nennen die drei Werte
      aus dem nächsten Abschnitt und halten kein Deployment auf
- [ ] `php artisan schedule:list` zeigt alle geplanten Aufträge
- [ ] Die Zeilenzahlen aus der Nachprüfung sehen plausibel aus

## Offen: die Sonde von außen

`klatxt:erreichbarkeit` fragt die Seite alle fünf Minuten über ihren
öffentlichen Namen ab und geht dabei durch DNS, TLS, Webserver und PHP-FPM.
Schlägt sie fehl, steht ein `error` im Log, und der Fehlerbericht trägt ihn
binnen 15 Minuten per Mail hinaus.

**Was sie nicht kann:** steht die Maschine ganz still, läuft auch der
Scheduler nicht — dann prüft niemand mehr, und niemand meldet etwas. Diesen
Fall deckt nur eine Sonde außerhalb ab.

Warum das hier nicht gebaut ist: es braucht ein Konto bei einem Dienst, und
Konten legt der Betreiber an. Zwei gangbare Wege:

- **Ein Uptime-Dienst** (Uptime Robot, Better Stack und Ähnliche). Er ruft
  `https://klatxt.de/up` ab und schickt eine Mail, wenn keine Antwort kommt.
  Datenschutzrechtlich unkritisch und **kein Eintrag in
  `docs/drittdienste.md` nötig**: der Dienst holt eine öffentliche Seite ab
  wie jeder Crawler, verarbeitet keine personenbezogenen Daten für uns und
  wird nicht in die Seite eingebunden. Die CSP bleibt unberührt.
- **Ein geplanter Auftrag bei GitHub Actions.** Technisch möglich, hier aber
  unpassend: das Repository ist privat, Actions-Minuten werden abgerechnet
  und jeder Lauf auf eine volle Minute aufgerundet. Eine Prüfung alle zehn
  Minuten wären rund 4.300 Minuten im Monat gegen ein Freikontingent von
  2.000 — die CI müsste sich den Rest teilen. Stündlich wäre bezahlbar und
  als Uptime-Prüfung zu grob.

**Empfehlung:** der Uptime-Dienst, Prüfintervall eine Minute,
Benachrichtigung an `hello@klatxt.de`.

---

*Operative Checkliste, keine Rechtsberatung.*
