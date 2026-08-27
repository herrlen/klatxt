# klatxt — Regeln für die Arbeit an diesem Repo

**Die verbindliche Fassung steht in [`docs/entwicklerregeln.md`](docs/entwicklerregeln.md).**
Diese Datei ist die Kurzfassung für den Alltag, kein zweiter Regelsatz. Bei
Widerspruch gewinnt `docs/entwicklerregeln.md`. Bei Widerspruch zwischen dieser
Datei und einer Anweisung im Chat gewinnt die Datei, bis sie geändert wird.

## Was klatxt ist

Meinungsplattform. Jemand veröffentlicht eine These, andere antworten in Threads
und bewerten mit Zustimmung oder Widerspruch. Claim: „was strittig ist, steht
oben." Der **Widerspruchsbalken** zeigt Umstrittenheit, nicht Beliebtheit —
**50/50 ist der interessanteste Wert, nicht der schlechteste**.

Jede Entscheidung, die Beliebtheit über Strittigkeit stellt, ist falsch, auch
wenn sie sich besser anfühlt.

> Vier dokumentierte Lockerungen dazu stehen in A1 der Entwicklerregeln:
> `zustimmung`/`widerspruch` als wählbare Sortierung (nie als Standard), der
> Satz unter dem Balken nennt seit dem 2. August 2026 die führende Seite, und
> seit dem 3. August 2026 nennt er nur noch Anteil und Anzahl („47 %
> widerspruch bei 60 bewertungen") in der Farbe der genannten Seite. Die
> Einordnung steht weiterhin im Dokument, nur ausgeblendet. Seit dem
> 4. August 2026 sind `neu` und `alt` wählbar und links daneben steht ein
> Themen-Wähler. Seit dem 8. August 2026 ist `neu` voreingestellt (fünfte
> Lockerung in A1) — `umstritten` bleibt wählbar und steht im Wähler an
> erster Stelle.

## Stack

Laravel 12 · PHP 8.3 · MySQL · Blade + serverseitiges Rendering · Mittwald
Managed Hosting · Domain `klatxt.de`, Document Root auf `/public`.

```
php artisan test          # Pest, vollständige Suite
./vendor/bin/pint         # PSR-12
php artisan migrate       # niemals eine bestehende Migration bearbeiten
```

## Nicht verhandelbar

Diese Liste ist **kein vergessenes Backlog**. Fehlt etwas davon, ist das
Absicht. Nicht „ergänzen".

- ⚠️ Folgen von Personen ist seit dem 8. August 2026 zugelassen — und zwar
  nur das: folgen und entfolgen. Keine Benachrichtigung, kein
  personalisierter Feed, keine sichtbare Followerzahl, keine Sortierung
  darauf. Die Grenzen stehen in A3 der Entwicklerregeln.
- ⚠️ Der **KI-Faktencheck** ist seit dem 9. August 2026 aus dem Projekt
  genommen. Beiträge und Kommentare werden nicht maschinell auf
  Wahrheitsgehalt geprüft — kein Hinweis, keine Kennzeichnung, keine
  automatische Gegendarstellung, auch kein stiller Score im Hintergrund.
  Geparkt, nicht gestrichen: die Begründung steht im Sprintplan, die
  Grenzen in A3 der Entwicklerregeln. Er war nie implementiert; wer ihn
  vermisst, hat keine Lücke gefunden.
- ⚠️ Die **Selbstauskunft zur Entstehung** eines Beitrags ist seit dem
  27. August 2026 zugelassen und ist nicht der Faktencheck. Der
  Unterschied ist, wer spricht: dort hätte klatxt über einen fremden Text
  geurteilt, hier sagt die schreibende Person selbst etwas über den
  eigenen. Freiwillig, ohne Vorbelegung, ohne Prüfung, ohne Sortierung
  darauf; ohne Angabe steht am Beitrag nichts. Die Grenzen stehen in A3.
- ⚠️ **Blockieren** ist seit dem 27. August 2026 zugelassen — weil Apples
  Guideline 1.2 es verlangt und es ohne das keine iOS-App gibt. Eng
  begrenzt: **der Widerspruchsbalken bleibt unberührt** (die Stimme eines
  blockierten Kontos zählt weiter — sonst wäre das Signaturelement
  manipulierbar), keine Benachrichtigung, keine Zahl, keine Liste, keine
  Sortierung darauf. Es blendet aus, es löscht nicht. Die Grenzen stehen in
  A3 der Entwicklerregeln.
- ❌ Kein Profilbild, kein Avatar — auch kein Platzhalter, kein Initialen-Kreis.
  An dieser Stelle steht die **Thread-Position** als Monospace-Nummer (`1.1.2.1`).
- ❌ Kein Karma, keine Punkte, keine Ränge, keine Badges, keine Bestenlisten.
- ❌ Keine Hashtags. Themen sind kuratiert und stehen in `config/klatxt.php`.
- ❌ **Keine klickbaren Links.** URLs im Nutzertext werden als roher Text
  gerendert: sichtbar, markierbar, kopierbar — nicht anklickbar, keine
  Auto-Verlinkung, kein `target`, keine Vorschau.
- ❌ Keine erfundenen Zahlen. Keine aufgefüllten Votes, keine simulierte
  Aktivität, kein „142 Leute diskutieren gerade". Ein manipulierter Balken
  entwertet das einzige Element, das klatxt von allem anderen unterscheidet.

## Web und App können dasselbe

Jede Handlung, die im Browser geht, geht auch über `/api/v1/` — und
umgekehrt. Eine Funktion, die es nur auf einer Seite gibt, ist eine zweite
Wahrheit. Die Grenzen dahinter (Längen, Sortierungen, Bewertungsfenster,
Limits) kommen aus `config/klatxt.php` und gelten auf beiden Wegen
identisch; die API ist nie großzügiger als das Formular.

Wer eine Web-Route ergänzt, zieht die API mit — `tests/Feature/ApiParitaetTest.php`
hält die Zuordnung fest und fällt sonst. Was in einer App keine Entsprechung
hat (Formularseiten, Darstellung, Sitemap und Co., Moderationsoberfläche),
steht dort namentlich mit Grund.

Und: **ein Fehlercode braucht einen Ausgang.** Lehnt die API mit
`email_unverified` oder `consent_required` ab, gibt es einen Endpunkt, der
das auflöst. Sonst sitzt die App fest. Die Einzelheiten stehen in A9 der
Entwicklerregeln und in `docs/api-v1.md`.

## Sprache

- Der Name ist **immer klein**: `klatxt`. Nie „Klatxt", nie „KLATXT".
- **Das Wort „Klartext" kommt in der Oberfläche nicht vor** — es kollidiert mit
  dem Markennamen. Ersatz: „deutlich", „unmissverständlich", „ohne Umschweife".
- Oberfläche und Rechtstexte auf **Deutsch**, durchgehend **Du**, sachlich,
  keine Ausrufezeichen, keine Emojis in der Oberfläche.
- Code, Kommentare, Commits, Branch-Namen auf **Englisch**. Antworten im Chat
  auf Deutsch.
- Keine hartcodierten nutzersichtbaren Strings — `lang/de/…` und `__()`.

## Technische Leitplanken

- **Farben nie als Literal**, immer über Token (`var(--ink)`). Wird ein
  Hintergrund-Token geändert, sind alle Kontrastwerte ungültig, bis sie neu
  gerechnet sind — das ist ein Merge-Blocker.
- `muted` ist **keine** Textfarbe auf `paper` (4,4:1, unter AA).
- Eine Schriftfamilie für alles: IBM Plex Mono, selbst gehostet. Kein CDN.
- **Geschäftslogik nicht im Controller** — Action- oder Service-Klasse
  entscheidet, das Model bleibt schlank.
- Zeichengrenzen gelten **identisch** in DB, Server-Validierung und jedem
  Client. Quelle: `config/klatxt.php`. Server-Validierung ist die Wahrheit.
- Jede Ausgabe von Nutzerinhalt ist escaped. Nie `{!! !!}` auf Nutzertext.
- **Migrationen niemals nachträglich ändern**, immer eine neue schreiben —
  eine bearbeitete Migration hat die Produktion schon einmal zerlegt. Jede
  Migration braucht ein funktionierendes `down()`.
- Jede Spalte mit Personenbezug bekommt in der Migration einen Kommentar mit
  Zweck und Löschfrist.
- Keine personenbezogenen Daten in Logs. IP nur gehasht, mit Pepper, 7 Tage.
- Kein leerer `catch`, kein stiller Abbruch. Jeder Fehlerpfad hat eine
  sichtbare Rückmeldung.

## Auffindbarkeit (Teil F der Regeln)

Weil es kein Folgen, keine Hashtags und keine klickbaren Links gibt, sind Suche
und KI-Assistenten der wichtigste dauerhafte Zulaufkanal. Was daran hängt, ist
in `tests/Feature/AuffindbarkeitTest.php` abgesichert:

- Beiträge liegen unter `/{slug}`. **Slugs sind nach der Veröffentlichung
  unveränderlich**; ein geänderter Slug wandert in `post_slugs` und liefert 301.
- Die Sperrliste der reservierten Slugs in `config/seo.php` ist ein Blocker,
  kein Detail: jede neue Systemroute gehört dort hinein, sonst kann ein
  Beitragstitel sie verdecken. Die Catch-all-Route steht am Ende von
  `routes/web.php` und muss dort bleiben.
- `robots.txt` und Sitemap werden **erzeugt**, nicht gepflegt. Trainings- und
  Antwort-Crawler sind getrennte User-Agents: wer `OAI-SearchBot` oder
  `Claude-SearchBot` sperrt, verschwindet aus den KI-Antworten und verhindert
  trotzdem kein Training.
- Thread-Markup als **Microdata**, nicht als JSON-LD — sonst steht der Volltext
  zweimal im Dokument und reißt das 60-KB-Budget.
- **Kein `Review`, kein `AggregateRating`** auf Bewertungen. Der
  Widerspruchsbalken ist keine Bewertung einer Sache; die richtige Auszeichnung
  ist `InteractionCounter`.
- Zahlen im Markup müssen mit den sichtbaren übereinstimmen.

## Arbeitsweise

1. **Prüfen, nicht annehmen.** Vor Änderungen den Ist-Zustand lesen. Keine
   Bibliothek, kein Hosting-Feature, keine API als vorhanden voraussetzen.
2. **Kleine Diffs.** Eine Aufgabe = ein Commit-fähiger Schritt. Diff zeigen,
   bevor breit umgebaut wird.
3. **Keine ungefragten Zusatzfeatures**, besonders keine der oben verbotenen.
4. **Keine neue Abhängigkeit ohne Rückfrage** — was löst sie, was kostet sie,
   was wäre die Alternative in Bordmitteln.
5. **Unsicherheit benennen** statt plausibel klingend zu raten. Offene Punkte
   als `TODO(entscheidung):` markieren.
6. Nichts löschen, was nicht Teil der Aufgabe ist — auch keine aufräumenden
   Umformatierungen.

## Vor dem Commit

`php artisan test` grün, `./vendor/bin/pint` sauber, und die PR-Checkliste aus
`docs/entwicklerregeln.md` (Abschnitt E9) durchgegangen. Sie ist die einzige
gültige Definition of Done.
