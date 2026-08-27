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

**Nutzeroberfläche und API teilen sich alle Grenzen.** Zeichenlängen,
Bewertungsfenster, Sortierungen und Rate Limits kommen aus
`config/klatxt.php` — dieselben Zahlen, dieselben Regeln. Wo die API von der
Website abweicht, steht es unten unter „Offene Entscheidungen" und ist eine
Entscheidung, kein Versehen.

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
| `not_found` | 404 | Gibt es nicht — oder darf dieses Konto nicht sehen |
| `gone` | 410 | Gab es, ist endgültig weg |
| `method_not_allowed` | 405 | Falsche HTTP-Methode auf dieser Adresse |
| `too_many_requests` | 429 | Rate Limit, `Retry-After` beachten |
| `server_error` | 500 | Fehler bei uns |

Drei verschiedene 403-Codes sind Absicht: für den Client sind es drei
verschiedene Situationen mit drei verschiedenen nächsten Schritten.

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
- **Kein Blockieren oder Stummschalten** von Konten. Apple verlangt das nach
  Guideline 1.2; die Entscheidung steht noch aus (siehe unten).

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

### 2. Der Melde-Endpunkt hat kein Gegenstück im Web — entschieden

**Entschieden am 26. August 2026: Das Web bekommt den Meldeweg zurück.** Der
Unterschied zwischen App und Website bleibt also nicht bestehen. Die Umsetzung
läuft getrennt von diesem Vertrag; bis sie steht, ist der Punkt hier offen
protokolliert und nicht erledigt.

Der Stand, der zu der Entscheidung geführt hat:


Das Meldeformular wurde am **8. August 2026 bewusst aus dem Web entfernt**
(`tests/Feature/MeldungTest.php` hält das ausdrücklich fest). Meldungen laufen
seither über die Kontaktadresse und werden per `php artisan klatxt:meldung`
erfasst.

`POST /api/v1/reports` führt den elektronischen Weg für Apps wieder ein. Der
Grund: A11 nennt Notice-and-Action einen Teil des Produkts, und eine App mit
nutzergenerierten Inhalten braucht einen Meldeweg **in der App**. Auf eine
Mailadresse zu verweisen ist dort kein „leicht zugänglicher" Weg im Sinne von
Art. 16 Abs. 1.

Damit hat die API eine Funktion, die die Website nicht hat — bis das Web
nachzieht. `tests/Feature/MeldungTest.php` hält die Abwesenheit derzeit
ausdrücklich fest und muss dabei mitgezogen werden; die Entfernung war eine
bewusste Entscheidung und wird jetzt bewusst zurückgenommen, nicht übersehen.

### 3. Blockieren und Stummschalten

Apple verlangt nach Guideline 1.2 für Apps mit nutzergenerierten Inhalten eine
Möglichkeit, missbräuchliche Nutzer zu blockieren. Das kollidiert mit der Regel
„keine Personen-Features" aus A3.

**Nicht Teil dieses Auftrags** und hier nicht vorweggenommen. Die Entscheidung
steht aus und ist ein Blocker für den App-Store-Review, nicht für die API.

### 4. Kommentar-Paginierung weicht von A9 ab

`?seite=` statt `?cursor=`, begründet oben beim Endpunkt. Falls das anders
entschieden wird, ändert sich der Vertrag dieses einen Endpunkts.

### 5. Token im Löschprotokoll nicht gezählt

`DeleteUserAccount` schreibt ein Protokoll mit Zählern (anonymisierte Beiträge,
gelöschte Stimmen, Einwilligungen, Folgen, Abos). **Widerrufene Token stehen
nicht darin.** Eine Spalte `tokens_deleted` wäre eine Migration am
DSGVO-Löschprotokoll und damit über den Auftrag hinaus.

**Zu klären:** ob der Nachweis der Löschung die Token mitzählen soll.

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
| Cursor-Paginierung | ✅ für Listen · ⚠️ Kommentare seitenweise, begründet |
| Einheitliches Fehlerformat | ✅ auch für 404 und 500 |
| `DELETE /api/v1/account` löscht wirklich | ✅ |
| Datenexport-Endpoint | ✅ |
| Rate Limiting je Nutzer **und** IP | ✅ |
