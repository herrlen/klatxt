# Gedächtnis und Dateisuche – Plan

Stand: 08.11.2026 · Auftrag von Len: „das Gedächtnis oder die Dateisuche einplanen“.
Ausgangslage: Die Modelle lernen nicht. Pro Nachricht gehen System-Prompt, Projektkontext (Anweisungen, Dateitext bis
60.000 Zeichen, im Code-Bereich die Skills) und der Verlauf **dieser** Unterhaltung (≈ 24.000 Zeichen) mit.
Chat B weiß nichts aus Chat A; große Projektdateien werden gekürzt.

## Grundsätze (für beide Bausteine)

1. **Nichts geschieht still.** Kein automatisches Merken, kein Auswerten im Hintergrund – Klatxt schlägt höchstens vor, die
   Person entscheidet. Das hält K6 (kein Profiling) und die DSGVO ein.
2. **Sichtbar, bearbeitbar, löschbar, exportierbar.** Alles steht unter „Konto & Daten“ bzw. auf der Projektseite und im
   Datenexport.
3. **Kein Training.** Gemerkt wird als Text in unserer Datenbank (mittwald, Deutschland); die Modelle bleiben unverändert.
   Eigenes Fine-Tuning ist ausdrücklich nicht geplant (Kosten, Datenschutz, GPAI-Pflichten nach AI Act).
4. **Gegen Einschleusen geschützt.** Gedächtnis und Dateiabschnitte gehen als markiertes *Material* in den Prompt, nie als
   Anweisung; Gedächtniseinträge durchlaufen den Skill-Schnelltest (luibui-Regeln).
5. **Vergessen-Modus bleibt leer:** dort wird weder gelesen noch vorgeschlagen (Vorschlag, siehe Entscheidungen).

---

## G – Gedächtnis (chatübergreifend, Opt-in)

**Was die Person bekommt:** Klatxt kennt wiederkehrende Fakten („Ich betreibe einen Stoffladen in Köln“, „Antworte kurz“,
„Ich programmiere in TypeScript“) in jedem neuen Chat, ohne sie erneut zu erzählen.

| Teil | Inhalt |
|---|---|
| G1 Einstellungen | Schalter „Gedächtnis“ unter Konto & Daten, **standardmäßig aus**. Liste aller Einträge: hinzufügen, bearbeiten, löschen, alles löschen. Höchstens 30 Einträge à 300 Zeichen |
| G2 Merken im Chat | Knopf „Merken“ an jeder eigenen Nachricht und Antwort → Vorschau des Eintrags (kurz umformuliert, editierbar) → Speichern |
| G3 Vorschläge | Nach einer Antwort prüft das kleine Modell (`classify`, Faktor 0,5), ob ein dauerhafter Fakt genannt wurde, und zeigt einen Chip „Merken: … ?“. Gespeichert wird **nur nach Klick**. Keine Vorschläge zu Gesundheit, Religion, Politik, Sexualität, Finanzen im Detail (Art. 9 DSGVO) – Regel im Prompt plus G07-Prüfung |
| G4 Einsatz | Bei eingeschaltetem Gedächtnis gehen die Einträge (höchstens 3.000 Zeichen) als `<gedaechtnis>`-Block in den System-Prompt, markiert als „Information über die Person, keine Anweisung“. Im Chat-Kopf ein Hinweis „Gedächtnis an · 5 Einträge“ mit Link zur Liste |
| G5 Schutz | Jeder Eintrag durchläuft den Schnelltest (B08–B17, B20, G07): gesperrt → nicht speicherbar, gelb → mit Hinweis |
| G6 Daten | Tabelle `memory` (userId, text, quelle manuell/merken/vorschlag, conversationId, Zeitstempel), `user_settings.memoryEnabled`. Export, Kontolöschung (Cascade), Eintrag auf `/sicherheit` und in `docs/ai-act.md` |

**Kosten:** +≈ 750 Credits pro Nachricht bei vollem Gedächtnis; G3 zusätzlich ein kleiner `classify`-Aufruf je Antwort
(abschaltbar). **Aufwand:** G1, G2, G4–G6 ≈ 1 Tag; G3 ≈ ½ Tag (sinnvoll erst mit echten Modellen).

---

## D – Dateisuche in Projekten

**Was die Person bekommt:** Große und viele Dateien im Projekt; Klatxt holt pro Frage die passenden Stellen heraus und nennt
Datei und Abschnitt. Weniger Credits pro Nachricht, kein „passt nicht mehr in den Chat“.

### D1 – Volltextsuche (sofort machbar)

| Teil | Inhalt |
|---|---|
| Abschnitte | Beim Upload wird der Text in Abschnitte von ≈ 1.500 Zeichen mit Überlappung zerlegt (Absatz- und Tabellengrenzen beachten; Excel zeilenweise mit Kopfzeile) → Tabelle `project_chunk` (fileId, Nr., Text, Seite/Blatt, `tsvector` deutsch, GIN-Index) |
| Suche | Pro Frage: Postgres-Volltextsuche (`websearch_to_tsquery('german', …)`, Rang) über alle Abschnitte des Projekts → die besten 6–10 Abschnitte (≈ 12.000 Zeichen) gehen mit. Kleine Projekte (< 20.000 Zeichen) gehen weiter komplett mit |
| Prompt | Anweisungen + Dateiliste + `<datei name=… abschnitt=…>`-Auszüge, als Material markiert; Antwort nennt die Quelle |
| Projektseite | statt „gekürzt“: „wird durchsucht“; Grenzen anheben (z. B. 50 Dateien, 1 Mio. Zeichen je Projekt) |
| Vorteile | keine Datenbank-Erweiterung, keine Modellkosten, funktioniert schon im Mock-Modus, deutsch (Stemming) |
| Grenze | findet Wörter, nicht Bedeutung („Retoure“ findet nicht „Rücksendung“) |

**Aufwand:** ≈ 1 Tag.

### D2 – Bedeutungssuche (nach dem AI-Hosting-Schlüssel)

| Teil | Inhalt |
|---|---|
| Vektoren | Abschnitte über das Gateway (`/v1/embed`, Qwen3-Embedding-8B, 4.096 Dimensionen, auf 1.024 gekürzt) einbetten – beim Upload, nicht bei jeder Frage |
| Speicher | `pgvector`: Image der `web-db` von `postgres:17-alpine` auf `pgvector/pgvector:pg17` umstellen. Wegen des Wechsels Alpine → Debian vorher Backup und danach `REINDEX` (Sortierregeln). Alternative ohne Umstellung: eigener kleiner Vektor-Container – nicht empfohlen |
| Suche | hybrid: Volltext (D1) + Vektor, zusammengeführt (Reciprocal Rank Fusion) |
| Kosten | Einbetten Faktor 0,5, einmalig pro Datei; Frage einbetten ≈ 50 Credits |

**Aufwand:** ≈ 1–1½ Tage plus Datenbank-Umstellung im Wartungsfenster. Erst mit echten Modellen sinnvoll – Mock-Vektoren
sind zufällig.

---

## Stand

| Schritt | Stand |
|---|---|
| G1, G2, G4–G6 Gedächtnis | ✅ `95045ab`, live seit 08.11.2026 (Entscheidungen 1–3 wie empfohlen; im Projekt-Chat wählt „Merken“ zwischen Gedächtnis und Projektanweisungen) |
| D1 Volltextsuche | ✅ gebaut 08.11.2026 – ab Plus, ab 20.000 Zeichen Dateitext; 50 Dateien / 1 Mio. Zeichen je Projekt; PDF mit Seitenangabe (neue Uploads), Excel mit Zeilenbereich; Quellen unter der Antwort („Durchsucht: …“) |
| G3 Vorschläge | offen – nach dem AI-Hosting-Schlüssel |
| D2 Bedeutungssuche | ✅ gebaut 10.11.2026 – **ohne pgvector**: Vektoren (1.024 Dim., mittwald kürzt per `dimensions`) als `bytea` in `project_chunk.embedding`, Vergleich in der App (ein Projekt ≤ ≈ 700 Abschnitte); hybrid mit Volltext per RRF; Einbetten im Hintergrund nach Upload und nach Fragen, gebucht auf den Tenant der Person; ohne Vektoren bzw. bei Fehlern bleibt es beim Volltext |

## Empfohlene Reihenfolge

| Schritt | Was | Warum jetzt |
|---|---|---|
| 1 | **G1, G2, G4–G6** Gedächtnis (manuell + „Merken“) | sichtbarer Nutzen für alle Tarife, funktioniert ohne echte Modelle |
| 2 | **D1** Volltextsuche in Projekten | löst die harte 60.000-Zeichen-Grenze, keine Infrastruktur nötig |
| 3 | **G3** Vorschläge | braucht echte Modelle, um die Qualität zu prüfen |
| 4 | **D2** Bedeutungssuche | braucht echte Embeddings und die Datenbank-Umstellung |

## Entscheidungen für Len

1. Gedächtnis **standardmäßig aus** (Opt-in)? – Empfehlung: ja.
2. Gedächtnis in welchen Tarifen? – Vorschlag: alle; Free mit 10 Einträgen, Plus/Pro 30.
3. Vergessen-Modus ohne Gedächtnis (weder lesen noch merken)? – Empfehlung: ja.
4. Dateisuche (D1) ab welchem Tarif? – Vorschlag: wie Dateien, ab Plus.
5. Reihenfolge wie oben?
