# ai-gateway

Gemeinsamer Zugang zu **mittwald AI Hosting** für wawisys, emuchat, inhouseticket,
wytboard, wanalyse und Klatxt. Die Apps sprechen nur mit dem Gateway, der mittwald-Schlüssel liegt
nur hier. Das Gateway wählt das Modell nach `task`, hält das RPM-Limit für alle Apps
gemeinsam ein, zählt den Verbrauch und setzt Budgets durch.

## Start

```bash
pnpm install
cp .env.example .env        # Tokens eintragen
pnpm db:up                  # lokales Postgres auf 127.0.0.1:5439
pnpm dev                    # http://localhost:8080, AI_MOCK=true
pnpm test                   # ohne Datenbank
TEST_DATABASE_URL=postgres://gateway:gateway@127.0.0.1:5439/gateway pnpm test   # mit Postgres (leert ai_usage!)
```

## API

Alle Endpunkte unter `/v1` brauchen `Authorization: Bearer <App-Token>`. Das Feld `app`
muss zum Token passen. `priority` ist optional (`high` = ein Mensch wartet, `low` =
Hintergrundjob), sonst gilt der Standard des Tasks aus der Config.

| Endpunkt | Body | Antwort |
|---|---|---|
| `POST /v1/chat` | `{ app, tenant_id, task, messages, tools?, stream?, temperature?, max_tokens?, … }` | OpenAI `chat.completion`, bei `stream: true` SSE wie bei OpenAI |
| `POST /v1/embed` | `{ app, tenant_id, input: string[] }` | OpenAI `embeddings` |
| `POST /v1/transcribe` | `{ app, tenant_id, audio: base64, filename?, mime?, language? }` | `{ text, model, usage }` |
| `POST /v1/ocr` | `{ app, tenant_id, file: base64, mime?, prompt? }` | `{ text, model, usage }` |
| `GET /v1/usage` | – | laufender Monat (UTC): Verbrauch aller Apps gegen `MONTHLY_TOKEN_BUDGET`, Verbrauch der eigenen App gegen ihr Budget |
| `GET /v1/tenants/:id/usage` | – | Tarif, Zeitraum, Verbrauch, Budget, Rest |
| `PUT /v1/tenants/:id/tier` | `{ tier, anchor? }` | setzt den Tarif (nur Apps mit `tiers`, z. B. vom Billing-Dienst) |
| `POST /openai/v1/chat/completions` | OpenAI-Format, `model` = Task, Header `x-tenant-id` | wie OpenAI, für LibreChat & Co. |
| `GET /openai/v1/models` | – | Chat-Tasks der App als Modelle |
| `GET /health` | – | `{ ok, mock, queue }` |
| `GET /admin`, `/admin/usage.json` | Basic Auth mit `ADMIN_TOKEN` | Verbrauch im laufenden Monat |

Antwort-Header: `x-gateway-task`, `x-gateway-weighted-tokens`, `x-gateway-cache` (`hit`/`miss`/`off`).

Fehler kommen als `{ error: { code, message } }`:

| Status | code | Bedeutung |
|---|---|---|
| 400 | `invalid_request`, `unknown_task`, `wrong_endpoint` | Anfrage falsch |
| 401 / 403 | `unauthorized` / `app_mismatch`, `task_not_in_tier` | Token fehlt oder passt nicht zu `app` / Task nicht im Tarif |
| 429 | `budget_exceeded` (+ `scope`: `tenant`, `app`, `global`), `quota_exhausted` (+ `resets_at`) | Budget bzw. Tarifkontingent aufgebraucht |
| 502 / 503 | `upstream_error`, `upstream_unreachable` / `queue_full` | mittwald nach Retries fehlerhaft / Warteschlange voll |
| 504 | `timeout` | länger als `REQUEST_TIMEOUT_MS` |

## Routing und Budgets

Alles steht in [`config/gateway.yaml`](config/gateway.yaml), nicht im Code: Task → Modell,
Faktor, Endpunkt, Standard-Priorität; Budgets je App und je Tenant; Cache.

- **Gewichtete Tokens:** `weighted_tokens = (prompt + completion) × Faktor`, gespeichert in `ai_usage`.
- **Drei Stufen, je Kalendermonat (UTC):** global (`MONTHLY_TOKEN_BUDGET`), je App (`monthly`),
  je Tenant (`tenant_monthly`, Ausnahmen unter `tenants`). Tenant und App sind harte Grenzen.
- **Global 80 %:** Warn-Log und Webhook, einmal je Monat. **100 %:** nur noch `priority: high`.
- Geprüft wird vor der Anfrage. Die Anfrage, die eine Grenze reißt, läuft noch durch.

## Tarife (z. B. Klatxt)

Für Apps unter `tiers` in der Config gilt pro Tenant (Nutzer) der Tarif statt `tenant_monthly`:

- **Kontingent je Zeitraum:** `day` = Kalendertag in `time_zone` (Klatxt: Europe/Berlin), `month` = ab dem Anker
  (Abo-Beginn) jeweils einen Monat. Gezählt wird der Verbrauch im laufenden Zeitraum – Ansparen gibt es nicht.
- **Erlaubte Tasks** je Tarif. Andere Tasks: `403 task_not_in_tier`.
- **Priorität** je Tarif: Klatxt Free ist `low` und wird deshalb bei erschöpftem globalem Budget zuerst gesperrt.
- Der Billing-Dienst setzt den Tarif mit `PUT /v1/tenants/:id/tier` (`anchor` = Abo-Beginn; ohne Angabe jetzt).
  Ohne Eintrag gilt `default`; ein Tarif, den die Config nicht mehr kennt, fällt auf `default` zurück.
- Am OpenAI-kompatiblen Eingang kommen Tarif- und Budgetsperren als **normale Assistenten-Antwort** (Header
  `x-gateway-blocked`), damit die Chat-Oberfläche einen verständlichen Hinweis zeigt. Nichts wird an mittwald
  geschickt oder gebucht.

LibreChat-Anbindung (Custom Endpoint): `baseURL: https://<gateway>/openai/v1`, `apiKey` = Klatxt-App-Token,
`headers: { x-tenant-id: "{{LIBRECHAT_USER_ID}}" }`, `models.default` = Task-Namen (`fast`, `assistant`, `german`,
`quality`), `titleModel: classify`. Die Modell-IDs von mittwald sieht LibreChat nie.

## Warteschlange und Retry

- Token Bucket mit `GLOBAL_RPM_LIMIT` pro Minute und `GLOBAL_RPM_BURST` Marken. Im ungünstigsten
  60-s-Fenster gehen `LIMIT + BURST` Anfragen raus (25 + 3 = 28 < 30 beim Starter-Tarif).
- `high` wird immer vor `low` bedient. Jeder Versuch – auch ein Retry – holt sich eine Marke.
- Apps mit `rpm` in der Config haben zusätzlich einen eigenen Bucket (Klatxt: 10/min). Ist er leer, kommen die
  Anfragen anderer Apps vorbei.
- Retry bei 429, 5xx und Netzwerkfehlern: bis zu 3 Wiederholungen, exponentiell mit Jitter,
  `Retry-After` wird beachtet. Timeout 300 s für alles zusammen.
- Chat und OCR laufen über `/chat/completions`, Embeddings über `/embeddings`,
  Transkription über `/audio/transcriptions`.

## Datenschutz

- Gespeichert und geloggt werden nur Metadaten: App, Tenant, Task, Modell, Token-Zahlen, Dauer.
  Keine Prompts, Antworten, Dateien. Ein Test prüft das.
- Der Antwort-Cache (Chat ohne Streaming, Schlüssel = App + Modell + Messages + Parameter,
  24 h) liegt nur im Arbeitsspeicher und ist nach einem Neustart leer. Apps unter
  `cache.disabled_apps` nutzen ihn nie.
- Upstream ist mittwald AI Hosting in deutschen Rechenzentren.

## Noch zu prüfen mit echtem Schlüssel

- Basis-URL und Modell-IDs (`GET /v1/models`).
- Ob mittwald bei Streaming `usage` mitschickt (`stream_options.include_usage`). Sonst schätzt
  das Gateway (Zeichen / 4) und loggt `estimated: true`.
- Wie mittwald Whisper abrechnet (Tokens oder Sekunden). Bis dahin zählt der Text des Transkripts.
- Ob GLM-OCR Bilder als `image_url` mit Data-URL annimmt.

## Betrieb

`Dockerfile` baut ein Image mit `node dist/server.js`; Migrationen laufen beim Start
(`migrations/*.sql`, idempotent). Ohne `DATABASE_URL` startet der Echtbetrieb nicht.
Ausgerollt wird zusammen mit der Klatxt-App über `../deploy/` (ein Stack im mittwald-Projekt klatxt).
