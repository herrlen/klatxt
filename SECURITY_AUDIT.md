# Krypto- & Sicherheits-Audit – klatxt.de

Stand: 06.11.2026 · Basis `origin/main` `e81b349` · Modus: `fix` (Freigabe durch Len Messerschmidt)
Grundlage: OWASP ASVS 4/5, OWASP Cryptographic/Password Storage Cheat Sheets, BSI TR-02102, DSGVO Art. 32.

## Kurzfazit

klatxt ist für ein Projekt dieser Größe auffällig sorgfältig gebaut: Argon2id mit 64 MiB, Rehash beim Login,
gepfefferte IP-Hashes mit 7-Tage-Frist, eigener Session-Handler ohne Klartext-IP, Sanctum-Token nur als SHA-256,
CSP mit Nonce ohne `'unsafe-inline'` für Skripte, `klatxt:selfcheck` nach jedem Deploy. Die Git-Historie ist sauber
(gitleaks: 142 Commits, keine Funde). Es gibt keine K3-Fremdtoken in der Datenbank, deshalb auch kein Bedarf für ein
eigenes Krypto-Modul nach Phase 7.

Die Lücken lagen woanders:

1. **Abhängigkeiten**: `laravel/framework` 12.64.0 hatte eine als kritisch eingestufte Advisory (TokenGuard-Bypass;
   klatxt nutzt den TokenGuard nicht, Sanctum ist nicht betroffen), dazu hohe Advisories in `league/commonmark`
   und `symfony/*`. Die CI meldet das nicht, weil sie seit dem 19.10.2026 nicht mehr startet (GitHub-Abrechnung).
2. **JSON-LD-Ausbruch**: Beitragstitel standen ohne `JSON_HEX_TAG` im `<script type="application/ld+json">` der
   Themenseite. Ein Titel mit `</script>` beendete den Block. Die CSP stoppt Skripte, aber nicht
   `<meta http-equiv="refresh">` (Weiterleitung auf eine Phishing-Seite) oder nachgebautes Markup.
3. **Passwort-Reset**: Über das Web blieben die App-Token gültig, über die App die Web-Sitzungen.
4. **Dumps**: `bin/backup-db.php` legte die Dumps mit der Standard-umask an (für andere Benutzer lesbar),
   unverschlüsselt.

| Phase               | Ampel | Kurz                                                                                                 |
| ------------------- | ----- | ---------------------------------------------------------------------------------------------------- |
| 1 Transport         | 🟢    | HSTS (Plattform), Canonical-Redirect, Cookies httpOnly/SameSite; `secure` jetzt in Prod Standard     |
| 2 Data at Rest      | 🟡    | K3 nur als Hash; wenige K2-Felder verschlüsselt; E-Mails und Dumps im Klartext (Dump-Rechte gefixt)  |
| 3 Passwörter        | 🟢    | Argon2id 64 MiB/t=4, Rehash, Rate-Limits; Reset widerruft jetzt alle Zugänge                         |
| 4 Tokens/Sessions   | 🟢    | Sanctum SHA-256, Ablauf 60 Tage, Session-Regeneration, signierte Links                               |
| 5 Schlüssel/Secrets | 🟢    | gitleaks sauber, `.env` außerhalb Webroot, `APP_PREVIOUS_KEYS` vorhanden; Notfall-Doku offen         |
| 6 Verbotene Muster  | 🟡    | JSON-LD ohne `JSON_HEX_TAG` (gefixt); sonst nur `md5(uniqid())` für eine HTML-ID (unkritisch)        |
| 8 Basis-Checks      | 🔴→🟢 | 1 kritische + mehrere hohe Composer-Advisories (gefixt), 3 hohe npm-Advisories nur im Build (gefixt) |
| 9 DSGVO             | –     | Textbaustein unten                                                                                   |

---

## Phase 0 – Inventar

**Stack:** Laravel 12 (PHP 8.3.31 laut `composer.json` → `platform`), Blade, Livewire 3, Sanctum 4 (API für die
iOS-App), Pest/Larastan/Pint, Vite 7 (Assets lokal gebaut und eingecheckt). Hosting: mittwald Managed Hosting,
Document Root `/public`.

**Datenspeicher:** MySQL (Produktion), SQLite (lokal/CI), Cache/Session `database` oder Redis laut `.env`, Queue
`database`. Dateisystem: Logs (`daily`, 14 Tage), DB-Dumps unter `~/html/backup/` (30 Tage, `deploy.sh`).
Keine Uploads.

**Externe Verbindungen:** Matomo-Tracking-API (selbst gehostet, `MATOMO_TOKEN_AUTH`), IndexNow, Mail über
`sendmail`/msmtp des Hosters, Reachability-Probe. Keine Zahlungsanbieter, kein LLM, keine eingehenden Webhooks.

### Datenklassifizierung

| Tabelle / Objekt                         | Spalten                                          | Klasse | Schutz heute                                                    |
| ---------------------------------------- | ------------------------------------------------ | ------ | --------------------------------------------------------------- |
| `users`                                  | `password`                                       | K3     | Argon2id                                                        |
| `users`                                  | `remember_token`                                 | K3     | Klartext (Laravel-Standard; Cookie zusätzlich mit `APP_KEY` verschlüsselt) |
| `users`                                  | `email`                                          | K2     | Klartext (Login-Suche)                                          |
| `users`                                  | `pseudonym`, `suspension_reason`                 | K2     | Klartext (Pseudonym ist öffentlich)                             |
| `password_reset_tokens`                  | `token`                                          | K3     | Hash (Argon2id über den Laravel-Hasher), 60 Min.                |
| `personal_access_tokens`                 | `token`, `name` (Gerätename)                     | K3/K2  | SHA-256; Gerätename Klartext                                    |
| `sessions`                               | `id`, `payload`, `ip_hash`                       | K3/K2  | Klartext-ID (Cookie mit `APP_KEY` verschlüsselt), IP nur HMAC   |
| `consents`                               | `ip_hash`                                        | K2     | HMAC-SHA256 mit Pepper, 7 Tage                                  |
| `reports`                                | `reporter_email`, `moderator_note`               | K2     | Laravel `encrypted`                                             |
| `reports`                                | `reason`, `decision_reason`                      | K2     | Klartext (Moderation muss lesen)                                |
| `invitations`                            | `code`                                           | K1     | Klartext (Registrierung ist ohnehin offen, siehe F-08)          |
| `invitations`                            | `label`                                          | K2     | Laravel `encrypted`                                             |
| `posts`, `comments`, `votes`, `follows`, `blocks` | Inhalte, Zuordnungen                    | K0/K2  | Klartext (öffentlich bzw. Beziehung zwischen Pseudonymen)       |
| `jobs`                                   | Payload (Matomo: gekürzte IP, UA)                | K2     | Klartext, Minuten                                               |
| `moderation_log`, `deletion_log`         | Aktionen, Zähler                                 | K1     | Klartext, nur anfügen                                           |
| DB-Dumps `~/html/backup/*.sql`           | alles oben                                       | K3/K2  | Klartext; Dateirechte jetzt 0600 (F-04)                         |
| `.env` (Server)                          | `APP_KEY`, `KLATXT_IP_PEPPER`, `DB_PASSWORD`, `MATOMO_TOKEN_AUTH` | K3 | außerhalb Webroot                                  |

**Secrets heute:** nur in der `.env` auf dem Server. Im Repo nur `.env.example` mit leeren Werten. gitleaks über die
ganze Historie (`--log-opts=--all`, 142 Commits): **keine Funde**.

---

## Findings

| ID   | Schwere      | Phase | Datei:Zeile                                                                                       | Problem                                                                                                                                                                                                                                                       | Fix                                                                                                                                                         | Aufwand |
| ---- | ------------ | ----- | ------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| F-01 | **Kritisch** | 8     | `composer.lock` (`laravel/framework` 12.64.0)                                                     | CVE-2026-114509 (TokenGuard-Bypass, kritisch), CVE-2026-114508 (mittel), CVE-2026-102279 (niedrig). klatxt nutzt Sanctum statt TokenGuard, die kritische Lücke ist also wahrscheinlich nicht ausnutzbar – die Einstufung bleibt, bis das Update läuft.          | Auf `laravel/framework` 12.71.0 gehoben (12er-Zweig).                                                                                                         | S       |
| F-02 | **Hoch**     | 8     | `composer.lock` (`league/commonmark` 2.9.0, `symfony/*` 7.4.15, `league/flysystem` 3.35.2)        | commonmark: mehrere DoS- und ein XSS-Advisory (Erweiterungen, die klatxt nicht nutzt – Nutzertext geht nicht durch Markdown, aber Laravel zieht die Bibliothek für `Str::markdown`). symfony: ReDoS in `HeaderUtils::split()` über `Cache-Control` (hoch), Host-/Pfad-Advisories, YAML-DoS, MIME-Header-Injection. | `league/commonmark` ≥ 2.10.2, `symfony/*` ≥ 7.4.23, `league/flysystem` ≥ 3.35.3. Nur diese Pakete aktualisieren.                                            | S       |
| F-03 | **Hoch**     | 6     | `app/Support/Schema.php:208`, `resources/views/components/layouts/app.blade.php:140`              | JSON-LD wird mit `JSON_UNESCAPED_SLASHES` und ohne `JSON_HEX_TAG` roh (`{!! !!}`) in einen Skriptblock geschrieben. Der Graph der Themenseite enthält Beitragstitel. Ein Titel `</script><meta http-equiv="refresh" content="0;url=…">` beendet den Block; die CSP verhindert Skripte, nicht die Weiterleitung oder eingeschleustes Markup (Stored HTML Injection). | `JSON_HEX_TAG \| JSON_HEX_AMP` ergänzen. Test für Titel mit `</script>` (Graph und Themenseite).                                                            | S       |
| F-04 | Mittel       | 2     | `bin/backup-db.php:43,68`, `deploy.sh:98`                                                         | Dumps aller Konten (E-Mail, Passwort-Hashes, Meldungen) entstehen mit der Standard-umask (Datei 0644, Verzeichnis 0755) und unverschlüsselt.                                                                                                                  | `umask(0077)`, Verzeichnis 0700, Datei 0600; `deploy.sh` zieht Altbestände bei jedem Lauf auf 0700/0600 nach. Verschlüsselung mit `age` siehe F-09.          | S       |
| F-05 | Mittel       | 3/4   | `app/Http/Controllers/Auth/PasswordResetController.php:58`, `Api/V1/PasswordController.php:74`    | Ein Reset über das Web widerrief die App-Token nicht; ein Reset über die App beendete die Web-Sitzungen nicht. Wer das Passwort wegen eines fremden Geräts zurücksetzt, ließ diesem Gerät einen Zugang.                                                       | Gemeinsame Action `App\Actions\ResetUserPassword`: neues Passwort, neuer `remember_token`, alle Sanctum-Token und alle DB-Sitzungen des Kontos weg. Test.   | S       |
| F-06 | Mittel       | 8     | `package-lock.json` (`vite` 7.0–7.3.6, `nanoid` < 3.3.18, `source-map-js` ≤ 1.2.1)                | 3 hohe npm-Advisories. Nur Build- und Dev-Server-Werkzeug, auf dem Server ist kein Node; ausnutzbar nur lokal beim Entwickeln (`vite` dev).                                                                                                                  | `npm audit fix` (innerhalb der bestehenden Ranges). Die eingecheckten Assets ändern sich dadurch nicht.                                                     | S       |
| F-07 | Niedrig      | 1     | `config/session.php:172`                                                                          | `secure` hing allein an `SESSION_SECURE_COOKIE`. Fehlt der Wert in der Produktion, geht das Cookie auch über http mit. `klatxt:selfcheck` meldet das zwar, aber erst nach dem Deploy.                                                                       | Standard `true`, wenn `APP_ENV=production`; die Variable überschreibt weiterhin.                                                                            | S       |
| F-08 | Niedrig      | 4     | `app/Models/Invitation.php:62`, Migration `2026_08_06_090000`                                     | Einladungscodes (≈ 165 Bit) liegen im Klartext. Da die Registrierung offen ist und eine Einladung nur das Merkmal „eingeladen“ setzt, bringt ein Code aus einem Dump keinen Vorteil.                                                                         | Bewusst offen lassen. Wird die Registrierung je einladungspflichtig: nur SHA-256 speichern (neue Spalte, Lookup über Hash, Altcodes laufen nach 14 Tagen ab). | S       |
| F-09 | Prüfen       | 2     | `users.email`, Dumps, `docs/backup-restore.md`                                                    | E-Mail-Adressen (K2) und alle Dumps liegen unverschlüsselt. Feldverschlüsselung der E-Mail mit Blind Index wäre möglich, ist aber ein großer Umbau (Login, Reset, Unique-Index, Export) bei geringem Zusatznutzen gegenüber dem Plattform-Backup.          | Dumps per `age -r <public key>` verschlüsseln, privater Schlüssel nur im Passwortmanager (Restore-Doku anpassen). E-Mail-Verschlüsselung: Entscheidung Len.   | M       |
| F-10 | Niedrig      | 8     | `config/security.php:95`                                                                          | Kein `Permissions-Policy`-Header. Die API-Antworten (`/api/*`) tragen keine der Schutz-Header, weil die Middleware nur in der Web-Gruppe läuft.                                                                                                             | `Permissions-Policy` ergänzt. API: JSON ohne Rendering im Browser, `nosniff` wäre nett, aber kein echtes Risiko – offen gelassen.                          | S       |
| F-11 | Niedrig      | 1     | `app/Jobs/SendMatomoPageView.php:60`, `app/Console/Commands/SecuritySelfcheck.php`                | `MATOMO_TOKEN_AUTH` geht im Rumpf jeder Tracking-Anfrage mit; ob `MATOMO_URL` https spricht, prüfte niemand.                                                                                                                                                 | Neuer Befund in `klatxt:selfcheck`: `MATOMO_URL` muss mit `https://` beginnen.                                                                             | S       |
| F-12 | Niedrig      | 3     | `app/Http/Controllers/Api/V1/AuthController.php:56`                                               | Beim API-Login ohne Konto entfällt `Hash::check` – die Antwortzeit verrät, ob es eine Adresse gibt (Argon2id ≈ 50 ms). Die Registrierung verrät das über „E-Mail bereits vergeben“ ohnehin; Rate-Limit 5/min.                                               | Akzeptieren. Optional: gegen einen festen Dummy-Hash prüfen.                                                                                                | S       |
| F-13 | Prüfen       | 1/4   | `bootstrap/app.php` (kein `trustProxies`)                                                         | Alle Rate-Limits und IP-Hashes hängen an `$request->ip()`. Steht bei mittwald ein Proxy davor, der `REMOTE_ADDR` nicht durchreicht, teilen sich alle Besucher ein Limit.                                                                                    | Einmal prüfen, ob `REMOTE_ADDR` auf dem Server die Client-IP ist (z. B. per `klatxt:probe` oder Log). Wenn nicht: `trustProxies` auf die Hoster-Netze.     | S       |
| F-14 | Prüfen       | 5/8   | mStudio, GitHub                                                                                   | Aus dem Repo nicht prüfbar: 2FA für mStudio und GitHub, SSH nur per Key, eigener DB-Benutzer mit minimalen Rechten, Ablage von `APP_KEY`/`KLATXT_IP_PEPPER` im Passwortmanager. Die CI startet seit dem 19.10.2026 nicht (GitHub-Abrechnung) – `composer audit` läuft also nicht mehr. | Im mStudio prüfen; Abrechnung bei GitHub klären, damit Pint/Larastan/Pest/`composer audit` wieder laufen.                                                  | S       |

### Bestätigte Positiva (keine Aktion)

- Argon2id (m=64 MiB, t=4, p=1) mit `rehash_on_login`; Vergleich nur über `Hash::check`/`current_password`.
- Rate-Limits auf Login (5/min/IP), Registrierung (3/h), Mailversand (6/h), Reset (über `throttle:login`) – Web und
  API identisch.
- Reset-Antwort verrät nicht, ob es die Adresse gibt; Reset-Token gehasht, 60 Min., einmalig.
- Session-Regeneration beim Login, `invalidate()` + `regenerateToken()` beim Logout; Sitzungen ohne Klartext-IP und
  ohne User-Agent.
- Sanctum-Token mit Präfix, nur SHA-256 in der DB, Ablauf 60 Tage, Widerruf bei Logout, Reset und Kontolöschung.
- E-Mail-Bestätigung über signierte URLs; Kontolöschung räumt Token und Sitzungen.
- CSP mit Nonce je Anfrage (`Str::random(24)` = CSPRNG), `object-src 'none'`, `frame-ancestors 'none'`,
  keine externen Quellen; keine Inline-Handler (Test).
- IP nur als HMAC-SHA256 mit Pepper, Löschung nach 7 Tagen; Matomo bekommt nur eine gekürzte IP.
- Keine `md5`/`sha1`/`rand`/`mt_rand`/`openssl_*`-ECB/`unserialize` in Sicherheitskontexten. Einziger Fund:
  `md5(uniqid())` für eine HTML-`id` im Suchformular – kein Geheimnis.
- Keine deaktivierte Zertifikatsprüfung; alle ausgehenden Aufrufe über Laravels `Http` (Guzzle, Verify an).
- `bin/backup-db.php` übergibt das DB-Passwort über eine 0600-Optionsdatei statt über die Kommandozeile.

---

## Priorisierte Fix-Reihenfolge

1. **F-01/F-02** Composer-Updates (Quick Win, kritisch/hoch).
2. **F-03** JSON-LD escapen (Quick Win, Stored HTML Injection).
3. **F-05** Reset widerruft alle Zugänge (Quick Win).
4. **F-04** Dump-Rechte (Quick Win), danach **F-09** Dumps mit `age` verschlüsseln (Entscheidung + Schlüssel nötig).
5. **F-06, F-07, F-10, F-11** kleine Härtungen.
6. **F-13, F-14** auf dem Server bzw. im mStudio und bei GitHub prüfen.

---

## TOM-Textbaustein „Technische Maßnahmen Verschlüsselung“ (Art. 32 DSGVO)

> **Transport.** Alle Verbindungen zu klatxt.de laufen ausschließlich über TLS (HTTPS). Der Server setzt HTTP
> Strict Transport Security für ein Jahr einschließlich Subdomains. Sitzungscookies sind auf HTTPS beschränkt
> (`Secure`), für Skripte nicht lesbar (`HttpOnly`) und nicht seitenübergreifend versendbar (`SameSite=Lax`).
> Ausgehende Verbindungen (Reichweitenmessung, Suchmaschinen-Benachrichtigung) nutzen TLS mit Zertifikatsprüfung.
>
> **Speicherung.** Passwörter werden ausschließlich als Argon2id-Hash (64 MiB Speicher, 4 Durchläufe) gespeichert.
> Zugriffstoken der App und Links zum Zurücksetzen des Passworts liegen nur als kryptografischer Hash vor.
> IP-Adressen werden nicht im Klartext gespeichert, sondern als HMAC-SHA256 mit geheimem Schlüssel und nach
> 7 Tagen gelöscht. Kontaktadressen in Meldungen und interne Moderationsnotizen sind mit AES-256 verschlüsselt.
> Datenbanksicherungen sind nur für das Betreiberkonto lesbar und werden nach 30 Tagen gelöscht.
>
> **Schlüsselverwaltung.** Schlüssel liegen ausschließlich in der Serverkonfiguration außerhalb des öffentlich
> erreichbaren Verzeichnisses, nie im Quellcode. Sie sind je Umgebung getrennt und können ausgetauscht werden, ohne
> bestehende verschlüsselte Daten unlesbar zu machen. Die Quellcode-Historie wird auf versehentlich eingecheckte
> Geheimnisse geprüft.

---

## Umsetzung

Branch `security/krypto-audit`, je Finding ein Commit. Geprüft lokal mit PHP 8.3.36 (Docker): Pint sauber,
Larastan ohne Fehler, Pest 609 Tests grün (vorher 606 + 3 neue), Kontrast 78/78, `composer audit` und `npm audit`
ohne Befund. Die GitHub-CI konnte nicht laufen (Abrechnung, siehe F-14).

| Finding | Status                                                                                                     | Commit    |
| ------- | ---------------------------------------------------------------------------------------------------------- | --------- |
| F-01    | gefixt – `laravel/framework` 12.71.0                                                                        | `0af7108` |
| F-02    | gefixt – `league/commonmark` 2.10.7, `league/flysystem` 3.36.0, `symfony/*` 7.4.23 (+ nötige Patch-Releases) | `0af7108` |
| F-03    | gefixt – `JSON_HEX_TAG \| JSON_HEX_AMP`, Tests für Graph und Themenseite                                     | `76ebecd` |
| F-04    | gefixt – umask 0077, 0700/0600, `deploy.sh` zieht Altbestand nach                                            | `05f8cb5` |
| F-05    | gefixt – `App\Actions\ResetUserPassword` für Web und API, Test                                               | `81461d2` |
| F-06    | gefixt – `npm audit fix` (nur Lockfile)                                                                     | `ec55377` |
| F-07    | gefixt – `secure` in Produktion Standard                                                                    | `531a24b` |
| F-08    | offen (bewusst) – Registrierung ist offen, Code bringt keinen Vorteil                                       | –         |
| F-09    | offen – Dump-Verschlüsselung braucht ein `age`-Schlüsselpaar von Len; E-Mail-Verschlüsselung ist Entscheidung | –         |
| F-10    | gefixt (`Permissions-Policy`); Header auf `/api/*` bewusst offen                                            | `e86a910` |
| F-11    | gefixt – Befund in `klatxt:selfcheck`                                                                       | `5bb5f5c` |
| F-12    | offen (akzeptiert)                                                                                          | –         |
| F-13    | offen – auf dem Server prüfen                                                                               | –         |
| F-14    | offen – mStudio/GitHub, nur Len                                                                             | –         |

Keine Datenmigration nötig: es gibt kein verschlüsseltes Altformat, das sich ändert.
