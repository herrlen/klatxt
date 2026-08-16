<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vote;
use App\Services\CommentService;
use App\Services\PostService;
use App\Services\VoteService;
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
        $votes = app(VoteService::class);

        $leute = collect([
            'hallenbad', 'seitenblick', 'nordwand', 'tagwerk',
            'querschnitt', 'ostwind', 'kohlenpott', 'breitband',
        ])->map(fn (string $name) => $this->konto($name));

        $themen = [
            [
                'titel' => 'Homeoffice macht Teams nicht produktiver, sondern nur bequemer',
                'text' => "Seit vier Jahren arbeite ich in verteilten Teams, und die Zahlen sagen etwas anderes als die Stimmung. Die Ticketdurchlaufzeit ist gestiegen, nicht gefallen. Was gesunken ist: die Zahl der spontanen Korrekturen. Früher hat jemand über die Schulter geschaut und gesagt, dass der Ansatz nicht trägt. Heute merkt das im Zweifel erst das Review, drei Tage später.\n\nIch bestreite nicht, dass Homeoffice für Einzelne besser ist. Ich bestreite, dass es für die Zusammenarbeit besser ist. Das sind zwei verschiedene Fragen, und sie werden dauernd vermischt.",
                'stimmen' => [12, 19],
                'antworten' => [
                    ['seitenblick', "Deine Ticketdurchlaufzeit ist gestiegen, weil ihr in vier Jahren gewachsen seid. Das ist kein Homeoffice-Effekt, das ist Brooks' Law. Du misst die falsche Variable.", [21, 4], []],
                    ['nordwand', 'Der Punkt mit den spontanen Korrekturen trifft aber etwas. Bei uns ist genau das weggefallen, und niemand hat es ersetzt. Wir haben nur mehr Meetings drangehängt.', [14, 3], [
                        ['tagwerk', 'Mehr Meetings sind der Beweis, dass es nicht am Ort liegt, sondern an fehlenden Absprachen. Das Problem war vorher auch da, nur unsichtbar.', [9, 6], []],
                        ['hallenbad', 'Unsichtbar und gelöst ist mir lieber als sichtbar und ungelöst.', [7, 11], []],
                    ]],
                    ['querschnitt', 'Was in dieser Debatte immer fehlt: für wen. Für Eltern, für Menschen mit Behinderung, für alle die zwei Stunden pendeln, ist das keine Bequemlichkeitsfrage. Die Formulierung im Titel finde ich deshalb schwierig.', [26, 2], []],
                ],
            ],
            [
                'titel' => 'Verbrennerverbot ab 2035 ist industriepolitisch richtig',
                'text' => "Die Debatte wird geführt, als ginge es um Autos. Es geht um Fertigungsstraßen und darum, wer sie in zehn Jahren betreibt. Wer jetzt kein festes Datum setzt, bekommt keine Investitionen, weil niemand in eine Technologie investiert, deren Ende offen verhandelt wird.\n\nDas Datum ist nicht ökologisch begründet, sondern planerisch. Genau deshalb sollte man es nicht aufweichen.",
                'stimmen' => [31, 28],
                'antworten' => [
                    ['ostwind', 'Planungssicherheit schneidet in beide Richtungen. Ein Datum, das zweimal verschoben wurde, ist schlechter als gar keins, weil dann niemand mehr irgendeinem Datum glaubt.', [22, 5], []],
                    ['kohlenpott', 'Der Punkt mit den Fertigungsstraßen stimmt, führt aber zum Gegenteil deiner Schlussfolgerung. Die Straßen stehen längst, nur eben in China. Das Datum entscheidet nicht mehr, wer investiert, sondern nur noch, wer kauft.', [18, 9], [
                        ['breitband', 'Das ist Fatalismus mit Zahlen. Batteriezellfertigung in Europa wächst, langsamer als geplant, aber sie wächst. Ohne das Datum wäre auch das nicht passiert.', [11, 7], []],
                    ]],
                ],
            ],
            [
                'titel' => 'Wir sollten aufhören, Lesen als reine Freizeitbeschäftigung zu behandeln',
                'text' => "In jeder Debatte über sinkende Lesekompetenz landet die Verantwortung am Ende bei Eltern und Schulen. Selten bei der Frage, wann erwachsene Menschen eigentlich lesen sollen. Wer neun Stunden arbeitet und danach Sorgearbeit leistet, liest nicht, weil ihm die Disziplin fehlt, sondern weil keine Zeit übrig ist.\n\nLesen ist eine Frage der Zeitverteilung, nicht der Tugend. Solange wir es als Charakterfrage verhandeln, ändert sich nichts.",
                'stimmen' => [24, 3],
                'antworten' => [
                    ['hallenbad', 'Einverstanden bis auf den letzten Satz. Zeit ist knapp, aber sie wird auch verteilt. Die durchschnittliche Bildschirmzeit liegt bei über drei Stunden täglich. Das ist keine Tugendfrage, aber auch keine reine Zeitfrage.', [16, 12], []],
                ],
            ],
            [
                'titel' => 'Städte sollten Anwohnerparken drastisch verteuern',
                'text' => "Ein Quadratmeter Wohnfläche kostet in München mehr als zwanzig Euro Miete im Monat. Ein Quadratmeter öffentlicher Straßenraum für ein privates Auto kostet über den Anwohnerparkausweis rechnerisch wenige Cent. Diese Differenz ist keine Marktverzerrung am Rande, sie ist die größte Subvention im städtischen Raum, und sie fließt überwiegend an Haushalte mit überdurchschnittlichem Einkommen.\n\nWer Flächen gerecht verteilen will, muss hier anfangen.",
                'stimmen' => [17, 16],
                'antworten' => [
                    ['tagwerk', 'Die Rechnung stimmt, die Schlussfolgerung greift zu kurz. Verteuern ohne Alternative trifft Schichtarbeiter, nicht den Zweitwagen. Erst Takt, dann Preis.', [20, 4], []],
                    ['nordwand', '"Erst Takt, dann Preis" ist seit dreißig Jahren das Argument, mit dem nichts passiert. Beides gleichzeitig oder gar nicht.', [15, 8], []],
                ],
            ],
        ];

        // Jedes Demo-Thema haengt an einem kuratierten Thema, in derselben
        // Reihenfolge wie $themen. Ein Eintrag je Thema, ohne Rueckfall:
        // kommt ein fuenftes Demo-Thema dazu, ohne dass hier eines
        // dazukommt, meldet das die Analyse - ein stiller Rueckfall auf ein
        // beliebiges Thema haette es verdeckt.
        $zuordnung = ['Politik', 'Klima', 'Bildung', 'Wirtschaft'];

        foreach ($themen as $i => $thema) {
            $autor = $leute->random();
            $topic = Topic::where('name', $zuordnung[$i])->first();

            $post = Post::create([
                'user_id' => $autor->id,
                'topic_id' => $topic?->id,
                'title' => $thema['titel'],

                // Der Slug entsteht sonst erst in PostService::publish. Hier
                // wird direkt geschrieben, also muss er hier mitkommen -
                // ohne ihn haette der Demo-Beitrag keine Adresse.
                'slug' => app(PostService::class)->uniqueSlug($thema['titel']),

                'body' => $thema['text'],
                'published_at' => now()->subDays(random_int(1, 14)),
                'last_activity_at' => now()->subHours(random_int(1, 72)),
                'created_at' => now()->subDays(random_int(1, 14)),
            ]);

            $this->stimmenVerteilen($votes, $post, $thema['stimmen']);
            $this->antwortenAnlegen($comments, $votes, $leute, $post, $thema['antworten'], null);
        }

        // Ein Entwurf, damit der Reiter im eigenen Konto etwas zeigt.
        Post::create([
            'user_id' => $leute->first()->id,
            'topic_id' => null,
            'title' => 'Warum Plattformbewertungen keine Qualitaet messen',
            'body' => 'Eine Bewertung misst, wer sich die Muehe macht zu bewerten. '
                .'Das ist eine Aussage ueber die Bewertenden, nicht ueber das Bewertete.',
            'published_at' => null,
        ]);
    }

    /**
     * @param  Collection<int, User>  $leute
     * @param  array<int, array{0: string, 1: string, 2: array{0: int, 1: int}, 3: array<int, mixed>}>  $antworten
     */
    private function antwortenAnlegen(
        CommentService $comments,
        VoteService $votes,
        Collection $leute,
        Post $post,
        array $antworten,
        ?Comment $parent,
    ): void {
        foreach ($antworten as [$name, $text, $stimmen, $kinder]) {
            $autor = $leute->firstWhere('pseudonym', $name) ?? $leute->random();

            $comment = $comments->create($post, $autor, $text, $parent);
            $this->stimmenVerteilen($votes, $comment, $stimmen);

            if ($kinder !== []) {
                $this->antwortenAnlegen($comments, $votes, $leute, $post, $kinder, $comment);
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
    private function stimmenVerteilen(VoteService $votes, Post|Comment $votable, array $stimmen): void
    {
        [$zustimmung, $widerspruch] = $stimmen;
        $benoetigt = $zustimmung + $widerspruch;

        $stimmberechtigte = User::query()->orderBy('id')->take($benoetigt)->get();

        // Reicht der Bestand nicht, weitere Demo-Konten anlegen.
        $lfd = User::query()->count();
        while ($stimmberechtigte->count() < $benoetigt) {
            $lfd++;
            $stimmberechtigte->push($this->konto("stimme{$lfd}"));
        }

        foreach ($stimmberechtigte as $i => $person) {
            $votes->cast(
                $person,
                $votable,
                $i < $zustimmung ? Vote::LIKE : Vote::DISLIKE
            );
        }
    }

    /**
     * Legt ein Demo-Konto ohne Faker an - der Seeder soll auch auf einem
     * Server mit "composer install --no-dev" laufen.
     */
    private function konto(string $pseudonym): User
    {
        $email = $pseudonym.'@example.test';

        return User::firstOrCreate(
            ['email' => $email],
            [
                'pseudonym' => $pseudonym,
                // Zufaellig und nirgends notiert: an diesen Konten soll sich
                // niemand anmelden koennen.
                'password' => Hash::make(bin2hex(random_bytes(16))),
                // Als bestaetigt markiert, damit Demo-Inhalte nicht an der
                // Verifizierungsschranke haengen, sobald das Schreiben
                // dahinter liegt.
                'email_verified_at' => now(),
            ]
        );
    }
}
