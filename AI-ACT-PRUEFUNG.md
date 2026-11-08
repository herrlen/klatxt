# klatxt – Prüfung nach EU AI Act und Umsetzungsplan

Stand: 08.11.2026 · Grundlage: `KONZEPT.md`, `SPRINTPLAN.md`, `GEGENREDE-PHASE0.md`, AI Act Explorer
(artificialintelligenceact.eu/de/ai-act-explorer), Fassung nach Digital Omnibus (VO (EU) 2026/1744, in Kraft seit 27.07.2026).
**Keine Rechtsberatung** – Einordnung als Arbeitsgrundlage für den Anwalt (Sprint 5).

> Von Len eingebracht am 08.11.2026. Entscheidungen und Abweichungen stehen in Abschnitt 7; der laufende Umsetzungsstand
> steht in `docs/ai-act.md`.

---

## 1. Einordnung von klatxt

| Frage | Antwort für klatxt | Folge |
|---|---|---|
| Rolle | **Anbieter** eines KI-Systems: Studio Luy UG bringt den Chat unter eigener Marke in der EU in Verkehr. Zugleich **Betreiber**, wenn klatxt selbst KI-Texte veröffentlicht (Landingpage, Social, Gegenrede-Beispiele). | Pflichten aus Art. 50 Abs. 1, 2 (Anbieter) und Abs. 4 (Betreiber) |
| GPAI-Anbieter (Kap. V)? | **Nein.** klatxt nutzt fremde Modelle (Qwen, gpt-oss, Ministral, GLM, Whisper) über mittwald, ohne eigenes Training/Fine-Tuning. | Keine Art. 53-Pflichten. Aber: Modellkarten/Infos der Hersteller als Nachweis ablegen. **Grenze:** Ein eigenes Fine-Tuning kann klatxt später zum Modellanbieter machen → vorher prüfen. |
| Hochrisiko (Art. 6, Anhang III)? | **Nein**, solange klatxt nicht für Bewerberauswahl, Kreditprüfung, Bildungsbewertung o. Ä. angeboten wird. | Nutzungsverbot dieser Zwecke in die AGB. Hochrisiko gilt ohnehin erst ab 02.12.2027. |
| Risikostufe | **Begrenztes Risiko** (Chatbot + generative KI). | Kern: Art. 4, Art. 5, Art. 50 |
| Übergangsfrist Art. 50 Abs. 2 bis 02.12.2026? | **Gilt für klatxt nicht.** Sie betrifft nur Systeme, die vor dem 02.08.2026 im Markt waren. klatxt startet danach. | Maschinenlesbare Kennzeichnung muss **ab Launch** stehen. |

### Fristen, die zählen

| Datum | Was | klatxt |
|---|---|---|
| seit 02.02.2025 | Verbote (Art. 5), KI-Kompetenz (Art. 4) | gilt schon |
| seit 02.08.2026 | Transparenzpflichten Art. 50, Bußgelder bis 15 Mio. € / 3 % | gilt ab Launch |
| 02.12.2026 | neue Verbote (intime Deepfakes/Nudify, Missbrauchsdarstellungen) | Chat erzeugt keine Bilder → AGB-Verbot + Filter reicht; relevant, sobald Bildmodelle kommen |
| 02.12.2027 | Hochrisiko Anhang III | nicht betroffen |

---

## 2. Prüfmatrix

Legende: ✅ erfüllt · 🟡 geplant/teilweise · 🔴 fehlt · ⚠️ Konflikt, Entscheidung nötig

| # | Vorschrift | Pflicht | Status | Umsetzung | Sprint |
|---|---|---|---|---|---|
| K1 | Art. 50 Abs. 1 | Nutzer müssen erkennen, dass sie mit einer KI sprechen – spätestens bei der ersten Interaktion, barrierefrei (Abs. 5) | 🟡 nur System-Prompt | **System-Prompt reicht nicht.** Sichtbar und dauerhaft: Hinweis über dem Eingabefeld „Du chattest mit einer KI. Antworten können falsch sein.“, Begrüßungstext, Registrierung (Checkbox-Text), Landingpage-Hero. Screenreader-tauglich (echter Text, kein Bild). | 2 (nachziehen), 5 |
| K2 | Art. 50 Abs. 2 | Ausgaben **maschinenlesbar** als KI-erzeugt kennzeichnen, soweit technisch möglich | 🔴 | Gateway: Antwort-Header `X-AI-Generated: true` + Feld `klatxt.ai_generated` in jeder Antwort. Exporte/Downloads (Markdown, PDF, DOCX): Metadaten `digital_source_type = trainedAlgorithmicMedia` (IPTC-Vokabular, wie schon bei der alten Plattform). Gegen den **Verhaltenskodex zur Kennzeichnung** (Kommission, Juni 2026) abgleichen, was für reinen Text verlangt wird. Keine unsichtbaren Unicode-Zeichen im Text (bricht Copy & Paste, nicht robust). | 3 |
| K3 | Art. 50 Abs. 2, Ausnahme | OCR (`GLM-OCR`) und Spracheingabe (`whisper`) | ✅ voraussichtlich ausgenommen | Unterstützende Funktion / keine wesentliche Veränderung der Eingabe – in der Doku so begründen. | – |
| K4 | Art. 50 Abs. 4 | KI-Texte zu Themen von öffentlichem Interesse, die **veröffentlicht** werden, offenlegen – außer bei menschlicher Prüfung mit redaktioneller Verantwortung | 🟡 | (a) Für klatxt selbst: jede veröffentlichte KI-Gegenrede/jeder KI-Beitrag trägt „mit KI erstellt“ oder wird von Len redaktionell geprüft und verantwortet (dokumentieren). (b) Für Nutzer: in AGB/FAQ darauf hinweisen, dass **sie** veröffentlichte KI-Texte kennzeichnen müssen; „Kopieren“-Knopf im Gegenrede-Modus hängt optional „(mit KI erstellt)“ an. | 4, Gegenrede |
| K5 | Art. 5 Abs. 1 a/b | Keine manipulativen/täuschenden Techniken, keine Ausnutzung von Schutzbedürftigkeit | 🟡 | System-Prompts prüfen: keine Dark Patterns zum Upgrade, keine künstliche Dringlichkeit, keine Persona, die sich als Mensch ausgibt. **Gegenrede-Modus:** sachlich, Quellen nennen, Unsicherheit benennen, keine Herabwürdigung der Person – Argumente widerlegen, nicht Menschen. Mindestalter 16 (AGB) + Selbstauskunft bei Registrierung. | 2, Gegenrede |
| K6 | Art. 5 (Rest) | Social Scoring, Emotionserkennung, biometrische Kategorisierung | ✅ | klatxt tut nichts davon. Festhalten: keine Auswertung von Nutzern über Chats (kein Profiling, keine „Stimmungs“-Analyse). | – |
| K7 | Art. 4 (n. F.) | KI-Kompetenz von Personal und Beauftragten fördern | 🔴 | Kurzes internes Dokument `docs/ki-kompetenz.md`: wer arbeitet am System (Len, ggf. Freelancer), Grenzen der Modelle, Halluzinationen, Umgang mit Meldungen, Datenschutz. 1 Seite, jährlich aktualisieren. | 5 |
| K8 | Art. 50 + DSGVO | Transparenz, welche Modelle dahinterstehen | ⚠️ | Konflikt mit „Kunden sehen nie die Modell-IDs“. Vorschlag: In der Oberfläche bleiben die Anzeigenamen, die Seite `/sicherheit` nennt die Basismodelle und ihre Hersteller. Siehe E2. | 5 |
| K9 | Art. 50 Abs. 5 | Barrierefreiheit der Hinweise | 🟡 | Kontrast ≥ 4,5:1, echter Text, `role="note"`, mobil sichtbar ohne Scrollen. | 5 |
| K10 | AGB | Verbotene Nutzung | 🔴 | Verbote: Hochrisiko-Zwecke (Anhang III), Deepfakes realer Personen, Täuschung über KI-Herkunft, Missbrauchsdarstellungen, Spam/Desinformation. | 5 |
| K11 | Dokumentation | Nachweisführung | 🔴 | `docs/ai-act.md` im Repo: diese Matrix, Systembeschreibung, Modell-Liste mit Version, Datum der letzten Prüfung. Bei jedem neuen Modell/Modus aktualisieren. | 5 |

### Angrenzende Pflichten (nicht AI Act, aber auf derselben Seite zu kommunizieren)

| # | Thema | Status | Anmerkung |
|---|---|---|---|
| R1 | DSA: Kontaktstelle + Meldeweg | 🔴 | `hallo@`/`hello@klatxt.de` reicht nicht allein – Formular „Inhalt/Missbrauch melden“ |
| R2 | DSGVO Art. 17: Konto- und Chatlöschung | 🟡 Sprint 3 | |
| R3 | AV-Verträge mittwald, SMTP, PayPal | 🔴 | kritischer Pfad |
| R4 | § 312k BGB Kündigungsbutton | 🟡 Sprint 4/5 | |

---

## 3. Befunde, die vor dem Launch entschieden werden müssen

**E1 – Claim „Die KI aus Deutschland“ ist so angreifbar (UWG, Irreführung).**
Die Modelle kommen von Alibaba/Qwen (China), OpenAI (USA), Mistral (Frankreich), Zhipu/GLM (China), Whisper (USA).
Deutsch ist der **Betrieb**, nicht die KI. Vorschlag: „KI, betrieben in Deutschland“ / „Deine Chats bleiben in Deutschland“.
Für die Positionierung ist das genauso stark und hält einer Abmahnung stand.

**E2 – Modell-Transparenz.** Anzeigenamen in der UI behalten, Basismodelle auf `/sicherheit` offenlegen (ja/nein?).
Empfehlung: ja – passt zur Botschaft „ehrliche KI“ und nimmt E1 die Spitze.

**E3 – Cloudflare Turnstile (USA) widerspricht „alles in Deutschland“.**
Entweder offen als Drittdienst nennen (Drittlandtransfer, nur Captcha, keine Chatinhalte) oder durch ein selbst gehostetes
Captcha ersetzen (z. B. ALTCHA, Proof-of-Work, ohne Drittanbieter). Empfehlung: **ALTCHA** – dann stimmt der Claim wirklich.

**E4 – Gegenrede-Modus mit Websuche.** mittwald hat keine Websuche; die Claude-API läuft in den USA.
Wenn Gegenrede über Claude läuft, darf die Seite nicht „alle Daten bleiben in Deutschland“ sagen.
Optionen: (a) Gegenrede ohne Websuche nur mit mittwald-Modellen, (b) europäische Such-API über das Gateway,
(c) Claude als ausdrücklich gekennzeichneter Zusatzmodus mit eigener Einwilligung. Empfehlung: (b), (c) nur als Opt-in.

**E5 – Training/Speicherung bei mittwald.** Vor dem Satz „Deine Chats werden nicht zum Training genutzt“ schriftlich von
mittwald bestätigen lassen (zusammen mit der Frage zur kommerziellen Nutzung, die ohnehin auf dem kritischen Pfad steht).

---

## 4. Seitentext für klatxt.de/sicherheit (Entwurf)

Der Entwurf liegt als Seite im Code (`web/src/app/sicherheit/`), Platzhalter in `[eckigen Klammern]`.
Vor Veröffentlichung füllen bzw. bestätigen und zum Anwalt. Inhaltlich wie von Len eingebracht, mit diesen Änderungen
nach Abschnitt 7: Speicherdauer („du wählst selbst“), Captcha (ALTCHA, selbst gehostet).

Zusätzlich auf der Landingpage: Ein Block „Sicher & transparent“ mit 4 Punkten (Betrieben in Deutschland · Kein Training mit
deinen Chats · Gekennzeichnet nach EU AI Act · Jederzeit löschen) und Link-Text zu `/sicherheit`. `security.txt` unter
`/.well-known/security.txt` (RFC 9116) mit Kontakt und Ablaufdatum.

---

## 5. Claude-Code-Prompt

Steht in `prompts/ai-act.md`.

---

## 6. Einordnung in den Sprintplan

| Sprint | Ergänzung |
|---|---|
| 2 (nachziehen) | K1 sichtbarer Hinweis, K5 System-Prompts prüfen |
| 3 | K2 Kennzeichnung im Gateway + Exporte; Mindestalter bei Registrierung; E3 Captcha-Entscheidung vor Einbau |
| 4 | K4 Hinweis für Nutzer zu veröffentlichten KI-Texten (AGB/FAQ) |
| 5 | Seite `/sicherheit`, Landingpage-Block, security.txt, K7 KI-Kompetenz, K10 AGB-Verbote, K11 Doku → Anwalt |
| 7 (Launch-Gate) | Go nur, wenn K1, K2, K4, K10, R1–R4 ✅ und E1–E5 entschieden |

---

## 7. Entscheidungen (Len, 08.11.2026)

| # | Entscheidung |
|---|---|
| Ziel | Umsetzung in der eigenen Oberfläche `web/` und im Gateway, nicht in LibreChat (`chat/` ist nur Übergang). |
| E1 | Claim wird „KI, betrieben in Deutschland“ – überall ersetzen. |
| E2 | Basismodelle und Hersteller werden auf `/sicherheit` offengelegt; in der Oberfläche bleiben die Anzeigenamen. |
| E3 | Captcha: **ALTCHA**, selbst gehostet, ersetzt das vorbereitete Google reCAPTCHA (nicht Turnstile – das war nie eingebaut). |
| E4 | Gegenrede ist noch nicht gebaut; Aussagen dazu bleiben Platzhalter. |
| E5 | Schriftliche Bestätigung von mittwald steht aus; der Satz „Kein Training“ bleibt bis dahin Platzhalter. |
| Speicherdauer | Die Seite sagt ehrlich: Du wählst die Löschfrist selbst (behalten, 7 oder 30 Tage). Keine feste Frist für Free. |
| Rechtstexte | `/sicherheit`, AGB-Verbote und ähnliche Texte bleiben Entwurf und gehen erst nach Anwaltsfreigabe live. |
