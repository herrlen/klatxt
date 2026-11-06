<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\OgImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Prueft die Einstellungen, die in der Produktion stimmen muessen.
 *
 * Stand aus dem Sprint-6-Prompt, dort nie gebaut. Der Zweck ist nicht,
 * Sicherheit herzustellen - das tun die einzelnen Massnahmen -, sondern
 * einen Fehlgriff zu finden, der sich nirgends bemerkbar macht: ein
 * APP_DEBUG, das nach einer Fehlersuche gesetzt blieb, ein Session-Cookie
 * ohne secure, ein Pepper, der beim Umzug nicht mitkam. Solche Dinge tun
 * nicht weh, bis sie es tun.
 *
 * Exit-Code 1 bei jedem Befund. Der Befehl gehoert damit ins Deployment und
 * in die CI, nicht in eine Erinnerung.
 *
 * Daneben steht eine zweite, weichere Stufe: offene Punkte. Das sind Werte,
 * deren Fehlen klatxt nicht angreifbar macht, sondern schlechter auffindbar.
 * Sie stehen in derselben Tabelle, damit sie nicht vergessen werden, brechen
 * aber keinen Lauf - sonst hielte ein fehlender Suchmaschinen-Nachweis ein
 * Release auf, das nichts mit ihm zu tun hat.
 *
 * Bewusst ohne Netzabfragen ausser `composer audit`: ein Selbsttest, der
 * ohne Internet nicht laeuft, laeuft im Zweifel nicht.
 */
class SecuritySelfcheck extends Command
{
    protected $signature = 'klatxt:selfcheck
        {--ohne-audit : composer audit ueberspringen (kein Netz)}';

    protected $description = 'Prueft die Produktionseinstellungen und meldet jeden Fehlgriff';

    /** @var list<array{titel: string, ok: bool, hart: bool, hinweis: string}> */
    private array $befunde = [];

    public function handle(): int
    {
        $produktion = app()->environment('production');

        $this->pruefe(
            'APP_DEBUG ist aus',
            ! config('app.debug'),
            'Mit APP_DEBUG=true zeigt jede Ausnahme Umgebungsvariablen und Quelltext.',
        );

        $this->pruefe(
            'APP_ENV steht auf production',
            $produktion,
            'Aktuell: '.app()->environment().'. Ausserhalb der Produktion ist dieser Befund erwartbar.',
        );

        $this->pruefe(
            'APP_KEY ist gesetzt',
            is_string(config('app.key')) && config('app.key') !== '',
            'Ohne Schluessel ist jede verschluesselte Nutzlast und jede Session wertlos.',
        );

        $this->pruefe(
            'APP_URL spricht https',
            str_starts_with((string) config('app.url'), 'https://'),
            'Aus APP_URL entstehen Canonical, Sitemap und die Adresse im OG-Bild.',
        );

        // Nur in der Produktion ein Befund: lokal laeuft die Anwendung ueber
        // http, und ein secure-Cookie kaeme dort nie an.
        $this->pruefe(
            'Session-Cookie ist secure',
            ! $produktion || config('session.secure') === true,
            'SESSION_SECURE_COOKIE=true fehlt - das Cookie geht auch ueber http mit.',
        );

        $this->pruefe(
            'Session-Cookie ist httpOnly',
            config('session.http_only') === true,
            'Ohne httpOnly liest jedes eingeschleuste Skript die Sitzung.',
        );

        $this->pruefe(
            'Session-Cookie hat sameSite',
            in_array(config('session.same_site'), ['lax', 'strict'], true),
            'Aktuell: '.var_export(config('session.same_site'), true).'.',
        );

        $this->pruefe(
            'Passwoerter werden mit Argon2id gehasht',
            config('hashing.driver') === 'argon2id',
            'Aktuell: '.var_export(config('hashing.driver'), true).'.',
        );

        $this->pruefe(
            'Der IP-Pepper steht',
            is_string(config('klatxt.privacy.ip_pepper')) && config('klatxt.privacy.ip_pepper') !== '',
            'Ohne Pepper ist ein IP-Hash in Minuten zurueckgerechnet. Erzeugen: php artisan klatxt:pepper',
        );

        $this->pruefe(
            'Der Fehlerbericht hat einen Empfaenger',
            $this->empfaenger() !== '',
            'Ohne Adresse scheitert klatxt:fehlerbericht alle 15 Minuten still im Log.',
        );

        $this->pruefe(
            'Die Datenbank antwortet',
            $this->datenbankLaeuft(),
            'Verbindung fehlgeschlagen.',
        );

        $this->pruefe(
            'Die Hausschrift liegt fuer die OG-Bilder bereit',
            $this->schriftLesbar(),
            'Ohne lesbare Schrift liefert /{slug}/og.png einen Fehler - und das Bild ist das Verbreitungsmittel.',
        );

        $this->pruefe(
            'Sicherheits-Header sind konfiguriert',
            is_array(config('security.headers')) && config('security.headers') !== [],
            'config/security.php traegt keine Header.',
        );

        // Der Job schickt MATOMO_TOKEN_AUTH im Rumpf jeder Anfrage mit. Ueber
        // http stuende das Token auf jeder Leitung dazwischen lesbar.
        $matomo = (string) config('analytics.matomo.url');

        $this->pruefe(
            'Matomo wird ueber https angesprochen',
            $matomo === '' || str_starts_with($matomo, 'https://'),
            'MATOMO_URL beginnt nicht mit https:// - das Token ginge unverschluesselt raus.',
        );

        if (! $this->option('ohne-audit')) {
            $this->pruefe(
                'composer audit ohne Advisories',
                $this->auditSauber(),
                'composer audit meldet bekannte Schwachstellen in Abhaengigkeiten.',
            );
        }

        // Nur in der Produktion: lokal und in der CI sind diese drei Werte
        // erwartungsgemaess leer. Der Kommentar ueber 'indexnow' in
        // config/seo.php nennt das ausdruecklich den Normalzustand - ein
        // ausgehender Aufruf an einen Dritten soll nicht entstehen, weil
        // jemand die Suite laufen laesst.
        if ($produktion) {
            $this->offenerPunkt(
                'IndexNow kann neue Beitraege melden',
                $this->gesetzt('seo.indexnow.key'),
                'KLATXT_INDEXNOW_KEY fehlt - die Funktion ist gebaut, aber still. Erzeugen: php artisan klatxt:indexnow-schluessel',
            );

            $this->offenerPunkt(
                'Google Search Console ist nachgewiesen',
                $this->gesetzt('seo.verification.google'),
                'KLATXT_VERIFY_GOOGLE fehlt - ohne das Meta-Tag laesst sich die Domain nicht bestaetigen und keine Sitemap einreichen.',
            );

            $this->offenerPunkt(
                'Bing Webmaster Tools ist nachgewiesen',
                $this->gesetzt('seo.verification.bing'),
                'KLATXT_VERIFY_BING fehlt - Bing traegt die Antworten von ChatGPT, der Nachweis ist dort nicht bloss Kosmetik.',
            );
        }

        return $this->ausgeben();
    }

    private function pruefe(string $titel, bool $ok, string $hinweis): void
    {
        $this->befunde[] = ['titel' => $titel, 'ok' => $ok, 'hart' => true, 'hinweis' => $hinweis];
    }

    /**
     * Ein Punkt, der offen sein darf: er wird gemeldet, aber bricht nichts.
     */
    private function offenerPunkt(string $titel, bool $erledigt, string $hinweis): void
    {
        $this->befunde[] = ['titel' => $titel, 'ok' => $erledigt, 'hart' => false, 'hinweis' => $hinweis];
    }

    private function gesetzt(string $schluessel): bool
    {
        $wert = config($schluessel);

        return is_string($wert) && trim($wert) !== '';
    }

    private function empfaenger(): string
    {
        return (string) (config('klatxt.monitoring.error_report.to')
            ?: config('klatxt.legal.operator.email'));
    }

    private function datenbankLaeuft(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            // Kein stiller Abbruch: der Befund selbst ist die Rueckmeldung,
            // und die Ausnahme sagt nichts, was der Befund nicht sagt.
            return false;
        }
    }

    private function schriftLesbar(): bool
    {
        try {
            return imagettfbbox(20, 0, OgImage::schrift(400), 'klatxt') !== false;
        } catch (Throwable) {
            return false;
        }
    }

    private function auditSauber(): bool
    {
        $ergebnis = Process::path(base_path())->run('composer audit --no-interaction --format=plain');

        return $ergebnis->successful();
    }

    private function ausgeben(): int
    {
        $this->table(
            ['', 'Pruefung', 'Hinweis'],
            array_map(fn (array $b): array => [
                $b['ok'] ? 'ok' : ($b['hart'] ? 'FEHLT' : 'offen'),
                $b['titel'],
                $b['ok'] ? '' : $b['hinweis'],
            ], $this->befunde),
        );

        $durchgefallen = array_filter($this->befunde, fn (array $b): bool => ! $b['ok'] && $b['hart']);
        $offen = array_filter($this->befunde, fn (array $b): bool => ! $b['ok'] && ! $b['hart']);

        if ($durchgefallen !== []) {
            $this->error(count($durchgefallen).' von '.count($this->befunde).' pruefungen nicht bestanden.');

            return self::FAILURE;
        }

        if ($offen !== []) {
            $this->line(
                (count($this->befunde) - count($offen)).' pruefungen bestanden, '
                .count($offen).' offen. Offene punkte halten kein deployment auf.'
            );

            return self::SUCCESS;
        }

        $this->line(count($this->befunde).' pruefungen, alle bestanden.');

        return self::SUCCESS;
    }
}
