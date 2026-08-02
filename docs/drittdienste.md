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

**Ohne Einwilligung bindet die Anwendung keine externe Ressource ein.**

Konkret heißt das: keine Web-Fonts von einem CDN, keine eingebetteten Karten
oder Videos, keine Bibliothek von unpkg oder jsdelivr. Der Netzwerk-Tab zeigt
beim Aufruf jeder Seite ausschließlich Requests an die eigene Domain — solange
niemand der Reichweitenmessung zugestimmt hat.

Der Wächter dafür steht in `tests/Feature/DesignSystemTest.php` und schlägt
fehl, sobald in `resources/` eine fremde Domain auftaucht. Genau **eine** Datei
ist ausgenommen: `views/partials/analytics.blade.php`. Dass sie ausgenommen
sein darf, prüft ein zweiter Test — er verlangt, dass die Einwilligungsprüfung
darin steht. Fällt sie weg, fällt der Test.

## Google Analytics 4

| | |
|---|---|
| **Anbieter** | Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland |
| **Zweck** | Reichweitenmessung: welche Seiten aufgerufen werden, über welchen Kanal, mit welchem Gerätetyp |
| **Verarbeitete Daten** | gekürzte IP-Adresse, Geräte- und Browserkennung, Referrer, aufgerufene URL (Slug), Zeitpunkt, aus dem Cookie abgeleitete pseudonyme Kennung |
| **Rechtsgrundlage** | Art. 6 Abs. 1 lit. a DSGVO i. V. m. § 25 Abs. 1 TDDDG — Einwilligung, sonst nichts |
| **Serverstandort** | USA (Drittlandtransfer) |
| **Transfergrundlage** | EU-US Data Privacy Framework; Google LLC ist zertifiziert. Ergänzend Standardvertragsklauseln über die Google Ads Data Processing Terms |
| **AV-Vertrag** | Google Ads Data Processing Terms, im Google-Konto zu akzeptieren — **TODO(entscheidung): Stand prüfen und hier eintragen** |
| **Widerruf** | Link im Fuß jeder Seite und unter „mein konto"; setzt den Einwilligungs-Cookie auf `denied`, das Skript verschwindet mit dem nächsten Seitenaufruf |
| **Cookie** | `klatxt_messung` (First-Party, Einwilligungsstand) sowie die von Google gesetzten `_ga`-Cookies **erst nach Zustimmung** |

**Was ausdrücklich nicht eingeschaltet ist:**

- keine User-ID, keine Zusammenführung über Geräte hinweg
- keine Google-Signale (`allow_google_signals: false`)
- keine Werbefunktionen, keine Demografie- und Interessenberichte
  (`allow_ad_personalization_signals: false`)
- Consent Mode v2: `ad_storage`, `ad_user_data`, `ad_personalization`,
  `functionality_storage` und `personalization_storage` stehen dauerhaft auf
  `denied`. Es gibt keinen Weg im Code, sie zu heben — klatxt schaltet keine
  Werbung.
- **Keine Beitrags- oder Kommentarinhalte** in Events oder Parametern, auch
  keine Beitragstitel als Freitext. Übermittelt wird der Slug, der ohnehin in
  der URL steht.
- keine personenbezogenen Daten in Custom Dimensions

**TODO(entscheidung), beides Oberflächen-Konfiguration in GA4 und nicht Code:**

- Datenaufbewahrung auf **2 Monate** stellen (Standard sind 14).
- Google-Signale im Property deaktivieren.

**Kein Tag Manager.** Im Google-Konto existiert neben `G-248W42B6P1` auch eine
GT-ID. Sie wird nicht verwendet: ein Tag Manager ist ein Nachladeweg für
beliebige weitere Skripte, und was er lädt, steht nicht im Repo — damit wäre
diese Liste hier nicht mehr vollständig, sondern nur noch eine Momentaufnahme.

**Abschaltbar ohne Deployment.** `KLATXT_ANALYTICS_ENABLED=false` entfernt
Skript, Einwilligungsfrage und die Google-Quellen aus der CSP — unabhängig
davon, was in irgendeinem Cookie steht.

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
