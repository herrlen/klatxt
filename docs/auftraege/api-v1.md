# Auftrag: API v1 (Grundlage für die iOS-App)

> **Erledigt am 26. August 2026. Kein Regeldokument.** Was hier steht, war
> ein einmaliger Arbeitsauftrag und gilt nicht als Vorgabe für spätere
> Arbeit — verbindlich ist `docs/entwicklerregeln.md`. Das Ergebnis und die
> offenen Entscheidungen stehen in `docs/api-v1.md`.

## Kontext

klatxt hat heute keine `routes/api.php`, und in `bootstrap/app.php` ist
`api:` nicht registriert. `laravel/sanctum` liegt im `composer.lock`, wird
aber nirgends genutzt. A9 verlangt API-first — dieser Auftrag holt das nach.

Ziel ist **nicht** die iOS-App, sondern ein vollständiger, getesteter
API-Vertrag, gegen den anschließend eine App gebaut werden kann.

Lies zuerst `CLAUDE.md` bzw. `docs/entwicklerregeln.md`. Die Regeln A9, A10
und A11 sind für diesen Auftrag maßgeblich. Wo eine Anweisung hier einer
Regel widerspricht, setz die Anweisung **nicht** um, sondern melde den
Konflikt als Entscheidungspunkt.

Arbeite Schritt für Schritt. Zeig mir nach jedem Schritt die Diffs. An den
markierten **Haltepunkten** hörst du auf und wartest auf meine Antwort.

---

## Schritt 0 — Bestandsaufnahme

Bevor du etwas änderst, berichte mir:

- Welche Services existieren (`app/Services/`) und welche Methoden sie
  anbieten, die eine API wiederverwenden kann
- Ob `PostService::feed()`, `CommentService::forPost()` und
  `VoteService` ohne Änderung API-tauglich sind oder was fehlt
- Wie Registrierung, Login und E-Mail-Verifizierung heute funktionieren
  (`app/Http/Controllers/Auth/`)
- Was `AccountController::export()` und `::destroy()` genau tun
- Welche Felder auf `posts`, `comments`, `users`, `topics` liegen —
  insbesondere ob `digital_source_type` existiert

**HALTEPUNKT 1.** Kein Code, bis ich geantwortet habe.

---

## Schritt 1 — API-Routing und Auth-Grundlage

- `api:` in `bootstrap/app.php` registrieren, `routes/api.php` anlegen
- Präfix `/api/v1/`, Versionierung im Pfad (A9)
- Sanctum-Konfiguration veröffentlichen, Migration für
  `personal_access_tokens` prüfen bzw. anlegen
- **Wichtig:** Die Middleware `CanonicalUrl` und `ContentSecurityPolicy`
  dürfen die API nicht anfassen. `CanonicalUrl` läuft heute global —
  prüfen, ob API-Pfade ausgenommen werden müssen, und das begründen.

Auth-Endpoints:

```
POST   /api/v1/auth/register
POST   /api/v1/auth/login      → Bearer-Token
POST   /api/v1/auth/logout     → widerruft nur das benutzte Token
GET    /api/v1/auth/me
```

Rate Limits pro IP wie beim Web-Login (`throttle:login`).
Nicht verifizierte Konten bekommen kein Token, wenn das Web das auch nicht
tut — gleiche Regel, nicht zwei Wahrheiten.

---

## Schritt 2 — Lese-Endpoints

```
GET /api/v1/posts?sort=&topic=&cursor=
GET /api/v1/posts/{slug}
GET /api/v1/posts/{slug}/comments
GET /api/v1/topics
GET /api/v1/topics/{slug}/posts
GET /api/v1/profiles/{pseudonym}
```

- Eigene `JsonResource`-Klassen, **kein** direktes `->toJson()` auf
  Models. Die API-Antwort ist ein bewusst gepflegter Vertrag, keine
  Spiegelung der Tabellen.
- Feldnamen `snake_case`, Zeitangaben ISO 8601 UTC (A9)
- Entwürfe sind über die API genauso unsichtbar wie im Web
- Kommentare als Baum, passend zum Materialized Path (A10) — die
  Verschachtelung muss im JSON stehen, nicht clientseitig geraten werden
- `agree_count` / `dissent_count` und der Umstrittenheitswert kommen aus
  den denormalisierten Spalten, kein Live-`COUNT()` (A10)
- Sortierungen ausschließlich aus `config/klatxt.php`. Keine
  Personalisierung, kein Verhaltens-Tracking. Alle Nutzer sehen bei
  gleicher Sortierung dasselbe. Das ist eine Datenschutzentscheidung,
  bitte nicht „verbessern".

---

## HALTEPUNKT 2 — Cursor-Paginierung

A9 verlangt `?cursor=`, `PostService::feed()` nutzt heute `paginate()`
und damit OFFSET. Eine Umstellung im Service trifft das Web mit: die
nummerierten Seiten fallen weg und die geplante
`/{slug}/seite/2`-Paginierung aus F1 ändert sich.

Leg mir zwei Wege vor, mit Aufwand und Folgen:

- **A:** Eigene Methode `PostService::feedCursor()` nur für die API, Web
  bleibt auf OFFSET. Entkoppelt die Entscheidung, doppelt aber Logik.
- **B:** `feed()` global auf `cursorPaginate()`, Web-Views und Tests
  mitziehen.

Deine Empfehlung dazu — dann warten. Nicht selbst entscheiden.

---

## Schritt 3 — Schreib-Endpoints

```
POST   /api/v1/posts
PATCH  /api/v1/posts/{slug}
POST   /api/v1/posts/{slug}/comments
POST   /api/v1/votes            (polymorph, ein Vote pro Nutzer/Objekt)
DELETE /api/v1/votes/{id}
POST   /api/v1/reports          (Notice-and-Action, A11)
```

- Validierung über `FormRequest`, dieselben Grenzen wie im Web:
  Titel 15–120, Beitrag 200–5.000, Kommentar 2–2.000 Zeichen
- Doppelvotes scheitern am Unique-Index, nicht erst in der Anwendung
- Das 48-Stunden-Fenster gilt auch hier: nach Ablauf keine Stimmen mehr,
  Kommentare weiter möglich. Der Client erfährt den Zustand über ein
  Feld in der Antwort, nicht durch einen fehlgeschlagenen Request.
- `digital_source_type` im Post-Endpoint akzeptieren und persistieren.
  Fehlt das Feld in der Datenbank, meld das — nicht stillschweigend
  ergänzen.

---

## Schritt 4 — Konto (App-Store-Pflicht)

```
DELETE /api/v1/account          muss wirklich löschen
GET    /api/v1/account/export   DSGVO Art. 15/20
```

Ohne funktionierende In-App-Kontolöschung blockiert der Review nach
Guideline 5.1.1. Nutz die Logik aus `AccountController`, dupliziere sie
nicht — wenn sie dafür in einen Service muss, sag mir das vorher.

Löschung erfordert Passwortbestätigung und widerruft alle Tokens.

---

## Schritt 5 — Fehlerformat und Limits

Einheitlich für **alle** API-Antworten, auch 404 und 500:

```json
{ "error": { "code": "validation_failed", "message": "…", "fields": {} } }
```

`code` ist maschinenlesbar und stabil, `message` ist deutsch und darf sich
ändern. Umsetzung in `bootstrap/app.php` über `withExceptions`, nur für
API-Pfade — die Web-Fehlerseiten bleiben, wie sie sind.

Rate Limiting pro Nutzer **und** pro IP (A9). Schreibende Endpoints
strenger als lesende.

---

## Schritt 6 — Tests

Pest, Feature-Tests. Mindestens:

- Login liefert Token, Logout widerruft genau dieses eine
- Gast kann lesen, aber nicht schreiben und nicht voten
- Doppelvote wird abgelehnt
- Beitrag nach 48 h nimmt keine Stimme mehr, aber einen Kommentar
- Entwurf ist für fremde Konten nicht abrufbar
- `DELETE /api/v1/account` löscht tatsächlich und widerruft Tokens
- Fehlerformat stimmt bei 401, 404, 422 und 429
- Kein Feld in der JSON-Antwort, das nicht im Vertrag steht (Datensparsamkeit, A11)

---

## Ausdrücklich nicht Teil dieses Auftrags

- **Kein** Blockieren/Stummschalten von Nutzern. Apple verlangt das nach
  Guideline 1.2, aber es kollidiert mit der Regel „keine Personen-Features".
  Diese Entscheidung steht noch aus — nicht vorwegnehmen.
- **Keine** KI-Analyse oder -Prüfung von Nutzertexten
- **Keine** personalisierte oder beliebtheitsbasierte Standardsortierung
- **Keine** neuen Drittdienste ohne Eintrag in `docs/drittdienste.md`
- **Keine** Umbenennung von `agree_count` / `dissent_count`

---

## Definition of Done

- `php artisan route:list --path=api` zeigt alle Endpoints unter `/api/v1/`
- Pint, Larastan Level 6 und Pest laufen grün
- `docs/api-v1.md` beschreibt jeden Endpoint mit Beispiel-Request und
  -Response — das ist die Vorlage, gegen die die iOS-App gebaut wird
- Alle Migrationen haben ein funktionierendes `down()`
- Am Ende: Liste aller Regelkonflikte und offenen Entscheidungen, die dir
  unterwegs aufgefallen sind
