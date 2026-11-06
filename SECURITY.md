# Sicherheit & Krypto-Policy – klatxt

## Sicherheitslücke melden

Bitte nicht öffentlich als Issue. Mail an die Betreiberadresse aus dem Impressum (`KLATXT_OPERATOR_EMAIL`, siehe
`/impressum`) mit Beschreibung, betroffener URL und Schritten zum Nachstellen. Antwort innerhalb von 3 Werktagen.
Der Ablauf danach steht in `docs/incident-response.md`.

## Algorithmen (verbindlich)

| Zweck                                   | Baustein                                                                                                   |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| Passwörter                              | Argon2id (m=64 MiB, t=4, p=1, `config/hashing.php`), Rehash beim Login; Vergleich nur über `Hash::check`   |
| Feldverschlüsselung (K2)                | Laravel `encrypted`-Cast (AES-256-CBC + HMAC-SHA256, zufälliger IV je Wert) mit `APP_KEY`                 |
| API-Token (App)                         | Sanctum: 40 Zeichen CSPRNG + Präfix `klatxt_`, in der DB nur SHA-256, Ablauf 60 Tage, Widerruf beim Reset |
| Reset-Token                             | Laravel-Broker: 64 Hex-Zeichen CSPRNG, in der DB nur als Hash, 60 Min., einmalig                           |
| Signierte Links (E-Mail-Bestätigung)    | `URL::signedRoute` (HMAC-SHA256 mit `APP_KEY`), Prüfung timing-safe durch das Framework                   |
| IP-Pseudonym                            | HMAC-SHA256 mit `KLATXT_IP_PEPPER`, 7 Tage (`klatxt:ip-hashes-leeren`)                                             |
| Zufall                                  | `random_bytes` / `Str::random` (CSPRNG); nie `rand`, `mt_rand`, `uniqid` für Geheimnisse                   |
| Transport                               | TLS überall; HSTS 1 Jahr inkl. Subdomains (Plattform); Session-Cookie `Secure`, `HttpOnly`, `SameSite=Lax` |

Verboten: MD5/SHA-1 für Sicherheit, ECB/CBC ohne MAC, feste IVs, `rand()`/`mt_rand()`/`uniqid()` für Geheimnisse,
`==`/`===` auf Signaturen oder Tokens (nur `hash_equals`), deaktivierte Zertifikatsprüfung, eigene
Krypto-Konstruktionen, `{!! !!}` auf Nutzertext. JSON in `<script>`-Blöcken nur mit `JSON_HEX_TAG | JSON_HEX_AMP`.

## Ciphertext-Format

klatxt speichert keine K3-Daten außer Passwort-Hashes und Token-Hashes; es gibt deshalb kein eigenes Krypto-Modul.
Die wenigen verschlüsselten K2-Felder (`reports.reporter_email`, `reports.moderator_note`, `invitations.label`)
nutzen das Laravel-Format (Base64-JSON mit `iv`, `value`, `mac`, `tag`). Kommt je ein K3-Fremdtoken dazu, gilt der
Projektstandard `v1:<keyId>:<base64url(nonce ‖ ciphertext ‖ tag)>` mit AES-256-GCM in `app/Support/Crypto.php`.

## Schlüssel & Secrets

- Produktion: nur in der `.env` auf dem Server (außerhalb des Document Root `/public`): `APP_KEY`,
  `KLATXT_IP_PEPPER`, `DB_PASSWORD`, `MATOMO_TOKEN_AUTH`, `KLATXT_INDEXNOW_KEY`.
- Nie im Repo; `.env*` ist gitignored, `.env.example` enthält nur leere Platzhalter.
- Getrennt pro Umgebung (lokal/CI/Produktion) und pro Projekt; nie zwischen Projekten teilen.
- Sicherung: `APP_KEY` und `KLATXT_IP_PEPPER` im Passwortmanager, getrennt von den Datenbank-Dumps; Zugriff nur
  Betreiber.
- `php artisan klatxt:selfcheck` prüft nach jedem Deploy die sicherheitsrelevanten Einstellungen.

## Rotation

- **`APP_KEY`**: neuen Schlüssel setzen, den alten in `APP_PREVIOUS_KEYS` eintragen (Laravel entschlüsselt damit
  weiter). Danach die verschlüsselten Felder neu speichern und den alten Schlüssel entfernen. Sitzungen und
  signierte Links werden ungültig.
- **`KLATXT_IP_PEPPER`**: Tausch macht alte IP-Hashes unvergleichbar; unkritisch, weil sie nach 7 Tagen ohnehin
  gelöscht werden.
- **API-Token**: Widerruf einzeln (`/api/v1/auth/logout`) oder alle beim Passwort-Reset und bei der Kontolöschung.
- Bei Verdacht auf Leak: sofort rotieren, betroffene Token widerrufen, Vorfall dokumentieren (Art. 33 DSGVO prüfen,
  `docs/incident-response.md`).
