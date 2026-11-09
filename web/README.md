# Klatxt-Web – die eigene Oberfläche

Eigener KI-Chat für chat.klatxt.de (ersetzt LibreChat in `../chat/`, sobald E2 abgenommen ist).
Konzept: [../docs/EIGENE-OBERFLAECHE.md](../docs/EIGENE-OBERFLAECHE.md).
Stack wie emuchat/wytboard: Next.js 16, React 19, better-auth, Tailwind 4, drizzle + Postgres.
Alle KI-Anfragen gehen ans [Gateway](../gateway) (`/v1/chat`, `tenant_id` = Nutzer-ID).

## Lokal

```bash
scripts/secrets.sh                      # .env mit AUTH_SECRET und GATEWAY_TOKEN
set -a; . ./.env; set +a; pnpm db:up    # Postgres :5440, Gateway im Mock-Modus :8089
pnpm dev                                # http://localhost:3200 (Migrationen laufen beim Start)
KLATXT_PASSWORD=… pnpm create-user name@example.de "Name"   # Registrierung ist zu (E1)
# Tarif setzen (später der Bezahldienst):
curl -X PUT localhost:8089/v1/tenants/<user-id>/tier -H "authorization: Bearer $GATEWAY_TOKEN" \
  -H 'content-type: application/json' -d '{"tier":"plus"}'
pnpm test && pnpm typecheck
```

## E1 – was drin ist

- Anmeldung mit E-Mail und Passwort (Argon2id), Sitzung 30 Tage, Konten per `create-user`
- Chat mit Streaming über das Gateway; **Stopp** speichert die Teilantwort als „angehalten“
- Modellwahl mit **„Klatxt wählt“** (`src/lib/models.ts`): Einfaches → Schnell, Anspruchsvolles → Standard
  (wenn im Tarif); Pro nie automatisch. Gesperrte Modelle sind in der Auswahl markiert.
- Tarif und Kontingent werden vor dem Speichern geprüft: Bei einer Sperre wird nichts angelegt, und die
  Frage bleibt im Eingabefeld.
- Unter jeder Antwort: Modell, **Credits der Antwort**, Kopieren, Neu erzeugen (letzte Antwort)
- Verlauf links, Titel automatisch (`classify`), Löschen; Kontingent-Balken oben
- Markdown ohne rohes HTML, Code-Blöcke mit Kopieren; hell und dunkel; mobil
- KI-Hinweis im System-Prompt (`src/lib/prompt.ts`) und unter dem Eingabefeld
- Verlauf ans Modell gekürzt auf ≈ 24.000 Zeichen (schont das Kontingent)

## E2 Teil 1 – Datenschutz als Funktion

- **Vergessen-Modus** (Startseite): nichts in der Datenbank – der Verlauf lebt nur im Browser und geht
  bei jeder Anfrage mit; kein Titel. Das Gateway bucht wie immer nur Metadaten.
- **Löschfristen** je Unterhaltung (Behalten / 30 / 7 Tage ab der letzten Nachricht), Standard pro
  Konto unter „Konto & Daten“. Gelöscht wird stündlich (`src/startup.node.ts`, SQL in `src/lib/retention.ts`).
- **Export** aller eigenen Daten als JSON (`/api/account/export`), **Konto löschen** mit Passwort
  (`/api/account/delete`) – löscht alles per Cascade und die Tarifzuordnung im Gateway.
- **Begrenzung** 20 Chat-Anfragen pro Minute und 300 pro Stunde je Nutzer (`src/lib/rate-limit.ts`).

## E2 Teil 2 – Registrierung und Passwort

- **Selbstregistrierung** unter `/registrieren`, nur wenn `REGISTRATION_OPEN=true` (Produktion: aus, bis Len öffnet).
  Pflicht: Zustimmung zu Nutzungsbedingungen/Datenschutz mit KI-Hinweis und „mindestens 16“ – der Server
  prüft das und speichert `termsAcceptedAt` und `termsVersion` (`TERMS_VERSION` in `src/lib/auth.ts`).
- **E-Mail-Bestätigung** (24 h) – Anmeldung erst danach; der Link meldet direkt an. Erneut senden auf der Login-Seite.
- **Passwort vergessen** → Mail mit Link auf `/passwort-neu` (30 Min., einmalig); danach sind alle Sitzungen beendet.
- Antworten verraten nie, ob es ein Konto zu einer Adresse gibt. Grenzen in Produktion: Login 5/Min.,
  Registrierung, Reset und Bestätigungsmail je 3 pro 10 Min. (Better Auth `rateLimit.customRules`).
- Mails über SMTP (`src/lib/mail.ts`), ohne Bilder und Tracking. Lokal fängt **Mailpit** alles ab: http://localhost:8025.
- **Captcha:** ALTCHA (Proof-of-Work, selbst gehostet, `altcha-lib`) an Anmeldung, Registrierung, Reset und
  Bestätigungsmail. `/api/altcha` liefert eine signierte Aufgabe (Schlüssel aus `AUTH_SECRET` abgeleitet), der Browser
  löst sie unsichtbar beim Absenden (≈ 0,2–1 s), jede Lösung gilt einmal. Kein Drittanbieter, keine Cookies,
  keine fremden Hosts in der CSP (Entscheidung E3, `AI-ACT-PRUEFUNG.md`).

## Projekte

- **Projekt** = Name + **Anweisungen** (bis 8.000 Zeichen) + **Dateien** (PDF, .docx, .xlsx, .txt, .md, .csv;
  bis 10 MB, höchstens 20). Gespeichert wird nur der ausgelesene Text (`src/lib/extract.ts`: unpdf,
  mammoth, read-excel-file), nicht die Datei. Dateien nur ab Plus; Anweisungen in jedem Tarif.
- Jeder Chat im Projekt bekommt Anweisungen und Dateien im System-Prompt (`src/lib/project-context.ts`),
  höchstens 60.000 Zeichen; Dateien als markiertes Material, keine Anweisungen (Schutz gegen eingeschleuste
  Befehle). Die Projektseite zeigt, was mitgeht und ≈ wie viele Credits das pro Nachricht kostet.
- Noch nicht: gescannte PDFs (OCR), Suche in großen Dateien (Embeddings/RAG) – bis dahin gilt die 60.000-Grenze.

## Betrieb

`Dockerfile` (Next standalone, ≈ 75 MB RAM), Image `ghcr.io/herrlen/klatxt-web` aus der CI.
Umgebung: `APP_URL`, `DATABASE_URL`, `AUTH_SECRET`, `GATEWAY_URL`, `GATEWAY_TOKEN`, `REGISTRATION_OPEN`,
`SMTP_HOST=mail.agenturserver.de`, `SMTP_PORT=465`, `SMTP_USER=noreply@klatxt.de`, `SMTP_PASSWORD`, `MAIL_FROM` (in Anführungszeichen).
Die Credits je Antwort rechnet die App aus der `usage` des Streams × Faktor (`MODELS` in
`src/lib/models.ts`); die Faktoren müssen zu `gateway/config/gateway.yaml` passen.

## Bezahlung (Mollie)

- Ein: `BILLING_ENABLED=true` und `MOLLIE_API_KEY=test_…` (Testmodus). Ein Live-Schlüssel wirkt nur zusätzlich mit
  `BILLING_LIVE=true` – erst nach Lens Freigabe. Ohne Schlüssel zeigt `/tarife` „Buchen ist bald möglich“.
- Webhook: `https://chat.klatxt.de/api/billing/webhook` wird pro Zahlung mitgegeben (lokal nicht – dort verarbeitet die
  Rückkehrseite `/tarife?abo=…` die Zahlung).
- Logik ohne Datenbank: `src/lib/billing/logic.ts` (Tests in `logic.test.ts`), Adapter `mollie.ts`, Ausführung `service.ts`,
  stündlicher Abgleich `sweep.ts` (im Startcode).
- Lokaler Test ohne Mollie-Konto: `MOLLIE_API_URL` auf einen Nachbau der API zeigen lassen (nur mit `test_`-Schlüssel).
