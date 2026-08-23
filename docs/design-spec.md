# Design-Spezifikation — klatxt

Verbindliche Gestaltungsgrundlage für alle Sprints. Der Klickprototyp (`prototyp.html`) ist die Referenzimplementierung, dieses Dokument die Quelle der Wahrheit.

---

## Leitgedanke

**Umstrittenheit statt Beliebtheit.** Ein Beitrag bei 50/50 ist der interessanteste, nicht der schlechteste. Jede Gestaltungsentscheidung muss sich daran messen lassen.

Daraus abgeleitet: keine Bühne für Personen, keine Reputationszahlen, keine Aufmerksamkeitsschleifen.

**Stand 01.08.2026:** Die Sortierung nach Kontroverse ist vorerst ausgesetzt — angeboten werden `neu`, `positiv`, `negativ`. Der Umstritten-Wert wird weiter berechnet, und der Widerspruchsbalken samt Einordnung steht unverändert an jedem Beitrag; nur als Sortierung ist er nicht wählbar. Ein Eintrag in `config/klatxt.php` holt ihn zurück, `Post::scopeSorted()` kennt ihn weiterhin.

Solange das so ist, trägt die Oberfläche den Claim nicht. „was strittig ist, steht oben." beschreibt eine Sortierung, die es gerade nicht gibt — ein Versprechen, das die Liste nicht einlöst, ist schlechter als gar keins.

---

## Farbtokens

| Token | Hex | Verwendung |
|-------|-----|-----------|
| `--ink` | `#14171B` | Fließtext, Überschriften, primäre Flächen |
| `--paper` | `#EFE9D9` | Seitenhintergrund (gebrochenes Beige, altes Briefpapier) |
| `--surface` | `#FCFCFA` | Inhaltskarten, Beitragsflächen |
| `--rule` | `#CBCFC6` | Trennlinien, Thread-Rails, Rahmen |
| `--muted` | `#666D63` | Metadaten, sekundärer Text |
| `--agree` | `#2942C9` | Zustimmung, Links, Fokusring |
| `--dissent` | `#7A2B5E` | Widerspruch, aktive Sortierung, Gegenrede-Badge |

Kontrast: `--agree` und `--dissent` erreichen auf `--surface` jeweils über 7:1 und erfüllen damit WCAG AA für Fließtext. Zustimmung und Widerspruch werden **nie allein über Farbe** unterschieden — immer zusätzlich über Symbol (▲/▼) und Position.

Keine Verläufe, keine Schatten, keine Transparenzen. Tiefe entsteht ausschließlich über Flächenkontrast zwischen `--paper` und `--surface`.

> **Der Satz darüber gilt wieder.** Vom 9. bis zum 23. August 2026 trug er nicht: `--paper` und `--surface` waren derselbe Wert, und Tiefe entstand über Linien. Seit dem 23. August liegt wieder ein Grund unter den Flächen — helles Grau statt Beige, weiße Blöcke darauf.
>
> ⚠️ **Die Tabelle oben ist überholt.** Sie beschreibt die beige Fassung von vor dem Wechsel auf Weiß/Schwarz. Die gültigen Werte stehen in `resources/css/tokens.css` und in der A4-Tabelle der Entwicklerregeln; beide werden von `php artisan klatxt:contrast` geprüft, diese Tabelle nicht.

### Themenfarben

Jedes kuratierte Thema trägt in der Schreibansicht eine eigene Fläche. Seit dem **4. August 2026** sind das **achtzehn Pastelltöne auf einem Farbkreis** — Rot, Orange, Gelb, Grün, Türkis, Blau, Violett, Magenta.

**Was sich geändert hat und warum.** Bis dahin galt: keine dritte Farbfamilie, alle Töne sind Aufhellungen von `--agree` und `--dissent`. Diese Regel ist gefallen. Mit zehn Themen ließ sie sich halten; mit achtzehn nicht mehr. Zwei Farbfamilien geben höchstens zwei erkennbare Reihen her — der Rest ist Abstufung, und Abstufung unterscheidet nicht, sie behauptet nur zu unterscheiden. Am 3. August war die Schrittweite bereits verdoppelt worden; das war die letzte Reserve innerhalb der alten Regel.

**Der Preis, offen benannt:** Die Oberfläche trägt jetzt Farben, die sonst nirgends im System vorkommen. `--agree` und `--dissent` sind damit nicht mehr die einzigen Farben, die klatxt kennt — sie bleiben aber die einzigen mit *Bedeutung*. Eine Themenfläche sagt nichts über Zustimmung oder Widerspruch, und keine Themenfarbe darf einer der beiden nahekommen.

Regeln dazu:

- **Der Ton hängt am Slug**, nicht an der Position in der Liste. Die Werte sind einmal ausgerechnet und bleiben stehen; ein neues Thema bekommt den nächsten freien Ton, vorhandene färben sich nicht um. „Deutschland" hatte den Ton übernommen, den „Digitalisierung" einen Tag lang trug — ein freier Ton ist ein freier Ton, und der Farbkreis bleibt gleichmäßig besetzt. Mit den sechs Themen vom 16. August 2026 sind sechs Töne wieder frei geworden; die zwölf verbliebenen behalten ihren. Der Farbkreis steht damit lückenhaft, und das bleibt so: umfärben hieße, dass eine Kachel, die jemand wiedererkennt, plötzlich anders aussieht.
- Verteilt über den **Goldenen Winkel** (137,5° je Schritt in alphabetischer Reihenfolge), damit benachbarte Kacheln nie benachbarte Farbtöne tragen. Helligkeit und Sättigung wechseln zwischen zwei Stufen und trennen Nachbarn zusätzlich.
- Die Werte stehen **ausgerechnet als Hex** in `tokens.css`, nicht als `color-mix()` oder `hsl()` im Stylesheet. Grund ist die Prüfbarkeit: `klatxt:contrast` liest Hexwerte aus dieser Datei und sieht eine Mischfunktion nicht — es meldete grün, ohne gerechnet zu haben.
- Die dunkle Darstellung hat einen **eigenen Satz**: gleicher Farbton, niedrige Helligkeit gegen Schwarz. Würde sie die hellen Werte erben, stünde weiße Schrift auf Pastell (1,1:1).
- Textfarbe ist immer `--ink`. Jede Kombination steht einzeln in `PAARE` in `App\Console\Commands\CheckContrast`; die niedrigsten Werte liegen bei 12,79:1 (hell) und 10,73:1 (dunkel).
- **Die Auswahl hängt nie an der Farbe.** Die Fläche gehört dem Thema, die Wahl zeigt ein 2-px-Rahmen in `--ink`.

---

## Typografie

**Eine Schrift für alles: Monospace.** Es gibt keine zweite Schriftfamilie. Fließtext, Überschriften, Metadaten, Buttons, Rechtstexte — alles läuft im selben Stack.

```css
--mono: "IBM Plex Mono", ui-monospace, "SF Mono", "Cascadia Mono",
        "Roboto Mono", Menlo, Consolas, monospace;
```

**Empfehlung zur Hausschrift: IBM Plex Mono**, selbst gehostet als WOFF2 in Regular (400), Medium (500) und SemiBold (600). Open Font License, vollständige Abdeckung für Deutsch inklusive Umlauten, Eszett und Anführungszeichen. Humanistisch geschnitten und damit über längere Absätze deutlich angenehmer zu lesen als technischere Monospaces. Drei Schnitte als WOFF2 liegen bei rund 60 KB — selbst gehostet aus `public/fonts/`, `font-display: swap`, kein CDN.

Der Systemstack bleibt als Fallback dahinter, damit die Seite auch beim ersten Aufruf ohne geladene Schrift korrekt aussieht.

**Was sich durch die Umstellung ändert**

Vorher trennte die Schriftfamilie Inhalt von Struktur. Diese Ebene fällt weg, die Hierarchie muss über andere Mittel entstehen:

| Mittel | Inhalt | Struktur |
|--------|--------|----------|
| Schriftschnitt | 400 | 400–600 |
| Schreibweise | gemischt | Versalien |
| Laufweite | 0 bis −0.015em | +0.04em bis +0.22em |
| Farbe | `--ink` | `--muted` |
| Größe | 14–21 px | 11–13 px |

**Typskala**

| Element | Größe | Gewicht | Laufweite | Zeilenhöhe |
|---------|-------|---------|-----------|------------|
| Beitragstitel (Thread) | 21 px | 700 | −0.015em | 1.30 |
| Beitragstitel (Feed) | 18 px | 700 | −0.01em | 1.32 |
| Beitragstext | 15 px | 400 | 0 | 1.72 |
| Kommentartext | 14 px | 400 | 0 | 1.65 |
| Anriss / sekundär | 13.5 px | 400 | 0 | 1.55 |
| Pseudonym | 12.5 px | 600 | 0 | — |
| Metadaten, Labels | 11 px | 400–600 | +0.04em bis +0.1em | — |
| Wortmarke | 13 px | 600 | +0.22em | — |

Die Größen liegen durchweg unter denen der vorherigen Fassung. Das ist kein Versehen: Monospace läuft pro Zeichen rund 15 bis 20 Prozent breiter als eine Grotesk. Ohne Verkleinerung passen auf ein 375-px-Display spürbar weniger Zeichen pro Zeile, und in tiefen Threads wird der Umbruch unruhig. Umgekehrt braucht Monospace mehr Zeilenabstand, weil die gleichmäßigen Zeichenbreiten das Auge weniger führen — daher 1.65 bis 1.72 im Fließtext statt der üblichen 1.5.

`font-variant-numeric: tabular-nums` gilt global. Bei Monospace ist das ohnehin meist Standard, es macht die Prozentwerte am Widerspruchsbalken aber verlässlich stellengetreu.

**Warum das trotz schlechterer Lesewerte trägt:** Monospace liest sich über lange Strecken messbar langsamer als eine Proportionalschrift. Bei Beiträgen zwischen 200 und 5.000 Zeichen fällt das kaum ins Gewicht — und der Gewinn ist erheblich: die Oberfläche sieht aus wie ein Protokoll, nicht wie ein soziales Netzwerk. Das passt zum Namen, zum Widerspruchsbalken und zur Nummerierung der Thread-Positionen. Wer hier schreibt, soll das Gefühl haben, etwas festzuhalten, nicht etwas zu posten.

Sollte sich in Tests zeigen, dass lange Beiträge zu anstrengend werden, ist der Ausweg nicht eine zweite Schrift, sondern eine engere Zeilenlänge: maximal 62 Zeichen pro Zeile im Fließtext.

---

## Signaturelement: der Widerspruchsbalken

Zweifarbiger Balken, 6 px hoch, unter jedem Beitrag im Feed. Links `--agree` in Breite des Zustimmungsanteils, rechts `--dissent`. Eine 1-px-Markierung in `--surface` bei exakt 50 % als Bezugspunkt.

Beschriftung darunter in Monospace, abgeleitet aus der Abweichung von 50 %:

| Abweichung | Label |
|------------|-------|
| ≤ 6 Punkte | stark umstritten (in `--dissent`) |
| ≤ 15 Punkte | umstritten |
| ≤ 28 Punkte | tendenz erkennbar |
| darüber | weitgehend einmütig |

Der Balken braucht ein `role="img"` mit `aria-label`, das beide Anteile in Prozent nennt.

---

## Thread-Darstellung

- **Einrückung über Rails, nicht über Padding.** Pro Ebene 13 px, gezeichnet als 1-px-Linie in `--rule`. Bei Tiefe 7 bleiben auf einem 375-px-Display rund 270 px Textbreite.
- **Position statt Avatar.** Jeder Kommentar trägt eine Monospace-Nummer (`1.1.2.1`) mit `font-variant-numeric: tabular-nums`. Sie kodiert die tatsächliche Antwortkette — Nummerierung ist hier gerechtfertigt, weil die Reihenfolge Information trägt.
- **Kein Profilbild.** Nur das Pseudonym.
- **Gelöschte Beiträge** bleiben als kursive Notiz in `--muted` stehen, damit darunterliegende Antworten nachvollziehbar bleiben.
- **Badge „Gegenrede"** (Rahmen in `--dissent`, Versalien, 10 px) markiert Kommentare, die der übergeordneten Position widersprechen.
- Ab Tiefe 8 wird zusammengeklappt, mit Verweis auf eine eigene Ansicht.

---

## Mobile-Regeln

- Alle Touch-Ziele mindestens 44 × 44 px, auch bei optisch kleinerem Text
- Primäraktionen in der Daumenzone unten, Navigation oben
- `env(safe-area-inset-*)` für Kopf- und Fußleiste
- `-webkit-text-size-adjust: 100%`
- Keine Interaktion, die ausschließlich über Hover erreichbar ist
- Sichtbarer Fokusring (`:focus-visible`, 2 px `--agree`, 2 px Offset)
- `prefers-reduced-motion` respektieren; Bewegung beschränkt sich ohnehin auf einen 180-ms-Einblendvorgang beim Ansichtswechsel
- Sortier-Tabs horizontal scrollbar ohne sichtbare Scrollbar

---

## Wortmarke

`klatxt`, **immer klein**, ohne Bindestrich, ohne Großbuchstaben — auch am Satzanfang, auch in Überschriften. Gesetzt mit 0.22em Laufweite. „kla" steht in `--ink`, „txt" in `--dissent`.

Claim: **„was strittig ist, steht oben."** Kleingeschrieben, mit Punkt. Steht derzeit **nicht** in der Oberfläche, siehe Leitgedanke.

**Regel für die Oberfläche:** Das Wort „Klartext" kommt in Bedienelementen, Hilfetexten und Rechtstexten nicht vor. Es ist die hörbare Wurzel des Markennamens und würde beim Lesen mit ihm kollidieren — der Nutzer weiß dann nicht mehr, ob von der Plattform oder von einer Eigenschaft die Rede ist. Wo die Bedeutung gebraucht wird, heißt es „deutlich", „unmissverständlich" oder „ohne Umschweife".

---

## Sortierung

Angeboten werden drei Sortierungen, in dieser Reihenfolge:

| Schlüssel | Sortiert nach | Standard |
|-----------|---------------|----------|
| `neu` | Erstellzeitpunkt, absteigend | ja |
| `positiv` | Zustimmungen, absteigend | |
| `negativ` | Widersprüche, absteigend | |

`positiv` und `negativ` sortieren nach **absoluter Menge**, nicht nach Anteil: ein Beitrag mit 80 zu 20 hat mehr Zustimmung erfahren als einer mit 3 zu 0, auch wenn der zweite anteilig besser dasteht. Der Anteil steht ohnehin am Widerspruchsbalken.

Die aktive Sortierung wird in `--dissent` ausgezeichnet — sie ist die inhaltliche Aussage der Liste, nicht bloß ein Zustand.

`umstritten` und `aktiv` sind implementiert, aber nicht angeboten.

---

## Bewerten

Zustimmung und Widerspruch als zwei Pfeile (▲ / ▼) unter jedem Beitrag und jedem Kommentar. **Bewerten setzt keine Antwort voraus** — ein Klick genügt, um einer Position zu widersprechen.

- Eine Stimme pro Person und Objekt, abgesichert über einen Unique-Index in der Datenbank, nicht nur in der Anwendung.
- Die Gegenrichtung wechselt die Stimme, dieselbe Richtung erneut nimmt sie zurück.
- Als Formular, nicht über JavaScript: ein Knopf, der ohne Skript nichts tut, ist keiner.
- Die eigene Stimme ist über `aria-pressed` erkennbar, nicht allein über Farbe.
- Voraussetzung ist eine bestätigte Adresse. Gäste sehen einen Hinweis statt eines Knopfes, der ohnehin abgewiesen würde.
- Über Bewertungen wird **nie** benachrichtigt.

---

## Haltung beim Kommentar

Wer antwortet, legt sich zuerst fest: **Zustimmung**, **Widerspruch** oder **Nachfrage**. Die Auswahl ist Pflicht, nicht optional.

Das ist bewusst eine Hürde. Sie verlangt, den eigenen Beitrag einzuordnen, bevor er formuliert wird — und macht aus einer Antwort eine Position statt eines Zurufs.

In der Metazeile erscheint Widerspruch als Badge „Gegenrede" (Rahmen in `--dissent`), Zustimmung und Nachfrage als Wort. Die Richtung hängt damit nie allein an einer Farbe.

Schaltbar über `klatxt.features.stance_selector`; ist der Schalter aus, entfällt das Feld und der Server weist es ab, statt es still zu verwerfen.

---

## Emoji-Kürzel

Getippte Zeichenfolgen werden **beim Anzeigen** zu Emojis: `:)` → 🙂, `:(` → 🙁, `;)` → 😉, `:D` → 😀, `<3` → ❤️ und einige mehr.

Das ist die einzige Stelle, an der klatxt eingegebenen Text verändert. Deshalb eng gefasst:

- Nur beim Anzeigen, nie beim Speichern. Der Datenexport nach Art. 20 DSGVO enthält, was getippt wurde.
- Die Umwandlung geschieht **nach** dem Escapen und fügt ausschließlich Zeichen ein, kein Markup.
- Sie verlangt eine Wortgrenze davor und danach. `:)` im Satz wird ersetzt, `http://x/:)` nicht.
- Feste, kurze Liste. Keine Bibliothek, keine Heuristik.

Emojis über die Emoji-Tastatur funktionieren unabhängig davon und zählen als **ein** Zeichen — die Längenprüfung läuft über `mb_strlen`.

---

## Themen

Kuratiert, kein Freitext, keine nutzergenerierten Themen, keine Hashtags. Ein Beitrag gehört zu genau einem Thema.

Bildung · Gesellschaft · Gesundheit · KI · Klima · Medien · Politik · Recht · Sicherheit · Social Media · Wirtschaft · Wissenschaft

Zwölf, Stand 16. August 2026. An diesem Tag sind „Arbeit", „Deutschland", „Digitales", „Europa", „Stadt" und „Wohnen" herausgenommen worden: eine Themenliste, die breiter ist als das, was tatsächlich geschrieben wird, besteht zum größten Teil aus leeren Seiten — und eine leere Themenseite ist nach F6 ohnehin `noindex`, also eine Kachel, die niemanden irgendwohin führt.

Themen entstehen ausschließlich über den `TopicSeeder` aus `config/klatxt.php`. Herausnehmen kann der Seeder nicht — er legt nur an; das erledigt eine Migration.

---

## Textlängen

| Feld | Minimum | Maximum | Begründung |
|------|---------|---------|------------|
| Beitragstitel | 15 | 120 Zeichen | Passt zweizeilig auf 375 px |
| Beitragstext | 200 | 5.000 Zeichen | Das Minimum ist Absicht: ein Beitrag ist eine begründete Position, kein Einzeiler |
| Kommentar | 2 | 2.000 Zeichen | Kurze Zustimmung muss möglich bleiben |
| Pseudonym | 3 | 30 Zeichen | |

**Das Mindestmaß beim Beitrag ist die wichtigste dieser Zahlen.** 200 Zeichen sind etwa drei Sätze. Wer weniger schreibt, hat keine Position formuliert, sondern einen Zwischenruf — und der gehört in die Kommentare. Diese eine Regel entscheidet mehr über den Ton der Plattform als jede Moderationsentscheidung.

Technisch: Zählung über `mb_strlen` mit UTF-8, nie `strlen` — sonst zählen Umlaute doppelt. Spalten als `TEXT` mit `utf8mb4_unicode_ci`. Der Zähler in der Oberfläche erscheint erst ab 80 % des Limits, sonst schreiben Leute auf die Zahl statt auf den Punkt.

---

## Links

Links haben in klatxt keine Funktion. URLs sind gewöhnliche Zeichen im Text: sichtbar, kopierbar, nicht klickbar.

Konkret heißt das: kein Auto-Linkify, keine Markdown-Links, kein rohes `<a>` im Fließtext, keine Vorschaukarten, keine Weiterleitung über eine Zwischenseite. Der Sanitizer entfernt Linksyntax und lässt den reinen Text stehen. Es gibt entsprechend auch nichts zu zählen, zu begrenzen oder freizuschalten — ohne Klickziel entfällt der Anreiz fürs Linkbuilding vollständig.

Wer eine Quelle nennen will, schreibt die Adresse hin. Wer sie prüfen will, kopiert sie.

---

## Sprache in der Oberfläche

Deutsch mit **echten Umlauten** — ä, ö, ü, ß, nie ae/oe/ue/ss. Das gilt für jede Zeichenkette, die jemand zu sehen bekommt: Oberfläche, Fehlermeldungen, E-Mails, Rechtstexte.

Satzanfang groß, sonst kleingeschrieben in Labels. Aktive Verben, die genau benennen, was passiert: „Antwort schreiben", nicht „Absenden". Ein Wort behält seine Bedeutung durch den ganzen Ablauf — was mit „Melden" beginnt, endet mit „Meldung eingegangen".

Fehler und leere Zustände erklären, was zu tun ist, und entschuldigen sich nicht.
