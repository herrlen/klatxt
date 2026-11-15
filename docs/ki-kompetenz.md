# KI-Kompetenz bei klatxt und emuchat (Art. 4 AI Act)

Gemeinsames Blatt für beide Produkte – wortgleich in `klatxt/docs/ki-kompetenz.md` und `emuchat/docs/ki-kompetenz.md`.

**Stand:** 15.11.2026 · **Nächste Aktualisierung:** spätestens 15.11.2027 oder bei neuem Personal, neuem Modell oder neuem Modus.
Wer an klatxt oder emuchat arbeitet, liest dieses Blatt vor dem ersten Einsatz und bestätigt es (Liste unten).

## Wer am System arbeitet

| Person | Rolle | Zugriff |
|---|---|---|
| Len Messerschmidt (Studio Luy UG) | Betrieb, Entwicklung, Support, Freigaben | alles |
| Claude Code (KI-Werkzeug) | Entwicklung unter Lens Aufsicht | Code; Produktion nur nach Lens Freigabe |
| [Freelancer/Support, falls hinzukommt] | | |

## Was die Modelle können – und was nicht

- Sie **berechnen wahrscheinliche Texte**, sie wissen nichts. Sie können sicher klingen und trotzdem falsch liegen.
- **Halluzinationen:** erfundene Fakten, Zahlen, Zitate, Quellen, Paragrafen, Links. Besonders bei Recht, Medizin, Steuern,
  aktuellen Ereignissen und Nischenthemen.
- **Kein aktuelles Wissen von sich aus:** Die Modelle haben einen Wissensstand. Aktuelles kommt nur über die Websuche
  (Klatxt: automatisch bei aktuellen Fragen oder mit „Web: immer“; emuchat AI Chat: Werkzeug `web_search`) – auch
  Suchergebnisse können falsch oder veraltet sein.
- **Kein Gedächtnis:** Sie lernen nicht aus Chats. Mitgeschickt werden nur System-Prompt, Projektkontext und der Verlauf der
  einen Unterhaltung.
- **Beeinflussbar:** Texte in Dateien oder Skills können versuchen, das Modell umzusteuern (Prompt-Injection). Dagegen:
  Dateien werden als Material markiert, Skills durchlaufen einen Schnelltest und werden erst nach Freigabe aktiv.
- **Unterschiedliche Stärken:** „Schnell“ für Alltägliches, „Standard“ für Gründliches und Code, „Deutsch“ für Stil,
  „Pro“ für Schweres (dreifacher Verbrauch).

## Was wir zusagen – und einhalten müssen

- Klatxt und AI Chat geben sich nie als Mensch aus. Der KI-Hinweis steht sichtbar in jeder Chat-Ansicht.
- AI Chat in emuchat ist ein Agent mit Werkzeugen: Lesen geschieht sofort (nur, was die Person lesen darf), Schreiben
  (Ticket, Board) nur als Vorschlag, den die Person bestätigt. Was so entsteht, trägt „mit AI Chat erstellt“.
- Antworten sind maschinenlesbar als KI-erzeugt gekennzeichnet.
- Keine Dringlichkeit, kein Drängen zu Käufen, keine Ausnutzung von Alter oder Notlagen.
- Keine Auswertung von Nutzern über ihre Chats (kein Profiling, keine Stimmungsanalyse).
- Keine Hochrisiko-Zwecke (Personalauswahl, Kredit, Prüfungsbewertung).

## Umgang mit Meldungen

| Meldung | Was tun |
|---|---|
| Falsche oder gefährliche Antwort | Mit Datum, Modell (Klatxt-Name) und – nur mit Zustimmung des Nutzers – Textauszug festhalten; prüfen, ob der System-Prompt nachgeschärft werden muss; im Tagesprotokoll vermerken |
| Missbrauch / rechtswidriger Inhalt (DSA) | Innerhalb von [Frist] prüfen, Konto ggf. sperren, Entscheidung begründen und dokumentieren |
| Sicherheitslücke | Bestätigen, bewerten, beheben, Melder informieren; nie Details öffentlich vor dem Fix |
| Auskunft/Löschung (DSGVO) | Nutzer selbst: „Konto & Daten“ (Export, Löschen); sonst innerhalb eines Monats bearbeiten |
| Hinweis auf Hochrisiko-Nutzung | Nutzer auf die AGB hinweisen; bei Wiederholung sperren |

## Datenschutz im Alltag

- Chatinhalte nur ansehen, wenn ein Nutzer es für eine Meldung ausdrücklich erlaubt. Das Gateway speichert keine Inhalte –
  so bleibt es.
- Keine echten Kundendaten in Tests, Screenshots, Protokollen oder Prompts an andere KI-Dienste.
- Zugangsdaten (Tokens, Passwörter) nie in Chats, Tickets oder Protokolle; dass etwas rotiert wurde, wird notiert, der Wert nie.
- Neue Drittdienste nur nach Prüfung (Sitz, AV-Vertrag, Datenfluss) und mit Eintrag auf `/sicherheit`.

## Bestätigung

| Name | Datum | gelesen und verstanden |
|---|---|---|
| Len Messerschmidt | | |
