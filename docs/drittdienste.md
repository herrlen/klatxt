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

**Die Anwendung bindet weiterhin keine externen Ressourcen ein.**

Die Reichweitenmessung mit Matomo ist dabei keine Ausnahme: sie läuft
serverseitig, der Browser spricht nie mit der Matomo-Instanz. Die CSP trägt
deshalb nach wie vor keine einzige externe Quelle.

Konkret heißt das: keine Web-Fonts von einem CDN, kein Analytics, keine
eingebetteten Karten oder Videos, keine Bibliothek von unpkg oder jsdelivr,
kein Consent-Layer — weil es nichts gibt, wofür er nötig wäre.

Der Netzwerk-Tab zeigt beim Aufruf jeder Seite ausschließlich Requests an die
eigene Domain. Ein Test wacht darüber: `tests/Feature/DesignSystemTest.php`
schlägt fehl, sobald in `resources/` eine fremde Domain auftaucht.

## Auftragsverarbeiter

| Anbieter | Zweck | Daten | Rechtsgrundlage | Standort | AVV |
|---|---|---|---|---|---|
| Mittwald CM Service GmbH & Co. KG | Hosting, Datenbank, Mailversand | alle Anwendungsdaten | Art. 6 Abs. 1 lit. b/f DSGVO | Deutschland | über mStudio abzuschließen — **offen** |

Mittwald ist kein „Drittdienst" im Sinne dieser Liste, sondern der
Auftragsverarbeiter, auf dem die Anwendung läuft. Der Eintrag steht hier
trotzdem, damit die Liste vollständig ist.

## Eigenbetrieben

| | |
|---|---|
| **Anwendung** | Matomo 5.12.0, On-Premise |
| **Betreiber** | wir selbst — **kein Dritter erhält Daten**, kein Auftragsverarbeitungsvertrag nötig, weil keine Auftragsverarbeitung stattfindet |
| **Zweck** | Reichweitenmessung: welche Seiten aufgerufen werden, über welchen Kanal |
| **Verarbeitete Daten** | aufgerufene Adresse, verweisende Seite, User-Agent, Spracheinstellung, Zeitpunkt, IP-Adresse gekürzt, bevor sie den Server verlässt: bei IPv4 zwei von vier Bytes auf null (`198.51.0.0`), bei IPv6 bleiben die ersten 48 Bit — seit 19. Oktober 2026, vorher drei Bytes bzw. /64. Gezählt werden nur Navigationen eines Browsers (`Sec-Fetch-Mode: navigate`, `Sec-Fetch-Dest: document`) auf `klatxt.de` |
| **Rechtsgrundlage** | Art. 6 Abs. 1 lit. f DSGVO — **TODO(entscheidung):** ob § 25 Abs. 1 TDDDG greift, ist offen, siehe `docs/matomo-betrieb.md` |
| **Serverstandort** | Deutschland, derselbe Mittwald-Server — **kein Drittlandtransfer**. Aber ein **anderes Projekt** (`p-mdg6ae`) als klatxt, mit eigener Datenbank und eigenem Zugriffs- und Sicherungsbereich; Einzelheiten in `docs/matomo-betrieb.md` |
| **Cookies** | keine. Gezählt wird serverseitig; der Browser spricht nie mit Matomo |
| **Widerspruch** | `/einstellungen`, First-Party-Cookie, wirkt sofort und ohne Konto. Zusätzlich wird `Do-Not-Track` ausgewertet |
| **Speicherdauer** | Rohdaten 180 Tage, danach nur aggregierte Berichte |

Der Eintrag steht hier, obwohl kein Dritter beteiligt ist: diese Tabelle ist
das Inventar **aller** Verarbeitungen, nicht nur der externen. Eine
Verarbeitung, die niemand aufschreibt, weil sie „ja bei uns bleibt", ist
genau die, die beim nächsten Audit fehlt.

**Ausdrücklich nicht aktiviert:** Heatmaps, Session Recording, User-ID,
Custom Dimensions mit Nutzertext. Übertragen wird der Slug aus der Adresse,
nie Freitext aus einem Beitrag.

**Nicht von `composer audit` erfasst.** Matomo liegt außerhalb dieses Repos
und außerhalb jeder Abhängigkeitsprüfung. Prüfrhythmus und Zuständigkeit
stehen in `docs/matomo-betrieb.md`.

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

## Ausgehende Meldungen

Kein Dritter wird eingebunden, aber unser Server ruft von sich aus einen
fremden an. Das ist eine eigene Kategorie und gehört deshalb hierher, auch
wenn kein Byte eines Nutzers dabei das Haus verlässt.

| | |
|---|---|
| **Dienst** | IndexNow, betrieben von Microsoft; der Endpunkt verteilt an Bing, Yandex und Seznam |
| **Seit** | 16. August 2026 |
| **Zweck** | Ein neuer Beitrag ist in Stunden im Index statt in Tagen. Relevant, weil der Bing-Index in die Suchergebnisse von ChatGPT einfließt — und Suche und Antwortmaschinen sind die einzigen Zulaufkanäle, die klatxt hat (Teil F) |
| **Übertragene Daten** | die **öffentliche Adresse** des Beitrags, der Hostname und der IndexNow-Schlüssel. Sonst nichts: kein Titel, kein Text, kein Pseudonym, keine IP eines Lesenden, kein Zeitpunkt eines Zugriffs |
| **Personenbezug** | keiner. Die gemeldete Adresse ist dieselbe, die ohnehin in der Sitemap steht und die jeder Crawler abholt. Die Meldung nimmt nichts vorweg, was nicht öffentlich wäre |
| **Rechtsgrundlage** | Art. 6 Abs. 1 lit. f DSGVO — berechtigtes Interesse an der Auffindbarkeit. Mangels Personenbezug in der Übertragung ist die Grundlage genau genommen nicht einmal nötig; sie steht hier, damit die Zeile nicht leer bleibt |
| **Auslöser** | genau ein Ping je **veröffentlichtem Beitrag**. Nie bei einem Kommentar, nie bei einer Bewertung, nie bei einer Korrektur. Ein Ping je Antwort wäre dieselbe Adresse dutzendfach, und der Dienst wertet das als Missbrauch |
| **Serverstandort** | Microsoft, Drittland möglich. Ohne personenbezogene Daten in der Übertragung entsteht dadurch kein Transfertatbestand |
| **AVV** | nicht nötig — keine Auftragsverarbeitung, weil keine personenbezogenen Daten verarbeitet werden |
| **Abschaltbar** | `KLATXT_INDEXNOW_ENABLED=false`, und ohne `KLATXT_INDEXNOW_KEY` passiert ohnehin nichts. In Entwicklung und Tests ist das der Normalzustand |
| **Cookies** | keine. Der Browser spricht nie mit IndexNow — der Aufruf geht von Server zu Server |

Der Schlüssel ist **kein Geheimnis**, sondern ein Eigentumsnachweis: er liegt
zugleich unter `/{key}.txt` auf dieser Domain, und nur wer dort ablegen kann,
darf Adressen dieser Domain melden. Er wird trotzdem nicht protokolliert.

## Noch nicht eingebunden, aber absehbar

Diese Dienste stehen in Sprintplan oder Regeln und brauchen **vor** der
Einbindung einen vollständigen Eintrag oben:

| Kandidat | Wofür | Zu klären |
|---|---|---|
| Google Search Console | Indexierungsstatus, Bericht zu generativen KI-Funktionen | Der Weg über das Meta-Tag ist gebaut (`KLATXT_VERIFY_GOOGLE`, steht nur im Dokument, wenn ein Wert hinterlegt ist). Offen ist allein das Anlegen des Kontos — kein Skript auf der Seite, kein Consent nötig, solange nichts nachgeladen wird. |
| Bing Webmaster Tools | Indexierungsstatus; der Bing-Index speist auch ChatGPT-Suchergebnisse | wie oben, `KLATXT_VERIFY_BING` |

**Erledigt und nach oben gewandert:** IndexNow (16. August 2026, siehe
„Ausgehende Meldungen") und das Error-Monitoring — letzteres ausdrücklich
**ohne** Dritten, als Fehlerbericht per Mail aus Bordmitteln. Die Abwägung
gegen einen Aggregator steht über dem Block `monitoring` in
`config/klatxt.php`; Beitragsinhalte geraten damit gar nicht erst in die
Reichweite eines fremden Dienstes.

**Ausgeschlossen, ohne erneute Diskussion:** Session-Recorder und Heatmaps auf
Seiten mit Eingabefeldern. Beitrags- und Kommentarfelder enthalten
unveröffentlichte Meinungsäußerungen — deren Mitschnitt ist ein eigener
Verarbeitungsvorgang, nicht ein Nebeneffekt der Reichweitenmessung.

---

*Diese Liste ist eine operative Checkliste, keine Rechtsberatung. Die
juristische Prüfung vor dem Launch bleibt Pflicht.*
