# Klatxt-Chat (chat.klatxt.de)

LibreChat **v0.8.8** (fest, nie `latest`) mit Klatxt-Marke. Alle KI-Anfragen gehen an das
[ai-gateway](../../ai-gateway) (`/openai/v1`), das Tarife (Free/Plus/Pro), Kontingente und die
mittwald-Modelle verwaltet. LibreChat selbst zählt kein Guthaben (`balance.enabled: false`).

## Lokal starten

```bash
cd chat
scripts/secrets.sh            # legt .env an und füllt Geheimnisse (nur leere Werte)
scripts/branding-html.sh      # index.html mit Klatxt-Titel (nach jedem LibreChat-Update erneut)
docker compose up -d --build  # http://localhost:3080, Gateway: http://localhost:8088 (Mock-Modus)
docker compose exec api npm run create-user -- <email> "<Name>" <benutzername> <passwort> --email-verified=true
```

Registrierung ist zu (`ALLOW_REGISTRATION=false`). Tarif eines Nutzers setzen (später macht das der Billing-Dienst):

```bash
curl -X PUT localhost:8088/v1/tenants/<LibreChat-User-ID>/tier \
  -H "authorization: Bearer $KLATXT_GATEWAY_TOKEN" -H 'content-type: application/json' -d '{"tier":"plus"}'
```

Verbrauch: `GET localhost:8088/v1/tenants/<id>/usage`; Übersicht: `localhost:8088/admin` (Passwort `GATEWAY_ADMIN_TOKEN`).

## Was wo eingestellt ist

| Was | Wo |
|---|---|
| Modelle, Anzeigenamen, System-Prompt mit KI-Hinweis, Vorlagen | `librechat.yaml` → `modelSpecs` |
| Begrüßung, Nutzungsbedingungen-Dialog (KI-Hinweis), ausgeblendete Funktionen | `librechat.yaml` → `interface` |
| Titel, Footer, Registrierung, Rate-Limits | `.env` (Vorlage `.env.example`) |
| Logo, Favicons, Manifest, `index.html` | `branding/` (in den Container gemountet) |
| Tarife, Kontingente, erlaubte Modelle je Tarif, Sperrtexte | `ai-gateway/config/gateway.yaml` → `tiers.klatxt` |

| Anzeige | Gateway-Task | mittwald-Modell | Tarife |
|---|---|---|---|
| Klatxt Schnell | `fast` | Qwen3.6-35B-A3B-FP8 | Free, Plus, Pro |
| Klatxt Standard | `assistant` | gpt-oss-120b | Plus, Pro |
| Klatxt Deutsch | `german` | Ministral-3-14B-Instruct-2512 | Plus, Pro |
| Klatxt Pro | `quality` | Qwen3.5-122B-A10B-FP8 | Pro |
| (Chat-Titel) | `classify` | Qwen3.5-0.8B | alle |

Gesperrte Modelle und aufgebrauchte Kontingente beantwortet das Gateway mit einer normalen Chat-Nachricht
(Upgrade-Hinweis) – im Chat erscheint kein technischer Fehler.

## Bewusst weggelassen

- **Meilisearch** (Suche im Verlauf, `SEARCH=false`): spart Speicher auf dem Server.
- **Agents, Marketplace, Endpunkt-Auswahl, Presets, Parameter**: Kunden sehen nur die Klatxt-Modelle.
- **Dokumente/RAG und Spracheingabe**: kommen in Sprint 5 (nur Plus/Pro).

## Hinweise zum Testen per API

LibreChat weist Anfragen ohne Browser-User-Agent als „Illegal request“ ab und sperrt nach Verstößen
Konto und IP für zwei Stunden (`BAN_VIOLATIONS=true`). Lokal aufheben:
`docker compose exec mongodb mongosh LibreChat --eval 'db.logs.deleteMany({key:/^(BANS|ban):/})'`.
