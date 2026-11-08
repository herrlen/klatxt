# Gegenrede – Phase 0 (Analyse und Plan)

> **Überholt am 08.11.2026:** Len meint mit „Gegenrede“ eine eigene Chat-Oberfläche statt LibreChat,
> kein Modul der alten Plattform. Neuer Plan: [docs/EIGENE-OBERFLAECHE.md](docs/EIGENE-OBERFLAECHE.md),
> dort ist „Gegenrede“ ein Modus. Die Befunde zur Claude-API unten bleiben als Nachschlagewerk.

Stand: 08.11.2026 · Repo `~/Code/klatxt` (`main` = `origin/main`, sauber) · im Repo wurde nichts geändert.

## 1. Repo

| Thema | Befund |
|---|---|
| Stack | Laravel 12, PHP 8.3, MySQL 8.4, **Blade mit klassischen Controllern** (Livewire installiert, aber bewusst ungenutzt, Entwicklerregeln Teil B). Kein Node auf dem Server. |
| Aufbau | `app/Actions`, `app/Services` (Post-, Comment-, Moderation-, Vote-Service …), schlanke Models, `app/Validation/ContentRules.php`; kein `modules/`-Ordner. |
| Auth | Web: Session (`PseudonymousSessionHandler`); API v1: Sanctum-Token, Middleware `verified.api`, `nicht-gesperrt`. |
| Routen | `routes/web.php`, `routes/api.php` (`/api/v1/...`, Vertrag in `docs/api-v1.md` für iOS/Android). Throttle-Gruppen wie `throttle:api-lesen`. |
| Tests | Pest, 50 Test-Dateien (Feature/Unit). |
| Deployment | mittwald, `deploy.sh` (git-basiert, OPcache-Reset), Cronjobs für Scheduler/Queue. **Seit 07.11. abgeschaltet** (Document Root → `/platzhalter`, Cronjobs aus). |
| KI-Code | keiner. |
| Andockpunkte | Beiträge (`posts`) als These, Kommentare (`comments`) mit Thread-Position. |

## 2. Anthropic-API (geprüft gegen die aktuelle Referenz, nicht aus dem Gedächtnis)

- **PHP-SDK:** offiziell, `composer require anthropic-ai/sdk`, `new Anthropic\Client()` (liest `ANTHROPIC_API_KEY`), Streaming über `$client->messages->createStream(...)`.
- **Web Search:** `{"type": "web_search_20260209", "name": "web_search", "max_uses": 5}` (PHP: `WebSearchTool20260209`), mit dynamischer Filterung; optional `allowed_domains`/`blocked_domains`, `user_location`. Für Sonnet 5.5 verfügbar.
- **Quellen:** Ergebnisse kommen als `web_search_tool_result` (Liste von `web_search_result` mit URL und Titel); die Textblöcke der Antwort tragen `citations` mit `cited_text`, URL, Titel → daraus `{ titel, url, auszug }`.
- **Fehler:** Fehler der Websuche lösen keine Exception aus. Sie kommen mit HTTP 200 als Fehlerobjekt im Tool-Ergebnis (z. B. `max_uses_exceeded`) und müssen eigens geprüft werden.
- **Modell:** „aktuelles Sonnet“ = `claude-sonnet-5-5` ($2 / $10 pro Mio. Tokens, dazu die Websuche). Ablehnungen kommen als `stop_reason: "refusal"`; empfohlen ist der serverseitige Fallback `fallbacks: "default"`.

## 3. Konflikte – vor jeder Umsetzung zu klären

1. **Die Plattform ist seit gestern abgeschaltet** (Len, 07.11.). Ein Modul für sie braucht eine Wiederinbetriebnahme. Soll klatxt als Meinungsplattform zurückkommen, oder gehört „Gegenrede“ in den neuen KI-Chat?
2. **Entwicklerregel A3 schließt genau das aus:** „KI-Faktencheck – am 9. August 2026 aus dem Projekt genommen … keine automatisch erzeugte Gegendarstellung“. Begründet ist das mit Kennzeichnungspflicht, Haftung für die erzeugte Aussage und der Neutralität als Hostingdienst. Laut Regel ist eine Wiederaufnahme ein eigenes Projekt mit eigenem Rechtsrahmen und ändert zuerst diesen Absatz.
3. **A3 „Keine klickbaren Links“:** Der Prompt verlangt Quellenlinks mit `rel="noopener nofollow"` im neuen Tab. Das widerspricht der Regel (URLs nur als Text, kein `target`).
4. **Datenschutz und Hosting:** Die Claude-API läuft bei Anthropic in den USA (Auftragsverarbeitung, Drittlandtransfer). Gestern war „DSGVO und deutscher Host gesetzt“, deshalb ist mittwald AI Hosting über das Gateway geplant. mittwald hat aber **keine Websuche**. Deutsche Alternative: mittwald-Modell plus eine europäische Such-API über das Gateway. Das ist aufwendiger und belegt die Quellen weniger zuverlässig.
5. **Technik:** Der Prompt geht von TypeScript aus (`prompt.ts`, `modules/`). Das Repo ist PHP, also würde es `app/Gegenrede/` (oder Service + Action) mit dem PHP-SDK. Streaming per SSE braucht etwas JavaScript mit CSP-Nonce, das passt ins Budget von 40 KB.
6. **„Kein LibreChat“** – gilt das nur für dieses Modul oder auch für chat.klatxt.de?

## 4. Plan, falls die Konflikte geklärt sind (Variante „im klatxt-Repo“)

- Dateien: `app/Gegenrede/{GegenredeService, QuellenExtraktor, PiiMaskierer, Budget, prompt.md}`, `app/Http/Controllers/GegenredeController.php` (SSE), `resources/views/gegenrede/*.blade.php`, `resources/js/gegenrede.js`, Migrationen `gegenreden` und `gegenrede_feedback`, `tests/Feature/Gegenrede*`, `tests/Unit/Gegenrede*`, `app/Gegenrede/README.md`.
- Endpoints: `POST /gegenrede` (Web, Session, SSE) und optional `POST /api/v1/gegenrede` (Sanctum, Vertrag in `docs/api-v1.md`); `POST /gegenrede/{id}/feedback`; Kosten per Artisan-Befehl `gegenrede:kosten`.
- Datenmodell wie im Prompt, dazu `ip_hash` (vorhandenes `App\Support\IpHash`) für das Limit pro IP und eine Löschfrist (z. B. 90 Tage) in der Migration.
- Env: `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL=claude-sonnet-5-5`, `GEGENREDE_MAX_SEARCHES=5`, `GEGENREDE_MIN/MAX_ZEICHEN`, `GEGENREDE_RATE_*`, `GEGENREDE_BUDGET_TAG_EUR`, `GEGENREDE_BUDGET_NUTZER_TAG_EUR`, `GEGENREDE_CACHE_STUNDEN`, `RUN_LIVE_TESTS`.
- Neue Drittdienste: Anthropic → Eintrag in `docs/drittdienste.md`, Datenschutzerklärung, AVV.
