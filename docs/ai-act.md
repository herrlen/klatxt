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
| K11 | Dokumentation | ✅ | diese Datei; Grundlagen und Quellen in Abschnitt 7 (17.12.) |
| K12 | Erklären, woran man KI-Inhalte erkennt | ✅ (Entwurf) | `/sicherheit` „Woran du KI-Inhalte erkennst“: Header, Feld `kennzeichnung`/`klatxt.ai_generated`, Felder in JSON- und Markdown-Export (17.12., `web/src/app/sicherheit/page.tsx`); emuchat ebenso auf emuchat.de/sicherheit |
| K13 | Einordnung Gegenrede-Modus | ✅ | Abschnitt 8 (17.12.) |
| K14 | Vorsorge Altersprüfung | 🟡 Vorschlag | Abschnitt 9 (17.12.), kein Code |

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

`/sicherheit` ist in Produktion **aus** (`LEGAL_PAGES_LIVE=false` → 404). `/.well-known/security.txt` ist eine statische Datei
(`web/public/.well-known/security.txt`) und seit 17.12.2026 live; die Policy-Zeile darin bleibt auskommentiert, bis `/sicherheit` live ist.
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

## 8. Einordnung Gegenrede-Modus (Agent mit Websuche)

Stand 17.12.2026, geprüft am Code (`web/src/app/api/chat/route.ts`, `web/src/lib/prompt.ts`, `web/src/lib/web-search.ts`).

- **KI-System nach Art. 3 Nr. 1 KI-VO**, wie der übrige Chat. Die Gegenrede ist ein Modus desselben Systems (anderer
  System-Prompt `GEGENREDE_PROMPT`: These, was stimmt, 3–5 Gegenargumente, Fazit), kein eigenes Modell.
- **Begrenztes Risiko:** Transparenzpflichten nach Art. 50; kein Anwendungsfall aus Anhang III, keine verbotene Praxis
  nach Art. 5 (keine Gegenrede gegen Privatpersonen, keine Dringlichkeit, keine Ausnutzung).
- **Kein GPAI-Anbieter:** Klatxt nutzt fremde offene Modelle über mittwald AI Hosting und trainiert oder verändert keine
  Modelle; Klatxt ist Anbieter des KI-Systems, nicht des Modells.
- **Werkzeuge:** nur Suchaufrufe über das Gateway (`POST /v1/search`, eigene SearXNG-Instanz, Fireball und Qwant).
  Genau genommen entscheidet nicht das Modell über die Suche, sondern die App – mit dem Schalter „Web“ oder bei Fragen
  nach aktuellen Daten (`needsWebSearch`), höchstens eine Suche je Nachricht, keine Werkzeugschleife. Ein Hilfsmodell
  (Task `classify`) formuliert bei längeren Unterhaltungen nur die Suchanfrage. Der Modus schreibt nichts, verschickt
  nichts und handelt nicht außerhalb des Chats. Die Gegenrede schaltet die Suche nicht selbst ein; ohne Treffer nennt
  das Modell keine Quellen (Prompt).
- **Transparenz:** K1 (Hinweis im Chat, zusätzlich „kennzeichne ihn als ‚mit KI erstellt‘“, solange der Modus an ist),
  K2 (Kennzeichnung der Antworten), K5 (keine Manipulation).
- Leitlinien zu KI-Agenten (28.10.2026): zu prüfen, keine Primärquelle.

## 9. Vorsorge KIDS Act (Vorschlag, frühestens 2028)

Nur Bericht, kein Code. Stand 17.12.2026.

**Heute:**
- **klatxt:** Selbstauskunft bei der Registrierung – Checkbox „Ich bin mindestens 16 Jahre alt.“
  (`web/src/app/registrieren/SignupForm.tsx:89`), serverseitig erzwungen im Auth-Hook vor `/sign-up/email`
  (`web/src/lib/auth.ts`, `confirmAge`). Gespeichert wird kein Geburtsdatum.
- **emuchat:** keine Abfrage im Code. „AI Chat darfst du ab 16“ steht nur in den AGB (`apps/web/src/app/agb/page.tsx`).
  Das Klatxt-Konto für die KI legt emuchat beim Login automatisch an – ohne die Bestätigung, die klatxt bei der eigenen
  Registrierung verlangt. [Entscheidung Len: Bestätigung „mindestens 16“ auch in emuchat abfragen, z. B. beim ersten
  Öffnen von AI Chat?]

**Wo sich später eine datensparsame Altersprüfung einhängen ließe:**
- **Eine Stelle für beide:** Alle KI-Nutzung läuft über das Klatxt-Konto. Ein Merkmal „Alter geprüft“ am Klatxt-Konto
  (z. B. `age_verified_at` und `age_method`, ohne Geburtsdatum) gälte damit auch für emuchat und andere angebundene Apps.
- **klatxt:** im selben Auth-Hook, der heute `confirmAge` prüft – die Checkbox würde durch einen Nachweis ersetzt.
- **Bestehende Konten:** beim nächsten Login bzw. beim ersten KI-Aufruf (Web: `/api/chat`; Gateway: Tarifprüfung vor
  jeder Anfrage).
- **Nachweis:** z. B. die EUDI-Wallet mit einem Altersnachweis „über 16“ bzw. „über 18“, der nur dieses eine Merkmal
  offenlegt; gespeichert würde nur Ergebnis, Methode und Datum. [Technik und Verfügbarkeit prüfen, sobald die Wallet
  in Deutschland ausgegeben wird]
- Kein neuer Drittdienst ohne Lens Entscheidung.

