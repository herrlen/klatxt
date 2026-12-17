# klatxt – Nachweis nach EU AI Act (K11)

**Letzte Prüfung:** 17.12.2026 (davor 15.11.2026) · **Geprüft von:** Len (Studio Luy UG) mit Claude Code ·
**Grundlage:** `AI-ACT-PRUEFUNG.md` (Einordnung, Prüfmatrix, Entscheidungen) · **Keine Rechtsberatung** – Arbeitsstand für den Anwalt.

Diese Datei bei **jedem neuen Modell, neuen Modus oder neuer Funktion mit KI-Ausgabe** aktualisieren
(Modell-Liste, Matrix, Prüfdatum). Die Modell-Liste muss zu `gateway/config/gateway.yaml` und
`web/src/lib/transparenz.ts` passen – ein Test (`transparenz.test.ts`) prüft das.

---

## 1. Systembeschreibung

| | |
|---|---|
| Anbieter | Studio Luy UG (haftungsbeschränkt) |
| System | Klatxt – KI-Chat für Endkunden, https://chat.klatxt.de (eigene Oberfläche `web/`, Next.js) |
| Zweck | Allgemeiner Assistent: Texte schreiben und überarbeiten, erklären, Fragen beantworten; Bereich „Code“ für Programmieren; Projekte mit eigenen Anweisungen, Dateien (als Text) und geprüften Skills |
| Nicht vorgesehen | Personalauswahl, Kreditprüfung, Bildungs-/Prüfungsbewertung und andere Zwecke aus Anhang III; Bild-, Video- oder Audioerzeugung |
| Risikostufe | Begrenztes Risiko (Chatbot, generativer Text) – Art. 4, 5, 50 |
| Rolle | Anbieter nach Art. 50 Abs. 1/2; Betreiber nach Abs. 4, wenn klatxt selbst KI-Texte veröffentlicht |
| GPAI | Nein – fremde Modelle über mittwald AI Hosting, kein eigenes Training/Fine-Tuning |
| Architektur | Browser → `web` (chat.klatxt.de) → `ai-gateway` (ai.klatxt.de, Routing, Kontingente, Kennzeichnung) → mittwald AI Hosting (Deutschland). Datenbanken je Dienst im selben mittwald-Projekt, ohne Zugang aus dem Internet |
| Daten | Konto, Unterhaltungen, Projekte (Anweisungen, Dateitext), Skills mit Prüfprotokoll, Gedächtnis (Opt-in) in `web-db`; im Gateway nur Metadaten (`ai_usage`), keine Inhalte |

## 2. Modelle (geprüft 15.11.2026 gegen `gateway/config/gateway.yaml`; Stand 09.11.2026 – Klatxt Pro von Qwen3.5-122B auf Qwen3.8-27B umgestellt, mittwald schaltet das alte Modell am 28.12.2026 ab)

| Klatxt-Name | Task | Modell (mittwald) | Hersteller | Faktor |
|---|---|---|---|---|
| Klatxt Schnell | `fast` | Qwen3.6-35B-A3B-FP8 | Alibaba (Qwen) | 1 |
| Klatxt Standard | `assistant` | gpt-oss-120b | OpenAI (offenes Modell) | 1 |
| Klatxt Deutsch | `german` | Ministral-3-14B-Instruct-2512 | Mistral AI | 1 |
| Klatxt Pro | `quality` | Qwen3.8-27B-NVFP4 | Alibaba (Qwen) | 3 |
| (Titel) | `classify` | Qwen3.5-0.8B | Alibaba (Qwen) | 0,5 |
| (Zusammenfassung, intern) | `summary` | Qwen3.6-35B-A3B-FP8 | Alibaba (Qwen) | 1 |
| Bedeutungssuche in Projektdateien (ab Plus, seit 10.11.2026) | `embed` | Qwen3-Embedding-8B | Alibaba (Qwen) | 0,5 |
| (OCR, geplant) | `ocr` | GLM-OCR | Zhipu AI | 0,5 |
| (Spracheingabe, geplant) | `transcribe` | whisper-large-v3-turbo | OpenAI (offenes Modell) | 0,5 |

Modellkarten/Herstellerinformationen als Nachweis ablegen: **offen** (Ordner `docs/modellkarten/`).
Bis der AI-Hosting-Schlüssel da ist, läuft das Gateway im Mock-Modus (keine echten Modellantworten).

## 3. Prüfmatrix – Umsetzungsstand

Legende: ✅ erfüllt · 🟡 teilweise/geplant · 🔴 fehlt · ⚠️ Entscheidung nötig

| # | Pflicht | Stand | Nachweis im Code |
|---|---|---|---|
| K1 | KI erkennbar, spätestens bei erster Interaktion, barrierefrei | ✅ Chat · ✅ Landingpage (klatxt.de, „KI-Chat“ im Titel und Hero, seit 14.11.) | Hinweis unter dem Eingabefeld (`role="note"`, `aria-describedby`, Kontrast 5,2:1 hell / 6,8:1 dunkel, mobil sichtbar), Begrüßung „eine künstliche Intelligenz – kein Mensch“, Registrierung (Checkbox), System-Prompt. Test `web/src/components/ki-hinweis.test.tsx`. Landingpage klatxt.de gibt es noch nicht |
| K2 | Ausgaben maschinenlesbar gekennzeichnet | ✅ | Gateway: Header `x-ai-generated`/`x-ai-source-type`, Feld `klatxt` (IPTC `trainedAlgorithmicMedia`) in JSON und jedem Stream-Chunk (`gateway/src/label.ts`, Test `label.test.ts`); Web: Header + `kennzeichnung` in `/api/chat`, Datenexport mit `ki_erzeugt`/`digital_source_type` (`web/src/lib/ai-label.ts`). Keine unsichtbaren Zeichen. Seit 15.11. auch `/v1/transcribe` und `/v1/ocr` (Test `gateway.test.ts`). **Offen:** Abgleich mit dem Verhaltenskodex der Kommission (Juni 2026) für reinen Text; Markdown-Export je Unterhaltung mit YAML-Kopf und Kennzeichnung je Antwort (15.11., `web/src/lib/markdown-export.ts`); PDF/DOCX gibt es nicht |
| K3 | OCR/Spracheingabe ausgenommen | ✅ (Begründung) | Unterstützende Funktion ohne wesentliche Veränderung der Eingabe; trotzdem seit 15.11. gekennzeichnet wie Chat-Antworten |
| K4 | Veröffentlichte KI-Texte offenlegen | ✅ | Nutzungsbedingungen klatxt.de § 7 und emuchat-AGB § 5 (15.11.), Hinweis auf `/sicherheit`; Gegenrede (18.11.): Hinweis „kennzeichne ihn als ‚mit KI erstellt‘“ unter dem Eingabefeld, solange der Modus an ist |
| K5 | Keine Manipulation/Ausnutzung | ✅ Prompt · 🟡 AGB | System-Prompt (`web/src/lib/prompt.ts`): nie als Mensch, Fachleute und Notrufnummern, keine Dringlichkeit, kein Drängen zum Tarifwechsel, keine Ausnutzung von Alter/Ängsten; Tarifmeldungen sachlich; Mindestalter 16 (Registrierung, serverseitig) |
| K6 | Kein Social Scoring, keine Emotionserkennung/Biometrie | ✅ | Keine Auswertung von Nutzern über Chats; Gateway-Logs nur Metadaten (Test „schreibt keine Inhalte ins Log“). **Gedächtnis** (ab 08.11.2026): nur Einträge, die die Person selbst speichert, Opt-in (standardmäßig aus), kein automatisches Merken, kein Ableiten von Profilen; sichtbar, löschbar, im Export; Schnelltest gegen Einschleusen (`web/src/lib/memory-rules.ts`) |
| K7 | KI-Kompetenz (Art. 4) | ✅ | `docs/ki-kompetenz.md` – jährlich aktualisieren |
| K8 | Modell-Transparenz | ✅ (Entwurf) | E2: Basismodelle auf `/sicherheit` (`web/src/lib/transparenz.ts`), Oberfläche mit Klatxt-Namen |
| K9 | Barrierefreiheit der Hinweise | ✅ | siehe K1; echter Text, keine Bilder |
| K10 | Verbotene Nutzung in AGB | ✅ | Nutzungsbedingungen klatxt.de § 6 und emuchat-AGB § 5 (15.11.), Liste auf `/sicherheit` |
| K12 | [Wortlaut aus AI-ACT-DATENSCHUTZ-CHECK – Dokument liegt nicht vor] | – | – |
| K13 | [Wortlaut aus AI-ACT-DATENSCHUTZ-CHECK – Dokument liegt nicht vor] | – | – |
| K11 | Dokumentation | ✅ | diese Datei |

### Angrenzend

| # | Thema | Stand |
|---|---|---|
| R1 | DSA-Kontaktstelle + Meldeweg | ✅ gebaut 18.11.: Kontaktstelle hello@klatxt.de, Meldeformular `/melden` (Art. 16, ALTCHA, Eingangsbestätigung), Prüffrist 7 Tage – live mit dem nächsten Ausrollen; `/sicherheit` bleibt bis zur Anwaltsfreigabe aus |
| R2 | Konto- und Chatlöschung | ✅ Chats einzeln, Löschfristen, Konto löschen, Datenexport |
| R3 | AV-Verträge mittwald, PayPal | ✅ mittwald-AVV bestätigt (Len, 11.11.); Mollie als eigener Verantwortlicher (kein AVV), PayPal nicht genutzt |
| R4 | Kündigungsbutton § 312k BGB | ✅ „Verträge hier kündigen“ ohne Anmeldung (14.11.) |

## 4. Entscheidungen

| # | Entscheidung (Len, 08.11.2026) | Umgesetzt |
|---|---|---|
| E1 | Claim „KI, betrieben in Deutschland“ | ✅ `2e2f76e` |
| E2 | Basismodelle auf `/sicherheit` offenlegen | ✅ Entwurf |
| E3 | Captcha ALTCHA, selbst gehostet (statt Google reCAPTCHA) | ✅ `780a49b` – keine fremden Hosts mehr in der CSP |
| E4 | Gegenrede/Websuche | Websuche gebaut (14.11.): eigene SearXNG-Instanz über das Gateway, Suchmaschinen Fireball (DE) und Qwant (FR), keine US-Anbieter. ✅ Gegenrede-Modus gebaut (18.11.): Schalter im Chat-Bereich, gespeichert je Unterhaltung (Migration 0017), Prompt `GEGENREDE_PROMPT` – These, was stimmt, 3–5 Gegenargumente, Fazit; Quellen nur aus der Websuche; keine Gegenrede gegen Privatpersonen |
| E5 | Kein Training – schriftliche Bestätigung von mittwald | ✅ bestätigt (Len, 15.11.2026: „hat mittwald bestätigt“), Datum der Bestätigung: 15.11.2026 |

## 5. Rechtstexte im Entwurf

`/sicherheit` und `/.well-known/security.txt` sind in Produktion **aus** (`LEGAL_PAGES_LIVE=false` → 404).
Erst nach Anwaltsfreigabe und gefüllten Platzhaltern einschalten. Offene Platzhalter auf `/sicherheit`:
keine mehr (gefüllt 18.11.2026: mittwald 15.11.2026, Kontakt hello@klatxt.de, Formular `/melden`, Antwort 72 Std., DSA-Prüfung 7 Tage,
Link auf die Nutzungsbedingungen, letzte Prüfung 15.11.2026). `security.txt`: hello@klatxt.de, läuft am 17.11.2027 ab – vorher erneuern.

## 6. Launch-Gate (aus `AI-ACT-PRUEFUNG.md`)

Go nur, wenn K1, K2, K4, K10, R1–R4 ✅ und E1–E5 entschieden. Stand 18.11.2026: alles erfüllt – R1 (Meldeformular) live, E4 (Gegenrede) gebaut, E5 bestätigt am 15.11.2026.

## 7. Grundlagen und Quellen (nur verlinkt)

- Leitlinien der Kommission zu Art. 50 KI-VO, C(2026) 7702 final vom 05.11.2026 (nicht bindend): https://digital-strategy.ec.europa.eu/en/news/commission-publishes-guidelines-transparency-obligations-providers-and-deployers-certain-ai-systems
- Verhaltenskodex zur Kennzeichnung KI-erzeugter Inhalte (10.06.2026; am 08.07.2026 von der Kommission als angemessen bewertet): https://digital-strategy.ec.europa.eu/en/policies/code-practice-ai-generated-content
- Leitlinien zu KI-Agenten (28.10.2026): zu prüfen, keine Primärquelle – [Link]

Stützende Stellen in den Leitlinien zu Art. 50 (Nummern aus dem Dokument nachtragen, nicht geschätzt):

| Punkt | Stelle in C(2026) 7702 final |
|---|---|
| K1 KI erkennbar (Art. 50 Abs. 1) | [Abschnitt nachtragen] |
| K2 maschinenlesbare Kennzeichnung (Art. 50 Abs. 2) | [Abschnitt nachtragen] |
| K4 veröffentlichte KI-Texte (Art. 50 Abs. 4) | Punkt 138 |
| K12 Erklärung, woran man KI-Inhalte erkennt | [Abschnitt nachtragen] |

**Verhaltenskodex nicht unterzeichnet.** Klatxt hat den Verhaltenskodex nicht unterzeichnet. Der Kodex ist freiwillig;
die Pflicht aus Art. 50 Abs. 2 – Ausgaben maschinenlesbar und als KI-erzeugt erkennbar zu kennzeichnen – erfüllt Klatxt
mit eigenen Mitteln: Header `X-AI-Generated`/`X-AI-Source-Type`, Feld `klatxt` bzw. `kennzeichnung` in jeder Antwort
(auch beim Streaming) und Kennzeichnung in allen Exporten, jeweils mit dem IPTC-Wert `trainedAlgorithmicMedia` und ohne
unsichtbare Zeichen im Text (K2). Ob das dem Stand der Technik nach dem Kodex genügt, ist der offene Abgleich unter K2.
[Bewertung durch den Anwalt]
