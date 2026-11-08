# Klatxt – eigene Oberfläche statt LibreChat

Stand: 08.11.2026 · Auftrag (Len): eine eigene Fläche statt LibreChat oder Open WebUI, nach eigener Idee.
LibreChat in `chat/` bleibt nur so lange als Zwischenstand, bis die eigene App gleichauf ist.

## Idee: keine Chat-Kopie, sondern eine Schreib-Werkbank

LibreChat und Open WebUI sind Werkzeugkästen für Technikfans: viele Modelle, viele Schalter, Agenten.
Klatxt richtet sich an Menschen, die Texte für ihr Geschäft brauchen (Shop-Betreiber, Selbstständige,
kleine Teams). Fünf Dinge machen Klatxt anders:

1. **Vorlagen als Formulare, nicht als Prompts.** Produkttext, SEO, Social-Post, E-Mail, Gegenrede:
   Man füllt Felder aus (Produkt, Zielgruppe, Ton), Klatxt schreibt. Danach geht es im Chat weiter.
   Ergebnisse lassen sich als **Entwurf** mit Versionen speichern.
2. **„Klatxt wählt“.** Standardmäßig sucht Klatxt das Modell selbst aus: Kurzes und Einfaches geht an
   „Schnell“, Längeres an „Standard“ (ab Plus). Das spart Kontingent. Wer will, wählt selbst.
3. **Ehrliches Kontingent.** Unter jeder Antwort steht, was sie gekostet hat („≈ 1.200 Credits“). Oben zeigt
   ein Balken den Rest des Tages bzw. Monats. Keine Überraschungen, kein „Limit erreicht“ aus heiterem Himmel.
4. **Datenschutz als Funktion, nicht als Fußnote.** Ein *Vergessen-Modus* speichert nichts. Jeder Chat
   hat eine Löschfrist (7 Tage, 30 Tage, nie), dazu Export und Konto-Löschung mit einem Klick.
   Server in Deutschland, kein Tracking.
5. **„Gegenrede“ als Modus.** Klatxt gibt deine These fair wieder und hält dagegen, mit 3–5 Gegenargumenten,
   dem, was an der These stimmt, und einem Fazit. Unsichere Aussagen werden als unsicher markiert. Ohne
   Websuche erfindet Klatxt keine Quellen und nennt keine. Eine Websuche mit Quellen kann später kommen,
   etwa über einen europäischen Suchdienst im Gateway.

Dazu das Selbstverständliche: Streaming, Stopp, Neu erzeugen, Kopieren, Markdown, Chat-Titel,
mobil zuerst (PWA), hell und dunkel, barrierearm, Hinweis „Du chattest mit einer KI“.

## Technik

| Teil | Wahl | Warum |
|---|---|---|
| App | Next.js 16, React 19, TypeScript, Tailwind 4 | wie emuchat und wytboard: gleiche Muster, gleiche Wartung |
| Konten | better-auth (E-Mail + Passwort, Verifizierung, Reset) | wie emuchat und wytboard |
| Daten | Postgres (eigene DB im selben Postgres wie das Gateway), drizzle | keine MongoDB → spart ≈ 0,5–1 GB RAM |
| KI | nur über das Gateway (`/v1/chat` mit `tenant_id` = Nutzer) | Tarife, Kontingente und Modelle liegen schon dort |
| Markdown | serverseitig bereinigt, Code-Blöcke ohne `dangerouslySetInnerHTML` aus Nutzertext | XSS-sicher |
| Tests | vitest + Playwright | wie bei den anderen Apps |
| Betrieb | ein Container `klatxt-web` im Stack neben dem Gateway | ≈ 200 MB statt LibreChat + MongoDB |

Datenmodell: `user`, `session` (better-auth), `conversation` (Titel, Löschfrist, Vergessen-Modus),
`message` (Rolle, Text, Task, Credits), `draft` (Entwurf mit Versionen), `template` (in Code, nicht in DB).

## Sprints

| Sprint | Inhalt | Abnahme |
|---|---|---|
| **E1 – Chat-Kern** ✅ 08.11. (lokal, `web/`) | App-Gerüst, Login (Registrierung zu, Einladung per CLI), Chat mit Streaming über das Gateway, Modellwahl inkl. „Klatxt wählt“, Stopp, Neu erzeugen, Kopieren, Titel, Verlauf, Markdown | Mit Free- und Pro-Konto chatten, Sperr-Hinweis, mobil bedienbar |
| **E2 – Konten & Datenschutz** – Teil 1 ✅ 08.11. (Vergessen-Modus, Löschfristen, Export, Konto löschen, Begrenzung); Teil 2 ✅ 08.11. (Selbstregistrierung hinter Schalter, Verifizierung, Passwort-Reset); offen: Captcha (Schlüssel fehlt) | E-Mail-Verifizierung, Passwort-Reset (SMTP), Captcha (Friendly Captcha), Rate-Limits, Vergessen-Modus, Löschfristen, Export, Konto löschen | Durchgespielt inkl. Löschung |
| **E3 – Werkbank** | Vorlagen als Formulare, Gegenrede-Modus, Entwürfe mit Versionen, Kontingent-Balken und Kosten je Antwort | Je Vorlage ein Ergebnis |
| **Projekte** ✅ 08.11. (Lens Wunsch) | Projekte mit Anweisungen und Dateien (PDF, Word, Excel, Text) als Wissen für jeden Chat im Projekt; Dateien ab Plus | Projekt mit drei Dateien, Chat nutzt sie |
| danach | Bezahlung (PayPal), Landingpage, Rechtstexte, Betrieb, Beta – wie in `SPRINTPLAN.md` | |

LibreChat fliegt raus, sobald E1 und E2 abgenommen sind.
