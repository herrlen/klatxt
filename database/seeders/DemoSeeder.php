<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Rating;
use App\Models\Thread;
use App\Models\User;
use App\Services\CommentService;
use App\Services\RatingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;

/**
 * Demo-Inhalte zur Beurteilung von Typografie, Rails und Widerspruchsbalken.
 *
 * Bewusst nicht im DatabaseSeeder verdrahtet - nur auf Zuruf:
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $comments = app(CommentService::class);
        $ratings = app(RatingService::class);

        $leute = collect([
            'anke reuter', 'jonas veit', 'mira sandhoff', 'tobias klee',
            'nadia bergmann', 'sven ott', 'lea kirchner', 'paul mensing',
        ])->map(fn (string $name) => $this->konto($name));

        $themen = [
            [
                'titel' => 'Homeoffice macht Teams nicht produktiver, sondern nur bequemer',
                'text' => "Seit vier Jahren arbeite ich in verteilten Teams, und die Zahlen sagen etwas anderes als die Stimmung. Die Ticketdurchlaufzeit ist gestiegen, nicht gefallen. Was gesunken ist: die Zahl der spontanen Korrekturen. Früher hat jemand über die Schulter geschaut und gesagt, dass der Ansatz nicht trägt. Heute merkt das im Zweifel erst das Review, drei Tage später.\n\nIch bestreite nicht, dass Homeoffice für Einzelne besser ist. Ich bestreite, dass es für die Zusammenarbeit besser ist. Das sind zwei verschiedene Fragen, und sie werden dauernd vermischt.",
                'stimmen' => [12, 19],
                'antworten' => [
                    ['jonas veit', "Deine Ticketdurchlaufzeit ist gestiegen, weil ihr in vier Jahren gewachsen seid. Das ist kein Homeoffice-Effekt, das ist Brooks' Law. Du misst die falsche Variable.", [21, 4], []],
                    ['mira sandhoff', "Der Punkt mit den spontanen Korrekturen trifft aber etwas. Bei uns ist genau das weggefallen, und niemand hat es ersetzt. Wir haben nur mehr Meetings drangehängt.", [14, 3], [
                        ['tobias klee', "Mehr Meetings sind der Beweis, dass es nicht am Ort liegt, sondern an fehlenden Absprachen. Das Problem war vorher auch da, nur unsichtbar.", [9, 6], []],
                        ['anke reuter', "Unsichtbar und gelöst ist mir lieber als sichtbar und ungelöst.", [7, 11], []],
                    ]],
                    ['nadia bergmann', "Was in dieser Debatte immer fehlt: für wen. Für Eltern, für Menschen mit Behinderung, für alle die zwei Stunden pendeln, ist das keine Bequemlichkeitsfrage. Die Formulierung im Titel finde ich deshalb schwierig.", [26, 2], []],
                ],
            ],
            [
                'titel' => 'Verbrennerverbot ab 2035 ist industriepolitisch richtig',
                'text' => "Die Debatte wird geführt, als ginge es um Autos. Es geht um Fertigungsstraßen und darum, wer sie in zehn Jahren betreibt. Wer jetzt kein festes Datum setzt, bekommt keine Investitionen, weil niemand in eine Technologie investiert, deren Ende offen verhandelt wird.\n\nDas Datum ist nicht ökologisch begründet, sondern planerisch. Genau deshalb sollte man es nicht aufweichen.",
                'stimmen' => [31, 28],
                'antworten' => [
                    ['sven ott', "Planungssicherheit schneidet in beide Richtungen. Ein Datum, das zweimal verschoben wurde, ist schlechter als gar keins, weil dann niemand mehr irgendeinem Datum glaubt.", [22, 5], []],
                    ['lea kirchner', "Der Punkt mit den Fertigungsstraßen stimmt, führt aber zum Gegenteil deiner Schlussfolgerung. Die Straßen stehen längst, nur eben in China. Das Datum entscheidet nicht mehr, wer investiert, sondern nur noch, wer kauft.", [18, 9], [
                        ['paul mensing', "Das ist Fatalismus mit Zahlen. Batteriezellfertigung in Europa wächst, langsamer als geplant, aber sie wächst. Ohne das Datum wäre auch das nicht passiert.", [11, 7], []],
                    ]],
                ],
            ],
            [
                'titel' => 'Wir sollten aufhören, Lesen als reine Freizeitbeschäftigung zu behandeln',
                'text' => "In jeder Debatte über sinkende Lesekompetenz landet die Verantwortung am Ende bei Eltern und Schulen. Selten bei der Frage, wann erwachsene Menschen eigentlich lesen sollen. Wer neun Stunden arbeitet und danach Sorgearbeit leistet, liest nicht, weil ihm die Disziplin fehlt, sondern weil keine Zeit übrig ist.\n\nLesen ist eine Frage der Zeitverteilung, nicht der Tugend. Solange wir es als Charakterfrage verhandeln, ändert sich nichts.",
                'stimmen' => [24, 3],
                'antworten' => [
                    ['anke reuter', "Einverstanden bis auf den letzten Satz. Zeit ist knapp, aber sie wird auch verteilt. Die durchschnittliche Bildschirmzeit liegt bei über drei Stunden täglich. Das ist keine Tugendfrage, aber auch keine reine Zeitfrage.", [16, 12], []],
                ],
            ],
            [
                'titel' => 'Städte sollten Anwohnerparken drastisch verteuern',
                'text' => "Ein Quadratmeter Wohnfläche kostet in München mehr als zwanzig Euro Miete im Monat. Ein Quadratmeter öffentlicher Straßenraum für ein privates Auto kostet über den Anwohnerparkausweis rechnerisch wenige Cent. Diese Differenz ist keine Marktverzerrung am Rande, sie ist die größte Subvention im städtischen Raum, und sie fließt überwiegend an Haushalte mit überdurchschnittlichem Einkommen.\n\nWer Flächen gerecht verteilen will, muss hier anfangen.",
                'stimmen' => [17, 16],
                'antworten' => [
                    ['tobias klee', "Die Rechnung stimmt, die Schlussfolgerung greift zu kurz. Verteuern ohne Alternative trifft Schichtarbeiter, nicht den Zweitwagen. Erst Takt, dann Preis.", [20, 4], []],
                    ['mira sandhoff', "\"Erst Takt, dann Preis\" ist seit dreißig Jahren das Argument, mit dem nichts passiert. Beides gleichzeitig oder gar nicht.", [15, 8], []],
                ],
            ],
        ];

        foreach ($themen as $thema) {
            $autor = $leute->random();

            $thread = Thread::create([
                'user_id' => $autor->id,
                'title' => $thema['titel'],
                'body' => $thema['text'],
                'last_activity_at' => now()->subHours(random_int(1, 72)),
                'created_at' => now()->subDays(random_int(1, 14)),
            ]);

            $this->stimmenVerteilen($ratings, $thread, $thema['stimmen']);
            $this->antwortenAnlegen($comments, $ratings, $leute, $thread, $thema['antworten'], null);
        }
    }

    /**
     * @param  Collection<int, User>  $leute
     * @param  array<int, array{0: string, 1: string, 2: array{0: int, 1: int}, 3: array<int, mixed>}>  $antworten
     */
    private function antwortenAnlegen(
        CommentService $comments,
        RatingService $ratings,
        Collection $leute,
        Thread $thread,
        array $antworten,
        ?Comment $parent,
    ): void {
        foreach ($antworten as [$name, $text, $stimmen, $kinder]) {
            $autor = $leute->firstWhere('name', $name) ?? $leute->random();

            $comment = $comments->create($thread, $autor, $text, $parent);
            $this->stimmenVerteilen($ratings, $comment, $stimmen);

            if ($kinder !== []) {
                $this->antwortenAnlegen($comments, $ratings, $leute, $thread, $kinder, $comment);
            }
        }
    }

    /**
     * Erzeugt so viele echte Stimmzeilen, wie fuer die Zahlen noetig sind.
     * Die Zaehler sollen aus echten Stimmen entstehen, nicht per Hand
     * gesetzt werden - sonst testet die Demo etwas anderes als die App tut.
     *
     * @param  array{0: int, 1: int}  $stimmen
     */
    private function stimmenVerteilen(RatingService $ratings, Model $rateable, array $stimmen): void
    {
        [$zustimmung, $widerspruch] = $stimmen;
        $benoetigt = $zustimmung + $widerspruch;

        $stimmberechtigte = User::query()->orderBy('id')->take($benoetigt)->get();

        // Reicht der Bestand nicht, weitere Demo-Konten anlegen.
        $lfd = User::query()->count();
        while ($stimmberechtigte->count() < $benoetigt) {
            $lfd++;
            $stimmberechtigte->push($this->konto("stimme {$lfd}"));
        }

        foreach ($stimmberechtigte as $i => $person) {
            $ratings->rate(
                $person,
                $rateable,
                $i < $zustimmung ? Rating::AGREE : Rating::DISSENT
            );
        }
    }

    /**
     * Legt ein Demo-Konto ohne Faker an - der Seeder soll auch auf einem
     * Server mit "composer install --no-dev" laufen.
     */
    private function konto(string $name): User
    {
        $email = str_replace(' ', '.', $name).'@example.test';

        return User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                // Zufaellig und nirgends notiert: an diesen Konten soll sich
                // niemand anmelden koennen.
                'password' => Hash::make(bin2hex(random_bytes(16))),
            ]
        );
    }
}
