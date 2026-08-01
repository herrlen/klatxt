# Drittdienste und externe Ressourcen

> Verzeichnis nach A11 der Entwicklerregeln. **Kein Eintrag hier → keine
> Einbindung.** Das gilt für Skripte auf der Website genauso wie für ein SDK
> in einem App-Build: datenschutzrechtlich ist das dieselbe Sache.
>
> Jeder Eintrag nennt: Anbieter, Zweck, verarbeitete Daten, Rechtsgrundlage,
> Serverstandort, AVV vorhanden ja/nein.
>
> Die CSP in `config/security.php` (Sprint 6) ist die technische Entsprechung
> dieser Liste. Jede neu eingetragene CSP-Quelle muss hier eine Begründung
> haben — das ist die Stelle, an der „mal eben ein Skript einbinden" auffällt.

## Stand

**Die Anwendung bindet derzeit keine externen Ressourcen ein.**

Konkret heißt das: keine Web-Fonts von einem CDN, kein Analytics, keine
eingebetteten Karten oder Videos, keine Bibliothek von unpkg oder jsdelivr,
kein Consent-Layer — weil es nichts gibt, wofür er nötig wäre.

Der Netzwerk-Tab zeigt beim Aufruf jeder Seite ausschließlich Requests an die
eigene Domain. Ein Test wacht darüber:
`tests/Feature/ProduktregelnTest.php` schlägt fehl, sobald im Blade- oder
CSS-Code eine fremde Domain auftaucht.

## Auftragsverarbeiter

| Anbieter | Zweck | Daten | Rechtsgrundlage | Standort | AVV |
|---|---|---|---|---|---|
| Mittwald CM Service GmbH & Co. KG | Hosting, Datenbank, Mailversand | alle Anwendungsdaten | Art. 6 Abs. 1 lit. b/f DSGVO | Deutschland | über mStudio abzuschließen — **offen** |

Mittwald ist kein „Drittdienst" im Sinne dieser Liste, sondern der
Auftragsverarbeiter, auf dem die Anwendung läuft. Der Eintrag steht hier
trotzdem, damit die Liste vollständig ist.

## Crawler und Antwortmaschinen

Suchmaschinen und KI-Antwortdienste **rufen die Seite ab**, sie werden nicht
eingebunden. Es fließen keine Daten von uns zu ihnen ab, die nicht ohnehin
öffentlich sind, und es wird kein Cookie gesetzt. Sie sind deshalb kein Fall
für § 25 TDDDG und brauchen keine Einwilligung.

Welche Crawler zugelassen sind und welche nicht, steht in `config/seo.php` und
wird daraus als `robots.txt` erzeugt. Zwei Punkte gehören dokumentiert:

- **Antwort- und Suchbots sind zugelassen** (`Googlebot`, `OAI-SearchBot`,
  `Claude-SearchBot`, `PerplexityBot` und weitere). Sie zu sperren würde klatxt
  aus den Antworten dieser Dienste entfernen.
- **Trainings-Crawler sind gesperrt** (`GPTBot`, `ClaudeBot`,
  `Google-Extended`, `Applebot-Extended`, `CCBot` und weitere). Das ist ein
  Nutzungsvorbehalt nach § 44b Abs. 3 UrhG in maschinenlesbarer Form.

  **TODO(entscheidung):** Die Inhalte gehören den Nutzerinnen und Nutzern,
  nicht klatxt. Ob die Plattform sie überhaupt für Training Dritter freigeben
  dürfte, entscheiden die Nutzungsbedingungen (Sprint 5) — nicht die
  robots.txt. Bis dahin steht der Vorbehalt, weil sich diese Richtung später
  öffnen lässt und die umgekehrte nicht. Der Vorbehalt gehört zusätzlich in die
  Rechtstexte; robots.txt allein trägt ihn nicht.

  `robots.txt` ist außerdem **keine Zugriffskontrolle**. Für mindestens einen
  Anbieter ist dokumentiert, dass nicht deklarierte Crawler die Direktiven
  umgehen. Die Durchsetzung passiert über Rate Limiting und WAF.

## Noch nicht eingebunden, aber absehbar

Diese Dienste stehen in Sprintplan oder Regeln und brauchen **vor** der
Einbindung einen vollständigen Eintrag oben:

| Kandidat | Wofür | Zu klären |
|---|---|---|
| Google Search Console | Indexierungsstatus, Bericht zu generativen KI-Funktionen | Nur Verifizierung per DNS/Meta-Tag, kein Skript auf der Seite. Kein Consent nötig, solange nichts nachgeladen wird. |
| Bing Webmaster Tools | Indexierungsstatus; der Bing-Index speist auch ChatGPT-Suchergebnisse | wie oben |
| IndexNow (Bing/Yandex/Seznam) | Neue Threads in Stunden statt Tagen im Index | Ausgehender Request von unserem Server, keine Nutzerdaten. Ein Ping je neuem Beitrag, nicht je Kommentar. |
| Reichweitenmessung (Matomo/Plausible, selbst gehostet) | Kennzahlen aus F9 | Cookiefrei und serverseitig, sonst blockiert der Consent-Layer genau die Daten, die man braucht — und E1 bekommt zusätzliches JS. |
| Error-Monitoring (Sentry, selbst gehostet) | Sprint 6 | Beitragsinhalte dürfen nie in einen Fehlerbericht geraten. |

**Ausgeschlossen, ohne erneute Diskussion:** Session-Recorder und Heatmaps auf
Seiten mit Eingabefeldern. Beitrags- und Kommentarfelder enthalten
unveröffentlichte Meinungsäußerungen — deren Mitschnitt ist ein eigener
Verarbeitungsvorgang, nicht ein Nebeneffekt der Reichweitenmessung.

---

*Diese Liste ist eine operative Checkliste, keine Rechtsberatung. Die
juristische Prüfung vor dem Launch bleibt Pflicht.*
