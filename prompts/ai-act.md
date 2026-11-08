# Aufgabe: AI-Act-Umsetzung für klatxt (chat.klatxt.de + klatxt.de + ai-gateway)

> Von Len eingebracht am 08.11.2026. Ursprünglich auf LibreChat (`chat/`) geschrieben; umgesetzt wird in `web/`
> (Entscheidung vom 08.11.2026, siehe `AI-ACT-PRUEFUNG.md` Abschnitt 7).

Lies zuerst `AI-ACT-PRUEFUNG.md`, `KONZEPT.md`, `SPRINTPLAN.md`. Antworte auf Deutsch.
Kleine, fokussierte Diffs. Keine Funktionen, die hier nicht stehen. Konflikte mit bestehenden Regeln
nicht still auflösen, sondern als Entscheidungspunkt melden.

## Schritt 1 – Bestand (nur lesen, nichts ändern)
- Wo steht heute der KI-Hinweis (System-Prompt, `librechat.yaml`, Begrüßung, Registrierung)?
- Liefert das Gateway Antwort-Metadaten durch, die LibreChat speichert/anzeigt?
- Welche Exportformate bietet die eingesetzte LibreChat-Version (Markdown, JSON, Screenshot, PDF)?
- Ist Turnstile schon eingebaut?
Bericht als Tabelle. **HALT 1 – warte auf Freigabe.**

## Schritt 2 – K1 sichtbarer KI-Hinweis (chat/)
- Dauerhafter Hinweis über/unter dem Eingabefeld: „Du chattest mit einer KI. Antworten können falsch sein.“
  Echter Text, Kontrast ≥ 4,5:1, mobil sichtbar, `role="note"`.
- Begrüßungstext und Registrierungsseite um den Hinweis ergänzen, Mindestalter-16-Bestätigung bei Registrierung.
- System-Prompts: Modell gibt sich nie als Mensch aus; keine Upgrade-Dringlichkeit; bei Rechts-/Medizinfragen Hinweis auf Fachleute.
- Test: Hinweis ist auf jeder Chat-Ansicht im DOM (Playwright o. ä.).

## Schritt 3 – K2 maschinenlesbare Kennzeichnung (ai-gateway/)
- Jede Antwort (auch SSE) bekommt Header `X-AI-Generated: true` und `X-AI-Source-Type: trainedAlgorithmicMedia`.
- Im JSON-Body ein Zusatzfeld `klatxt: { ai_generated: true, digital_source_type: "trainedAlgorithmicMedia", model_alias, created }`,
  ohne das OpenAI-Format für LibreChat zu brechen (Test!).
- Exporte in chat/: Metadaten im Export (Markdown: YAML-Frontmatter; JSON: Feld; PDF falls vorhanden: XMP/Info-Dict).
- Keine unsichtbaren Zeichen im Antworttext.
- Tests im Gateway für Header und Feld, inkl. Streaming.
**HALT 2 – Diff zeigen, bevor es gemerged wird.**

## Schritt 4 – Seite /sicherheit und Landingpage-Block (klatxt.de, statisch)
- Seite aus Abschnitt 4 von `AI-ACT-PRUEFUNG.md` übernehmen. Platzhalter `[...]` **nicht** erfinden, sondern stehen lassen
  und in einer Liste am Ende des Berichts aufführen.
- Block „Sicher & transparent“ auf der Startseite, Footer-Eintrag „KI & Sicherheit“.
- `/.well-known/security.txt` mit Platzhaltern.
- Lighthouse ≥ 90, keine externen Ressourcen.

## Schritt 5 – Doku
- `docs/ai-act.md`: Matrix aus Abschnitt 2, aktualisierter Status, Modell-Liste mit Versionen, Prüfdatum.
- `docs/ki-kompetenz.md` (Art. 4): 1 Seite, Grenzen der Modelle, Halluzinationen, Umgang mit Meldungen, Datenschutz.

## Wo du anhältst und fragst
- E1–E5 aus `AI-ACT-PRUEFUNG.md` (Claim, Modelloffenlegung, Captcha, Gegenrede-Anbieter, mittwald-Bestätigung)
- Alles, was eine Rechtsaussage auf der Website live schaltet – Texte bleiben Entwurf bis zur Anwaltsfreigabe.

Nach jedem Schritt: kurzer Bericht (erledigt, getestet, offen), Commit.
