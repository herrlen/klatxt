<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt aus der Konfiguration.
 *
 * Nicht als statische Datei in public/: eine handgeschriebene robots.txt
 * driftet vom Routing weg, sobald jemand eine Route umbenennt, und niemand
 * merkt es. Die Quelle steht in config/seo.php und ist damit im Diff sichtbar.
 *
 * Der eigentliche Punkt dieser Datei ist die Trennung zwischen Trainings- und
 * Antwort-Crawlern. Wer pauschal "die KI-Bots" sperrt, entfernt sich aus den
 * Antworten von ChatGPT, Claude und Perplexity - und verhindert das Training
 * trotzdem nicht, weil dafuer andere User-Agents zustaendig sind. Das ist der
 * haeufigste Konfigurationsfehler auf diesem Feld, meist durch eine aus 2023
 * kopierte Datei.
 */
class RobotsController extends Controller
{
    public function __invoke(): Response
    {
        $zeilen = [
            '# klatxt - erzeugt aus config/seo.php, nicht von Hand pflegen.',
            '',
            'User-agent: *',
        ];

        foreach ((array) config('seo.robots.disallow', []) as $pfad) {
            $zeilen[] = 'Disallow: '.$pfad;
        }

        $zeilen[] = 'Allow: /';
        $zeilen[] = '';

        $zeilen = array_merge($zeilen, $this->answerAgents(), $this->trainingAgents());

        $zeilen[] = 'Sitemap: '.url('/sitemap.xml');
        $zeilen[] = '';

        return response(implode("\n", $zeilen), 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * Such- und Antwortbots stehen als Kommentar in der Datei, nicht als
     * Direktive: eine leere Disallow-Zeile je Agent waere technisch dasselbe
     * wie die Regel fuer alle, aber sie wuerde suggerieren, hier sei etwas
     * Besonderes geregelt. Der Kommentar haelt fest, dass diese Agents bewusst
     * nicht gesperrt sind - fuer den naechsten Menschen, der die Datei liest.
     *
     * @return list<string>
     */
    private function answerAgents(): array
    {
        $agents = (array) config('seo.robots.answer_agents', []);

        if ($agents === []) {
            return [];
        }

        return [
            '# Such- und Antwortbots sind bewusst zugelassen. Eine Sperre hier',
            '# entfernt klatxt aus den Antworten, ohne ein Training zu verhindern:',
            '# '.implode(', ', $agents),
            '',
        ];
    }

    /**
     * Trainings-Crawler.
     *
     * Die Inhalte gehoeren den Nutzerinnen und Nutzern, nicht klatxt. Solange
     * die Nutzungsbedingungen die Frage nicht beantworten, gilt der Vorbehalt -
     * er laesst sich spaeter oeffnen, umgekehrt ginge es nicht.
     *
     * @return list<string>
     */
    private function trainingAgents(): array
    {
        $agents = (array) config('seo.robots.training_agents', []);

        if ($agents === [] || config('seo.robots.allow_training') === true) {
            return [];
        }

        $zeilen = [
            '# Nutzungsvorbehalt nach § 44b Abs. 3 UrhG: Die Inhalte dieser Seite',
            '# stammen von den Nutzerinnen und Nutzern. Eine Verwendung zum',
            '# Training generativer Modelle ist nicht gestattet. Such- und',
            '# Antwortbots sind davon nicht betroffen (siehe oben).',
            '',
        ];

        foreach ($agents as $agent) {
            $zeilen[] = 'User-agent: '.$agent;
            $zeilen[] = 'Disallow: /';
            $zeilen[] = '';
        }

        return $zeilen;
    }
}
