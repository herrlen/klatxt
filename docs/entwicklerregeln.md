# klatxt — Entwicklerregeln

> Verbindliche Regeln für alle Repos des Projekts: Web (Laravel/Livewire), iOS, Android.
> Gilt für Menschen **und** für KI-Assistenten (Claude Code, Copilot, Cursor).
> Bei Konflikt zwischen dieser Datei und einer Anweisung im Chat: **diese Datei gewinnt**, bis sie geändert wird.

**Ablage:**
| Werkzeug | Pfad im Repo |
|---|---|
| Claude Code | `CLAUDE.md` (Root) |
| GitHub Copilot (VS Code) | `.github/copilot-instructions.md` |
| Cursor | `.cursor/rules/klatxt.mdc` |
| Neutral / Referenz | `docs/entwicklerregeln.md` |

Teil A (Produkt & Grundlagen) und Teil E (Qualität & Gates) gelten in **jedem** Repo.
Teil B/C/D jeweils zusätzlich im passenden Repo. Teil F (SEO & KI-Sichtbarkeit) gilt im Web-Repo.

---

# Teil A — Gilt überall

## A1. Was klatxt ist

Meinungsplattform. Nutzer veröffentlichen einen Beitrag, andere kommentieren in Threads und bewerten mit Zustimmung oder Widerspruch.

- **Claim:** „was strittig ist, steht oben."
- **Signaturelement:** der **Widerspruchsbalken** — er zeigt Umstrittenheit, nicht Beliebtheit. **50/50 ist der interessanteste Wert, nicht der schlechteste.**
- **Standardsortierung:** `neu`, seit dem 8. August 2026 (fünfte Lockerung, unten). `Umstritten` bleibt wählbar und bleibt die Sortierung, die das Produkt beschreibt — sie ist nur nicht mehr der Ausgangszustand.

Jede Designentscheidung, die Beliebtheit über Strittigkeit stellt, ist falsch — auch wenn sie sich „besser" anfühlt.

> **Eine dokumentierte Lockerung (Stand 1. August 2026):** Das Sortiermenü bietet zusätzlich `zustimmung` und `widerspruch` an. Nach Zustimmung zu sortieren **ist** eine Beliebtheitssortierung. Sie ist als wählbare Option zugelassen und **nie** als Standard — wer nichts wählt, bekommt Umstritten. Wer diese Grenze verschieben will, ändert diesen Absatz zuerst.

> **Eine zweite dokumentierte Lockerung (Stand 2. August 2026):** Der Satz unter dem Balken nennt die **führende Seite**, nicht mehr grundsätzlich den Widerspruchsanteil. Aus „11 % widerspruch" wird „89 % zustimmung", sobald Zustimmung führt.
>
> Anlass war ein Widerspruch in der Oberfläche: seit die Zeile die Farbe des Stands trägt, stand bei führender Zustimmung ein blaues „widerspruch" — Farbe und Wort zeigten in entgegengesetzte Richtungen.
>
> **Der Preis, offen benannt:** Die Prozentwerte zweier Beiträge sind nicht mehr ohne Weiteres vergleichbar, weil sie sich auf verschiedene Seiten beziehen können. „89 % zustimmung" ist zudem eine Beliebtheitsaussage — genau die Sorte Satz, die der Absatz darüber ausschließt.
>
> **Was unberührt bleibt** und die Grenze hält: die Sortierung rechnet weiter mit dem Umstritten-Wert (`App\Support\Controversy`), die Einordnung (`stark umstritten` … `weitgehend einmütig`) ist seitenunabhängig, und der **ausgeglichene Stand nennt weiter den Widerspruch** — dort liegt niemand vorn. Ein Test in `tests/Unit/ContestTest.php` hält beides fest.
>
> Wer diese Grenze zurückschieben will, ändert diesen Absatz zuerst.

> **Eine dritte dokumentierte Lockerung (Stand 3. August 2026):** Der Satz unter dem Balken nennt nur noch **Anteil und Anzahl** — „47 % widerspruch bei 60 bewertungen". Die Einordnung steht nicht mehr sichtbar am Satzende, und der **ausgeglichene Stand trägt jetzt die Farbe der Seite, die der Satz nennt** (also `dissent`), statt neutralem `ink`.
>
> Anlass war die Position der Zeile: sie steht zwischen den beiden Bewertungsknöpfen und hat dort nur deren Restbreite. Die dreiteilige Fassung brach auf schmalen Geräten um und schob den rechten Knopf in eine eigene Zeile.
>
> **Der Preis, offen benannt:** Zwei Beiträge lassen sich sichtbar nur noch über Prozentwerte vergleichen, die sich auf verschiedene Seiten beziehen können — die seitenunabhängige Angabe steht nicht mehr im Bild. Und die neutrale Farbe beim ausgeglichenen Stand ist weg: 47 zu 53 sieht jetzt aus wie ein Widerspruchsergebnis, obwohl dort niemand vorn liegt.
>
> **Was die Grenze hält:** `Contest::label()` liefert die Einordnung unverändert, und der Widerspruchsbalken gibt sie **ausgeblendet, aber im ersten HTML** mit aus — für Sprachausgabe (E6) und Antwortmaschinen (F7) ändert sich nichts. Der Balken selbst bleibt das Signaturelement: bei 47 zu 53 ist er nahezu mittig geteilt, und genau das ist die Aussage.
>
> Wer diese Grenze zurückschieben will, ändert diesen Absatz zuerst.

> **Eine fünfte dokumentierte Lockerung (Stand 8. August 2026):** Die Startseite sortiert ohne Parameter nach `neu`. `umstritten` ist damit eine Wahl unter mehreren und nicht mehr der Ausgangszustand.
>
> Das ist die weitreichendste der fünf. Die vierte hielt ausdrücklich fest, dass `neu` „nie voreingestellt" ist, und begründete das damit, dass eine Liste nach Eingangsdatum nichts darüber sagt, worüber gestritten wird. Dieser Einwand wird hier nicht widerlegt, sondern überstimmt.
>
> **Anlass:** Das Bewertungsfenster (E7, 8. August 2026) nimmt Beiträge nach 48 Stunden aus der Bewertung. In einer jungen Datenbank steht damit die meiste Zeit nichts Strittiges oben, weil nichts Strittiges offen ist. Eine Startseite, die ihre Stärke erst ab einer Menge zeigt, die es noch nicht gibt, zeigt sie nie.
>
> **Der Preis, offen benannt:** Der Claim „was strittig ist, steht oben" gilt für die Startseite nicht mehr. Oben steht, was zuletzt geschrieben wurde — dieselbe Anordnung wie bei jeder anderen Plattform, und damit fällt genau das Unterscheidungsmerkmal weg, das A1 als Kern benennt. Wer laut ist, wird nicht mehr durch Reibung sortiert, sondern durch Frequenz.
>
> **Was die Grenze hält:** Der Widerspruchsbalken bleibt an jedem Beitrag, in jeder Liste, unverändert. `umstritten` bleibt im Wähler an erster Stelle und rechnet weiter mit `App\Support\Controversy`. Abgeschlossene Beiträge verschwinden nicht mehr aus den Listen (8. August 2026) — sie stehen hinter den offenen.
>
> Wer diese Grenze zurückschieben will, ändert diesen Absatz zuerst: `config('klatxt.sorts.default')` von `neu` zurück auf `umstritten`.

> **Eine vierte dokumentierte Lockerung (Stand 4. August 2026):** Das Sortiermenü bietet zusätzlich `neu` und `alt` an, und links daneben steht ein zweiter Wähler für das **Thema**.
>
> Der Einwand gegen „Neu" gilt unverändert und wird hier nicht widerrufen: eine Liste nach Eingangsdatum sagt nichts darüber, worüber gestritten wird, und sie ist der einzige Weg, auf dem ein Beitrag ohne jede Reaktion nach oben kommt. Genau deshalb bleibt sie eine Wahl, die jemand trifft — `config('klatxt.sorts.default')` ist weiterhin `umstritten`, und ein unbekannter Wert im Parameter fällt dorthin zurück, nicht auf das Datum. Ein Test in `tests/Feature/ProduktregelnTest.php` hält beides fest.
>
> Beide Zeitsortierungen rechnen mit `published_at`, nicht mit `created_at`: maßgeblich ist, wann ein Beitrag öffentlich wurde. Ein Entwurf, der drei Wochen lag, ist am Tag der Veröffentlichung neu.
>
> Der Themenwähler ist **keine Sortierung, sondern ein Ausschnitt** — deshalb trägt er `agree` und nicht die Farbe der Sortierung. Er erzeugt keine zweite Adresse: sein Formular geht an `/`, und `?thema=` wird per `302` auf `/thema/{slug}` geführt (F6). `/*?thema=` steht in der robots.txt-Sperrliste.
>
> Wer diese Grenze zurückschieben will, ändert diesen Absatz zuerst.

## A2. Schreibweise & Sprache

- Der Name ist **immer klein**: `klatxt`. Nie „Klatxt", nie „KLATXT" (Ausnahme: Versalien-Laufweite in Metadaten-Labels, wo der Name nicht vorkommt).
- **Wortmarke:** Monospace, `letter-spacing: 0.22em`, `kla` in `ink`, `txt` in `dissent`, Gewicht 500.
- **Das Wort „Klartext" kommt in der Oberfläche nicht vor** — nicht in Buttons, Hilfetexten, Fehlermeldungen, Rechtstexten. Es kollidiert mit dem Markennamen. Ersatz: „deutlich", „unmissverständlich", „ohne Umschweife", „roher Text".
- Oberfläche und Rechtstexte auf **Deutsch**. Code, Kommentare, Commits, Branch-Namen auf **Englisch**.
- Kein Duzen/Siezen-Mischmasch: durchgehend **Du**, sachlich, keine Ausrufezeichen, keine Emojis in der Oberfläche.
- **Englische Begriffe bleiben im Code.** Die gespeicherten Bewertungswerte heißen `like` und `dislike`, sichtbar steht „zustimmung" und „widerspruch". A2 gilt für die Oberfläche, A13 für den Code — beides gleichzeitig, ohne Ausnahme für eingebürgerte Anglizismen.

## A3. Produktregeln — nicht verhandelbar

Diese Liste ist **kein vergessenes Backlog**. Wenn etwas davon fehlt, ist das Absicht. Assistenten dürfen sie **nicht** als Lücke „ergänzen".

- ⚠️ **Folgen von Personen** — seit dem 8. August 2026 zugelassen, in engen Grenzen. Konten können einander folgen und wieder entfolgen. **Mehr nicht:** keine Benachrichtigung über eine neue Folge, kein personalisierter Feed, keine sichtbare Followerzahl, keine Sortierung und keine Empfehlung, die darauf zugreift.
  Der Grund für das ursprüngliche Verbot bleibt gültig und ist der Grund für die Grenzen: eine sichtbare Followerzahl ist ein Punktestand, ein Folgen-Feed ist eine Beliebtheitssortierung, und beides stellt Reichweite über Strittigkeit. Wer eine dieser Grenzen verschieben will, ändert diesen Absatz zuerst.
- ⚠️ **Themen im Abo** — seit dem 23. August 2026 zugelassen: ein Konto hakt Themen an und bekommt **einmal täglich** eine Mail mit den neuen Beiträgen darin. Das ist kein Widerspruch zur Zeile darüber, sondern ihr Gegenstück: ein Thema gehört niemandem, jeder Beitrag darin löst dieselbe Mail aus, und es gibt nichts zu gewichten. Innerhalb eines Themas wird nach **Strittigkeit** sortiert, mit derselben Regel wie die Liste.
  **Die Grenzen:** keine Sofortmail je Beitrag, keine Mail auf Beiträge gefolgter *Personen* (das wäre Reichweite als Verteilkanal), keine sichtbare Abonnentenzahl je Thema, keine Sortierung und keine Empfehlung, die darauf zugreift. Schalter: `klatxt.notifications.new_in_subscribed_topic`. Wer eine dieser Grenzen verschieben will, ändert diesen Absatz zuerst.
  Die Beziehung ist ein personenbezogener Datensatz: Zweck und Löschfrist stehen in der Migration, die Datenschutzerklärung nennt sie.
- ⚠️ **Blockieren** — seit dem 26. August 2026 zugelassen, in engen Grenzen.
  Ein Konto kann ein anderes blockieren und die Blockade wieder aufheben.

  **Anlass:** Apples Guideline 1.2 verlangt für Apps mit nutzergenerierten
  Inhalten eine Möglichkeit, missbräuchliche Nutzer zu blockieren. Ohne sie
  gibt es keine iOS-App. Das ist eine harte äußere Anforderung, kein
  Produktwunsch — und sie ließ sich nicht wegverhandeln, weil das
  Meldeverfahren allein (Art. 16 DSA) sie nicht erfüllt: Melden richtet sich
  an uns, Blockieren an das eigene Erleben.

  **Die Grenzen, und sie sind eng:**

  - **Der Widerspruchsbalken bleibt unberührt.** Die Stimme eines blockierten
    Kontos zählt weiter, in jeder Zahl und in jedem Balken. Das ist die
    wichtigste Grenze überhaupt: könnte man durch Blockieren Stimmen aus dem
    Balken nehmen, wäre das Signaturelement manipulierbar — und ein
    manipulierter Balken entwertet das Einzige, was klatxt von allem anderen
    unterscheidet.
  - **Keine Benachrichtigung** an das blockierte Konto. Es erfährt nichts.
  - **Keine Zahl, keine Liste** darüber, wer wen blockiert hat — auch nicht
    für Moderierende in der Oberfläche. Eine sichtbare Blockadezahl wäre ein
    Punktestand mit umgekehrtem Vorzeichen.
  - **Keine Sortierung, keine Empfehlung** greift darauf zu.
  - **Blockieren löscht nichts.** Die Beiträge und Antworten des blockierten
    Kontos bleiben für alle anderen stehen; sie werden nur der blockierenden
    Person nicht mehr angezeigt.
  - **Blockieren ist keine Moderation.** Es ersetzt keine Meldung und keine
    Entscheidung nach Art. 17 DSA — wer rechtswidrige Inhalte sieht, meldet
    sie weiterhin.

  **Der Preis, offen benannt:** klatxt bekommt damit ein Personen-Feature,
  und die Liste darunter beginnt mit dem Satz, dass es keine geben soll. Wer
  blockiert, sieht einen Ausschnitt der Diskussion statt der Diskussion —
  auf einer Plattform, deren Anspruch das Aushalten von Widerspruch ist, ist
  das die eigentliche Zumutung. Genau deshalb wirkt es nur auf die
  Anzeige und nie auf die Zahlen: was jemand für sich ausblendet, ändert
  nicht, was gilt.

  Wer diese Grenzen verschieben will, ändert diesen Absatz zuerst.

- ❌ **Kein Profilbild, kein Avatar** — nirgends. Auch kein generierter Platzhalter, kein Initialen-Kreis, kein Gravatar.
- ❌ **Kein Karma**, keine Punkte, keine Ränge, keine Badges, keine Bestenlisten.
- ❌ **Keine Hashtags.**
- ❌ **Keine klickbaren Links.** URLs werden als roher Text gerendert: sichtbar, markierbar, kopierbar — nicht anklickbar, kein `target`, keine Vorschau, keine Auto-Verlinkung.
- ⚠️ **KI-Faktencheck — am 9. August 2026 aus dem Projekt genommen.** Beiträge und Kommentare werden nicht maschinell auf Wahrheitsgehalt geprüft: kein sichtbarer Hinweis, keine Kennzeichnung, keine automatisch erzeugte Gegendarstellung, kein Score im Hintergrund.
  Die Begründung stand von Anfang an im Sprintplan und bleibt gültig: Kennzeichnungspflicht für maschinell erzeugte Inhalte, Haftung für die generierte Aussage, und die Frage, ob klatxt damit die Neutralität als Hostingdienst aufgibt.
  **Geparkt, nicht gestrichen.** Der Gedanke bleibt im Sprintplan dokumentiert; eine Wiederaufnahme ist ein eigenes Projekt mit eigenem Rechtsrahmen und ändert zuerst diesen Absatz.
  Zum Stand: implementiert war er nie — weder Route noch Spalte noch Schalter. Sein Fehlen ist kein Rückstand.
- ⚠️ **Selbstauskunft zur Entstehung eines Beitrags** — seit dem 27. August 2026 zugelassen, und ausdrücklich **nicht** dasselbe wie die Zeile darüber. Der Unterschied ist, wer spricht: der Faktencheck hätte klatxt über einen fremden Text urteilen lassen; hier sagt die schreibende Person selbst, wie ihr Text entstanden ist (`posts.digital_source_type`, Werte in `klatxt.digital_source.available`). Der Anlass ist Art. 50 Abs. 4 KI-VO — die Offenlegungspflicht trifft die schreibende Person, klatxt stellt nur das Feld bereit.
  **Die Grenzen:** freiwillig, ohne Vorbelegung (kein automatisches `human` — das wäre eine Behauptung, die niemand aufgestellt hat), keine Prüfung und kein Widerspruch der Plattform, kein Score, keine Sortierung und keine Filterung darauf, keine Kennzeichnung von sich aus. Ohne Angabe steht am Beitrag nichts. Wer eine dieser Grenzen verschieben will, ändert diesen Absatz zuerst.
  Die Angabe ist personenbezogen: Zweck und Löschfrist stehen in der Migration, sie lebt und stirbt mit dem Beitrag.

Statt Avataren steht die **Thread-Position als Monospace-Nummer** (`1.1.2.1`).

**Nicht mehr Teil dieser Liste** (bewusst gestrichen, siehe stattdessen die genannten Stellen): Benachrichtigungen über Bewertungen · externe Ressourcen · Drittanbieter-Skripte. Für diese gelten jetzt die technischen und rechtlichen Regeln aus A11 (Einwilligung), A12 (CSP-Allowlist), E1 (Performance-Budget) und F (SEO/GEO) — kein Produktverbot, aber auch kein Freifahrtschein.

## A4. Design-Tokens — Single Source of Truth

Farben werden **nie** als Literal im Code geschrieben. Immer über Token referenzieren (`var(--ink)` / Asset Catalog / `MaterialTheme`). Die einzige Datei mit Hexcodes ist `resources/css/tokens.css`; ein Test schlägt fehl, sobald anderswo unter `resources/` einer auftaucht.

**Zwei Darstellungen, ein Tokensatz.** Nur die Farbtoken werden überschrieben — Größen, Gewichte, Laufweiten und Abstände sind in beiden identisch. Genau deshalb verschiebt der Wechsel kein Layout.

| Token | Hell | Dunkel | Verwendung |
|---|---|---|---|
| `ink` | `#000000` | `#FFFFFF` | Text, Wortmarke „kla" |
| `paper` | `#F5F5F5` | `#000000` | Seitenhintergrund, der Grund zwischen den Blöcken |
| `surface` | `#FFFFFF` | `#141414` | Blöcke, Kopf und Fuß, Eingabefelder |
| `rule` | `#8C8C8C` | `#FFFFFF` | Linien, Rails, Trenner |
| `muted` | `#6E6E6E` | `#8A8A8A` | Metadaten, Sekundärtext |
| `agree` | `#2942C9` | `#93A7FF` | Zustimmung (Ultramarin) |
| `dissent` | `#7A2B5E` | `#E79BC8` | Widerspruch (Pflaume), Wortmarke „txt" |
| `topic-*` | 18 Pastelltöne | 18 dunkle Töne | Fläche je Thema in der Schreibansicht |

**Themenfarben (`--topic-arbeit` … `--topic-wohnen`):** achtzehn Pastelltöne auf einem Farbkreis, verteilt über den Goldenen Winkel — seit dem 4. August 2026 **mit** dritter, vierter und fünfter Farbfamilie. Die alte Regel (nur Aufhellungen von `agree` und `dissent`) ist gefallen: mit achtzehn Themen gibt sie keine unterscheidbaren Flächen mehr her. `agree` und `dissent` bleiben die einzigen Farben **mit Bedeutung**; keine Themenfarbe darf einer von beiden nahekommen. Ausgerechnet als Hex hinterlegt und nicht als `color-mix()`/`hsl()`, weil `klatxt:contrast` Hexwerte liest und eine Mischfunktion nicht sieht. Dunkel hat einen eigenen Satz mit gleichem Farbton bei niedriger Helligkeit; geerbte helle Werte wären weiße Schrift auf Pastell. Textfarbe ist immer `ink`, niedrigste geprüfte Werte 12,79:1 (hell) und 10,73:1 (dunkel). Der Ton hängt am **Slug**, nicht an der Listenposition — ein neues Thema bekommt den nächsten freien Ton. Vollständige Ableitung in `docs/design-spec.md`.

**Geprüfte Kontrastwerte (WCAG 2.1), Stand 23. August 2026:**

| Kombination | Hell | Dunkel | Bewertung |
|---|---|---|---|
| `ink` auf `paper` | 19,26:1 | 21,00:1 | AAA |
| `ink` auf `surface` | 21,00:1 | 18,42:1 | AAA |
| `muted` auf `paper` | 4,68:1 | 6,08:1 | AA |
| `muted` auf `surface` | 5,10:1 | 5,34:1 | AA |
| `agree` auf `paper` | 7,09:1 | 9,21:1 | AA |
| `agree` auf `surface` | 7,73:1 | 8,08:1 | AA |
| `dissent` auf `paper` | 8,25:1 | 9,92:1 | AA |
| `dissent` auf `surface` | 8,99:1 | 8,70:1 | AA |
| `rule` auf `paper` (Linie) | 3,08:1 | 21,00:1 | ≥ 3:1 |
| `rule` auf `surface` (Linie) | 3,36:1 | 18,42:1 | ≥ 3:1 |

> ⚠️ **Die Werte oben gelten für genau diese Tokens.** Wird ein Farbtoken geändert, sind **alle** Werte ungültig, bis sie neu berechnet sind. Eine Änderung ohne Neuberechnung ist ein Merge-Blocker.
>
> Prüfung mit `php artisan klatxt:contrast`. Der Befehl liest `tokens.css` — nicht diese Tabelle — und rechnet jedes Textpaar in **jedem** Theme durch, einschließlich des `prefers-color-scheme`-Fallbacks. Exit-Code 1 bei Unterschreiten. Er gehört als Schritt in die CI (E8).

➡️ **Regel:** `rule` ist eine reine **Linienfarbe** und **nie** Textfarbe — in keinem Theme. Sie erreicht 3:1 als Umriss, aber nirgends 4,5:1 als Schrift.

> **Nicht mehr gültig:** Die frühere Sonderregel „`muted` nicht als Textfarbe auf `paper`" ist entfallen. Sie stammte aus der Zeit des beigen Hintergrunds, auf dem `muted` nur 4,41:1 erreichte. Auf dem hellen Grau sind es 4,68:1, auf Weiß 5,10:1, auf Schwarz 6,08:1 — `muted` ist auf jedem Grund zulässig. Der niedrigste Wert ist knapp: **`paper` darf nicht dunkler werden**, ohne dass `muted` mitwandert. Bei `#F2F2F2` wären es 4,55:1 gewesen, und so dicht an der Grenze soll keine Textfarbe stehen.
>
> **Der Flächenkontrast ist zurück, seit dem 23. August 2026.** Vom 9. bis zum 23. August waren `paper` und `surface` derselbe Wert; Struktur entstand allein über Linien, und `rule` wurde dafür deutlich dunkler. Jetzt liegt wieder ein Grund unter den Flächen: helles Grau, weiße Blöcke darauf, dunkel umgekehrt — dort ist der Grund reines Schwarz und der Block hebt sich nach oben ab. `rule` behält seinen dunklen Wert: die Linie ist weiterhin bedeutungstragend und muss jetzt auf **beiden** Gründen 3:1 erreichen, was sie mit 3,08:1 auf `paper` gerade noch tut.
>
> **Was auf dem Grund steht, steht in einem Block.** Eine Seite ohne eigene Blockliste — Rechtstext, Formular, Einstellungen — bekommt einen Block um ihren Inhalt (`.shell--card`). Auf dem Grund selbst steht nur, was zwischen den Blöcken liegt: Sortierleiste, Blätterung, Kopf und Fuß.

**Umschalten der Darstellung:** serverseitig über ein Cookie, nicht über `localStorage` und ein Skript im Seitenkopf. Der Server schreibt die Wahl ins `html`-Element, bevor die erste Zeile das Haus verlässt — damit blitzt nie die falsche Fassung auf, es braucht kein Inline-Skript und entsprechend keine CSP-Nonce, und der Schalter funktioniert ohne JavaScript. Ohne getroffene Wahl entscheidet `prefers-color-scheme`.

## A5. Typografie

**Durchgehend Monospace — eine einzige Schriftfamilie für alles.** Kein Schriftwechsel für Überschriften, keine Grotesk daneben.

- **IBM Plex Mono**, selbst gehostet als WOFF2 (Web) bzw. gebündelt (Apps), Schnitte **400 / 500 / 600**. Selbsthosting bleibt gesetzt — nicht als Produktdogma, sondern aus drei Gründen: Preload und `size-adjust` gehen nur lokal (E1/CLS), Google Fonts über CDN ist in Deutschland datenschutzrechtlich angreifbar, und ein Font-Request an Dritte kostet einen zusätzlichen Verbindungsaufbau im kritischen Pfad.
- Systemstack nur als Fallback: `ui-monospace, SFMono-Regular, Menlo, Consolas, monospace`.
- Hierarchie entsteht über **Gewicht, Versalien, Laufweite, Farbe, Größe** — nie über eine andere Schrift.

**Skala** (Web px = iOS pt = Android sp als Basiswert, danach skaliert das System):

| Ebene | Größe | Zeilenhöhe |
|---|---|---|
| Titel | 18–21 | 1,3 |
| Fließtext | 15 | 1,65–1,72 |
| Kommentar | 14 | 1,65–1,72 |
| Metadaten / Positionsnummer | 11 | 1,4 |

Monospace läuft optisch größer als Grotesk — die Skala ist deshalb bewusst kleiner und die Zeilenhöhe höher. **Nicht „korrigieren".**

## A6. Layout

- **Mobile-first**, Referenzbreite **430 px**. Desktop ist die Erweiterung, nicht der Ausgangspunkt.
- **Einrückung über 13-px-Rails** (`border-left`), nicht über Padding. Das ist das strukturelle Motiv der Threads.
- Primäre Aktionen liegen in der **Daumenzone** (unten, sticky).
- **Touch-Ziele mindestens 44 × 44 px** (iOS-Richtwert; Android ≥ 48 dp).
- Keine Modals für Kerninhalte. Kein Infinite Scroll ohne Endezustand.

## A7. Inhalte & Validierung

| Feld | Min | Max |
|---|---|---|
| Titel | 15 | 120 |
| Beitrag | 200 | 5000 |
| Kommentar | 2 | 2000 |

- Zeichenzähler wird **erst ab 80 % des Maximums** eingeblendet.
- Diese Grenzen gelten **identisch** in DB-Schema, Server-Validierung und jedem Client. Bei Änderung: **alle drei Stellen** anpassen, sonst entstehen Beiträge, die kein Client mehr bearbeiten kann.
- Server-Validierung ist die Wahrheit. Client-Validierung ist Komfort, nie Sicherheit.
- Zeichenzählung auf **Grapheme**, nicht Bytes (Umlaute, Emojis).

**Bearbeiten eines veröffentlichten Beitrags (Stand 3. August 2026):** erlaubt, aber nur für das eigene Konto und nur mit Spur. Vorher war es gesperrt, weil fremde Antworten sonst neben einer Behauptung stünden, die es nie gab — das Argument gilt weiter, trägt aber nicht bis zum Verbot: ein Tippfehler im ersten Satz einer These bliebe sonst für immer stehen, und der einzige Ausweg wäre ein zweiter, fast gleicher Beitrag.

Was dabei gilt:

- Es gelten **immer die vollen Regeln** (Titel, Thema, Mindestlänge). Ein veröffentlichter Beitrag fällt nicht auf Entwurfsniveau zurück — `PostRequest::wantsToPublish()` erzwingt das unabhängig davon, welcher Knopf ankommt.
- **`edited_at` wird gesetzt**, aber nur wenn sich Titel, Text oder Thema tatsächlich geändert haben. Ein „bearbeitet" ohne Bearbeitung wäre eine falsche Angabe (E7).
- Sichtbar am Beitrag als „bearbeitet …", im Markup als `dateModified`, in der Sitemap über `lastContentChangeAt()`.
- **Unangetastet bleiben Slug** (F1: nach Veröffentlichung unveränderlich), **`published_at`** und **die Stimmen**. Eine Korrektur setzt keine Bewertung zurück.
- **Gelöscht wird weiterhin nur, was nie öffentlich war.** Dafür gibt es keine Spur, die das auffangen könnte: mit dem Beitrag verschwände der ganze Thread, und die Antworten gehören anderen.

## A8. Feature-Flags (offene Entscheidungen)

Standardmäßig **aus**, hinter Config-Flag, in allen Clients gleich benannt:

- `stance_toggle` — Zustimmung / Widerspruch / Nachfrage auf Kommentaren
- `widerspruchsschnitt` — Umstrittenheits-Durchschnitt im Profil

Flag-Zustand kommt vom Server, nicht aus dem Client-Build.

## A9. API-Vertrag (Web ↔ iOS ↔ Android)

**API-first ist Pflicht, von Anfang an** — auch solange nur der Web-Client existiert.

**Web und App können dasselbe** (Stand 26. August 2026). Jede Handlung, die
im Browser geht, geht auch über die API — und umgekehrt. Eine Funktion, die
es nur auf einer Seite gibt, ist eine zweite Wahrheit: dieselbe Person dürfte
im Browser mehr als in der App, und welche der beiden Regeln gilt, hinge
daran, womit sie gerade zugreift.

Das gilt auch für die Grenzen dahinter: Zeichenlängen, Sortierungen,
Bewertungsfenster und Rate Limits kommen aus `config/klatxt.php` und sind auf
beiden Wegen dieselben. Die API darf nie großzügiger sein als das Formular.

Zwei Konsequenzen, die in der Praxis am ehesten übersehen werden:

- **Ein Fehlercode braucht einen Ausgang.** Lehnt die API mit
  `email_unverified`, `consent_required` oder Ähnlichem ab, muss es einen
  Endpunkt geben, der den Zustand auflöst. Ein Fehler, dessen Lösung nur im
  Browser liegt, ist eine Sackgasse.
- **Was in einer App keine Entsprechung hat, ist keine Ausnahme, sondern
  etwas anderes.** Formularseiten, Darstellungsschalter,
  Auffindbarkeits-Infrastruktur und die Moderationsoberfläche haben in einer
  API nichts zu suchen. Diese Fälle stehen namentlich und mit Grund in
  `tests/Feature/ApiParitaetTest.php`; eine Ausnahme ohne Begründung ist
  eine Lücke, die sich als Regel verkleidet.

Der Test dort hält die Zuordnung fest. Wer eine Web-Route ergänzt, ohne die
API mitzuziehen, lässt ihn fallen — und das ist sein Zweck.

> **Was diese Regel gekostet hat, offen benannt:** Das Meldeformular war am
> 8. August 2026 aus dem Web genommen worden; Meldungen liefen seither über
> die Kontaktadresse. Weil die API einen Meldeendpunkt braucht — Art. 16
> Abs. 1 DSA verlangt einen leicht zugänglichen elektronischen Weg, und ein
> Verweis auf eine Mailadresse ist das in einer App nicht —, ist das Formular
> am 26. August 2026 zurückgekommen. Die damalige Begründung („die Verordnung
> schreibt kein Formular vor") war richtig und ist nicht widerlegt, sondern
> überstimmt: sie galt für ein Web ohne App.

- Basis: `/api/v1/…`, Versionierung im Pfad. Breaking Changes → `v2`, kein stilles Umbauen.
- Auth: **Laravel Sanctum**, Bearer-Token für Apps, Cookie-Session fürs Web.
- JSON, Feldnamen `snake_case`, Zeitangaben **ISO 8601 UTC**.
- Paginierung **cursorbasiert** (`?cursor=`), nie Offset — sonst springen Einträge bei aktiver Sortierung.
- Einheitliches Fehlerformat:
  ```json
  { "error": { "code": "validation_failed", "message": "…", "fields": { "title": ["…"] } } }
  ```
  `code` ist maschinenlesbar und stabil; `message` ist deutsch und darf sich ändern. **Clients werten nie `message` aus.**
- **`DELETE /api/v1/account` muss existieren und wirklich löschen.** Ohne In-App-Kontolöschung blockiert der App-Store-Review (Guideline 5.1.1) und Google Play verlangt es ebenfalls.
- Ebenso Pflicht: Datenexport-Endpoint (DSGVO Art. 15/20).
- Rate Limiting serverseitig pro Nutzer **und** pro IP. Clients behandeln `429` mit Backoff, nie mit sofortigem Retry-Loop.

## A10. Datenmodell (Kern)

`users` · `posts` · `comments` · `votes` (polymorph auf post/comment) · `reports`

- Threads über **Materialized Path** (`path`-Spalte) statt rekursiver Queries — ab Tiefe 5 sonst spürbar langsam.
- `votes`: ein Vote pro Nutzer und Objekt, per Unique-Constraint erzwungen (nicht nur in der Anwendungsschicht).
- Umstrittenheit wird **nicht** bei jedem Request live über alle Votes gerechnet: denormalisierte Zähler + Cache.
- Kontolöschung: Beiträge anonymisieren oder löschen — dokumentiert im Löschkonzept, nicht ad hoc entschieden.
- Migrationen sind immer reversibel (`down()` implementiert).

## A11. Datenschutz & Recht (DE/EU)

- **Datensparsamkeit ist Feature, nicht Auflage.** Kein Feld erheben, das kein Nutzungsszenario hat.
- Keine personenbezogenen Daten in Logs (keine IP-Klartextspeicherung über das Nötige hinaus, keine E-Mail-Adressen, keine Beitragsinhalte in Fehler-Logs).
- Notice-and-Action-Verfahren (DSA) ist Teil des Produkts: Melden, Bearbeitungsstatus, Begründung.
- Impressum (DDG), Datenschutzerklärung, Community-Richtlinien, AVV mit Mittwald.
- Rechtstexte und Löschkonzept sind Code-Nachbarn: `docs/`, versioniert, nicht nur im CMS.

**Drittdienste und externe Ressourcen** (seit Streichung des Pauschalverbots in A3):

- Jeder eingebundene Drittdienst wird in `docs/drittdienste.md` erfasst: Anbieter, Zweck, verarbeitete Daten, Rechtsgrundlage, Serverstandort, AVV vorhanden ja/nein. Kein Eintrag → keine Einbindung.
- Alles, was nicht **technisch notwendig** ist (Analytics, Heatmaps, eingebettete Inhalte Dritter), lädt **erst nach Einwilligung** (§ 25 TDDDG). Nicht „nach Seitenaufruf mit Banner darüber".
- Reichweitenmessung bevorzugt serverseitig oder cookiefrei (z. B. selbst gehostetes Matomo/Plausible) — dann entfällt der Consent-Layer und E1 bleibt heil.
- US-Anbieter nur mit geprüfter Transfergrundlage. Ein SDK im App-Build ist datenschutzrechtlich dasselbe wie ein Skript auf der Website.
- **Keine Session-Recorder auf Seiten mit Eingabefeldern.** Beitrags- und Kommentarfelder enthalten unveröffentlichte Meinungsäußerungen — deren Mitschnitt ist ein eigener Verarbeitungsvorgang.

> Das ist eine operative Checkliste, keine Rechtsberatung. Juristische Prüfung bleibt Pflicht.

## A12. Sicherheit

- Keine Secrets im Repo. `.env` ist ignoriert, `.env.example` gepflegt.
- Jede Ausgabe von Nutzerinhalt ist escaped. Nie `{!! !!}`, nie `innerHTML`, nie `AttributedString`-HTML-Parsing für Nutzerinhalt.
- Autorisierung über Policies, geprüft **serverseitig** bei jedem Endpoint — nicht durch Ausblenden von Buttons.
- Uploads existieren im MVP nicht. Wer sie einbaut, öffnet einen eigenen Sicherheits- und Rechtsraum.
- Abhängigkeiten: `composer audit` / `npm audit` in CI, Dependabot aktiv.

## A13. Arbeitsweise für KI-Assistenten

1. **Prüfen, nicht annehmen.** Vor Änderungen den Ist-Zustand lesen (Dateien, Migrationen, Konfiguration). Keine Bibliothek, kein Hosting-Feature, keine API als vorhanden voraussetzen.
2. **Kleine Diffs.** Eine Aufgabe = ein Commit-fähiger Schritt. Diff zeigen, bevor breit umgebaut wird.
3. **Keine ungefragten Zusatzfeatures.** Besonders nicht die unter A3 verbotenen. „Ich habe gleich noch Avatare/Karma/Follow ergänzt" ist ein Fehler, kein Service.
4. **Keine neuen Abhängigkeiten ohne Rückfrage.** Begründung: was löst sie, was kostet sie, was ist die Alternative in Bordmitteln.
5. **Unsicherheit benennen**, statt plausibel klingend zu raten. Offene Punkte als `TODO(entscheidung):` markieren.
6. Nichts löschen, was nicht Teil der Aufgabe ist — auch keine „aufräumenden" Umformatierungen.

## A14. Git & Definition of Done

- Branches: `feat/…`, `fix/…`, `chore/…`, `docs/…`
- Commits: Conventional Commits, englisch, Imperativ (`feat(comments): add materialized path`)
- `main` ist immer deploybar. Kein Direkt-Push auf `main`.

**Definition of Done:** siehe die PR-Checkliste in **E9**. Sie ist die einzige gültige Liste — nicht duplizieren.

---

# Teil B — Web (Laravel 11 / PHP 8.3 / MySQL / Livewire 3)

**Hosting:** Mittwald Managed Hosting, Domain `klatxt.de`, Document Root auf `/public`.

> **Korrektur (2. August 2026):** Installiert ist **Laravel 12**, nicht 11. Und das Frontend ist **serverseitig gerendertes Blade mit klassischen Controllern** — Livewire liegt zwar in `composer.json`, wird aber nirgends verwendet. Das ist kein Rückstand, sondern für F7 der bessere Zustand: was erst per `wire:`-Nachladen erscheint, ist für viele Crawler nicht vorhanden. Livewire kommt erst dazu, wo es einen Grund gibt, der schwerer wiegt.

- PHP 8.3, `declare(strict_types=1)` in jeder Datei, Typen an allen Signaturen.
- Standard: **Laravel-Bordmittel vor Paketen.** Breeze für Auth, Sanctum für API.
- **Livewire 3** fürs Frontend. Kein React/Vue-Build, solange es nicht zwingend nötig ist — spart auf Mittwald das Node-Add-on und die Deploy-Komplexität.
- Alpine.js nur für lokalen UI-Zustand (Zeichenzähler, Toggles). Kein Datenfluss über Alpine.
- **Geschäftslogik nicht in Livewire-Komponenten.** Komponente orchestriert, Action-/Service-Klasse entscheidet, Model bleibt schlank.
- `wire:key` bei jeder Schleife über Beiträge und Kommentare — sonst rendert der Thread falsch.
- **Larastan Level 6**, Laravel Pint (PSR-12) als Formatter. Beides in CI.
- Tests mit **Pest**: Feature-Tests für jeden Endpoint und jede Livewire-Komponente, Unit-Tests für die Umstrittenheits-Berechnung.
- N+1 vermeiden: `with()` explizit, `Model::preventLazyLoading()` in lokaler Umgebung aktiv.
- Cache/Session über **Redis**, wenn verfügbar; sonst `database`. Nie `file` in Produktion.
- Queue-Worker auf Managed Hosting per Cronjob: `queue:work --stop-when-empty --max-time=55`. Kein Supervisor vorhanden.
- **CSS/Fonts lokal.** Fonts als WOFF2 in `public/fonts`, `font-display: swap`, Preload für den 400er-Schnitt.
- **Content-Security-Policy** mit expliziter **Allowlist** statt Pauschalverbot: `default-src 'self'`, jede externe Quelle wird einzeln eingetragen und in `docs/drittdienste.md` begründet (A11). Kein `unsafe-inline` für Skripte — Livewire und Alpine kommen mit Nonces aus.
- Jede neu eingetragene CSP-Quelle ist im PR sichtbar. Das ist die technische Stelle, an der „mal eben ein Skript einbinden" auffällt.
- Kein `target="_blank"` und kein Auto-Linking in Nutzerinhalten. URLs bleiben Text.
- OG-Bilder pro Diskussion werden **serverseitig** generiert (Balken groß, Monospace, ink/paper) — sie sind das zentrale Distributionsasset. Seit dem 16. August 2026 umgesetzt unter `/{slug}/og.png`, gezeichnet mit derselben WOFF2-Datei, die der Browser lädt (FreeType kann das seit 2.10.2 — eine zweite Kopie als TTF ist nicht nötig und wäre eine Datei, die beim nächsten Schriftwechsel vergessen wird), und mit den Farbtoken aus `tokens.css` statt mit Hexwerten im Code.
  - **Kein Pseudonym und keine sonstige Personenangabe im Bild.** Ein OG-Bild wird von Messengern und Plattformen abgeholt und dort dauerhaft zwischengespeichert — außerhalb jeder Löschfrist, die klatxt zusagen kann. Was einmal darin steht, lässt sich nicht zurückholen. These, Balken und Zahlen genügen; wer geschrieben hat, steht auf der Seite.
  - Ohne eine einzige Stimme wird **kein** Balken gezeichnet, nur der leere Umriss. Eine erfundene Aufteilung im meistgeteilten Element wäre der schlimmste Ort für eine erfundene Zahl.
  - Entfernte, zurückgezogene und Entwurfs-Beiträge bekommen kein Bild und kein `og:image`.
- Semantisches HTML: `<article>`, `<ol>` für Threads, Überschriftenhierarchie ohne Sprünge. Der Widerspruchsbalken braucht ein textliches Äquivalent für Screenreader (z. B. „62 % Widerspruch bei 148 Bewertungen").

---

# Teil C — iOS

> Die App ist **Post-MVP**. Diese Regeln gelten ab dem ersten Commit im iOS-Repo — der API-Vertrag (A9) gilt aber schon vorher.

- **SwiftUI**, Swift 5.9+, Ziel iOS 16+. Kein UIKit außer wo SwiftUI nachweislich nicht trägt.
- Architektur: Views dumm, `@Observable`-ViewModels für Zustand, eigener `APIClient` als einzige Netzwerkschicht. Kein Netzwerkaufruf aus einer View.
- Async/await, kein Combine für neuen Code. Kein Force-Unwrap in produktivem Code.
- **Drittanbieter-SDKs nur nach Freigabe** und nur mit Eintrag in `docs/drittdienste.md` (A11). Analytics- und Crash-SDKs starten erst nach Einwilligung, nicht im `applicationDidFinishLaunching`. Werbe-SDKs bleiben ausgeschlossen. Abhängigkeiten grundsätzlich minimal, per SwiftPM.
- Wenn ein SDK Tracking im Sinne von ATT betreibt, ist die `AppTrackingTransparency`-Abfrage Pflicht und die Privacy-Manifest-Datei (`PrivacyInfo.xcprivacy`) muss die Gründe korrekt deklarieren.
- IBM Plex Mono **im Bundle**, nicht nachgeladen. Dynamic Type wird unterstützt: relative Größen statt fixer Punktwerte, Layout muss bei XXL noch lesbar sein.
- Farbtoken als **Color Set im Asset Catalog** mit hinterlegter Dark-Variante. Kein `Color(hex:)` im Code.
- **URLs in Nutzerinhalt nicht antippbar:** Datendetektoren aus, kein `LinkedText`, kein `AttributedString`-Auto-Linking.
- Kein Zugriff auf Fotobibliothek oder Kamera — es gibt keine Avatare und keine Uploads. Entsprechend **keine** solchen Berechtigungen in der `Info.plist`.
- Push ist zulässig, aber nach Relevanz gestaffelt: Antworten standardmäßig an, Bewertungen standardmäßig **aus** und einzeln abschaltbar. Ein Push pro Bewertung ist bei einem strittigen Thread ein Dauerfeuer — Bewertungen werden gebündelt und höchstens einmal täglich zugestellt.
- App Store: In-App-Kontolöschung (Guideline 5.1.1) über `DELETE /api/v1/account`; Privacy Nutrition Labels ehrlich ausfüllen („Data Not Collected", wo es stimmt); **kein reiner WebView-Wrapper** (Guideline 4.2 Minimum Functionality).
- Tests: XCTest für ViewModels und Dekodierung, Snapshot-Tests für den Widerspruchsbalken.
- VoiceOver: Balken mit `accessibilityLabel` und `accessibilityValue`, Thread-Position vorlesbar.

---

# Teil D — Android

> Ebenfalls Post-MVP. Gleiche Regeln, andere Plattform-Details.

- **Kotlin**, **Jetpack Compose**, `minSdk 26`, aktuelles `targetSdk`. Kein XML-Layout für neue Screens.
- Architektur: Compose-UI + `ViewModel` + Repository, `StateFlow` als Zustands-Träger. Netzwerk über Retrofit/Ktor + `kotlinx.serialization` in **einer** Schicht.
- Coroutines/Flow, kein RxJava. Kein `!!`.
- **Drittanbieter-SDKs nur nach Freigabe** und mit Eintrag in `docs/drittdienste.md` (A11). Analytics/Crash-Reporting erst nach Einwilligung initialisieren, niemals im `Application.onCreate()`. Keine Werbe-SDKs. Beitragsinhalte gehören nie in einen Crash-Report.
- Material 3 als technische Basis, aber **vollständig überschriebenes Theme** — klatxt-Token statt Material-Defaults, kein Dynamic Color / Material You.
- IBM Plex Mono als **Bundled Font Resource**, nicht über Downloadable Fonts — sonst hängt die Textdarstellung an einem Netzabruf.
- Größen in `sp` für Text (Skalierung der Systemeinstellung respektieren), `dp` für Abstände. Touch-Ziele ≥ 48 dp.
- **URLs in Nutzerinhalt nicht antippbar:** `autoLink="none"`, kein `LinkifyText`, keine `ClickableText` auf erkannten URLs.
- Keine Berechtigungen für Kamera, Speicher, Kontakte, Standort. `INTERNET` reicht.
- Play Console: Data-Safety-Formular ehrlich, Konto-Löschweg (in-App **und** als Web-URL) hinterlegen.
- Zurück-Navigation und Predictive Back müssen funktionieren; Zustand übersteht Konfigurationswechsel und Prozess-Tod (`SavedStateHandle`).
- Tests: JUnit für ViewModels, Compose-UI-Tests für Thread-Rendering und Zeichengrenzen.
- TalkBack: Balken mit `contentDescription`, die den Prozentwert und die Anzahl nennt.

---

# Teil E — Qualitätsziele & Quality Gates

> Regeln, die nicht automatisiert geprüft werden, werden nicht eingehalten.
> Teil E macht die Vorgaben aus A–D messbar und erzwingt sie in Hooks und CI.

## E1. Performance-Budget (verbindlich)

Referenz: mobil, gedrosseltes 4G, 430 px, Thread-Seite mit 50 Kommentaren.

| Kennwert | Budget | Anmerkung |
|---|---|---|
| LCP | **< 2,0 s** | strenger als der CWV-Standard von 2,5 s — klatxt liefert Text, kein Hero-Bild |
| CLS | **< 0,1** | Hauptrisiko ist der Font-Swap, siehe unten |
| INP | **< 200 ms** | |
| Lighthouse Performance (mobil) | **≥ 90** | ohne Bild- und Video-Content erreichbar |
| HTML-Dokument | **< 60 KB** gzip | |
| JS gesamt | **< 40 KB** gzip | Livewire + Alpine sind bereits das Budget |
| Fonts gesamt | **< 80 KB** | 3 Schnitte, WOFF2, auf `latin` subsetted |

- 400er-Schnitt **preloaden**, `font-display: swap`, gegen den Sprung beim Tausch `size-adjust`/`ascent-override` am Fallback setzen. Monospace-Fallback und IBM Plex Mono haben unterschiedliche Laufweiten — ohne Metrik-Angleich entsteht CLS genau im Fließtext.
- Bilder gibt es nur als OG-Grafiken (nicht im Viewport). Falls je Bilder in die Seite kommen: `width`/`height` gesetzt, unterhalb der Falz `loading="lazy"`, LCP-Kandidat nie lazy sondern `fetchpriority="high"`.
- Budget-Verstoß = **Merge gesperrt**, nicht „später optimieren".

## E2. Fehlerbehandlung

- Jeder Netzwerk- oder `wire:`-Aufruf hat einen Fehlerpfad mit **sichtbarer Rückmeldung**. Kein stiller Abbruch.
- **Keine leeren `catch`-Blöcke.** Minimum: Logging ohne personenbezogene Daten + Fallback-Zustand in der Oberfläche.
- `JSON.parse` / Dekodierung immer abgesichert. Ein Feldtyp-Wechsel in der API darf einen Client nie zum Absturz bringen, sondern führt zu einem lesbaren Zustand.
- Der Nutzer sieht nie einen rohen Fehlercode ohne Handlungsoption („Erneut versuchen", „Entwurf ist gespeichert").
- Ein verlorener Beitragsentwurf ist ein schwerer Fehler: Entwürfe überleben Verbindungsabbruch, Neuladen und App-Wechsel.

## E3. Textbausteine an genau einer Stelle

- **Keine hartcodierten nutzersichtbaren Strings.** Web: `lang/de.json` + `__()`. iOS: `Localizable.strings`. Android: `strings.xml`.
- Auch bei nur einer Sprache: die drei Clients müssen dieselben Formulierungen zeigen, sonst driften Fehlermeldungen und Hinweistexte auseinander.
- `aria-label` / `contentDescription` ebenfalls über Textbausteine, nie inline.
- Serverfehler kommen als stabiler `code` (A9); die Anzeige-Formulierung liegt beim Client.

## E4. Dateigrößen & Zuständigkeit

| Artefakt | Grenze | Danach |
|---|---|---|
| Blade-View | 250 Zeilen | in Partials aufteilen |
| Livewire-Komponente | 200 Zeilen | Logik in Action-/Service-Klasse |
| Inline-CSS | 30 Zeilen | eigene Datei |
| Inline-JS | 20 Zeilen | Alpine-Komponente oder ES-Modul |
| SwiftUI View / Composable | 150 Zeilen | in Unteransichten zerlegen |

- Keine globalen JS-Funktionen — ES-Module oder `Alpine.data()`.
- Magic Numbers in benannte Konstanten (`MAX_COMMENT_LENGTH`, `RAIL_WIDTH`), nicht verstreut im Code.

## E5. Geteilte Bausteine zuerst prüfen

Vor jeder neuen Komponente nachsehen, ob es sie schon gibt. Diese existieren **genau einmal pro Plattform**:

Widerspruchsbalken · Zeichenzähler (80-%-Regel) · Thread-Positionsnummer · relative Zeitangabe · Roh-URL-Renderer · Melden-Dialog · Bestätigungsdialog

Zwei Implementierungen des Balkens sind zwei Wahrheiten über das wichtigste Element des Produkts.

## E6. Barrierefreiheit — messbar

- Kontrast ≥ 4,5:1 für Text (Werte siehe A4), ≥ 3:1 für Bedienelement-Umrisse.
- **Sichtbarer Fokusring** überall, nie `outline: none` ohne Ersatz.
- Skip-Link zum Hauptinhalt, Überschriftenhierarchie ohne Sprünge.
- Jede interaktive Komponente per Tastatur bedienbar (Enter/Space); kein `onclick` im Markup.
- Jede asynchrone Änderung (Vote gezählt, Kommentar eingefügt) meldet sich über `aria-live` bzw. eine Screenreader-Ansage.
- Dialoge: Fokus-Falle, ESC schließt, Fokus kehrt zum Auslöser zurück.
- Der Balken hat immer ein Textäquivalent mit Prozentwert **und** Bewertungsanzahl.

## E7. Ehrlichkeitsregel

Das Gegenstück zur „Deceptive Code Policy" — hier keine Store-Auflage, sondern die Geschäftsgrundlage.

- **Keine erfundenen Zahlen.** Kein „142 Leute diskutieren gerade", wenn es nicht stimmt. Keine aufgefüllten Votes, keine Bot-Konten, keine simulierte Aktivität.
- Keine künstliche Verknappung. Eine Frist darf angezeigt werden,
  auch als laufende Restzeit, wenn sie echt ist, serverseitig
  gesetzt, für alle Betrachter identisch und pro Besucher nicht
  neu startet. Unzulässig bleibt jede Frist, die nur der
  Dringlichkeit dient: erfundene oder pro Sitzung zurückgesetzte
  Zeiten, Farbwechsel oder Bewegung gegen Ende, Formulierungen wie
  „nur noch kurz".
  Seit dem 8. August 2026 sind **Sekundengenauigkeit und fette
  Auszeichnung** zugelassen. Der Verzicht darauf stand hier zwei Tage
  und wird damit aufgegeben: eine sekündlich laufende, fett gesetzte
  Restzeit ist die Dringlichkeitsanzeige, die dieser Absatz sonst
  ausschließt — sie ist nur eine echte. Was bleibt: die Frist ist
  serverseitig gesetzt, für alle identisch und startet pro Besucher
  nicht neu. Farbwechsel und Bewegung bleiben verboten.
- Beiträge aus der Kaltstart-Phase stammen von echten Personen mit echter Position.
- Ein manipulierter Widerspruchsbalken entwertet das einzige Element, das klatxt von allem anderen unterscheidet. Das ist kein Wachstums-Trick, sondern Produktzerstörung.

## E8. Automatisierte Gates

**Pre-Commit (Husky oder Lefthook):**
```
Commit
  ├─ 1. Laravel Pint --test        ──(Fehler)──► abgelehnt
  ├─ 2. Larastan Level 6           ──(Fehler)──► abgelehnt
  └─ 3. Pest (betroffene Tests)    ──(rot)────► abgelehnt
                                    (grün) ──► Commit erlaubt
```

**CI bei Pull Request:**
```
PR
  ├─ 1. Pest — vollständige Suite
  ├─ 2. Larastan Level 6
  ├─ 3. composer audit / npm audit
  ├─ 4. Lighthouse CI mobil gegen E1  ──(Budget gerissen)──► Merge gesperrt
  ├─ 5. Migrationstest: migrate:fresh + rollback
  ├─ 6. Kontrast-Check aller Token-Paare (A4)
  └─ 7. Strukturierte Daten der Beitragsseite validiert (F5)
                                        (alles grün) ──► Review
```

**Apps:** SwiftLint bzw. ktlint + detekt als Pre-Commit; Build + Unit-Tests in CI. Gleiche Logik, andere Werkzeuge.

**Nicht automatisierbar** und deshalb Pflicht in der PR-Checkliste: die Verbote aus A3, die Ehrlichkeitsregel E7, Tonalität und der manuelle Screenreader-Spotcheck.

## E9. PR-Checkliste

- [ ] Pint · Larastan · Pest grün (bzw. SwiftLint/ktlint + Tests)
- [ ] Lighthouse mobil im Budget (E1)
- [ ] Keine Regel aus **A3** verletzt — kein Avatar, kein Karma, kein Follow, kein Hashtag, kein klickbarer Link
- [ ] Neue Drittdienste in `docs/drittdienste.md` erfasst, CSP-Eintrag begründet (A11/A12)
- [ ] Keine Farb-, Größen- oder Font-Literale statt Token (A4/A5)
- [ ] `rule` nicht als Textfarbe (A4)
- [ ] `php artisan klatxt:contrast` grün für **beide** Themes (A4)
- [ ] Zeichengrenzen in DB, Server und Client identisch (A7)
- [ ] Neue Strings in Textbausteinen, nicht hartcodiert (E3)
- [ ] Jeder Fehlerpfad mit sichtbarer Rückmeldung (E2)
- [ ] Fokusring, Tastaturbedienung, `aria-live`, Textäquivalent des Balkens (E6)
- [ ] Keine erfundenen Zahlen oder simulierte Aktivität (E7)
- [ ] Bei Datenänderung: Migration reversibel, Löschkonzept weiterhin gültig (A10/A11)
- [ ] Keine neue Abhängigkeit ohne Begründung im PR-Text (A13)
- [ ] Bei neuen Routen: Sperrliste, Canonical, noindex-Status und Sitemap-Eintrag geprüft (F1/F3/F6)
- [ ] Strukturierte Daten: korrekter Typ, Zahlen stimmen mit der Anzeige überein, kein Review/AggregateRating (F5)
- [ ] Inhalt steht ohne JavaScript im HTML (F7)
- [ ] Manueller Screenreader-Spotcheck durchgeführt

---

# Teil F — SEO & KI-Sichtbarkeit

> Gilt für das Web-Repo. Für die Apps nur mittelbar (Universal Links / App Links zeigen auf dieselben URLs).
> Grundsatz: klatxt hat kaum interne Wachstumsmechanik (A3). **Suche und KI-Assistenten sind der wichtigste dauerhafte Zulaufkanal** — nicht ein Nachgedanke nach dem Launch.
> Stand der Recherche: August 2026. Die Vorgaben von Google, OpenAI und Anthropic ändern sich mehrmals im Jahr — **F wird quartalsweise geprüft**, mit Datum im PR vermerkt.

## F1. URL-Struktur

**Beiträge liegen direkt hinter der Domain:** `https://klatxt.de/{slug}` — kein `/beitrag/`, kein `/t/`, kein Datum, keine ID im Pfad.

- **Slug-Bildung:** aus dem Titel, kleingeschrieben, Umlaute transliteriert (`ä→ae`, `ö→oe`, `ü→ue`, `ß→ss`), alles Nicht-Alphanumerische zu `-`, Mehrfach-Bindestriche zusammengefasst, max. **80 Zeichen**, an der Wortgrenze gekürzt. Reines ASCII — keine Prozentkodierung, kein Punycode im Pfad.
- **Eindeutigkeit** per Unique-Index auf `slug`, bei Kollision Suffix `-2`, `-3`.
- **Reservierte Slugs sind ein Blocker, kein Detail.** Weil Beiträge auf der Wurzelebene liegen, konkurrieren sie mit jeder Systemroute. Es gibt eine gepflegte Sperrliste (`login`, `registrieren`, `konto`, `einstellungen`, `impressum`, `datenschutz`, `richtlinien`, `melden`, `suche`, `ueber`, `api`, `feed`, `sitemap`, `robots`, `assets`, `.well-known` …), die als Validierungsregel bei jeder Veröffentlichung greift. Im Routing stehen Systemrouten **vor** der Catch-all-Route.
- **Slugs sind nach Veröffentlichung unveränderlich.** Eine Titelkorrektur ändert die URL nicht. Muss sie doch geändert werden: alter Slug wandert in eine `post_slugs`-Historie und liefert dauerhaft `301`.
- **Kommentare bekommen kein eigenes Dokument.** Deep Link als Fragment: `https://klatxt.de/{slug}#k4711`. Canonical ist immer die Thread-URL.
- Genau **eine** kanonische Form: kleingeschrieben, ohne abschließenden Schrägstrich, ohne `www`. Abweichungen werden per `301` zusammengeführt, nicht per Canonical „geduldet".
- Sortier- und Filterparameter (`?sort=`, `?cursor=`) sind nie indexierbar: Canonical zeigt auf die parameterlose URL. **Echte Paginierung** (`/{slug}/seite/2`) ist dagegen selbst-kanonisch und indexierbar — sonst finden Crawler tiefe Kommentare nie.

## F2. robots.txt

Wird **aus Config generiert**, nicht als statische Datei gepflegt (sonst driftet sie).

```
User-agent: *
Disallow: /api/
Disallow: /konto
Disallow: /einstellungen
Disallow: /login
Disallow: /registrieren
Disallow: /suche
Disallow: /*?sort=
Disallow: /*?cursor=
Allow: /

Sitemap: https://klatxt.de/sitemap.xml
```

**Die wichtigste Erkenntnis: Trainings-Crawler und Antwort-Crawler sind getrennte User-Agents.** Wer pauschal „die KI-Bots" sperrt, verschwindet aus den Antworten und verhindert das Training trotzdem nicht zuverlässig.

| Anbieter | Training | Suche / Antworten mit Quellenlink | Nutzergesteuerter Abruf |
|---|---|---|---|
| OpenAI | `GPTBot` | `OAI-SearchBot` | `ChatGPT-User` |
| Anthropic | `ClaudeBot` | `Claude-SearchBot` | `Claude-User` |
| Perplexity | — | `PerplexityBot` | `Perplexity-User` |
| Google | `Google-Extended` (steuert KI-Nutzung, **nicht** die Indexierung) | `Googlebot` | — |

- **Sperrt man den Suchbot statt des Trainingsbots, verschwindet man aus den KI-Antworten.** Das ist der häufigste Konfigurationsfehler — meist durch eine aus 2023 kopierte robots.txt.
- Veraltete Tokens wie `Claude-Web` oder `anthropic-ai` gehören nicht mehr in die Datei.
- Empfehlung für klatxt: **Suche und Antwort-Bots erlauben**, Trainings-Crawler bewusst entscheiden (siehe F8, Rechtsteil).
- `robots.txt` ist **keine Zugriffskontrolle**. Für mindestens einen Anbieter ist dokumentiert, dass nicht deklarierte Crawler die Direktiven umgehen; die Durchsetzung passiert über Rate Limiting und WAF (F8).

## F3. Sitemap

- **Sitemap-Index** (`/sitemap.xml`) plus Teilsitemaps, je max. 50.000 URLs und 50 MB unkomprimiert.
- Enthalten sind ausschließlich **kanonische, indexierbare URLs mit Status 200**. Kein `noindex`, keine Weiterleitungen, keine parametrisierten Varianten.
- `lastmod` muss **stimmen** — Suchmaschinen ignorieren das Feld, wenn es unglaubwürdig ist. Regel: `lastmod` = Zeitpunkt des letzten Kommentars. **Bewertungen ändern `lastmod` nicht**, sonst flattert das Feld ständig, ohne dass sich Text ändert.
- Erzeugung per geplantem Command in den Storage, Auslieferung aus dem Cache. **Nie pro Request aufbauen.**
- Keine Bild- oder News-Sitemap.
- **IndexNow** an Bing melden (Bing, Yandex, Seznam; Google beteiligt sich nicht). Für klatxt relevant, weil der Bing-Index in ChatGPT-Suchergebnisse einfließt: ein neuer Thread ist damit in Stunden statt Tagen auffindbar. Ein Ping pro neuem Beitrag, **nicht** pro Kommentar.

## F4. Metadaten

- `<html lang="de">`, `<title>`: `{Titel} — klatxt`, Ziel ≤ 60 Zeichen; ist der Titel länger als 55 Zeichen, entfällt das Suffix.
- `meta description` 150–160 Zeichen aus den ersten Sätzen des Beitrags, an der Wortgrenze gekürzt, **nie identisch** über mehrere Seiten. Kein `meta keywords`.
- **Absolutes Canonical auf jeder Seite.**
- Open Graph + `twitter:card = summary_large_image`; OG-Bild ist die generierte Balken-Grafik (Teil B).
- **Kein `nosnippet`, kein restriktives `max-snippet`** auf Beitragsseiten. Eine Seite muss indexiert **und** snippet-fähig sein, um überhaupt in generativen Suchfunktionen erscheinen zu können — `nosnippet` schließt sie dort aus.

## F5. Strukturierte Daten — verbindliche Umsetzung

### F5.1 Typenwahl — und was ausdrücklich falsch wäre

| Objekt in klatxt | Korrekter Typ |
|---|---|
| Beitrag (These) | **`DiscussionForumPosting`** |
| Kommentar / Antwort | **`Comment`**, verschachtelt im `comment`-Baum |
| Zustimmung / Widerspruch | **`InteractionCounter`** mit `LikeAction` bzw. `DislikeAction` |
| Themenseite | `CollectionPage` + `ItemList`, Beiträge per `isPartOf` verknüpft |
| Profilseite | `ProfilePage` mit `mainEntity: Person` |
| Marke / Betreiber | `Organization` + `WebSite` |
| Navigationspfad | `BreadcrumbList` |

**Drei Typen, die hier nicht verwendet werden — und warum:**

- **`Article` / `BlogPosting`:** `DiscussionForumPosting` ist bereits ein Untertyp von `Article` (über `SocialMediaPosting`) und erbt dessen Eigenschaften. Eine doppelte Auszeichnung bringt nichts. Google nennt als **ungültigen** Anwendungsfall ausdrücklich einen vom Websitebetreiber verfassten Artikel oder Blogbeitrag — auch mit Kommentaren. klatxt-Beiträge sind nutzergeneriert, also gilt Forum, nicht Blog. Andersherum gilt: Betreibertexte (Über-Seite, Richtlinien, Rechtstexte) bekommen **kein** `DiscussionForumPosting`, sondern `WebPage` bzw. `Article`.
- **`Review` / `AggregateRating`:** Das ist der Punkt, an dem ich widerspreche. Google führt „Nutzerbewertungen zu einem Produkt" explizit als ungültigen Anwendungsfall für Forum-Markup — und umgekehrt setzt `Review` ein bewertetes Objekt (`itemReviewed`) und eine Bewertungsskala voraus. Ein Widerspruchsbalken bei 62/38 ist **keine Bewertung einer Sache**, sondern eine Auszählung von Zustimmung und Widerspruch zu einer Meinung. Es gibt kein `itemReviewed` und keine Skala. Diese Auszeichnung wäre inhaltlich falsch, riskiert eine manuelle Maßnahme wegen Spam-Markup — und würde, wenn sie ausgespielt würde, Sterne unter einer Meinungsäußerung anzeigen. Das widerspricht dem Produktkern (Umstrittenheit ist keine Qualität) genauso wie E7.
- **`QAPage`:** nur, wenn die Plattform primär aus Fragen mit Antworten bestünde. klatxt besteht aus Thesen mit Widerspruch. Auch wenn das Flag `stance_toggle` mit der Option „Nachfrage" aktiv wird, bleibt es dabei.

**Das, was der Balken maschinenlesbar machen soll, leisten die `InteractionCounter`.** Google unterstützt dafür ausdrücklich Zähler für Zustimmung und Ablehnung. Das ist der korrekte, unterstützte und ehrliche Weg — nicht `AggregateRating`.

### F5.2 Format: Microdata für den Thread, JSON-LD für den Rest

Abweichend von der sonst üblichen Empfehlung: **Für `DiscussionForumPosting` und `Comment` wird Microdata direkt im Markup verwendet.** Google empfiehlt das für diesen Typ ausdrücklich, weil man sonst große Textblöcke doppelt ausliefert.

Für klatxt ist das kein Detail, sondern eine Budgetfrage: Ein Beitrag darf 5.000 Zeichen haben, ein Kommentar 2.000, und mindestens 20 Kommentare stehen im ersten HTML (F7). Als JSON-LD dupliziert wären das bis zu ~45 KB zusätzlich — **das allein reißt das 60-KB-Dokumentbudget aus E1.** Microdata schreibt dieselben Aussagen ohne Verdopplung.

JSON-LD bleibt für alles, was nicht am Text hängt: `Organization`, `WebSite`, `BreadcrumbList`, `ProfilePage`, `ItemList` auf Themenseiten.

### F5.3 Pflichtfelder je Objekt

**`DiscussionForumPosting`** (Pflicht): `author` mit `author.name`, `datePublished`, `text`.
Ergänzend umzusetzen: `headline` (der Titel), `url` (kanonische Thread-URL), `dateModified` bei Bearbeitung, `interactionStatistic` (Zustimmung/Widerspruch), `commentCount`, `isPartOf` (Themenseite), `author.url` (Profilseite).

**`Comment`** (Pflicht): `author` mit `author.name`, `datePublished`, `text`.
Ergänzend: `url` mit dem Fragment (`…#k4711`), `interactionStatistic`, verschachtelte `comment`-Kinder entsprechend der Thread-Struktur, `commentCount` bei nicht vollständig gerenderten Ästen.

**`InteractionCounter`**: `userInteractionCount` + `interactionType`.
Zustimmung → `https://schema.org/LikeAction`, Widerspruch → `https://schema.org/DislikeAction`, Antwortzahl → `https://schema.org/ReplyAction`.

### F5.4 Regeln, die bei klatxt besonders greifen

- **Verschachtelung spiegelt den Thread.** Die Materialized-Path-Struktur (A10) wird 1:1 in verschachtelte `comment`-Elemente übersetzt — nicht flach ausgegeben.
- **Vollständiger Text.** Jeder auf der Seite sichtbare Beitrag und Kommentar muss vollständig ausgezeichnet sein. Abgeschnittene Texte mit „mehr anzeigen" verletzen das und schaden zusätzlich in F7.
- **Zahlen müssen übereinstimmen.** Steht sichtbar „148 Bewertungen, 42 Antworten", dürfen im Markup keine anderen Werte stehen. Abweichende Zähler sind ein Widerspruchssignal — und gleichzeitig ein E7-Verstoß.
- **Gelöschte Beiträge, die für die Thread-Struktur erhalten bleiben**, bekommen `creativeWorkStatus: "Deleted"` statt eines erfundenen Platzhaltertexts.
- **`digitalSourceType` ist ab sofort mitzuführen.** Seit März 2026 unterscheidet Google im Forum-Markup zwischen menschlich und maschinell erzeugten Beiträgen. Ohne Angabe wird menschliche Urheberschaft angenommen — was für klatxt der Normalfall und die korrekte Voreinstellung ist. Sobald irgendwo maschinell erzeugte Inhalte entstehen (Moderationsantworten, automatische Hinweise), **muss** der entsprechende Wert gesetzt werden. Der KI-Faktencheck stand hier bis zum 9. August 2026 als drittes Beispiel und ist seitdem aus dem Projekt genommen (A3) — die Regel selbst bleibt davon unberührt. Das ist die technische Entsprechung von E7 und keine Kür.
- **Roh-URLs im Beitragstext:** Zitiert ein Beitrag eine fremde Quelle, gehört sie als `sharedContent` vom Typ `WebPage` ins Markup. Das macht die Quelle maschinenlesbar, **ohne** sie im Interface anklickbar zu machen — A3 bleibt unberührt.
- **Kein `agentInteractionStatistic` beim Autor.** Google empfiehlt dort einen Beitragszähler; klatxt zeigt aber bewusst keine Leistungszahlen pro Person (A3). Da strukturierte Daten dem sichtbaren Inhalt entsprechen müssen, wird das Feld **weggelassen** statt erfunden. Bewusster Verzicht auf eine empfohlene Eigenschaft.
- Validierung mit dem Rich Results Test als CI-Schritt; nach dem ersten Deploy die Berichte in der Search Console beobachten.

### F5.5 Profilseiten

`author.url` ist eine empfohlene Eigenschaft und zeigt auf die Profilseite, die ihrerseits `ProfilePage`-Markup tragen soll. Daraus folgt eine Korrektur an F6: Profilseiten werden **nicht pauschal** auf `noindex` gesetzt.

Regel: Ein Profil ist indexierbar und trägt `ProfilePage` mit `mainEntity: Person` (`name`, `url`, `dateCreated`), sobald die Person **mindestens drei veröffentlichte Beiträge oder Kommentare** hat. Darunter `noindex, follow`. So entsteht kein Karteileichen-Index, und die Autorenverknüpfung bleibt trotzdem intakt.

## F6. Indexierungshygiene

- **Jeder veröffentlichte Beitrag ist indexierbar** und steht in der Sitemap, auch ohne eine einzige Antwort — **geändert am 23. August 2026**. Bis dahin galt hier `noindex, follow` bis zur ersten Antwort, mit dem Thin-Content-Argument. Dagegen stand die Rechnung im Bestand: drei von sieben Beiträgen waren unsichtbar, und sichtbar wurden sie erst durch etwas, das sie ohne Sichtbarkeit kaum bekommen. Der Schalter dafür bleibt `seo.index.min_comments_for_post`; eine `1` dort stellt den alten Zustand vollständig wieder her.
- Profilseiten nach der Schwelle aus F5.5. Konto-, Melde- und Suchseiten immer `noindex`.
- Gelöschte Beiträge liefern **`410 Gone`**, nicht 404 und niemals 200 mit Hinweistext (Soft-404). **Eingelöst seit dem 16. August 2026:** eine Moderationsentscheidung nimmt den Beitrag endgültig aus der Datenbank — samt Antworten, Stimmen und ohne Frist —, und seine Adressen liefern danach dauerhaft 410 (`gone_slugs`, auch für früher vergebene Slugs und für `/beitrag/{id}`). Bis dahin blieb an seiner Stelle eine Notiz stehen; das war ein Soft-404 und damit ein Verstoß gegen genau diese Zeile.
  - **Ausgenommen: das Zurückziehen durch das schreibende Konto.** Hängen Antworten daran, bleibt der Strang mit `noindex, follow` stehen und nur der eigene Text verschwindet. Das ist kein Soft-404, weil die Seite echten Inhalt trägt — die Antworten gehören anderen Konten. Ein Knopf, der eine strittige Diskussion samt fremder Beiträge löscht, wäre das Gegenteil dessen, wofür klatxt da ist. Hängt keine Antwort daran, verschwindet der Beitrag wie bisher ganz.
  - **Ebenfalls ausgenommen: entfernte Kommentare.** Sie stehen mitten in einem Strang, der weiterbesteht, und bleiben als Notiz. Ihr Text wird nicht mehr angezeigt.
- Leere Suchergebnisse und leere Themenseiten: `noindex`.
- **Keine skalierte Seitenvermehrung.** Für jede denkbare Suchvariante eine eigene Seite zu erzeugen — Themenseiten-Kombinationen, automatisch generierte Frage-Varianten — fällt unter Googles Spam-Richtlinie zu massenhaft erzeugten Inhalten. Themenseiten entstehen aus echten Beiträgen, nicht aus Keyword-Listen.
- **Interne Verlinkung ist der wunde Punkt.** Weil Nutzer-URLs nicht klickbar sind (A3), entstehen interne Links ausschließlich durch die Plattform selbst. Es braucht deshalb von Anfang an: Themenseiten, „verwandte strittige Thesen" unter jedem Beitrag, ein Archiv nach Zeitraum. Ohne diese Struktur bleiben Threads für Crawler verwaist, egal wie gut der einzelne Text ist.
- Doppelte Inhalte reduzieren: dieselbe These nicht über mehrere Einstiegs-URLs erreichbar machen.

## F7. Sichtbarkeit in KI-Antworten

**Zuerst das, was laut Google *nicht* nötig ist** — damit niemand Zeit darin versenkt:

- `llms.txt` und ähnliche Sonderdateien: Google wertet sie **nicht** aus. Sie schaden nicht, helfen dort aber auch nicht. Anlegen nur, wenn ein anderer Dienst sie tatsächlich nutzt.
- Inhalte künstlich in „Chunks" zerlegen: nicht erforderlich, Google versteht mehrere Themen auf einer Seite.
- Texte in einer speziellen „KI-Sprache" umschreiben oder jede Frage-Variante abdecken: nicht erforderlich und im Übermaß ein Spam-Signal.
- Erkaufte oder inszenierte Erwähnungen auf anderen Seiten: unwirksam.
- Perfekt validiertes semantisches HTML: hilfreich, aber keine Voraussetzung.

*(Diese Punkte gelten für Google Search. Für andere Retrieval-Systeme gibt es keine vergleichbare offizielle Aussage — deshalb: nichts davon aktiv sabotieren, aber auch nicht optimieren.)*

**Was tatsächlich zählt:**

- **Serverseitig gerendertes HTML.** Alles, was erst durch `wire:`-Nachladen oder „Mehr anzeigen" erscheint, ist für viele Crawler nicht vorhanden — und verletzt zugleich die Vollständigkeitsregel aus F5.4. Mindestens die ersten ~20 Kommentare stehen im ersten HTML-Dokument.
- **Ohne Login lesbar.** Registrierungszwang zum Lesen beendet Suche und KI-Sichtbarkeit gleichzeitig.
- **Indexiert und snippet-fähig** (F4). Zusätzlich muss die Property in der Search Console für generative Funktionen freigeschaltet sein — das ist eine Einstellung, kein Automatismus.
- **Eigenständige Perspektive statt Allerweltsinhalt.** Googles Leitlinie für generative Funktionen stellt genau darauf ab: Erstquellen und persönliche Standpunkte schlagen zusammengefasstes Allgemeinwissen. Das ist der eine Punkt, an dem klatxt strukturell im Vorteil ist — eine Plattform, die ausschließlich aus Erstpositionen besteht, produziert genau die Art Inhalt, die in KI-Antworten zitiert wird. Der Kaltstart mit echten Gegenpositionen (E7) ist damit auch eine SEO-Maßnahme.
- **Die zitierfähige Aussage steht weit oben im DOM.** These als `<h1>`, unmittelbar darunter ein Fließtextsatz mit dem Stand: „62 % Widerspruch bei 148 Bewertungen (Stand: 1. August 2026)". Ein reiner CSS-Balken ohne Textentsprechung ist für Maschinen unsichtbar — dieselbe Anforderung wie in E6, nur aus einem anderen Grund.
- **Datumsangaben** sichtbar und als `<time datetime="…">`.
- **Markenklarheit.** „klatxt" ist ein kleingeschriebenes Kunstwort, das phonetisch nah an einem gebräuchlichen deutschen Wort liegt. Ohne konsistente Entitätssignale — Impressum, Über-Seite, `Organization`-Markup, `sameAs` auf die offiziellen Profile — ordnen Systeme Aussagen der falschen Sache zu. Bei diesem Namen ein realer Risikofaktor, kein Schönheitsfehler.
- **Agenten-Tauglichkeit im Blick behalten.** Browser-Agenten lesen DOM und Accessibility-Baum. Alles aus E6 zahlt direkt darauf ein — Barrierefreiheit und Maschinenlesbarkeit sind hier dieselbe Arbeit.

## F8. Crawler-Zugang, Durchsetzung und Lizenz

- Rate Limiting (A9) darf legitime Crawler nicht aussperren. Erkennung über **verifizierte IP-Bereiche** aus den veröffentlichten JSON-Dateien der Anbieter bzw. Reverse-DNS — **nicht** über den User-Agent-String, der frei wählbar ist.
- Anhaltende `429`/`503` an Googlebot führen zur Deindexierung. Crawler-Antworten gesondert überwachen.
- Bot-Traffic getrennt vom Nutzer-Traffic loggen, damit Reichweitenzahlen nicht verfälscht werden.
- **Rechtlicher Knoten, vor dem Launch zu lösen:** Die Inhalte gehören den Nutzern, nicht klatxt. Ob die Plattform sie für Training Dritter freigeben darf, entscheiden die Nutzungsbedingungen — nicht die robots.txt. Ein Nutzungsvorbehalt nach § 44b Abs. 3 UrhG muss **maschinenlesbar** erklärt werden; robots.txt ist dafür der übliche Ort, gehört aber zusätzlich in die Rechtstexte.
- **Beobachten, nicht sofort umsetzen:** Seit 2025 gibt es mit **RSL (Really Simple Licensing)** einen offenen Standard, der robots.txt um maschinenlesbare Lizenz- und Vergütungsbedingungen erweitert (Attribution, Pay-per-Crawl, Pay-per-Inference), und parallel die IETF-Arbeit an „AI Preferences" mit Direktiven wie `train-ai=n`. Für klatxt derzeit kein Aufwand wert — aber der Vorbehalt sollte so formuliert werden, dass ein späterer Wechsel auf ein solches Format keine Änderung der Nutzungsbedingungen erzwingt.
- **Quartalsweiser Crawler-Audit** als wiederkehrende Aufgabe: neue User-Agents aufnehmen, veraltete entfernen, prüfen ob versehentlich ein Antwort-Bot gesperrt wurde.

## F9. Messung

- Google Search Console **und** Bing Webmaster Tools ab Tag 1 (der Bing-Index speist auch ChatGPT-Suchergebnisse).
- In der Search Console zusätzlich den Bericht zu generativen KI-Funktionen auswerten — das ist die einzige Quelle mit echten Daten dazu. **Drittanbieter-Werkzeugen, die interne Ranking- oder KI-Metriken versprechen, ist nicht zu glauben**; sie haben keinen Zugriff darauf.
- Reichweitenmessung cookiefrei/serverseitig bevorzugt (A11) — sonst blockiert der Consent-Layer genau die Daten, die man braucht.
- Kennzahlen, die zählen: Anteil indexierter Threads an veröffentlichten · Zeit bis zur Indexierung · Anteil Threads mit organischem Einstieg · Referrer aus `chatgpt.com`, `perplexity.ai` und Copilot · Logfile-Auswertung der Antwort-Bots · stichprobenartige Prüfung, ob klatxt zu den eigenen Thesen zitiert wird.

## F10. Was die Produktentscheidungen strukturell kosten

Ehrlich benannt, damit es niemand später als Fehler diagnostiziert:

- Keine klickbaren Links bedeutet: **kein Linkspam-Anreiz** — ein echter Vorteil gegenüber jedem offenen Forum. Aber eben auch keine ausgehende Verlinkung und keinen natürlichen Rückverlinkungs-Anreiz. Backlinks entstehen fast nur über die OG-Balken und die LinkedIn-Verteilung.
- Kein Folgen und keine Hashtags bedeutet: **die Seitenstruktur entsteht nicht von selbst.** Themenseiten und Verwandtschaftslogik müssen gebaut werden, sonst ist die Domain eine flache Liste ohne Hierarchie.
- Kein Profilbild und keine Beitragszähler bedeutet: zwei empfohlene Autoren-Eigenschaften im Forum-Markup entfallen (F5.4). Das ist verkraftbar, aber es ist ein Verzicht — kein Versehen.

## Anhang — Häufige Fehler, die hier nicht passieren dürfen

| Fehler | Warum er falsch ist |
|---|---|
| Sortierung auf „Neu" oder „Top" **voreinstellen** | Widerspricht dem Kernversprechen (A1). Als wählbare Option ist `neu`/`alt` zugelassen, als Ausgangszustand nie |
| Sortierung nach Zustimmung zum Standard machen | A1, sie ist als Option zugelassen und nur als Option |
| Avatar-Platzhalter „für die Optik" | A3, ersatzlos gestrichen |
| Follower-Zahl im Profil | A3 |
| URLs klickbar machen „weil Nutzer das erwarten" | A3, bewusste Entscheidung |
| Google Fonts per CDN einbinden | A5 + Datenschutz + CLS |
| Zweite Schriftfamilie für Überschriften | A5, Monospace ist durchgehend |
| `rule` als Textfarbe, in irgendeinem Theme | reine Linienfarbe, erreicht nirgends 4,5:1 (A4) |
| Zeichengrenze nur im Client prüfen | A7, Server ist die Wahrheit |
| „Like“/„Dislike“ in der sichtbaren Oberfläche | A2, dort steht „zustimmung“/„widerspruch“ |
| `equal` als dritter anklickbarer Stimmwert | ein Vote ohne Richtung; der Balken misst Richtungen, nicht Teilnahme |
| Offset-Paginierung | A9, springt bei aktiver Sortierung |
| „Klartext" im Interface-Text | A2, kollidiert mit dem Markennamen |
| Votes auffüllen, damit der Balken „besser" aussieht | E7, zerstört das Kernelement |
| „X Leute diskutieren gerade" ohne echte Zahl | E7 |
| Leerer `catch`, stiller Abbruch | E2 |
| `outline: none` ohne Ersatz-Fokusring | E6 |
| Performance-Regression „später beheben" | E1, Budget ist ein Gate |
| Kontrastwerte nach Farbänderung nicht neu berechnet | A4, Merge-Blocker — `php artisan klatxt:contrast` |
| Nur ein Theme geprüft, das andere nicht | A4, der Befehl prüft beide; wer nur eins ansieht, sieht die Hälfte |
| Dark Mode über ein Inline-Skript im Kopf | A4/Teil B, braucht eine Nonce und blitzt trotzdem |
| Slug ändern, weil der Titel korrigiert wurde | F1, bricht bestehende Verlinkungen |
| Beitrags-Slug kollidiert mit einer Systemroute | F1, Sperrliste fehlt |
| Kommentare erst per Nachladen im DOM | F7, für KI-Crawler nicht vorhanden |
| Review/AggregateRating auf Bewertungen | F5.1, falscher Typ, Spam-Risiko |
| Article/BlogPosting zusätzlich zum Forum-Markup | F5.1, ungültiger Anwendungsfall |
| Thread-Markup als JSON-LD mit dupliziertem Volltext | F5.2, reißt das HTML-Budget |
| OAI-SearchBot oder Claude-SearchBot gesperrt | F2, entfernt die Seite aus KI-Antworten |
| Zähler im Markup weichen von der Anzeige ab | F5.4 + E7 |
| Gelöschter Beitrag liefert 200 mit Hinweistext | F6, Soft-404 |
| lastmod bei jeder Bewertung aktualisiert | F3, entwertet das Feld |
| Drittanbieter-Skript ohne Eintrag in docs/drittdienste.md | A11/A12 |
