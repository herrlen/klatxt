# API v1

> Der Vertrag nach A9 der Entwicklerregeln. Diese Datei ist die Vorlage, gegen
> die die iOS- und Android-Clients gebaut werden — nicht eine Beschreibung
> dessen, was der Server gerade zufällig tut.
>
> Was hier steht, ist zugesagt. Was nicht hier steht, ist es nicht: ein Feld,
> das in einer Antwort auftaucht, aber in dieser Datei fehlt, ist ein Fehler
> im Server und kein Fund für den Client.

## Grundsätzliches

| | |
|---|---|
| Basis | `https://klatxt.de/api/v1/` |
| Format | JSON, `snake_case`, Zeitangaben **ISO 8601 UTC** |
| Auth | Laravel Sanctum, `Authorization: Bearer <token>` |
| Paginierung | cursorbasiert (`?cursor=`) — eine begründete Ausnahme, siehe Kommentare |
| Versionierung | im Pfad. Breaking Changes bekommen `/api/v2/`, kein stilles Umbauen |

Die Version wird nicht über einen Header ausgehandelt. Eine URL lässt sich
aufrufen, protokollieren und in eine Fehlermeldung schreiben; ein Header nicht.

**Web und App können dasselbe** (A9). Jede Handlung, die im Browser geht,
geht auch hier — und umgekehrt. Eine Funktion, die es nur auf einer Seite
gibt, wäre eine zweite Wahrheit: dieselbe Person dürfte im Browser mehr als
in der App.

Das gilt auch für die Grenzen dahinter: Zeichenlängen, Bewertungsfenster,
Sortierungen und Rate Limits kommen aus `config/klatxt.php` — dieselben
Zahlen, dieselben Regeln. Die API ist nie großzügiger als das Formular.

`tests/Feature/ApiParitaetTest.php` hält die Zuordnung fest und fällt, wenn
eine Web-Route ohne Gegenstück dazukommt. Was in einer App keine Entsprechung
hat, steht dort namentlich mit Grund — siehe „Was es hier bewusst nicht gibt".

---

## Fehlerformat

Einheitlich für **jede** Antwort mit Statuscode ≥ 400, auch für 404 und 500:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "die eingaben stimmen so nicht.",
    "fields": {
      "title": ["ohne titel geht es nicht."],
      "body": ["der beitrag ist noch leer."],
      "topic": ["wähle ein thema - genau eines."]
    }
  }
}
```

`code` ist maschinenlesbar und **stabil**. Danach wird verzweigt.
`message` ist deutsch und darf sich jederzeit ändern. **Clients werten
`message` nie aus.**
`fields` steht nur bei Validierungsfehlern — nicht als leeres Objekt bei jedem
404.

### Die Codes

| Code | Status | Bedeutung |
|---|---|---|
| `validation_failed` | 422 | Eingaben abgelehnt, `fields` nennt die Felder |
| `unauthenticated` | 401 | Kein oder ungültiges Token |
| `forbidden` | 403 | Angemeldet, aber nicht berechtigt |
| `email_unverified` | 403 | Adresse nicht bestätigt — Schreiben gesperrt, Lesen offen |
| `consent_required` | 403 | Rechtstexte geändert, erneute Zustimmung nötig |
| `account_suspended` | 403 | Konto gesperrt, Begründung unter `/gesperrt` |
| `voting_closed` | 422 | Bewertungsfenster abgelaufen |
| `votable_missing` | 409 | Bewertetes Objekt existiert nicht mehr |
| `query_too_short` | 422 | Suchbegriff unter 3 Zeichen |
| `cannot_follow_self` | 422 | Sich selbst folgen geht nicht |
| `cannot_block_self` | 422 | Sich selbst blockieren geht nicht |
| `blocked_by_author` | 403 | Der Beitragsautor hat dieses Konto blockiert |
| `not_found` | 404 | Gibt es nicht — oder darf dieses Konto nicht sehen |
| `gone` | 410 | Gab es, ist endgültig weg |
| `method_not_allowed` | 405 | Falsche HTTP-Methode auf dieser Adresse |
| `too_many_requests` | 429 | Rate Limit, `Retry-After` beachten |
| `server_error` | 500 | Fehler bei uns |

Drei verschiedene 403-Codes sind Absicht: für den Client sind es drei
verschiedene Situationen mit drei verschiedenen nächsten Schritten.

**Jeder dieser Codes hat einen Ausgang**, und der liegt in der API — nicht im
Browser:

| Code | Weg heraus |
|---|---|
| `email_unverified` | `POST /auth/email/resend` |
| `consent_required` | `GET` und `POST /consent` |
| `account_suspended` | Grund und Ende stehen in `GET /auth/me` unter `suspension` |

Ein Fehler, dessen Lösung nur im Browser läge, wäre eine Sackgasse — und
genau die zweite Wahrheit, die A9 ausschließt.

**429 wird mit Backoff behandelt, nie mit sofortigem Retry-Loop.** Der Header
`Retry-After` steht in der Antwort.

---

## Rate Limits

Pro Konto **und** pro IP (A9). Eine reine Kontogrenze ließe sich durch
Abmelden umgehen; eine reine IP-Grenze bremst hinter einem Mobilfunk-NAT alle
gemeinsam aus. Gäste laufen nur über die IP-Grenze.

| Endpunktklasse | Grenze |
|---|---|
| Lesen | 120/min je IP, 240/min je Konto |
| Login | 5/min je IP |
| Registrieren | 3/h je IP |
| Beitrag schreiben | 10/Tag je Konto |
| Kommentar schreiben | 60/h je Konto |
| Stimme | 120/h je Konto |
| Meldung | 5/h je IP |
| Datenexport | 6/h je Konto, 12/h je IP |

Die Zahlen sind dieselben wie im Web. Dieselbe Handlung darf über die App
nicht öfter gehen als über das Formular.

---

## Auth

### `POST /api/v1/auth/register`

```json
{
  "pseudonym": "seitenblick",
  "email": "jemand@example.net",
  "password": "ein hinreichend langes passwort",
  "age_confirmed": true,
  "terms_accepted": true,
  "device_name": "iPhone"
}
```

`age_confirmed` und `terms_accepted` sind **Pflicht**. Art. 8 DSGVO setzt die
Altersgrenze bei 16 Jahren, und ein Konto ohne Einwilligungsnachweis wäre eine
Verarbeitung ohne belegbare Rechtsgrundlage. Beide werden mit Zeitstempel und
gehashter IP protokolliert.

`201` mit demselben Körper wie `login`. Die Bestätigungsmail geht sofort
hinaus.

### `POST /api/v1/auth/login`

```json
{ "email": "jemand@example.net", "password": "…", "device_name": "iPhone" }
```

```json
{
  "data": {
    "token": "2|klatxt_zB11Eqb7y4oNwYXBGBwoeTgmTzXL56MDj9fBybJub4ff1480",
    "token_type": "Bearer",
    "expires_at": "2026-10-25T05:55:55+00:00",
    "user": {
      "pseudonym": "seitenblick",
      "email": "jemand@example.net",
      "email_verified": true,
      "suspended": false,
      "registered_at": "2026-08-26T05:55:55+00:00"
    }
  }
}
```

Der Klartext des Tokens ist **genau hier einmal** zu sehen; gespeichert wird
nur sein Hash. Es gibt keine Funktion, ihn erneut anzuzeigen — wer ihn
verliert, meldet sich neu an.

`expires_at` steht in der Antwort und wird **nicht vom Client gerechnet**. Die
Gültigkeit sind derzeit 60 Tage; ein Client, der diese Zahl kennt, rechnet beim
nächsten Wert falsch.

**Ein unbestätigtes Konto bekommt ein Token.** Das ist die Web-Regel: dort ist
man nach dem Registrieren angemeldet und darf lesen, bewerten und sein Konto
verwalten — nur nicht schreiben. Das Schreibrecht hängt an der Bestätigung,
nicht am Token. Ein Client prüft `user.email_verified` und blendet das
Schreiben aus, statt auf einen `403` zu warten.

Falsche Zugangsdaten → `422` mit `validation_failed` am Feld `email`. Die
Meldung nennt **nicht**, welcher Teil falsch war.

### `POST /api/v1/auth/logout`

Widerruft **genau das benutzte Token**. Wer sich auf dem Telefon abmeldet,
bleibt auf dem Tablet angemeldet. Alle Token widerruft nur die Kontolöschung.

```json
{ "data": { "revoked": true } }
```

### `GET /api/v1/auth/me`

Das eigene Konto — derselbe `user`-Block wie beim Login. Die E-Mail-Adresse
steht **nur** hier und nie in einem fremden Profil.

Bei einem gesperrten Konto kommt `suspension` dazu, mit `reason` und `until`
(`null` bei unbefristeter Sperre). Der Grund steht hier, weil die App ihn
sonst nirgends herbekäme — im Web führt die Sperre auf `/gesperrt`, und diese
Seite kann eine App nicht anzeigen. Ein Fehlercode ohne Begründung ist von
Willkür nicht zu unterscheiden.

### `POST /api/v1/auth/email/resend`

Die Bestätigungsmail noch einmal schicken. Ohne diesen Weg wäre
`email_unverified` eine Sackgasse: die App wüsste, dass die Adresse
unbestätigt ist, könnte die Mail aber nicht anfordern.

```json
{ "data": { "sent": true, "email_verified": false } }
```

Bei bereits bestätigter Adresse: `sent: false`, `email_verified: true` — kein
Fehler, nur die Auskunft über den Zustand.

### `POST /api/v1/auth/password/forgot`

```json
{ "email": "jemand@example.net" }
```

**Die Antwort ist immer dieselbe**, egal ob es die Adresse gibt — sonst wird
der Endpunkt zum Verzeichnis registrierter Adressen. Einzige Ausnahme ist die
Drosselung: die schlägt durch, sonst läuft ein Client in eine Schleife, weil
ihm jeder Versuch als Erfolg gemeldet wird.

### `POST /api/v1/auth/password/reset`

```json
{
  "token": "aus der mail",
  "email": "jemand@example.net",
  "password": "…",
  "password_confirmation": "…"
}
```

**Widerruft alle Token.** Wer sein Passwort zurücksetzt, tut das oft, weil ein
fremdes Gerät Zugriff hatte; ein Token, das den Reset überlebt, wäre genau der
Zugang, den er schließen soll.

Gibt **kein** neues Token zurück — nach dem Zurücksetzen meldet man sich an.
Ein Endpunkt, der ohne Anmeldung ein gültiges Token ausgäbe, wäre ein zweiter
Login-Weg mit einem Geheimnis aus einer Mail.

### `GET /api/v1/consent` · `POST /api/v1/consent`

Erneute Zustimmung nach einer Änderung der Rechtstexte. Ohne diesen Weg wäre
`consent_required` eine Sackgasse.

```json
{
  "data": {
    "outstanding": [
      { "document": "terms", "version": "2.0", "changes": "was sich geändert hat" }
    ]
  }
}
```

`changes` gehört dazu und wird nicht weggelassen: eine erneute Zustimmung ohne
Angabe, was anders ist, ist eine Zumutung.

`POST` mit `{"accepted": true}` — `accepted` ist Pflicht und muss wahr sein.
Eine Zustimmung, die der Client stillschweigend mitschickt, wäre keine.

---

## Lesen

Alle Lese-Endpunkte sind **ohne Token erreichbar**. klatxt ist öffentlich; eine
API, die zum Lesen ein Token verlangt, wäre strenger als die Website.

Ist ein Token da, kommt zusätzlich `my_vote` mit — die eigene Stimme. Bei
Gästen **fehlt das Feld**, statt `null` zu sein: so bleiben „nicht angemeldet"
und „angemeldet, aber nicht abgestimmt" unterscheidbar.

### `GET /api/v1/posts`

| Parameter | Werte |
|---|---|
| `sort` | `umstritten`, `neu`, `alt`, `like`, `dislike` |
| `topic` | Slug eines Themas |
| `cursor` | Cursor aus `meta.next_cursor` |

Ohne `sort` gilt die Voreinstellung aus `config('klatxt.sorts.default')` —
derzeit `neu`. Ein **unbekannter Wert fällt auf die Voreinstellung zurück**
statt einen Fehler zu erzeugen; dieselbe Regel wie im Web. Ein unbekanntes
`topic` dagegen ergibt `404`: sonst bekäme ein Client auf `?topic=tippfehler`
ungefiltert alles und hielte es für das Thema.

**Keine Personalisierung.** Alle Konten sehen bei gleicher Sortierung dieselbe
Liste, und es wird nicht mitgeschrieben, wer was liest. Das ist eine
Datenschutzentscheidung (A11), keine fehlende Funktion — sie ist nicht als
Verbesserungsvorschlag gemeint.

Entwürfe, entfernte und zurückgezogene Beiträge stehen in keiner Liste.

### `GET /api/v1/posts/{slug}`

```json
{
  "data": {
    "slug": "anwohnerparken-zu-subventionieren-ist-umverteilung-nach-oben",
    "title": "Anwohnerparken zu subventionieren ist Umverteilung nach oben",
    "body": "Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, …",
    "author": { "pseudonym": "hallenbad" },
    "topic": { "name": "Politik", "slug": "politik" },
    "digital_source_type": null,
    "agree_count": 0,
    "dissent_count": 0,
    "comment_count": 2,
    "controversy": 0,
    "voting_open": true,
    "votes_close_at": "2026-08-28T05:55:55+00:00",
    "published_at": "2026-08-26T05:55:55+00:00",
    "edited_at": null,
    "my_vote": null
  }
}
```

**`author` kann `null` sein.** Nach einer Kontolöschung bleibt der Beitrag
anonym stehen. Der Client muss diesen Fall können — es gibt bewusst keinen
Platzhalternamen.

**`digital_source_type` ist eine Angabe der schreibenden Person, kein Befund
der Plattform.** klatxt prüft nichts nach und kennzeichnet nichts von sich
aus. Werte: `human`, `ai_assisted`, `ai_generated` — oder `null`.

`null` heißt **„nicht gesagt"** und nicht „selbst geschrieben". Ein Client, der
daraus `human` macht, erfindet eine Aussage. Bei `null` gehört an den Beitrag
nichts, auch kein Platzhalter. Ist ein Wert gesetzt, zeigt der Client ihn als
das an, was er ist: eine Angabe der schreibenden Person.

Der Anlass ist Art. 50 Abs. 4 KI-VO. Die Offenlegungspflicht trifft die
schreibende Person, nicht die Plattform; die API trägt die Angabe nur weiter.

**`agree_count`, `dissent_count` und `controversy`** kommen aus
denormalisierten Spalten, nie aus einem `COUNT` (A10).

`controversy` misst **Reibung, nicht Beliebtheit**. Der höchste Wert liegt bei
etwa 50/50, nicht bei durchgängiger Zustimmung. Wer daraus eine Bestenliste
baut, hat das Produkt missverstanden.

**`voting_open` und `votes_close_at`** sagen dem Client den Zustand des
Bewertungsfensters, **bevor** er etwas versucht. Ein fehlgeschlagener Aufruf
ist nicht der vorgesehene Weg, das Fenster kennenzulernen. Die Frist ist
serverseitig gesetzt, für alle Betrachter identisch und startet pro Besucher
nicht neu.

Ein Entwurf ist über die API nicht abrufbar — er hat keinen Slug. Fremde
Entwürfe ergeben `404`, nicht `403`: ein `403` wäre die Auskunft, dass es
diesen Beitrag gibt.

### `GET /api/v1/posts/{slug}/comments`

Der Thread **als Baum**, nicht als flache Liste:

```json
{
  "data": [
    {
      "id": 1,
      "position": "1",
      "depth": 1,
      "body": "Die Flaeche ist knapp, der Preis dafuer ist es nicht. …",
      "author": { "pseudonym": "seitenblick" },
      "stance": "dissent",
      "agree_count": 0,
      "dissent_count": 0,
      "controversy": 0,
      "voting_open": true,
      "votes_close_at": "2026-08-28T05:55:55+00:00",
      "created_at": "2026-08-26T05:55:55+00:00",
      "my_vote": null,
      "replies": [
        {
          "id": 2,
          "position": "1.1",
          "depth": 2,
          "body": "Genau das ist der Punkt: knapp und trotzdem verschenkt.",
          "author": { "pseudonym": "hallenbad" },
          "stance": "agree",
          "replies": []
        }
      ]
    }
  ],
  "meta": { "page": 1, "pages": 1, "per_page": 50 }
}
```

Die Verschachtelung steht **im JSON** und wird nicht vom Client geraten. Eine
flache Liste mit `parent_id` wäre kürzer und würde jeden Client zwingen, den
Baum selbst zu bauen — in jeder App noch einmal, jedes Mal etwas anders.

`position` ist die Monospace-Nummer aus dem Materialized Path. Sie steht bei
klatxt an der Stelle, wo andere Plattformen ein Profilbild zeigen. **Es gibt
keine Avatare** (A3), also auch kein Feld dafür.

`stance` ist `agree`, `dissent`, `question` oder `null` — abhängig davon, ob
`klatxt.features.stance_selector` an ist.

**Dieser Endpunkt paginiert über `?seite=`, nicht über `?cursor=`.** Das ist
die einzige Abweichung von A9 in dieser API und sie ist begründet: eine Seite
ist hier keine Menge von Zeilen, sondern eine Menge **vollständiger Stränge**.
Ein Cursor über einen Baum müsste entweder mitten in einem Strang schneiden —
dann steht eine Antwort ohne die Frage da, auf die sie antwortet — oder die
Wurzeln zählen, und dann ist er eine Seitenzahl mit anderem Namen. Die
Seitengröße ist dieselbe wie im Web (`klatxt.comments_per_page`, derzeit 50),
damit `/{slug}/seite/2` und `?seite=2` dieselben Stränge zeigen.

### `GET /api/v1/topics`

```json
{ "data": [ { "slug": "bildung", "name": "Bildung" }, … ] }
```

Zwölf kuratierte Themen aus `config/klatxt.php`. Kein Freitext, keine
nutzergenerierten Themen, **keine Hashtags** (A3). Ein Beitrag gehört zu genau
einem Thema.

Ohne Paginierung — es sind zwölf. Und **ohne Beitragszahl je Thema**: das wäre
eine Rangliste der Themen und damit eine Beliebtheitssortierung durch die
Hintertür.

### `GET /api/v1/topics/{slug}/posts`

Dieselbe Liste wie `/posts?topic=…`, unter der Adresse des Themas. Beide gibt
es, weil beide gebraucht werden: der Filter für einen Wechsel in der Liste, die
Adresse für einen Einstieg von außen.

### `GET /api/v1/profiles/{pseudonym}`

```json
{
  "data": {
    "pseudonym": "hallenbad",
    "registered_at": "2026-08-26T05:55:55+00:00",
    "stats": {
      "posts": 1,
      "comments": 1,
      "replies_received": 2,
      "ratings_received": 0,
      "topics": ["Politik"]
    }
  }
}
```

**Keine E-Mail-Adresse.** Datensparsamkeit ist Feature, nicht Auflage (A11).

**Kein Karma, keine Punkte, keine Followerzahl, kein Avatar** (A3). Diese
Felder fehlen nicht — sie sind ausgeschlossen. `ratings_received` zählt
Zustimmung und Widerspruch **zusammen**; die Differenz wäre Karma und ließe
sich zu einer Rangliste addieren.

Es gibt **keinen Endpunkt**, der Follower oder Gefolgte auflistet. Folgen ist
seit dem 8. August 2026 erlaubt, eine sichtbare Followerzahl nicht.

### `GET /api/v1/archive`

Beiträge, deren Stand feststeht. Sortiert nach dem eingefrorenen
Umstrittenheitswert — nach Abschluss rechnet ihn niemand mehr neu, weil keine
Stimme mehr dazukommt. Cursor-paginiert wie `/posts`.

### `GET /api/v1/search`

| Parameter | |
|---|---|
| `q` | Suchbegriff, **mindestens 3 Zeichen** |

```json
{
  "data": {
    "posts": [ … ], "comments": [ … ], "topics": [ … ],
    "people": [ { "pseudonym": "hallenbad" } ]
  },
  "meta": { "query": "anwohnerparken", "total": 3, "min_length": 3 }
}
```

Unter drei Zeichen: `422` mit `query_too_short` — nicht eine leere
Trefferliste. Der Client soll „nichts gefunden" von „so kann ich nicht
suchen" unterscheiden können.

Zu Konten steht **nur das Pseudonym** — eine Trefferliste ist kein Ort für
Kennzahlen an einer Person. Was jemand sucht, wird nicht gespeichert und
nicht an die Reichweitenmessung weitergegeben (A11).

### `GET /api/v1/legal`

Pflichtangaben nach § 5 DDG, die geltenden Fassungen und die Adressen der
Rechtstexte. Ohne Token erreichbar: die Bedingungen muss lesen können, wer
noch kein Konto hat — er soll ihnen ja zustimmen.

```json
{
  "data": {
    "operator": { "name": "…", "address": "…", "email": "…", "representative": "…", "register": "…", "vat_id": "…" },
    "versions": { "terms": "1.0", "privacy": "1.0" },
    "documents": {
      "imprint": "https://klatxt.de/impressum",
      "privacy": "https://klatxt.de/datenschutz",
      "terms": "https://klatxt.de/nutzungsbedingungen",
      "guidelines": "https://klatxt.de/richtlinien",
      "contact": "https://klatxt.de/kontakt"
    },
    "suspension_notice": "https://klatxt.de/gesperrt"
  }
}
```

**Bewusst kein Volltext.** Die Texte sind HTML mit Überschriften, Absätzen und
Verweisen untereinander; als JSON-Zeichenkette ausgeliefert würde sie jede App
neu formatieren — und beim nächsten Absatz anders. Die App zeigt sie unter
ihrer Web-Adresse. Das ist derselbe Text, nicht ein zweiter.

Die Anbieterkennzeichnung steht dagegen als Daten drin: sie muss **in der App
selbst** stehen, nicht nur hinter einem Link. `representative` ist der Name
des Inhabers (zugleich verantwortlich nach § 18 Abs. 2 MStV), `register` nennt
Registergericht und Registernummer durch Komma getrennt.

---

## Schreiben

Alle schreibenden Endpunkte verlangen: gültiges Token **und** bestätigte
Adresse **und** ein nicht gesperrtes Konto **und** aktuelle Zustimmung zu den
Rechtstexten. Jede dieser Hürden hat ihren eigenen Fehlercode.

### `POST /api/v1/posts`

```json
{
  "title": "Anwohnerparken zu subventionieren ist Umverteilung nach oben",
  "body": "Wer zwoelf Quadratmeter oeffentliche Flaeche mietet, …",
  "topic": "politik",
  "digital_source_type": null,
  "status": "published"
}
```

`status` ist `published` (Voreinstellung) oder `draft`.

| Feld | Grenzen |
|---|---|
| `title` | 15–120 Zeichen |
| `body` | 200–5000 Zeichen |
| `topic` | Slug aus `/topics`, Pflicht beim Veröffentlichen |
| `digital_source_type` | `human`, `ai_assisted`, `ai_generated` oder `null` — freiwillig |

**`digital_source_type` wird nie vorbelegt.** Wer das Feld wegläßt, hat nichts
gesagt, und der Server macht daraus kein `human`. Ein Client, der beim
Schreiben eine Vorauswahl trifft, legt der schreibenden Person eine Aussage in
den Mund.

Gezählt wird über `mb_strlen`, nicht in Bytes. Die Zahlen stehen in
`config/klatxt.php` und gelten identisch in Datenbank, Server-Validierung und
jedem Client. **Die Server-Validierung ist die Wahrheit** — ein Client, der
großzügiger prüft, produziert nur `422`.

Ein Entwurf darf unvollständig sein (kein Thema, unter der Mindestlänge). Er
bekommt **keinen Slug** und ist über die API nicht abrufbar — er hat keine
öffentliche Adresse, die man teilen könnte.

`201` mit dem Beitrag.

### `PATCH /api/v1/posts/{slug}`

Nur den eigenen Beitrag. `title`, `body` und `topic` sind Pflicht, mit den
vollen Grenzen — ein veröffentlichter Beitrag fällt nicht auf Entwurfsniveau
zurück, nur weil er bearbeitet wird.

**`digital_source_type` ist hier optional und verhält sich anders als die
drei:** fehlt das Feld, bleibt die bestehende Angabe stehen; steht es mit
`null` da, wird sie zurückgenommen. Ein `PATCH` korrigiert, er ersetzt nicht —
ohne diese Unterscheidung wäre jede Titelkorrektur zugleich ein stilles
Zurücknehmen der Auskunft. Eine geänderte Angabe setzt `edited_at`, auch wenn
sich am Text kein Wort ändert: die Auskunft richtigzustellen ist eine
Bearbeitung.

**Der Slug ändert sich nie**, auch nicht bei einer Titeländerung. Nach der
Veröffentlichung ist er unveränderlich (F3): sonst bräche jede geteilte URL —
und geteilte URLs sind bei klatxt das einzige Verbreitungsmittel, weil
Nutzerlinks nicht klickbar sind.

`published_at` und die Stimmen bleiben ebenfalls unangetastet. Eine Korrektur
setzt keine Bewertung zurück. `edited_at` wird gesetzt, aber nur wenn sich
tatsächlich etwas geändert hat.

### `POST /api/v1/posts/{slug}/comments`

```json
{
  "body": "Die Flaeche ist knapp, der Preis dafuer ist es nicht.",
  "stance": "dissent",
  "parent_id": null
}
```

| Feld | Grenzen |
|---|---|
| `body` | **3**–2000 Zeichen |
| `stance` | `agree`, `dissent`, `question` — Pflicht, solange der Umschalter an ist |
| `parent_id` | `id` einer Antwort **desselben** Beitrags, oder `null` |

Die Untergrenze ist **3**, nicht 2: kurze Zustimmung bleibt erlaubt, aber bei
zwei Zeichen lässt sich nicht mehr unterscheiden, ob jemand geantwortet oder
das Feld gestreift hat.

Eine `parent_id`, die zu einem anderen Beitrag gehört, ergibt `404`.

**Antworten bleiben nach Ablauf des Bewertungsfensters möglich.** Geschlossen
wird die Bewertung, nicht die Diskussion.

`201` mit der Antwort samt ihrer `position`.

### `POST /api/v1/posts/{slug}/votes`

Die Stimme am Beitrag. **Das ist der Weg für Beiträge** — nicht `POST /votes`.

```json
{ "value": "dislike" }
```

Antwort wie bei `POST /votes` (siehe unten), einschließlich der `id` der
Stimme für ein späteres `DELETE`.

Der Grund für eine eigene Adresse ist kein Geschmack, sondern eine Lücke:
`POST /votes` verlangt `votable_id` als Zahl, und `PostResource` liefert
bewusst **keine** `id` — der Slug ist die Adresse des Beitrags. Ein Client,
der nur diese API kennt, hatte den Schlüssel damit nie in der Hand und konnte
einen Beitrag überhaupt nicht bewerten. Am Kommentar ging es, dort steht die
`id` in der Antwort.

Die `id` nachträglich in `PostResource` aufzunehmen wäre der andere Weg
gewesen. Dagegen sprach die Begründung, die dort schon steht: eine zweite
Kennung neben dem Slug wird früher oder später als zweite Adresse benutzt.

Die Bauart ist außerdem nicht neu — `POST /api/v1/posts/{slug}/comments` hängt
genauso am Slug.

Entwurf, entfernter oder zurückgezogener Beitrag: `404`, nicht `403`. Ein
`403` wäre die Auskunft, dass es diesen Beitrag gibt.

### `POST /api/v1/votes`

Für **Kommentare**. Beiträge gehen über die Adresse oben.

```json
{ "votable_type": "comment", "votable_id": 42, "value": "dislike" }
```

`votable_type` ist `post` oder `comment` — für Beiträge ist der Wert `post`
zwar weiterhin gültig, aber praktisch unerreichbar, weil die dazugehörige `id`
nirgends in dieser API steht. `value` ist `like` oder `dislike` —
sichtbar heißt das „zustimmung" und „widerspruch", im Code stehen die
englischen Werte (A2 gilt für die Oberfläche, A13 für den Code).

```json
{
  "data": {
    "id": 1,
    "value": "dislike",
    "agree_count": 0,
    "dissent_count": 1,
    "controversy": 0
  }
}
```

**Umschalt-Semantik:** dieselbe Richtung erneut zu senden **nimmt die Stimme
zurück**. Dann ist `value` gleich `null` und der Status `200` statt `201`. Was
gilt, steht in der Antwort — der Client muss nicht raten, was sein Aufruf
bewirkt hat.

**Ein Vote pro Konto und Objekt**, erzwungen über einen Unique-Index in der
Datenbank, nicht erst in der Anwendungsschicht.

Nach Ablauf des Fensters: `422` mit `voting_closed`. Das gilt **auch für die
Rücknahme** — nach Ablauf steht der Stand fest, und „fest" heißt auch, dass
eine abgegebene Stimme nicht mehr verschwindet.

Bewertungen sind stumm: keine Benachrichtigung an die bewertete Person, kein
Punktestand am Konto.

### `DELETE /api/v1/votes/{id}`

Nimmt die eigene Stimme zurück. **Idempotent** — anders als ein zweiter
`POST` mit derselben Richtung. Wer ihn nach einem Verbindungsabbruch
wiederholt, stimmt nicht versehentlich erneut ab.

Eine fremde Stimme ergibt `404`, nicht `403`: sonst ließe sich durch Abzählen
ermitteln, wie viel insgesamt abgestimmt wurde.

### `PATCH /api/v1/drafts/{id}`

Einen Entwurf bearbeiten. Eigener Weg neben `PATCH /posts/{slug}`, und zwar
notgedrungen: ein Entwurf hat keinen Slug — er hat auch keine öffentliche
Adresse, die man teilen könnte — und wäre über eine Slug-Route gar nicht
adressierbar. Das Web macht es genauso (`/bearbeiten/{post:id}`).

Felder wie bei `POST /posts`. Mit `"status": "published"` wird der Entwurf im
selben Aufruf veröffentlicht; dann greifen die vollen Grenzen und das Thema
ist Pflicht.

### `DELETE /api/v1/posts/{slug}`

Den eigenen Beitrag löschen oder zurückziehen — welcher der beiden Fälle
eintritt, entscheidet sich am Vorhandensein von Antworten:

```json
{ "data": { "deleted": false, "withdrawn": true, "was_draft": false } }
```

**Ohne Antworten** verschwindet der Beitrag ganz — es hängt nichts daran, was
zerfallen könnte. **Mit Antworten** bleibt der Strang stehen und nur der
eigene Text geht: ein gelöschter Beitrag würde jede Antwort darunter sinnlos
machen, obwohl die anderen ihre Texte behalten wollen.

Der Client soll das dem Nutzer **vorher** sagen können — deshalb steht beides
in der Antwort und nicht nur ein „ok".

### `POST` · `DELETE /api/v1/profiles/{pseudonym}/follow`

Folgen und Entfolgen (A3, seit dem 8. August 2026). Und zwar nur das:

```json
{ "data": { "following": true } }
```

**Keine Followerzahl, keine Listen, keine Sortierung darauf.** Eine sichtbare
Followerzahl ist ein Punktestand, ein Folgen-Feed ist eine
Beliebtheitssortierung — beides stellt Reichweite über Strittigkeit. Wer diese
Grenze verschieben will, ändert A3 zuerst.

Sich selbst folgen: `422` mit `cannot_follow_self`.

### `POST` · `DELETE /api/v1/profiles/{pseudonym}/block`

Blockieren und Blockade aufheben (A3, seit dem 26. August 2026). **Der
Endpunkt, ohne den es keine iOS-App gibt** — Apple Guideline 1.2 verlangt ihn
für Apps mit nutzergenerierten Inhalten.

```json
{ "data": { "blocked": true } }
```

Was das Blockieren tut: die Antworten des blockierten Kontos kommen im Thread
mit `"blocked": true` und `"body": null`; das blockierte Konto kann nicht mehr
auf die Beiträge des blockierenden antworten (`403`, `blocked_by_author`).

**Was es ausdrücklich nicht tut** — jede Zeile ist eine Grenze aus A3:

- **Der Widerspruchsbalken bleibt unberührt.** Die Stimme eines blockierten
  Kontos zählt weiter, in jeder Zahl und in jedem Balken. Ließe sich das
  ändern, wäre das Signaturelement durch Blockieren manipulierbar.
- **Keine Benachrichtigung.** Das blockierte Konto erfährt nichts.
- **Keine Zahl, keine Liste.** Es gibt keinen Endpunkt, der Blockaden auflistet,
  und keinen Weg herauszufinden, wer einen selbst blockiert hat.
- **Es löscht nichts.** Für alle anderen bleibt alles stehen.
- **Es ersetzt keine Meldung.** Blockieren richtet sich an das eigene Erleben,
  Melden an uns — nur Letzteres führt zu einer Prüfung nach Art. 16 DSA.

Sich selbst blockieren: `422` mit `cannot_block_self`.

### `POST /api/v1/reports`

Notice-and-Action nach Art. 16 DSA. **Ohne Konto möglich** — das
Meldeverfahren steht jedem offen, auch jemandem, der hier nichts geschrieben
hat.

```json
{
  "reportable_type": "post",
  "reportable_id": 42,
  "category": "hate_speech",
  "reason": "Die Begründung, mindestens 30 Zeichen lang.",
  "email": "rueckmeldung@example.net"
}
```

`category`: `illegal_content`, `hate_speech`, `harassment`, `copyright`,
`personal_data`, `other`.

`reason`: 30–2000 Zeichen. Die Untergrenze ist keine Hürde, sondern Art. 16
Abs. 2 lit. a — verlangt ist eine „hinreichend begründete Erläuterung". Eine
Meldung ohne Begründung lässt sich weder prüfen noch begründet bescheiden.

`email` nur für nicht angemeldete Meldende; bei angemeldetem Konto wird das
Feld ignoriert.

```json
{
  "data": {
    "reference": "M-7QK2PX9A",
    "status": "open",
    "submitted_at": "2026-08-26T05:55:55+00:00"
  }
}
```

`reference` ist das Aktenzeichen (`M-` plus acht Zeichen) — die einzige
Angabe, mit der die meldende Person auf ihren Vorgang verweisen kann.

> ⚠️ **Dieser Endpunkt hat kein Gegenstück im Web.** Siehe „Offene
> Entscheidungen".

---

## Konto

### `GET /api/v1/account`

Die eigenen Listen — dieselben Reiter wie unter `/konto` im Web.

| `?list=` | |
|---|---|
| `posts` (Voreinstellung) | eigene veröffentlichte Beiträge |
| `drafts` | eigene Entwürfe |
| `comments` | eigene Antworten |
| `replies` | Antworten auf den eigenen Beiträgen |
| `ratings` | selbst Bewertetes |

**Entwürfe stehen nur hier.** Sie haben keinen Slug und tauchen in keiner
öffentlichen Liste auf — ohne diesen Endpunkt wären sie über die API
unsichtbar.

Seitenweise über `?seite=`, mit `meta.page`, `meta.pages`, `meta.total`.

### `GET` · `PUT /api/v1/account/topics`

Themen im Abo (A3, seit dem 23. August 2026). Ein Konto hakt Themen an und
bekommt **einmal täglich** eine Mail mit den neuen Beiträgen darin.

```json
{ "topics": ["politik", "klima"] }
```

`PUT` und nicht `POST`: der Aufruf beschreibt den Zustand vollständig, nicht
eine Ergänzung. **Eine leere Liste beendet alle Abos.** Adressiert über Slugs,
nicht über ids.

Kein Widerspruch zum Folgen-Verbot, sondern sein Gegenstück: ein Thema gehört
niemandem, jeder Beitrag darin löst dieselbe Mail aus, und es gibt nichts zu
gewichten. Keine Sofortmail je Beitrag, keine Mail auf Beiträge gefolgter
*Personen*, keine sichtbare Abonnentenzahl je Thema.

Der Zeitstempel des Abos ist der Einwilligungsnachweis nach Art. 7 Abs. 1
DSGVO und steht deshalb auch im Datenexport.

### `GET /api/v1/account/export`

Auskunft nach Art. 15 und Datenübertragbarkeit nach Art. 20 DSGVO. Derselbe
Inhalt wie der Download im Web, ohne den `attachment`-Kopf.

Enthält: Konto, Einwilligungen, Beiträge, Kommentare, Stimmen, gefolgte Konten,
abonnierte Themen — und als Klartext die Angaben zu Zwecken, Empfängern und
Speicherdauer, die Art. 15 verlangt.

Nicht enthalten: der gehashte IP-Wert aus dem Einwilligungsnachweis. Er ist
ohne den geheimen Pepper keiner Person zuzuordnen; ihn auszuliefern würde die
Auskunft nicht vollständiger machen, sondern nur den Pepper angreifbarer.

Antwort trägt `Cache-Control: no-store, private`.

### `DELETE /api/v1/account`

```json
{ "password": "…" }
```

Das Passwort ist **Pflicht** — nicht aus Misstrauen, sondern weil ein
unbeaufsichtigtes Gerät sonst genügt, um ein fremdes Konto zu entfernen.

```json
{ "data": { "deleted": true, "reference": "9f8c…-uuid" } }
```

**Löscht wirklich** und widerruft dabei **alle** Token — nicht nur das
benutzte. Ohne diesen Endpunkt blockiert der App-Store-Review nach Guideline
5.1.1; Google Play verlangt dasselbe.

Was passiert: Stimmen werden gelöscht, Beiträge und Kommentare **anonymisiert**
(`user_id` wird `null`, das Pseudonym wird nirgends aufgehoben), Einwilligungen,
Folge-Beziehungen, Themen-Abos und Sitzungen gehen mit. Die Texte bleiben
stehen, weil sonst jeder Strang zerfiele, an dem das Konto beteiligt war —
gestützt auf das berechtigte Interesse an der Integrität öffentlicher
Diskussionen (Art. 6 Abs. 1 lit. f). Das steht so in der Datenschutzerklärung
und muss dem Nutzer **vor** der Löschung angezeigt werden.

`reference` ist die anonyme Vorgangsnummer aus dem Löschprotokoll. Mit ihr kann
die betroffene Person auf den Vorgang verweisen, ohne dass wir sie
identifizieren können.

---

## Was es in dieser API bewusst nicht gibt

Diese Liste ist **kein Backlog**. Fehlt etwas davon, ist das Absicht, und ein
Client sollte es nicht nachbauen.

- **Kein Feld für Profilbild oder Avatar** — an dieser Stelle steht die
  Thread-Position (`1.1.2.1`).
- **Kein Karma, keine Punkte, keine Ränge, keine Badges, keine Bestenliste.**
- **Keine Hashtags** — Themen sind kuratiert.
- **Keine Auto-Verlinkung.** URLs im Nutzertext kommen als roher Text.
  Der Client rendert sie sichtbar, markierbar, kopierbar — **nicht
  anklickbar**, ohne Vorschau.
- **Keine personalisierte oder beliebtheitsbasierte Standardsortierung.**
- **Keine Follower- oder Folgen-Listen**, keine Followerzahl.
- **Keine Benachrichtigung über Bewertungen.**
- **Keine erfundenen Zahlen.** Kein aufgefüllter Zähler, keine simulierte
  Aktivität. Ein manipulierter Balken entwertet das einzige Element, das
  klatxt von allem anderen unterscheidet.
- **Keine KI-Analyse von Nutzertexten** — kein Faktencheck, kein Score, auch
  kein stiller im Hintergrund.
- **Kein Stummschalten.** Blockieren gibt es seit dem 26. August 2026 (siehe
  oben), Stummschalten nicht: es wäre dieselbe Wirkung mit einer zweiten
  Bedienung, und zwei Wege für dieselbe Sache sind einer zu viel.

Und was hier fehlt, weil es in einer App keine Entsprechung hat — nicht, weil
es vergessen wurde:

- **Formularseiten.** Die API nimmt die Daten entgegen, die ein Formular
  sammelt; eine Seite, die Felder zeigt, hat hier nichts zu suchen.
- **Der Darstellungsschalter.** Eine App bringt ihr eigenes Aussehen mit.
- **Sitemap, robots.txt, Vorschaubilder, IndexNow.** Suchmaschinen lesen das
  Web, nicht die API — die steht sogar in der robots-Sperrliste.
- **Die Moderationsoberfläche.** Eine Oberfläche für sehr wenige Konten, am
  Rechner benutzt. Ihr Fehlen ist eine Entscheidung, keine Lücke.
- **Der Widerspruch gegen die Reichweitenmessung.** `TrackPageView` hängt an
  der `web`-Gruppe; **die API wird nicht gemessen.** Ein Opt-out für eine
  Messung, die nicht stattfindet, wäre eine erfundene Funktion.

Diese Liste steht namentlich in `tests/Feature/ApiParitaetTest.php`. Eine
Ausnahme ohne Begründung ist eine Lücke, die sich als Regel verkleidet.

---

## Offene Entscheidungen

Diese Punkte sind beim Bau der API aufgefallen und **nicht** eigenmächtig
entschieden worden.

### 1. `digital_source_type` — erledigt am 27. August 2026

Beim Bau der API gab es die Spalte nirgends, und sie wurde bewusst nicht
angelegt: A11 verlangt für jedes Feld ein benanntes Nutzungsszenario, und jede
Spalte mit Personenbezug braucht in der Migration einen Kommentar mit Zweck und
Löschfrist. Ohne Festlegung, was das Feld bedeutet und welche Werte es kennt,
ließ sich weder das eine noch das andere schreiben.

**Entschieden und gebaut:** eine **Selbstauskunft der schreibenden Person**,
freiwillig, ohne Vorbelegung, ohne Prüfung durch die Plattform. Werte `human`,
`ai_assisted`, `ai_generated` aus `klatxt.digital_source.available`, `null`
heißt „nicht gesagt". Anlass ist Art. 50 Abs. 4 KI-VO; die Pflicht trifft die
schreibende Person, klatxt stellt das Feld bereit.

Das ist **nicht** der KI-Faktencheck aus A3: der hätte klatxt über einen
fremden Text urteilen lassen. Hier sagt jemand selbst etwas über den eigenen,
und niemand widerspricht. Die Abgrenzung steht als eigener Absatz in A3 und in
`CLAUDE.md`.

Web und App zeigen dasselbe Feld — sonst hätte die App wieder eine Funktion,
die die Website nicht hat.

### 2. Der Meldeweg im Web ist zurück — entschieden

Das Meldeformular war am 8. August 2026 aus dem Web genommen worden;
Meldungen liefen seither über die Kontaktadresse.

Es ist am **26. August 2026 zurückgekommen**, weil die API einen Meldeendpunkt
braucht: A11 nennt Notice-and-Action einen Teil des Produkts, und eine App mit
nutzergenerierten Inhalten braucht einen Meldeweg **in der App** — auf eine
Mailadresse zu verweisen ist dort kein „leicht zugänglicher" Weg im Sinne von
Art. 16 Abs. 1 DSA.

Die damalige Begründung („die Verordnung schreibt kein Formular vor") war
richtig und ist nicht widerlegt, sondern überstimmt: sie galt für ein Web ohne
App.

**Beide Wege bestehen nebeneinander** und führen in dasselbe Verfahren: das
Formular unter jedem Beitrag und jeder Antwort, und die Kontaktadresse für
alle, die kein Formular benutzen wollen. Die Rechtstexte nennen jetzt beide.

### 3. Blockieren — entschieden

Apple verlangt nach Guideline 1.2 für Apps mit nutzergenerierten Inhalten eine
Möglichkeit, missbräuchliche Nutzer zu blockieren. Das kollidierte mit „keine
Personen-Features" aus A3.

**Am 26. August 2026 zugelassen**, in engen Grenzen — A3 wurde dafür zuerst
geändert, so wie es dort für jede Grenzverschiebung vorgeschrieben ist. Die
Grenzen stehen oben beim Endpunkt; die wichtigste ist, dass der
Widerspruchsbalken unberührt bleibt.

Der Preis steht in A3: klatxt hat damit ein Personen-Feature, und wer
blockiert, sieht einen Ausschnitt der Diskussion statt der Diskussion. Genau
deshalb wirkt es nur auf die Anzeige und nie auf die Zahlen.

### 4. Kommentar-Paginierung weicht von A9 ab

`?seite=` statt `?cursor=`, begründet oben beim Endpunkt. Falls das anders
entschieden wird, ändert sich der Vertrag dieses einen Endpunkts.

### 5. Token im Löschprotokoll — erledigt am 27. August 2026

**Entschieden: der Nachweis zählt sie mit.** Ein Token trägt den selbst
vergebenen Gerätenamen („iPhone von Len") und ist damit ein personenbezogenes
Datum; eine Datenart, die im Protokoll fehlt, ist im Nachweis nach Art. 17
nicht gelöscht worden. Die Spalte heißt `tokens_deleted`, Altzeilen behalten
`0` — rückwirkend lässt sich nichts rekonstruieren.

Beim Umsetzen fiel ein Fehler auf, der schwerer wiegt als der Zähler: die
Token wurden **nur im API-Controller** gelöscht. Wer sein Konto über die
Website löschte, ließ sie stehen — `tokenable` ist polymorph und hat keinen
Fremdschlüssel, es räumt also niemand hinterher auf, und die Zeilen samt
Gerätenamen blieben liegen. Eine Löschung, die davon abhängt, welchen Knopf
jemand gedrückt hat, ist keine. Sie steht jetzt in `DeleteUserAccount` und
damit auf beiden Wegen.

### 6. Ein Altbestandsfehler im Datenexport

`ExportUserData` übersetzt die Stimmrichtung mit
`$vote->value === 'agree' ? 'zustimmung' : 'widerspruch'`. Die gespeicherten
Werte heißen seit dem 1. August 2026 aber `like` und `dislike`. Damit dürfte
**jede Stimme im Export als „widerspruch" ausgewiesen werden**.

Außerhalb dieses Auftrags und deshalb **nicht angefasst**. Der API-Export
liefert denselben Inhalt und macht den Fehler damit an einer zweiten Stelle
sichtbar. Gehört korrigiert, bevor die App den Export anbietet.

---

## Abgleich mit A9

| Forderung | Stand |
|---|---|
| Basis `/api/v1/…`, Version im Pfad | ✅ |
| Sanctum, Bearer-Token | ✅ |
| JSON, `snake_case`, ISO 8601 UTC | ✅ |
| Cursor-Paginierung | ✅ für Listen · ⚠️ Kommentare und eigene Listen seitenweise, begründet |
| Web und App können dasselbe | ✅ abgesichert in `ApiParitaetTest` |
| Jeder Fehlercode hat einen Ausgang | ✅ |
| Einheitliches Fehlerformat | ✅ auch für 404 und 500 |
| `DELETE /api/v1/account` löscht wirklich | ✅ |
| Datenexport-Endpoint | ✅ |
| Rate Limiting je Nutzer **und** IP | ✅ |
