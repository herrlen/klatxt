<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Session\PseudonymousSessionHandler;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->registerSessionHandler();
        $this->registerRateLimiters();
        $this->registerPasswordRules();
        $this->registerGates();
    }

    /**
     * Wer moderieren darf.
     *
     * Ein Gate und keine Rolle mit Rechteliste: es gibt genau eine
     * Berechtigung, und ein Rechtesystem fuer eine einzige Berechtigung ist
     * mehr Angriffsflaeche als Nutzen. Vergeben wird sie ueber
     * "php artisan klatxt:moderator", nicht ueber ein Formular.
     */
    private function registerGates(): void
    {
        Gate::define('moderate', fn (User $user): bool => $user->isModerator());
    }

    /**
     * Der eigene Session-Handler ersetzt den Laravel-Standard, damit in der
     * sessions-Tabelle keine Klartext-IP und kein User-Agent landen. Ein
     * eigener Treibername waere die einfachere Loesung, wuerde aber
     * bedeuten, dass ein vergessenes SESSION_DRIVER=database still auf den
     * Standardhandler zurueckfaellt. Deshalb ueberschreiben wir "database"
     * selbst - es gibt keinen Weg daran vorbei.
     */
    private function registerSessionHandler(): void
    {
        Session::extend('database', function ($app): PseudonymousSessionHandler {
            return new PseudonymousSessionHandler(
                $app['db']->connection(config('session.connection')),
                config('session.table', 'sessions'),
                config('session.lifetime'),
                $app,
            );
        });
    }

    /**
     * Grenzen gegen Ausprobieren von Passwoertern und gegen das Anlegen von
     * Konten am Fliessband. Beide greifen an der IP, nicht am Konto: wer
     * fremde Passwoerter durchprobiert, kennt das Konto ja bereits, und ein
     * kontobezogenes Limit waere ein Weg, fremde Konten auszusperren.
     */
    private function registerRateLimiters(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(3)->by($request->ip()));

        // Der Versand von Verifizierungs- und Reset-Mails ist ein Weg, eine
        // fremde Adresse zuzumuellen - deshalb enger gefasst.
        RateLimiter::for('mail', fn (Request $request) => Limit::perHour(6)->by($request->ip()));

        /*
         * Schreibgrenzen haengen dagegen am Konto, nicht an der IP: hinter
         * einem Firmenanschluss oder einem Mobilfunk-NAT sitzen viele
         * Leute, und die duerfen sich nicht gegenseitig aussperren.
         *
         * Entwuerfe zaehlen nicht mit - gezaehlt wird beim
         * Veroeffentlichen. Wer zehnmal ansetzt und einmal abschickt,
         * hat einmal geschrieben.
         */
        RateLimiter::for('beitrag', fn (Request $request) => Limit::perDay(
            (int) config('klatxt.writing.posts_per_day')
        )->by((string) $request->user()?->id));

        RateLimiter::for('kommentar', fn (Request $request) => Limit::perHour(
            (int) config('klatxt.writing.comments_per_hour')
        )->by((string) $request->user()?->id));

        // Bewerten ist ein Klick, kein Satz - entsprechend hoeher gesetzt,
        // aber nicht offen: 120 in der Stunde reichen fuer jedes echte
        // Lesepensum und stoppen ein Skript.
        RateLimiter::for('stimme', fn (Request $request) => Limit::perHour(120)
            ->by((string) $request->user()?->id));

        /*
         * Suchen ist billig fuer den Anfragenden und teuer fuer die
         * Datenbank - der einzige Weg auf dieser Seite, mit einem GET einen
         * Volltextlauf ueber alle Beitraege und Kommentare auszuloesen.
         *
         * Zwei Grenzen gleichzeitig, wie in A9 verlangt: eine am Konto, eine
         * an der IP. Ein Konto liesse sich sonst umgehen, indem man sich
         * abmeldet; eine reine IP-Grenze wuerde hinter einem
         * Mobilfunk-NAT alle gemeinsam ausbremsen. Gaeste laufen
         * ausschliesslich ueber die IP-Grenze.
         */
        /*
         * Melden geht ohne Konto - die Grenze haengt deshalb an der IP und
         * nicht am Konto. Sie schuetzt zwei Dinge gleichzeitig: die
         * Warteschlange der Moderation vor einer Flut, und die gemeldeten
         * Konten davor, per Massenmeldung unter Druck gesetzt zu werden.
         */
        RateLimiter::for('meldung', fn (Request $request) => Limit::perHour(
            (int) config('klatxt.reporting.per_hour')
        )->by((string) $request->ip()));

        /*
         * Die API-Grenzen (A9: pro Nutzer UND pro IP).
         *
         * Zwei Werte je Endpunktklasse, nicht einer: eine reine Kontogrenze
         * liesse sich durch Abmelden umgehen, eine reine IP-Grenze bremst
         * hinter einem Mobilfunk-NAT alle gemeinsam aus. Gaeste laufen
         * ausschliesslich ueber die IP-Grenze - dieselbe Bauart wie bei
         * "suche".
         *
         * Die schreibenden Endpunkte haengen weiter an den bestehenden
         * Limitern (beitrag, kommentar, stimme, meldung): dieselbe Handlung
         * darf ueber die App nicht oefter gehen als ueber das Formular.
         * Diese hier gelten zusaetzlich fuer das, was es im Web so nicht
         * gibt.
         */
        RateLimiter::for('api-lesen', fn (Request $request) => array_filter([
            Limit::perMinute(120)->by('ip:'.$request->ip()),
            $request->user() !== null
                ? Limit::perMinute(240)->by('konto:'.$request->user()->id)
                : null,
        ]));

        /*
         * Der Datenexport ist die teuerste Antwort der API: er liest
         * Beitraege, Kommentare, Stimmen und Einwilligungen eines Kontos
         * am Stueck. Sechs pro Stunde wie im Web - dieselbe Zahl, damit
         * niemand ueber die App oefter exportiert als ueber die Seite.
         */
        RateLimiter::for('api-export', fn (Request $request) => [
            // Beide Grenzen gelten immer: der Endpunkt liegt hinter
            // "auth:sanctum", ein Konto ist also da.
            Limit::perHour(6)->by('konto:'.$request->user()->id),
            Limit::perHour(12)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('suche', fn (Request $request) => array_filter([
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            $request->user() !== null
                ? Limit::perMinute(60)->by('konto:'.$request->user()->id)
                : null,
        ]));
    }

    /**
     * Laenge schlaegt Zeichenklassen. Das NIST rueckt seit SP 800-63B von
     * erzwungenen Sonderzeichen ab, weil sie zu "Passwort1!" fuehren; die
     * Pruefung gegen bekannt geleakte Passwoerter bringt mehr.
     *
     * uncompromised() fragt die Have-I-Been-Pwned-API per k-Anonymity ab -
     * es wandern nur die ersten fuenf Zeichen des SHA-1 nach draussen, nie
     * das Passwort. Das ist trotzdem ein externer Request und gehoert
     * deshalb ins Verzeichnis der Verarbeitungstaetigkeiten. Bis das
     * geklaert ist, bleibt die Pruefung aus.
     */
    private function registerPasswordRules(): void
    {
        Password::defaults(fn () => Password::min(10));
    }
}
