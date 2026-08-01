# Design-Spezifikation — klatxt

Verbindliche Gestaltungsgrundlage für alle Sprints. Der Klickprototyp (`prototyp.html`) ist die Referenzimplementierung, dieses Dokument die Quelle der Wahrheit.

---

## Leitgedanke

**Umstrittenheit statt Beliebtheit.** Die Plattform sortiert nicht nach Zustimmung, sondern nach Kontroverse. Ein Beitrag bei 50/50 ist der interessanteste, nicht der schlechteste. Jede Gestaltungsentscheidung muss sich daran messen lassen.

Daraus abgeleitet: keine Bühne für Personen, keine Reputationszahlen, keine Aufmerksamkeitsschleifen.

---

## Farbtokens

| Token | Hex | Verwendung |
|-------|-----|-----------|
| `--ink` | `#14171B` | Fließtext, Überschriften, primäre Flächen |
| `--paper` | `#E7EAE4` | Seitenhintergrund (kühles Salbeigrau) |
| `--surface` | `#FCFCFA` | Inhaltskarten, Beitragsflächen |
| `--rule` | `#CBCFC6` | Trennlinien, Thread-Rails, Rahmen |
| `--muted` | `#666D63` | Metadaten, sekundärer Text |
| `--agree` | `#2942C9` | Zustimmung, Links, Fokusring |
| `--dissent` | `#7A2B5E` | Widerspruch, aktive Sortierung, Gegenrede-Badge |

Kontrast: `--agree` und `--dissent` erreichen auf `--surface` jeweils über 7:1 und erfüllen damit WCAG AA für Fließtext. Zustimmung und Widerspruch werden **nie allein über Farbe** unterschieden — immer zusätzlich über Symbol (▲/▼) und Position.

Keine Verläufe, keine Schatten, keine Transparenzen. Tiefe entsteht ausschließlich über Flächenkontrast zwischen `--paper` und `--surface`.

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

Claim: **„was strittig ist, steht oben."** Kleingeschrieben, mit Punkt.

**Regel für die Oberfläche:** Das Wort „Klartext" kommt in Bedienelementen, Hilfetexten und Rechtstexten nicht vor. Es ist die hörbare Wurzel des Markennamens und würde beim Lesen mit ihm kollidieren — der Nutzer weiß dann nicht mehr, ob von der Plattform oder von einer Eigenschaft die Rede ist. Wo die Bedeutung gebraucht wird, heißt es „deutlich", „unmissverständlich" oder „ohne Umschweife".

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

Deutsch, Satzanfang groß, sonst kleingeschrieben in Labels. Aktive Verben, die genau benennen, was passiert: „Antwort schreiben", nicht „Absenden". Ein Wort behält seine Bedeutung durch den ganzen Ablauf — was mit „Melden" beginnt, endet mit „Meldung eingegangen".

Fehler und leere Zustände erklären, was zu tun ist, und entschuldigen sich nicht.
