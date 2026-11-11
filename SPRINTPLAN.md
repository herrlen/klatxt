# Klatxt – Sprintplan

Stand: 07.11.2026 · Grundlage: `KONZEPT.md` (Abschnitt 6), die Entwurfsdateien im Ordner und das Konzept für das
**gemeinsame AI-Gateway** (wawisys, emuchat, inhouseticket, wytboard – künftig auch Klatxt).
Sprints dauern je 1 Woche. Ein Sprint gilt erst als fertig, wenn sein Abnahmekriterium (✅) selbst durchgespielt wurde.

---

## 0. Befund der Sichtung

Im Ordner liegen nur Konzept und Konfigurationsentwürfe; Code gibt es noch keinen, ein Git-Repo auch nicht.
Werkzeuge vorhanden: `docker`, `mw`, `git`, `node` 24. In `env.ergaenzungen.txt` stehen nur Platzhalter.

### Entscheidungen (Len, 07.11.2026)

| Thema | Entscheidung |
|---|---|
| Meinungsplattform | wird **abgeschaltet**. klatxt.de wird die Landingpage des KI-Chats, **chat.klatxt.de** der Chat der Nutzer. |
| Gateway | eigenes Repo `~/Code/ai-gateway` (Sprint 0 steht, siehe unten) |
| Hosting | mittwald, in Lens Organisation mit dem Server; AI Hosting ist dort bestellt |
| Bezahlung | **PayPal** zum Start, später ein deutscher Anbieter (Empfehlung in Abschnitt 4) |
| Rahmen | DSGVO und Hosting in Deutschland sind gesetzt |
| Betreiber | **Studio Luy UG (haftungsbeschränkt)**, Angaben wie bei wawisys |

**Meinungsplattform abgeschaltet am 07.11.2026** (`~/Code/klatxt`, Laravel 12; mittwald-Projekt `p-dlpp78`,
App `a-zkvh08`, MySQL `mysql_enwml9`, Redis `redis_azcjxq`):
1. ✅ Backup: Projekt-Backup bei mittwald (90 Tage) und lokal `~/Code/klatxt-backup-20261107`
   (8.797 Dateien wie auf dem Server; MySQL-Dump in MySQL 8.4 eingespielt, alle 24 Tabellen zeilengleich)
2. ✅ Document Root `/public` → `/platzhalter` (statische Seite mit Impressum und Datenschutz, keine Cookies);
   Cronjobs `klatxt scheduler` und `klatxt queue worker` aus. Rückweg: Document Root zurück auf `/public`, Cronjobs an.
3. Nutzer informieren entfällt praktisch: In der DB gibt es genau **ein** Konto.
4. iOS-App: war nie im App Store oder TestFlight (Len) – nichts zu tun. Offen: Datenbank und Redis löschen, wenn
   der Platzhalter eine Weile gelaufen ist (nur nach Lens Zusage).

**Nicht anfassen:** Matomo auf `analytics.klatxt.de` (App `a-j7zvys` im Projekt ursalz) nutzen emuchat,
inhouseticket, luibui, vouchmi, wanalyse, websecureaudit und wytboard. Die Archivierung für alle läuft als
Cronjob `cron-kgkswu` aus dem klatxt-App-Ordner (`bin/matomo-archive.sh`, Token in der klatxt-`.env`).
Der App-Ordner und diese `.env` müssen bleiben, bis das Skript umgezogen ist. Ebenso bleiben das Postfach
`hello@klatxt.de` und die MX-Einträge (agenturserver.de).

### Gemeinsames Gateway statt eigenem Klatxt-Gateway

Das Gateway-Konzept deckt den größten Teil dessen ab, was Klatxt braucht: Routing per `task` aus einer Config-Datei,
gewichtete Tokens (`(prompt+completion) × Faktor` = die Credit-Formel aus `KONZEPT.md`), Budgets pro Tenant,
Warteschlange mit globalem RPM-Limit, Streaming, nur Metadaten im Log. Klatxt wird damit **eine weitere App am
Gateway** (`app = klatxt`, `tenant_id` = LibreChat-Nutzer). Ein eigenes Klatxt-Gateway entfällt; LibreChats eigenes
Guthaben (`balance`) wird abgeschaltet, die Quelle der Wahrheit ist `ai_usage` im Gateway.

Damit fallen mehrere Befunde der ersten Fassung weg (Guthaben-Formel in LibreChat, `autoRefill` addiert,
Modellsperre in LibreChat). Übrig bleiben **Lücken im Gateway-Konzept**, die ein öffentlicher Chat aufreißt:

| # | Lücke | Vorschlag |
|---|---|---|
| G1 | LibreChat spricht nur das OpenAI-Format (`/chat/completions` mit `model`), nicht `{ app, tenant_id, task }`. | Zusätzlicher OpenAI-kompatibler Eingang im Gateway: `app` aus dem App-Token, `tenant_id` aus einem Header, den LibreChat mit der Nutzer-ID füllt, `task` = Feld `model`. LibreChat listet dann nur Task-Namen; Modell-IDs sieht niemand. |
| G2 | Budgets nur pro **Monat** und pro einzelnem Tenant. Klatxt braucht Kontingente pro **Tarif** (Free 15.000/Tag, Plus 2 Mio./Monat, Pro 6 Mio./Monat), ohne Ansparen. | Tenant-Gruppen mit Zeitraum (Tag/Monat) in der Config; der Tarif eines Tenants kommt vom Billing-Dienst. Ansparen fällt von selbst weg, weil gegen den Verbrauch im Zeitraum gezählt wird. |
| G3 | Keine Freigabe von Tasks pro Tenant. Free darf nur „Schnell“. | Erlaubte Tasks je Tenant-Gruppe; gesperrter Task → Antwort mit Upgrade-Hinweis im Chat-Format, damit LibreChat sie anzeigt. |
| G4 | „Klatxt Deutsch“ (`Ministral-3-14B-Instruct-2512`) fehlt im Routing. | Task `german` ergänzen (Faktor 1). |
| G5 | **Ein** globales Limit von 25 RPM und 5 Mio. Tokens/Monat für alle Apps. Ein öffentlicher Free-Chat würde wawisys, emuchat & Co. aushungern. Schon 500 Free-Nutzer liegen im Konzept bei ≈ 52 Mio./Monat. | RPM-Anteil und Monatsbudget pro App (Klatxt gedeckelt); Klatxt öffentlich erst ab mittwald Pro (60 RPM, 75 Mio.) oder eigenem Vertrag. Bei 100 % global laufen nur noch Tasks mit Priorität `high` – Klatxt-Free sollte dann zuerst gesperrt werden, nicht zuletzt. |
| G6 | Response-Cache über Modell+Messages, appübergreifend. | Cache-Schlüssel mit `app`; für Klatxt-Chat aus (persönliche Unterhaltungen, Streaming). |
| G7 | Klatxt braucht für die Anzeige des Restguthabens eine Abfrage. | `GET /v1/usage/:tenant` (Verbrauch und Rest im laufenden Zeitraum). |

Die Lücken G1–G7 sind kleine Erweiterungen des Gateways, kein Umbau. Sie gehören ins Gateway-Repo, nicht in Klatxt.

### Weitere Befunde zu den Entwurfsdateien

| # | Befund | Folge |
|---|---|---|
| B1 | In `librechat.yaml` ist `standard` Default, Free darf es nicht nutzen. | Free-Default „Schnell“. |
| B2 | „Chatverlauf 30 Tage“ für Free kann LibreChat nicht pro Tarif. | Aufräum-Job (Sprint 3). |
| B3 | `Caddyfile`/`docker-compose.override.yml` setzen einen eigenen Server voraus. Beim mittwald-Container-Hosting gibt es TLS und Ingress von mittwald. | Hosting-Entscheidung in Sprint 0; Caddy fällt dann weg. |
| B4 | `baseURL` in `librechat.yaml` zeigt direkt auf mittwald. | Auf das Gateway umstellen; der mittwald-Schlüssel liegt nur im Gateway. |
| B5 | `version: 1.2.1` in `librechat.yaml` ist ungeprüft. | Gegen das gewählte LibreChat-Release prüfen. |
| B6 | Bestätigung durch mittwald, Markenrecherche und Anwalt stehen spät, laufen aber Wochen. | Ab Sprint 0 parallel. |

---

## 1. Kritischer Pfad (parallel zu den Sprints, Len)

| Was | Start | Wird gebraucht bis |
|---|---|---|
| mittwald schriftlich: öffentlicher, kostenpflichtiger Dienst mit AI Hosting erlaubt? Was passiert beim Überschreiten? | Sprint 0 | Sprint 6 |
| Markenrecherche „Klatxt“ (DPMA/EUIPO) – entfällt nicht, nur weil die Meinungsplattform den Namen schon trägt | Sprint 0 | Sprint 1 |
| Anwalt beauftragen (AGB, Datenschutz, Widerruf, Impressum, DSA) | Sprint 1 | Sprint 4 Entwürfe → Sprint 7 frei |
| AV-Verträge mittwald, SMTP-Anbieter, PayPal | Sprint 2 | Sprint 6 |
| PayPal-Geschäftskonto mit Sandbox und Abo-Funktion (Subscriptions) | Sprint 2 | Sprint 7 |

---

## 2. Sprints

Das Gateway wird **zuerst** gebaut, weil alle Apps darauf warten und Klatxt ab Sprint 2 davon abhängt.

### Sprint 0 – Gateway-Kern (nach dem bestehenden Gateway-Konzept) — **erledigt im Mock-Modus, 07.11.**

Stand: `~/Code/ai-gateway`, Commit `00ce6ab`, 50 Tests grün (inkl. Postgres), Docker-Image baut.
Offen: Aufruf je Task mit echtem Schlüssel; die vier Punkte unter „Noch zu prüfen“ im README.

- Eigenes Repo für das Gateway, Mock-Modus (`AI_MOCK=true`), solange kein Schlüssel da ist
- Routing per `task` aus der Config, `ai_usage`, dreistufige Budgets, 80-%-Warnung (Log + Webhook)
- Warteschlange mit Token Bucket und Prioritäten, Retry mit Backoff bei 429/5xx, Timeout 300 s, SSE durchreichen
- Response-Cache, Admin-Seite, keine Inhalte im Log
- Tests: Budget-Logik, Rate Limiter, Mock-Modus, Routing

✅ Gateway läuft im Mock-Modus, alle Tests grün; mit echtem Schlüssel ein Aufruf je Task.

### Sprint 1 – Gateway für Klatxt erweitern, Klatxt-Fundament — **großteils erledigt, 08.11.**

Stand: Gateway `a2e4e64`/`c0cf362` mit G1–G7 (73 Tests grün, inkl. Postgres); Klatxt-Chat lokal lauffähig
(`chat/`, Commit `68260bb`) und von Anfang bis Ende geprüft: Free → „Schnell“, Pro gesperrt mit Hinweis,
Upgrade über `PUT /v1/tenants/:id/tier` schaltet frei, Titel über `classify`.
**Offen:** Ausrollen auf mittwald – braucht Lens Freigabe für ein privates GitHub-Repo `herrlen/ai-gateway`
(Image nach ghcr.io), außerdem die Serverentscheidung für LibreChat.

- Gateway: G1 (OpenAI-kompatibler Eingang), G2 (Tenant-Gruppen mit Tag/Monat), G3 (Tasks je Gruppe),
  G4 (`german`), G5 (Anteil pro App), G6 (Cache je App), G7 (Verbrauchsabfrage) – mit Tests
- Gateway auf Lens mittwald-Server ausrollen (intern erreichbar, Postgres nicht öffentlich)
- Klatxt: Git-Repo, `.env.example`, `README.md`
- chat.klatxt.de mit LibreChat in fester Version auf demselben Server, Registrierung zu, Admin per CLI,
  `baseURL` aufs Gateway, `balance` aus. DNS für `chat.` geht, ohne die Meinungsplattform auf klatxt.de anzufassen.

✅ Testchat mit allen vier Klatxt-Modellen über das Gateway; Free-Konto bekommt bei „Standard“ den Upgrade-Hinweis.

### Sprint 2 – Marke und Modelle — **vorgezogen, lokal erledigt, 08.11.** (Logo vorläufig bis zur Markenrecherche)
- Branding (Logo, Farben, Favicon, Begrüßung), deutsche Oberfläche – final erst nach der Markenrecherche
- Anzeigenamen per `modelSpecs` auf die Tasks, Titel per `classify`, System-Prompt mit KI-Hinweis (AI Act Art. 50)
- 3–5 Vorlagen (Produkttexte Shopify/WooCommerce, SEO-Meta, Social-Posts, E-Mails)

✅ Vorzeigbares Produkt, im Browser und auf dem Handy durchgeklickt.

### Sprint 3 – Konten und Schutz
- SMTP, E-Mail-Verifizierung, Turnstile, Rate-Limits, Kontolöschung durch den Nutzer
- Free-Default „Schnell“ (B1), Aufräum-Job für Free-Chats älter als 30 Tage (B2)
- Tests: Free-Tageslimit im Gateway, Tageswechsel, Verifizierung, Löschung

✅ Ein Free-Konto kommt nicht über 15.000 Credits am Tag und nur an „Schnell“ – automatisiert getestet.

### Sprint 4 – Bezahlung (Mollie) — **im Testmodus gebaut, 09.11.**
- Len, 09.11.2026: **Mollie** (Amsterdam) statt PayPal/Unzer. Anbieterneutral gebaut (`web/src/lib/billing/provider.ts`,
  Adapter `mollie.ts`), ein Wechsel kostet nur den Adapter
- `/tarife`: Plus 7,99 €/Monat bzw. 79 €/Jahr, Pro 19,99 €/Monat bzw. 199 €/Jahr (brutto); Zustimmung zum sofortigen Beginn
  (Widerruf), „zahlungspflichtig bestellen“ → Mollie-Checkout; erste Zahlung legt das Mandat an, danach Mollie-Abo
- Webhook (nur ID, Status wird bei Mollie nachgeschlagen), idempotent und gegen Doppelverarbeitung gesperrt; Rückkehr aus dem
  Checkout verarbeitet sofort; Tarif im Gateway (Anker = Abo-Beginn); stündlicher Abgleich
- Kündigen nach § 312k: „Verträge hier kündigen“ → Bestätigungsseite → „Jetzt kündigen“, Bestätigungsmail, Leistung bis
  Ende des Zeitraums; fehlgeschlagene Folgezahlung oder Rückbuchung → Free
- Rechnungen selbst: fortlaufend `KX-JJJJ-NNNNNN`, Kleinbetragsrechnung (§ 33 UStDV) mit 19 % USt.; bleiben nach
  Kontolöschung erhalten (§ 147 AO), das Abo wird vorher bei Mollie gekündigt
- **Offen:** Mollie-Konto + Testschlüssel (Len), Test mit echtem Mollie-Testmodus; Tarifwechsel Plus↔Pro (heute: erst nach
  Ablauf); Widerrufsbelehrung/AGB/Muster-Widerrufsformular (Anwalt); Kündigungsbutton auch ohne Anmeldung prüfen lassen;
  OSS für EU-Kunden außerhalb Deutschlands (Steuerberater); Live nur mit Lens OK (`BILLING_LIVE=true`)

✅ Im Testmodus gegen einen lokalen Mollie-Nachbau durchgespielt: Abbruch, Buchung monatlich/jährlich, Doppel-Webhook,
Verlängerung, fehlgeschlagene Folgezahlung, Rückbuchung, Kündigung mit Ablauf, Kontolöschung, Rechnungen, Mails.

### Sprint 5 – Landingpage, Recht, Dokumente und Sprache
- Landingpage statisch: Hero, Vorteile, Preistabelle, FAQ, Footer, **Kündigungsbutton** (§ 312k BGB),
  DSA-Kontaktstelle, Hinweis „Du chattest mit einer KI“; Lighthouse ≥ 90
- Rechtstexte als Entwürfe mit Platzhaltern → an den Anwalt; AGB-Zustimmung im Chat
- Dokumente (RAG-API über `embed`, OCR über `ocr`) und Spracheingabe (`transcribe`) – nur Plus/Pro über G3

✅ Landingpage live ohne öffentliche Registrierung; PDF und Sprache mit Plus-Konto, Free bekommt den Upgrade-Hinweis.

### Sprint 5a – Gedächtnis und Dateisuche (Plan: `docs/GEDAECHTNIS-DATEISUCHE.md`, 08.11.)
- G Gedächtnis (Opt-in, manuell + „Merken“, später Vorschläge), sichtbar, löschbar, exportierbar, Schnelltest gegen Einschleusen
- D1 Volltextsuche in Projektdateien (Postgres, deutsch) statt Kürzen bei 60.000 Zeichen
- D2 Bedeutungssuche (Embeddings + pgvector) erst mit AI-Hosting-Schlüssel; ersetzt den Punkt „RAG-API über `embed`“ aus Sprint 5

✅ Neue Chats kennen gespeicherte Fakten nur, wenn die Person das Gedächtnis eingeschaltet hat; große Projekte werden
durchsucht statt gekürzt; Export und Löschung umfassen beides.

### Sprint 6 – Betrieb und geschlossene Beta
- Tägliche Backups (MongoDB, pgvector, Uploads, 14 Tage), **Restore einmal tatsächlich testen** – auch für die Gateway-DB
- Uptime-Monitoring; Verbrauch je Tarif und App über die Admin-Seite des Gateways
- Lasttest gegen das RPM-Limit – mit den anderen Apps gleichzeitig
- Beta mit 20–50 Nutzern; Annahme „3.000 Credits je Nachricht“ messen, Preise ggf. anpassen

✅ Go/No-Go mit echten Zahlen; die anderen Apps merken von der Beta nichts.

### Sprint 7 – Launch
- **Nur nach Zusage von Len:** mittwald Pro-Tarif, PayPal live, öffentliche Registrierung, Abschalten der Meinungsplattform
- Voraussetzungen: mittwald-Bestätigung schriftlich, Rechtstexte freigegeben, AV-Verträge da
- Launch-Kampagne, SEO

✅ Live.

### Sprint 8 – Nach der Öffnung der Registrierung (Plan vom 10.11.2026)
Registrierung ist seit 10.11. offen (Lens Freigabe), nur Free. Reihenfolge nach Aufwand und Abhängigkeit:

| # | Punkt | Wer | Aufwand | Hängt an |
| --- | --- | --- | --- | --- |
| 8.1 ✅ | **Navigation bleibt sichtbar**: Projektseite `/p/[id]` (und Konto, Tarife) mit derselben linken Leiste wie der Chat | Claude | klein | – |
| 8.2 ✅ | **„Klatxt wählt“ nimmt immer „Schnell“** (Len: Variante a) | Claude | klein | Lens Antwort |
| 8.3 ✅ | **Firmendaten im Konto**: „Ich nutze Klatxt für meine Firma“ – Firmenname, Anschrift, USt-ID (Format prüfen); erscheinen auf Rechnungen (§ 14 UStG statt Kleinbetragsrechnung); Preise weiter brutto | Claude | mittel | – |
| 8.4 ✅ Entwurf | **AV-Vertrag (Art. 28 DSGVO)** als Entwurf + Download im Konto für Firmen; Unterauftragnehmer: mittwald (Hosting + KI), Mollie, SMTP-Anbieter | Claude → Anwalt | mittel | 8.3 |
| 8.5 | **Mollie einrichten**: Website-Profil chat.klatxt.de im Konto der Studio Luy UG, Testschlüssel in `deploy/.env` → Testlauf in Produktion; live erst mit Rechtstexten + Lens OK (`BILLING_LIVE=true`) | Len, dann Claude | klein | Testschlüssel; live: 8.7 |
| 8.6 | **Google-Anmeldung**: OAuth-Client in der Google Cloud Console (Typ Webanwendung, Weiterleitung `https://chat.klatxt.de/api/auth/callback/google`), `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET` in `deploy/.env`; Knopf auf Anmelden/Registrieren, Zustimmung zu Bedingungen bleibt Pflicht, Konto-Verknüpfung bei gleicher E-Mail | Len, dann Claude | klein–mittel | Client-Daten; Datenschutz nennt Google |
| 8.7 | **Website klatxt.de**: Landingpage statt „bald verfügbar“ (Sprint 5) **mit Impressum, Datenschutzerklärung, Nutzungsbedingungen**; das Anmeldeformular verlinkt sie bereits. Klären, wo klatxt.de heute ausgeliefert wird (alte klatxt-App – Matomo hängt daran, nicht löschen) | Claude → Anwalt | mittel–groß | Lens Inhalte/Bilder |
| | ↳ 11.11.: gebaut in `deploy/website/` (Startseite mit Tarifen/FAQ, Impressum, Datenschutz- und Nutzungsbedingungen-**Entwurf** mit Widerrufsbelehrung, `.htaccess` mit /impressum, /datenschutz, /agb); lokal mit Apache geprüft. Nicht veröffentlicht – Rechtstexte zum Anwalt, Upload nach Lens OK (ersetzt `deploy/platzhalter/`) | | | |
| 8.8 | ✅ **Neue Tarife** (10.11., Lens Gestaltung): Free 0 € / 100.000 im Monat · Pro 9,90 € / 5 Mio. · Max 19,90 € / 20 Mio. · Business 89,90 € / 100 Mio.; jährlich = 10 Monate. Bezahlte Tarife haben alle Modelle und Dateien; AV-Vertrag nur mit Business. Gateway-Tarife `free/pro/max/business` statt `free/plus/pro` | Claude | mittel | – |
| 8.9 | **Klatxt-Konto in emuchat** (Len, 10.11.): (1) ✅ Verbinden in Klatxt – `/verbinden`, `/api/v1/connect/token`, `/api/v1/chat/completions`, `/api/v1/usage`, „Verbundene Apps“ im Konto (docs/VERBUNDENE-APPS.md); (2) „Mit Klatxt verbinden“ im emuchat-Admin; (3) emuchat-KI von Claude-API auf Klatxt (mittwald) umstellen, Datenschutztext | Claude | groß | AV-Frage (Len), App-Budget |

Außerdem offen: App-Budget im Gateway anheben (1 Mio./Monat, 10 Anfragen/Min. für alle) – mit den neuen Tarifen reicht es nicht einmal für ein Pro-Abo.
Team/B2B mit mehreren Nutzern bleibt im Backlog.
Matomo (10.11.): cookielos in chat.klatxt.de (Website-ID 2, ohne IDs/Titel) und im Platzhalter klatxt.de (`deploy/platzhalter/`, auf dem Server seit 10.11., Sicherung `platzhalter.bak-2026-11-10`).

**Backlog:** Team/B2B · Credit-Pakete · Websuche · Agenten/MCP-Konnektoren (Shopify, WooCommerce, wawisys) · PWA ·
Analytics mit Consent · emuchat von `callClaude()`/eigenem `ai_usage` aufs Gateway umziehen (ADR 003)

---

## 3. Offene Punkte für Len

1. **AI-Hosting-Schlüssel** (morgen) aus dem mStudio (Organisation → AI Hosting) in `~/Code/ai-gateway/.env`
   als `MITTWALD_AI_API_KEY`, `AI_MOCK=false` – dann prüfe ich Modelle, usage beim Streaming, Whisper, OCR.
2. **Server-Kapazität (prüfe ich am 08.11.):** Der Space-Server `s-r0ud3w` hat 2 geteilte CPUs und 8 GB für alle 11 Projekte.
   LibreChat mit MongoDB, Meilisearch, pgvector und RAG-API braucht selbst 3–4 GB. Vor Sprint 1 die Auslastung
   prüfen, ggf. größerer Server (kostet extra – nur mit Lens Zusage).

mittwald-Zugriff: mit dem Token aus `wawisys/deploy/.env` (Len, 07.11.) und SSH-Schlüssel `~/.ssh/mittwald_2026-11_ed25519`.

## 4. Zahlungsanbieter: Empfehlung

**Entschieden (Len, 09.11.2026): Mollie** (Amsterdam). Die Übersicht unten war die Entscheidungsgrundlage.

PayPal (PayPal Europe sitzt in Luxemburg, also EU) reicht für den Start. Für später:

| Anbieter | Sitz | Art | Passt, wenn … |
|---|---|---|---|
| **Unzer** | Heidelberg | Zahlungsdienstleister: Karte, SEPA-Lastschrift, PayPal, Apple Pay, wiederkehrende Zahlungen | Klatxt Abos, Rechnungen und Kündigung selbst steuert (wie im Billing-Dienst geplant). **Meine Empfehlung.** |
| **Digistore24** | Hildesheim | Merchant of Record: verkauft im eigenen Namen, übernimmt USt./OSS, Rechnungen, Mahnungen | möglichst wenig Buchhaltung und Recht bei Len liegen soll. Dafür höhere Gebühren und deren Checkout statt Klatxt-Optik. |
| Payone | Frankfurt | Zahlungsdienstleister (Sparkassen-Umfeld) | eher für größere Volumen; Einrichtung schwerfälliger |

Mollie (Amsterdam) wäre EU, aber nicht deutsch. Gebühren und Abo-Funktionen vor der Entscheidung aktuell vergleichen.
