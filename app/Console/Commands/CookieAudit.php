<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\CookieRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Schreibt den Nachweis nach § 25 Abs. 2 TDDDG.
 *
 * Erzeugt, nicht gepflegt: eine von Hand geschriebene Cookie-Liste driftet
 * von der Konfiguration weg, sobald jemand SESSION_LIFETIME aendert - und
 * niemand bemerkt es, weil beide Zahlen fuer sich plausibel aussehen.
 *
 * Auf dem Mittwald-Hosting laufen Cronjobs ohne Argumente; dieses Kommando
 * braucht keine und liesse sich dort einhaengen. Sinnvoller ist es vor dem
 * Merge: die erzeugte Datei gehoert ins Repo.
 */
class CookieAudit extends Command
{
    protected $signature = 'legal:cookie-audit {--pfad=docs/cookie-audit.md : Zieldatei}';

    protected $description = 'Erzeugt den Cookie-Nachweis nach § 25 Abs. 2 TDDDG';

    public function handle(): int
    {
        $pfad = base_path((string) $this->option('pfad'));

        File::ensureDirectoryExists(dirname($pfad));
        File::put($pfad, $this->markdown());

        $this->newLine();
        $this->line($pfad);
        $this->newLine();

        if (! CookieRegistry::bannerFree()) {
            // Kein stiller Abbruch: das Kommando schreibt die Datei
            // trotzdem, sagt aber deutlich, dass die Rechtslage sich
            // geaendert hat.
            $this->error('Mindestens ein Cookie ist nicht technisch notwendig.');
            $this->comment('Ohne Einwilligung darf es dann nicht gesetzt werden (§ 25 Abs. 1 TDDDG).');

            return self::FAILURE;
        }

        $this->comment('Alle Cookies technisch notwendig - kein Einwilligungsbanner erforderlich.');

        return self::SUCCESS;
    }

    private function markdown(): string
    {
        $zeilen = [
            '# Cookie-Nachweis',
            '',
            '**Erzeugt** mit `php artisan legal:cookie-audit`. Nicht von Hand bearbeiten -',
            'die Quelle ist `app/Support/CookieRegistry.php`, die Werte kommen aus der',
            'Konfiguration.',
            '',
            '§ 25 Abs. 2 TDDDG nimmt Speicherungen von der Einwilligungspflicht aus, die',
            'unbedingt erforderlich sind, damit der ausdrücklich gewünschte Dienst',
            'funktioniert. Diese Liste ist der Nachweis, dass klatxt nur solche setzt.',
            '',
            'Achtung beim Lesen: Name und Lebensdauer der Sitzung kommen aus der Umgebung',
            '(`SESSION_COOKIE`, `SESSION_LIFETIME`). Für den Nachweis gegenüber einer',
            'Behörde muss die Datei in der Produktionsumgebung erzeugt werden, sonst steht',
            'hier der Entwicklungswert.',
            '',
            '| Name | Zweck | Lebensdauer | Technisch notwendig | Grundlage |',
            '| --- | --- | --- | --- | --- |',
        ];

        foreach (CookieRegistry::all() as $cookie) {
            $zeilen[] = sprintf(
                '| `%s` | %s | %s | %s | %s |',
                $cookie['name'],
                $cookie['zweck'],
                $cookie['lebensdauer'],
                $cookie['notwendig'] ? 'ja' : '**nein**',
                $cookie['grund'],
            );
        }

        $zeilen = array_merge($zeilen, [
            '',
            '## Ergebnis',
            '',
            CookieRegistry::bannerFree()
                ? 'Kein Einwilligungsbanner erforderlich.'
                : '**Einwilligung erforderlich** - mindestens ein Cookie ist nicht technisch notwendig.',
            '',
            '## Was hier bewusst fehlt',
            '',
            'Kein Google Analytics, kein Tracking-Pixel, keine externen Einbettungen und',
            'keine Schriften von einem CDN. Die Reichweitenmessung läuft serverseitig und',
            'cookiefrei; der Widerspruch dagegen steht unter `/einstellungen`.',
            '',
            'Ob die serverseitige Messung § 25 Abs. 1 TDDDG vollständig entgeht, ist eine',
            'Rechtsfrage und keine technische. Sie steht als `TODO(entscheidung)` in',
            '`docs/matomo-betrieb.md` und wird hier nicht beantwortet.',
            '',
        ]);

        return implode(PHP_EOL, $zeilen);
    }
}
