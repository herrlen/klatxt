# Klatxt – Konzept, Preismodell & Sprintplanung

Stand: 07.11.2026 · Öffentlicher KI-Chat für Kunden, eigene Marke, **ohne Agenten und Konnektoren** (kommt später).
Positionierung: **„Die KI aus Deutschland“** – alle Modelle laufen bei Mittwald in deutschen Rechenzentren, DSGVO-konform, günstiger als ChatGPT Plus.

---

## 1. Domains

| Adresse | Zweck | Technik |
|---|---|---|
| **klatxt.de** (+ www) | Landingpage, Preise, FAQ, Impressum, Datenschutz, AGB, Kündigungsbutton | statische Website (Mittwald Webspace) |
| **chat.klatxt.de** | Kundenumgebung: Registrierung, Login, Chat | LibreChat (Docker) |
| billing (intern) | Stripe-Checkout & Webhooks | kleiner Node-Dienst neben LibreChat, z. B. `chat.klatxt.de/billing` |

Der bisherige Inhalt auf klatxt.de wird **nach Vollbackup** gelöscht. E-Mail-Postfächer und MX-Einträge bleiben unangetastet.

---

## 2. Architektur

```
Besucher ──> klatxt.de (Landingpage) ──"Kostenlos starten"──> chat.klatxt.de
                                                                  │
Kunde ──HTTPS──> Reverse Proxy (TLS) ──> LibreChat ───────────────┤
                                          ├─ MongoDB (Nutzer, Chats, Guthaben, Tarif)
                                          ├─ Meilisearch (Suche im Verlauf)
                                          ├─ RAG-API + pgvector (Dokumente, ab Plus)
                                          └─ Klatxt-Gateway (optional) ──> Mittwald AI Hosting
                                                (prüft Tarif → Modellzugriff)   (OpenAI-kompatible API)
Billing-Dienst <── Stripe (Checkout, Kundenportal, Webhooks) → setzt Tarif + Guthaben in MongoDB
SMTP (Transaktionsmails) · Cloudflare Turnstile (Captcha) · Uptime Kuma (Monitoring)
```

**Web-UI: LibreChat** (MIT-Lizenz → komplett eigenes Branding, Token-Guthaben pro Nutzer, Rate-Limits, Captcha, E-Mail-Verifizierung, AGB-Zustimmung).
LibreChat hat **keine eingebaute Bezahlfunktion** → kleiner Billing-Dienst mit Stripe.

---

## 3. Modelle (Mittwald-Tarif)

| Anzeigename | Modell-ID | Faktor | Free | Plus | Pro |
|---|---|---|---|---|---|
| **Klatxt Schnell** | `Qwen3.6-35B-A3B-FP8` | 1 | ✅ | ✅ | ✅ |
| **Klatxt Standard** | `gpt-oss-120b` (LTS) | 1 | – | ✅ (Default) | ✅ |
| **Klatxt Deutsch** | `Ministral-3-14B-Instruct-2512` (LTS) | 1 | – | ✅ | ✅ |
| **Klatxt Pro** | `Qwen3.8-27B-NVFP4` | 3 | – | – | ✅ |
| intern: Chat-Titel | `Qwen3.5-0.8B` | 0,5 | | | |
| intern: Dokumente | `Qwen3-Embedding-8B` + `Qwen3-VL-Reranker-2B` | 0,5 | – | ✅ | ✅ |
| intern: Scans/OCR | `GLM-OCR` | 0,5 | – | ✅ | ✅ |
| intern: Spracheingabe | `whisper-large-v3-turbo` | 0,5 | – | ✅ | ✅ |

**Credits:** 1 Credit = 1 Token × Mittwald-Faktor. So rechnet Klatxt intern genauso wie Mittwald – das teure Pro-Modell verbraucht automatisch 3× so viele Credits.

---

## 4. Preismodell

> **Stand 10.11.2026 (Entscheidung Len):** Free 0 € (100.000 Credits/Monat) · Pro 9,90 € (5 Mio.) · Max 19,90 € (20 Mio.) · Business 89,90 € (100 Mio., mit AV-Vertrag); jährlich = 10 Monatspreise. Bezahlte Tarife haben alle Modelle. Die Rechnung unten gilt für die alten Pakete Plus/Pro und ist überholt; maßgeblich sind `web/src/lib/billing/plans.ts` und `gateway/config/gateway.yaml`.

### 4.1 Einkaufspreis Mittwald (pro 1 Mio. Tokens)
| Tarif | Preis | Tokens | € / Mio. | RPM |
|---|---|---|---|---|
| Starter | 9 € | 5 Mio. | 1,80 € | 30 |
| **Pro** | 39 € | 75 Mio. | **0,52 €** | 60 |
| Business | 149 € | 300 Mio. | 0,50 € | 150 |
| Business Plus | 289 € | 600 Mio. | 0,48 € | 150 |
| Business Ultra | 499 € | 1 Mrd. | 0,50 € | 150 |

Ab dem Pro-Tarif kostet **1 Mio. Credits ≈ 0,50 €**. Darauf basiert die gesamte Kalkulation.

### 4.2 Annahmen
- 1 Nachricht ≈ **3.000 Credits** (Frage + Verlauf + Antwort, inkl. Reasoning). → in der Beta messen und nachjustieren!
- Durchschnittliche Ausschöpfung des Kontingents: Free 15 %, Plus 40 %, Pro 50 %
- Conversion Free → bezahlt: **3 %** (Branchenschnitt 2–5 %), Verhältnis Plus : Pro = 4 : 1
- Preise **brutto inkl. 19 % MwSt.**, Stripe-Gebühr ≈ 1,5 % + 0,25 € pro Zahlung

### 4.3 Die Pakete

| | **Free** | **Plus** | **Pro** |
|---|---|---|---|
| Preis/Monat | 0 € | **7,99 €** | **19,99 €** |
| Preis/Jahr | – | 79 € (2 Monate gratis) | 199 € (2 Monate gratis) |
| Credits | **15.000 / Tag** (≈ 5 Nachrichten) | **2 Mio. / Monat** (≈ 650 Nachrichten, ≈ 20/Tag) | **6 Mio. / Monat** (≈ 2.000 Nachrichten bzw. ≈ 650 mit Klatxt Pro) |
| Modelle | Schnell | Schnell, Standard, Deutsch | alle inkl. **Klatxt Pro** |
| Dateien/PDFs | – | ✅ | ✅ (größere Dateien) |
| Spracheingabe | – | ✅ | ✅ |
| Chatverlauf | 30 Tage | unbegrenzt | unbegrenzt |
| Credits ansparen | nein | nein | nein |

**Warum Free als Tageskontingent?** Nutzer kommen täglich wieder (Gewohnheit), können aber das Budget nicht an einem Tag „leer chatten“. Max. Kosten pro Free-Nutzer: 450.000 Credits ≈ **0,23 €/Monat**, im Schnitt ≈ 0,04 €.

**Warum 7,99 €?** Deutlich unter ChatGPT Plus (≈ 20 €) → niedrige Kaufhürde, klares Argument „halber Preis, Daten in Deutschland“. Pro bei 19,99 € für Power-User, die das stärkste Modell wollen.

### 4.4 Marge pro zahlendem Kunden

| | Plus | Pro |
|---|---|---|
| Brutto | 7,99 € | 19,99 € |
| netto (ohne MwSt.) | 6,71 € | 16,80 € |
| − Stripe | 0,37 € | 0,55 € |
| **= Nettoerlös** | **6,34 €** | **16,25 €** |
| Tokenkosten max. (100 % genutzt) | 1,04 € | 3,12 € |
| Tokenkosten erwartet | 0,42 € | 1,56 € |
| **Deckungsbeitrag (Worst Case)** | **5,30 € (84 %)** | **13,13 € (81 %)** |

### 4.5 Szenarien (Monat)

| | Start | Wachstum | Skalierung |
|---|---|---|---|
| Free-Nutzer (aktiv) | 500 | 2.000 | 8.000 |
| Plus | 12 | 50 | 200 |
| Pro | 3 | 12 | 50 |
| Verbrauch erwartet | 52 Mio. | 211 Mio. | 850 Mio. |
| **Mittwald-Tarif** | **Pro 39 €** | **Business 149 €** | **Ultra 499 €** |
| Server, Mail, Backup | 35 € | 40 € | 100 € |
| **Kosten** | **74 €** | **189 €** | **599 €** |
| **Nettoerlös** | **125 €** | **512 €** | **2.081 €** |
| **Ergebnis** | **+51 €** | **+323 €** | **+1.482 €** |

- **Break-even:** ≈ 12 Plus-Abos (bei Mittwald Pro + Server).
- Größter Kostentreiber sind die **Free-Nutzer** (im Szenario Skalierung 540 von 850 Mio.). Stellschrauben: Free-Kontingent senken (z. B. 10.000/Tag), Free nur „Schnell“, inaktive Konten nicht aufladen.
- **Engpass RPM:** 150 Anfragen/Min. = ca. 100–150 gleichzeitig Schreibende. Ab ca. 5.000 aktiven Nutzern mit Mittwald über höhere Limits oder einen zweiten Vertrag sprechen.
- **Tarif-Regel:** Mittwald-Tarif hochstufen, wenn der Monatsverbrauch > 70 % des Kontingents prognostiziert wird. Vorher klären, was beim Überschreiten passiert (Sperre oder Zusatzkosten?).

### 4.6 Später
- **Team/Business (B2B):** 14,99 € netto pro Nutzer/Monat, Rechnung, gemeinsame Assistenten, AV-Vertrag für Firmenkunden
- **Credit-Pakete:** z. B. 1 Mio. Zusatz-Credits für 2,99 € (wenn Plus-Nutzer regelmäßig ans Limit stoßen)

---

## 5. Rechtliches (Pflicht vor Launch)
- [ ] **Mittwald schriftlich bestätigen lassen:** AI Hosting darf für einen öffentlichen, kostenpflichtigen Dienst an Endkunden genutzt werden; was passiert bei Kontingent-Überschreitung?
- [ ] AV-Verträge: Mittwald, SMTP-Anbieter, Stripe
- [ ] Impressum, Datenschutzerklärung (Chats, Uploads, Speicherdauer, Empfänger)
- [ ] AGB: Leistungsbeschreibung je Paket, Mindestalter 16, verbotene Nutzung, keine Gewähr für KI-Antworten, Laufzeit/Kündigung
- [ ] **Kündigungsbutton** (§ 312k BGB) gut sichtbar auf klatxt.de
- [ ] Widerrufsbelehrung + Zustimmung zum sofortigen Leistungsbeginn (digitale Dienstleistung), Button „zahlungspflichtig bestellen“
- [ ] **EU AI Act Art. 50:** klarer Hinweis „Du chattest mit einer KI“
- [ ] **Digital Services Act:** Kontaktstelle + Meldeweg für Missbrauch
- [ ] Konto- und Chatlöschung durch den Nutzer (DSGVO Art. 17)
- [ ] Markenrecherche „Klatxt“ (DPMA/EUIPO), ggf. Markenanmeldung
- [ ] Alle Texte vor Launch anwaltlich prüfen lassen

---

## 6. Sprintplanung (1-Wochen-Sprints)

**Sprint 0 – Fundament**
- klatxt.de sichern (Backup) und Inhalt löschen, Platzhalter „Bald verfügbar“
- Server/Container für chat.klatxt.de, DNS, SSL
- LibreChat (feste Version) + Mittwald-Anbindung, Admin-Account, Registrierung zu
✅ chat.klatxt.de läuft intern.

**Sprint 1 – Marke & Modelle**
- Branding (Name, Logo, Farben, Favicon, Begrüßung), deutsche Oberfläche
- Modelle mit Anzeigenamen, Titel-Modell, System-Prompt mit KI-Hinweis
- 3–5 Vorlagen (Produkttexte Shopify/WooCommerce, SEO-Meta, Social-Posts, E-Mails)
✅ Vorzeigbares Produkt.

**Sprint 2 – Konten, Free-Tarif & Schutz**
- SMTP, E-Mail-Verifizierung, Turnstile-Captcha, Rate-Limits
- Credit-System (1 Credit = Token × Faktor), Free = 15.000/Tag ohne Ansparen
- Tarif pro Nutzer (free/plus/pro) + Modellzugriff je Tarif
✅ Free-Tarif funktioniert, Kosten sind gedeckelt.

**Sprint 3 – Bezahlung**
- Stripe-Produkte (Plus/Pro, monatlich/jährlich), Checkout, Kundenportal, Webhooks
- Billing-Dienst: setzt Tarif + Monatsguthaben, Downgrade bei Kündigung/Zahlungsausfall
- Rechnungen über Stripe, Stripe Tax
✅ Upgrade/Downgrade im Testmodus durchgespielt.

**Sprint 4 – Landingpage & Recht**
- klatxt.de: Hero, Vorteile, Preistabelle, FAQ, Footer mit Rechtstexten, Kündigungsbutton
- Rechtstexte einbinden, AGB-Zustimmung im Chat
- Dokumente/RAG + Spracheingabe für Plus/Pro
✅ Rechtlich und inhaltlich launch-bereit.

**Sprint 5 – Betrieb & geschlossene Beta**
- Tägliche Backups + Restore-Test, Uptime-Monitoring, Verbrauchs-Dashboard (Credits pro Tarif)
- Lasttest gegen RPM-Limit
- Beta mit 20–50 Nutzern → Annahme „3.000 Credits/Nachricht“ prüfen, Preise ggf. justieren
✅ Go/No-Go.

**Sprint 6 – Launch**
- Mittwald **Pro**-Tarif, Stripe Live-Modus
- Launch-Kampagne (Newsletter, Social, ggf. Ads), SEO
✅ Live.

**Backlog:** Team/B2B-Tarif · Credit-Pakete · Websuche · Agenten/MCP-Konnektoren (Shopify, WooCommerce) · PWA/App · Analytics mit Consent

---

## 7. KPIs
- Aktive Nutzer (täglich/monatlich), Conversion Free → Plus/Pro (Ziel ≥ 3 %)
- Ø Credits pro Nachricht und pro Nutzer je Tarif
- Mittwald-Verbrauch in % des Kontingents, 429-Fehler (RPM-Limit)
- Kündigungsrate (Ziel < 5 %/Monat), Deckungsbeitrag pro Monat
