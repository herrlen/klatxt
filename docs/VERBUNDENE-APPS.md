# Apps mit Klatxt-Konto (Variante C)

Stand 11.11.2026 (Entscheidung Len). Erste App: **emuchat** (gleicher Betreiber, Studio Luy UG). Ein Konto,
ein Tarif, ein Token-Topf für Klatxt und die App. Das frühere manuelle Verbinden (`/verbinden`, `klx_…`-Schlüssel,
`/api/v1/chat|usage|connection`) ist entfernt; die Tabelle `app_connection` bleibt ungenutzt stehen.

## Schnittstellen (Server zu Server, `Authorization: Bearer <CONNECT_EMUCHAT_SECRET>`)

- `POST /api/v1/apps/accounts` `{ app, external_id, email, name, email_verified }` → `{ account_id, created }`.
  Abgleich per E-Mail nur mit bestätigter Adresse auf beiden Seiten, sonst 409 `email_unverified`. Ohne Konto
  entsteht ein bestätigtes Konto ohne Passwort (Free). Verknüpfung in `app_account` (sichtbar unter „Konto & Daten“).
- `POST /api/v1/apps/login-link` `{ app, account_id, next }` → `{ url }`: Einmal-Anmeldelink
  (`/api/auth/app-login`, 5 Minuten, einmal, nur verknüpfte Konten, Ziel nur `/tarife` oder `/konto`). Danach zeigt
  `/tarife` eine Stunde lang „Zurück zu emuchat“ (`EMUCHAT_URL` + `/einstellungen/ki`).

## Kontingent

Die App fragt das Gateway selbst (`app: emuchat`, `tenant_id` = Klatxt-Konto-ID). Das Gateway nutzt die
Klatxt-Tarife (`budgets.apps.emuchat.tiers_from: klatxt`) und zählt Klatxt und emuchat zusammen.

## Einstellungen

`CONNECT_EMUCHAT_SECRET` (≥ 32 Zeichen, gleich `KLATXT_APP_SECRET` in emuchat) und `EMUCHAT_URL` in Klatxt.
Gespeichert werden nur Hashes der Anmeldelinks, keine Inhalte. Mehr in emuchat `docs/ki-tarife.md`.
