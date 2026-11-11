# Verbundene Apps (Klatxt-Konto in anderen Apps)

Stand 10.11.2026. Erste App: **emuchat** (Webbot, Zusammenfassungen, Board-KI). Die KI läuft dann über
Klatxt bei mittwald statt über die Claude-API, und jede Anfrage zählt gegen den Tarif des Klatxt-Kontos,
das den Workspace verbunden hat.

## Ablauf (wie OAuth „authorization code“)

1. Die App schickt die Person nach
   `https://chat.klatxt.de/verbinden?app=emuchat&redirect_uri=<genau eingetragen>&state=<≥16 Zeichen>&label=<Workspace>`.
2. Ohne Anmeldung → `/login?next=…` und zurück. Klatxt zeigt, was die Verbindung bedeutet; „Erlauben“ oder „Abbrechen“.
3. Rückkehr: `redirect_uri?code=…&state=…` bzw. `?error=access_denied&state=…`. Fremde Rückkehr-Adressen bekommen nie einen Code.
4. Die App tauscht serverseitig, innerhalb von 5 Minuten, einmal:
   `POST /api/v1/connect/token` `{ app, code, client_secret }` → `{ access_token: "klx_…", label }`.
5. Danach mit `Authorization: Bearer klx_…`:
   - `POST /api/v1/chat/completions` – OpenAI-Format; `model` ist `fast`, `assistant`, `german` oder `quality`;
     `tools`, `tool_choice`, `stream`, `max_tokens` … werden durchgereicht. Sperren kommen als 403/429 mit
     `error.code` (`task_not_in_tier`, `quota_exhausted`) und Header `x-klatxt-blocked`.
   - `GET /api/v1/usage` – Tarif, Verbrauch, Rest, erlaubte Modelle, Ende des Zeitraums.
6. Trennen unter „Konto & Daten → Verbundene Apps“ oder von der App aus mit `DELETE /api/v1/connection` (Bearer): Schlüssel gilt sofort nicht mehr (401 `invalid_key`).

## Einstellungen

`CONNECT_EMUCHAT_REDIRECT` (genaue Adresse, https) und `CONNECT_EMUCHAT_SECRET` (≥ 32 Zeichen) in Klatxt;
dasselbe Geheimnis in emuchat. Gespeichert werden nur SHA-256-Hashes von Code und Schlüssel, keine Inhalte.
Das App-Budget im Gateway (`budgets.apps.klatxt`) gilt für Chat und verbundene Apps zusammen.

## Offen

- emuchat-Seite (Teil 2) und Umstellung der emuchat-KI auf diese Schnittstelle (Teil 3).
- AV-Vertrag für verbundene Workspaces (nur Business oder in jedem Tarif?) – Lens Entscheidung.

## Variante C (11.11.2026, Entscheidung Len): ein Konto statt manuellem Verbinden

emuchat nutzt nicht den Ablauf oben, sondern gleicht Konten automatisch über die E-Mail-Adresse ab
(emuchat `docs/ki-tarife.md`). Ein Konto, ein Tarif, ein Token-Topf.

- `POST /api/v1/apps/accounts` (Bearer = `CONNECT_EMUCHAT_SECRET`) `{ app, external_id, email, name, email_verified }`
  → `{ account_id, created }`. Nur mit bestätigter Adresse auf beiden Seiten, sonst 409 `email_unverified`.
  Ohne Konto entsteht ein bestätigtes Konto ohne Passwort. Verknüpfung in `app_account`.
- `POST /api/v1/apps/login-link` `{ app, account_id, next }` → `{ url }`: Einmal-Anmeldelink
  (`/api/auth/app-login`, 5 Min., einmal, nur verknüpfte Konten, Ziel nur `/tarife` oder `/konto`).
  Danach zeigt `/tarife` „Zurück zu emuchat“ (`EMUCHAT_URL`).
- emuchat fragt das Gateway selbst (`app: emuchat`, `tenant_id` = Klatxt-Konto-ID). Das Gateway nutzt die
  Klatxt-Tarife (`budgets.apps.emuchat.tiers_from: klatxt`) und zählt beide Apps in ein Kontingent.
- `/verbinden` und `/api/v1/chat|usage|connection` bleiben vorerst, emuchat nutzt sie nicht mehr.
  Entfernen, sobald klar ist, dass keine andere App sie braucht.
