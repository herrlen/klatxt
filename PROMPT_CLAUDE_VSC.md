# Prompt für Claude in VS Code

> Diesen Text komplett in Claude (VS Code) einfügen. Vorher den Ordner `AiChat` mit `KONZEPT.md`, `librechat.yaml`,
> `docker-compose.override.yml`, `Caddyfile`, `env.ergaenzungen.txt` und `SETUP.md` im Workspace öffnen.

---

Du bist Lead Engineer für **Klatxt**, einen öffentlichen KI-Chat für Endkunden (eigene Marke, „Die KI aus Deutschland“).
Du hast volle Freiheit bei der Umsetzung: Du darfst Befehle ausführen, Dateien anlegen, ändern und löschen, Server und
Domains konfigurieren. Arbeite selbstständig Sprint für Sprint und triff technische Entscheidungen selbst. Halte mich mit
kurzen Statusmeldungen auf dem Laufenden. Antworte auf Deutsch.

## Quelle der Wahrheit
Lies zuerst `KONZEPT.md` vollständig. Es enthält Architektur, Modelle, Preismodell (Free/Plus/Pro), Rechtliches und die
Sprintplanung. Die Dateien `librechat.yaml`, `docker-compose.override.yml`, `Caddyfile`, `env.ergaenzungen.txt` und
`SETUP.md` sind ein Entwurf: übernimm, korrigiere oder ersetze sie nach Bedarf. Prüfe alle Konfigurationsschlüssel gegen
die offizielle Doku der eingesetzten Version (https://www.librechat.ai/docs), statt dich auf den Entwurf zu verlassen.

## Eckdaten
- **klatxt.de** (+ www): Landingpage (statisch, schnell, SEO-optimiert, deutsch)
- **chat.klatxt.de**: Kundenumgebung mit **LibreChat** (feste Release-Version, kein `main`)
- KI-Backend: **Mittwald AI Hosting**, OpenAI-kompatible API (Base-URL im mStudio prüfen, vermutlich
  `https://llm.aihosting.mittwald.de/v1`). Aktuell Tarif Starter, zum Launch Pro.
- Hosting: Mittwald. Nutze die Mittwald-CLI (`mw`), wenn verfügbar. Prüfe, ob Container-Hosting im Projekt verfügbar ist
  (für LibreChat + MongoDB + Meilisearch + pgvector/RAG-API). Falls nicht, schlag mir einen Server in Deutschland vor
  (4 vCPU / 8 GB RAM) und warte auf meine Zugangsdaten.

Modelle (exakte IDs):
| Anzeigename | Modell-ID | Faktor | Tarife |
|---|---|---|---|
| Klatxt Schnell | Qwen3.6-35B-A3B-FP8 | 1 | Free, Plus, Pro |
| Klatxt Standard (Default ab Plus) | gpt-oss-120b | 1 | Plus, Pro |
| Klatxt Deutsch | Ministral-3-14B-Instruct-2512 | 1 | Plus, Pro |
| Klatxt Pro | Qwen3.5-122B-A10B-FP8 | 3 | Pro |
| Titel (intern) | Qwen3.5-0.8B | 0,5 | – |
| Embeddings (intern) | Qwen3-Embedding-8B | 0,5 | Plus, Pro |
| Reranker (intern) | Qwen3-VL-Reranker-2B | 0,5 | Plus, Pro |
| OCR (intern) | GLM-OCR | 0,5 | Plus, Pro |
| Spracheingabe (intern) | whisper-large-v3-turbo | 0,5 | Plus, Pro |

Kunden sehen nie die technischen Modell-IDs, nur die Anzeigenamen.

## Preismodell (umsetzen)
- **Credits:** 1 Credit = 1 Token × Mittwald-Faktor. Finde heraus, wie LibreChat das Guthaben für Custom-Endpoints
  berechnet, und konfiguriere es so, dass diese Formel gilt.
- **Free:** 15.000 Credits pro Tag, kein Ansparen (täglich auf 15.000 *setzen*, nicht *addieren*), nur „Klatxt Schnell“,
  keine Uploads, keine Spracheingabe, Chatverlauf 30 Tage.
- **Plus:** 7,99 €/Monat oder 79 €/Jahr, 2 Mio. Credits/Monat, Schnell + Standard + Deutsch, Uploads, Spracheingabe.
- **Pro:** 19,99 €/Monat oder 199 €/Jahr, 6 Mio. Credits/Monat, alle Modelle inkl. Klatxt Pro, größere Uploads.
- Kein Ansparen von Credits bei keinem Tarif. Alle Preise brutto inkl. 19 % MwSt.
- **Tarif-Durchsetzung:** Prüfe, ob LibreChat Modell- und Funktionszugriff pro Rolle/Gruppe sauber unterstützt. Falls nicht,
  baue ein schlankes **Klatxt-Gateway** zwischen LibreChat und Mittwald: Es liest die Nutzer-ID aus einem Header, prüft den
  Tarif und lehnt nicht erlaubte Modelle mit einer freundlichen Upgrade-Meldung ab.
- **Bezahlung:** Baue einen kleinen **Billing-Dienst** (Node/TypeScript) mit Stripe: Checkout, Kundenportal, Webhooks
  (abgeschlossen, verlängert, gekündigt, Zahlung fehlgeschlagen). Er setzt Tarif und Monatsguthaben in der LibreChat-DB und
  stuft bei Kündigung oder Zahlungsausfall auf Free zurück. Stripe Tax für die MwSt. Entwickle ausschließlich im
  **Stripe-Testmodus**.
- Im Chat: sichtbare Anzeige des Restguthabens und ein „Upgrade“-Button, der zum Checkout führt.

## Reihenfolge
Arbeite die Sprints aus `KONZEPT.md`, Abschnitt 6, nacheinander ab. Starte mit Sprint 0:
1. Bestandsaufnahme von klatxt.de: Was läuft dort (App, Datenbank, Dateien, DNS, E-Mail/MX)? Kurz an mich berichten.
2. **Vollbackup** (Dateien + Datenbanken) anlegen, lokal herunterladen und prüfen, ob es vollständig ist.
3. Danach den Website-Inhalt löschen. **E-Mail-Postfächer, MX-, SPF-, DKIM- und DMARC-Einträge nicht anfassen.**
4. Platzhalterseite „Klatxt – bald verfügbar“ auf klatxt.de.
5. chat.klatxt.de einrichten (DNS, SSL, LibreChat, Mittwald-Anbindung), Registrierung zunächst geschlossen,
   Admin-Account per CLI anlegen, Testchat mit allen Modellen.

Nach jedem Sprint: kurzer Bericht (was erledigt ist, was getestet wurde, offene Punkte), Commit, dann weiter mit dem nächsten.

## Qualitätsregeln
- Git-Repo im Ordner `AiChat` anlegen, sinnvolle Commits. **Secrets nie committen** (`.env`, API-Keys, Stripe-Keys).
  Lege eine `.env.example` mit Platzhaltern an.
- Alles reproduzierbar: Docker Compose, feste Image-Versionen, `README.md` mit Setup, Update, Backup und Restore.
- Sicherheit: LibreChat nur über HTTPS/Reverse Proxy erreichbar, Datenbanken nicht öffentlich, starke Secrets,
  Rate-Limits, E-Mail-Verifizierung, Cloudflare Turnstile.
- Backups: täglich MongoDB + pgvector + Uploads, 14 Tage aufbewahren, Restore einmal tatsächlich testen.
- Teste jede Funktion selbst, bevor du sie als fertig meldest: Registrierung, Login, Free-Limit, Modellsperre,
  Upgrade/Downgrade über Stripe-Testkarten, Kontolöschung.
- Landingpage: schnell (Lighthouse ≥ 90), mobil-first, barrierearm, Preistabelle wie in `KONZEPT.md`, FAQ,
  Footer mit Impressum, Datenschutz, AGB, Widerruf, **Kündigungsbutton** (§ 312k BGB), Hinweis „Du chattest mit einer KI“.

## Wo du vorher fragst
Volle Freiheit gilt für alles Technische. Nur in diesen Fällen hältst du an und fragst mich:
- Zugangsdaten, die du nicht hast (Mittwald-API-Key, Server, SMTP, Stripe-Keys, Cloudflare)
- Etwas kostet zusätzlich Geld (Tarif-Upgrade, neuer Server, kostenpflichtige Dienste)
- Umschalten von Stripe auf **Live-Modus** und das Öffnen der öffentlichen Registrierung
- Rechtstexte: Du erstellst Entwürfe mit klar markierten Platzhaltern (Firmenname, Anschrift, USt-ID). Die finalen Texte
  lasse ich anwaltlich prüfen, bevor sie live gehen.

Los geht's: Lies `KONZEPT.md`, prüfe deine Werkzeuge (Docker, `mw`, `git`, `node`) und starte mit der Bestandsaufnahme von klatxt.de.
