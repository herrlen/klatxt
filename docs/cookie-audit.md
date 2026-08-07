# Cookie-Nachweis

**Erzeugt** mit `php artisan legal:cookie-audit`. Nicht von Hand bearbeiten -
die Quelle ist `app/Support/CookieRegistry.php`, die Werte kommen aus der
Konfiguration.

§ 25 Abs. 2 TDDDG nimmt Speicherungen von der Einwilligungspflicht aus, die
unbedingt erforderlich sind, damit der ausdrücklich gewünschte Dienst
funktioniert. Diese Liste ist der Nachweis, dass klatxt nur solche setzt.

| Name | Zweck | Lebensdauer | Technisch notwendig | Grundlage |
| --- | --- | --- | --- | --- |
| `laravel-session` | Haelt die Sitzung. Ohne sie gibt es keine Anmeldung. | 120 Minuten | ja | § 25 Abs. 2 Nr. 2 TDDDG: ohne Sitzung kein angemeldeter Dienst. |
| `XSRF-TOKEN` | CSRF-Schutz fuer jedes Formular. | 120 Minuten | ja | § 25 Abs. 2 Nr. 2 TDDDG: Schutz des Dienstes vor fremden Formularabsendungen. |
| `klatxt_darstellung` | Die gewaehlte helle oder dunkle Darstellung. | 365 Tage | ja | § 25 Abs. 2 Nr. 2 TDDDG: speichert ausschliesslich eine ausdrueckliche Wahl der nutzenden Person und wird ohne diese Wahl nicht gesetzt. |
| `klatxt_keine_messung` | Widerspruch gegen die Reichweitenmessung. | 365 Tage | ja | § 25 Abs. 2 Nr. 2 TDDDG: setzt einen Widerspruch um und wird nur gesetzt, wenn jemand widerspricht. Ein Cookie, das eine Ablehnung speichert, kann nicht selbst einwilligungspflichtig sein. |

## Ergebnis

Kein Einwilligungsbanner erforderlich.

## Was hier bewusst fehlt

Kein Google Analytics, kein Tracking-Pixel, keine externen Einbettungen und
keine Schriften von einem CDN. Die Reichweitenmessung läuft serverseitig und
cookiefrei; der Widerspruch dagegen steht unter `/einstellungen`.

Ob die serverseitige Messung § 25 Abs. 1 TDDDG vollständig entgeht, ist eine
Rechtsfrage und keine technische. Sie steht als `TODO(entscheidung)` in
`docs/matomo-betrieb.md` und wird hier nicht beantwortet.
