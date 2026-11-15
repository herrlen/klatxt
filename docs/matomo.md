# Matomo (analytics.klatxt.de) – Rechtsgrundlage und Einstellungen

Gemeinsam für klatxt und emuchat – wortgleich in beiden Repos. Stand: 15.11.2026.

## Entscheidung: Einwilligung (Art. 6 Abs. 1 lit. a DSGVO, § 25 Abs. 1 TDDDG)

Beide Produkte zählen nur nach „Erlauben“ im Hinweis „Statistik erlauben?“. Eine Interessenabwägung nach lit. f entfällt
damit: emuchat misst nicht serverseitig ohne JavaScript, sondern lädt `matomo.js` im Browser – also Einwilligung.

| | klatxt | emuchat |
|---|---|---|
| Hinweis | `deploy/website/consent.js`, `web/src/components/ConsentBanner.tsx` | `packages/ui/src/consent.ts` (über `/stat.js` in Web und App) |
| Cookie der Entscheidung | `klatxt_statistik` auf `.klatxt.de`, 12 Monate | `emuchat_statistik` auf `.emuchat.de`, 12 Monate |
| Site-ID | 2 | 9 |
| Widerruf | „Statistik-Einstellungen“ (Fuß von klatxt.de), „Statistik“ (Seitenleiste chat.klatxt.de) | „Statistik-Einstellungen“ (Fuß von emuchat.de, Einstellungen in der App) |
| DNT / GPC | kein Hinweis, keine Erfassung | kein Hinweis, keine Erfassung |
| Tracker-Einstellungen | `disableCookies`, `disableBrowserFeatureDetection`, `setDoNotTrack` | `disableCookies`, `disableBrowserFeatureDetection` |
| Apps | bereinigte Pfade, Seitentyp statt Titel | bereinigte Pfade (`analytics-path.ts`), kein Titel |

Texte (Hinweis, Datenschutz-Absatz) sind in beiden Projekten wortgleich.

## Instanz (gelesen am 15.11.2026, nur lesend)

| Einstellung | Wert |
|---|---|
| Version | Matomo 5.14.1 |
| IP-Anonymisierung | an; Länge nicht gesetzt → Standard **2 Bytes** (z. B. 192.168.xxx.xxx) |
| Alte Rohdaten löschen | **nicht eingeschaltet** – die Datenschutzerklärungen nennen 180 Tage → Len stellt das unter Administration › Privatsphäre ein |
| DNT in der Instanz | nicht gesetzt; die Skripte beachten DNT/GPC im Browser |

Die Instanz nutzen auch inhouseticket, luibui, vouchmi, wanalyse, websecureaudit und wytboard. Änderungen an ihren
Einstellungen gelten für alle Websites – nur mit Lens Freigabe. Die stündliche Archivierung läuft als Cronjob
`cron-kgkswu` im Projekt p-dlpp78 aus dem Ordner der alten klatxt-App.
