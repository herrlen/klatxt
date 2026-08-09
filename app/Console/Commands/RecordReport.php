<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Traegt eine per Mail eingegangene Meldung in das Verfahren ein.
 *
 * Seit dem 8. August 2026 gibt es kein Meldeformular mehr - Meldungen nach
 * Art. 16 DSA kommen an die Kontaktadresse. Ohne diesen Weg hier waere die
 * Moderationswarteschlange von aussen nicht mehr erreichbar: die Mail
 * laege im Postfach, das Protokoll wuesste nichts davon, und die
 * begruendete Entscheidung nach Art. 17 haette nichts, woran sie haengt.
 *
 * Was das Kommando NICHT ist: eine Abkuerzung. Es erzwingt dieselben
 * Angaben, die das Formular erzwungen hat - Kategorie, Begruendung ueber
 * der Mindestlaenge, eine Fundstelle, die es wirklich gibt. Eine Meldung,
 * die per Mail schlampiger sein darf als eine ueber ein Formular, waere
 * zwei Verfahren und nicht eines.
 *
 * Auf dem Mittwald-Hosting laufen Cronjobs ohne Argumente; dieses Kommando
 * gehoert in keinen Cronjob, sondern wird ueber SSH aufgerufen.
 */
class RecordReport extends Command
{
    protected $signature = 'klatxt:meldung
        {--url= : Adresse des gemeldeten Beitrags, bei einer Antwort mit #k<id>}
        {--kategorie= : Eine der Kategorien aus Art. 16 Abs. 2}
        {--grund= : Die Begruendung der meldenden Person, im Wortlaut}
        {--mail= : Rueckmeldeadresse, falls die Mail eine nennt}
        {--erfasser= : Pseudonym des Kontos, das die Mail uebertraegt}';

    protected $description = 'Traegt eine per Mail eingegangene Meldung nach Art. 16 DSA ein';

    public function handle(ReportService $meldungen): int
    {
        $inhalt = $this->inhaltAus((string) ($this->option('url') ?? ''));

        if ($inhalt === null) {
            return self::FAILURE;
        }

        $kategorie = $this->kategorie();
        $grund = $this->grund();

        if ($kategorie === null || $grund === null) {
            return self::FAILURE;
        }

        $mail = $this->mail();

        if ($mail === false) {
            return self::FAILURE;
        }

        $erfasser = $this->erfasser();

        if ($erfasser === false) {
            return self::FAILURE;
        }

        $report = $meldungen->submit(
            $inhalt,
            $kategorie,
            $grund,
            // Auch wenn die Adresse zu einem Konto gehoert: eine Mail ist
            // nicht angemeldet. Die Zuordnung zu einem Konto wuerde
            // behaupten, die Person haette sich ausgewiesen.
            null,
            $mail,
            'email',
            $erfasser,
        );

        $this->newLine();
        $this->line('vorgang '.$report->reference);
        $this->line(route('moderation.show', $report));
        $this->newLine();

        if ($mail === null) {
            // Kein stiller Abbruch, aber auch kein Fehler: eine Meldung
            // ohne Adresse ist gueltig, sie bekommt nur keine Antwort.
            $this->comment('Ohne Adresse - es geht keine Eingangsbestaetigung raus und spaeter keine Entscheidung.');
        }

        return self::SUCCESS;
    }

    /**
     * Loest die gemeldete Adresse auf.
     *
     * Erwartet wird, was in der Mail steht: die Adresse aus der
     * Adresszeile. Ein Fragment #k<id> zeigt auf eine Antwort im Strang,
     * alles davor auf den Beitrag.
     */
    private function inhaltAus(string $url): Post|Comment|null
    {
        if ($url === '') {
            $url = (string) $this->ask('Adresse des gemeldeten Inhalts');
        }

        $fragment = parse_url($url, PHP_URL_FRAGMENT);
        $pfad = trim((string) parse_url($url, PHP_URL_PATH), '/');

        if (is_string($fragment) && preg_match('/^k(\d+)$/', $fragment, $treffer) === 1) {
            $comment = Comment::find((int) $treffer[1]);

            if ($comment === null) {
                $this->error('Keine Antwort mit der Nummer '.$treffer[1].'.');

                return null;
            }

            $this->zeigen('Antwort '.$comment->position, $comment->body);

            return $comment;
        }

        $post = Post::firstWhere('slug', $pfad);

        if ($post === null) {
            $this->error('Kein Beitrag unter "'.$pfad.'".');

            return null;
        }

        $this->zeigen('Beitrag', $post->title);

        return $post;
    }

    private function kategorie(): ?string
    {
        $kategorie = (string) ($this->option('kategorie') ?? '');

        if ($kategorie === '') {
            $kategorie = (string) $this->choice('Kategorie', Report::categories());
        }

        if (! in_array($kategorie, Report::categories(), true)) {
            $this->error('Unbekannte Kategorie. Moeglich: '.implode(', ', Report::categories()));

            return null;
        }

        return $kategorie;
    }

    /**
     * Dieselbe Untergrenze wie im frueheren Formular: Art. 16 Abs. 2 lit. a
     * verlangt eine hinreichend begruendete Erlaeuterung, und die haengt
     * nicht am Uebertragungsweg.
     */
    private function grund(): ?string
    {
        $grund = (string) ($this->option('grund') ?? '');

        if ($grund === '') {
            $grund = (string) $this->ask('Begruendung aus der Mail, im Wortlaut');
        }

        $grenzen = (array) config('klatxt.reporting.reason');

        if (mb_strlen($grund) < (int) $grenzen['min']) {
            $this->error('Die Begruendung ist zu kurz - mindestens '.$grenzen['min'].' Zeichen.');
            $this->comment('Reicht die Mail dafuer nicht aus, frag nach, bevor du sie eintraegst.');

            return null;
        }

        return mb_substr($grund, 0, (int) $grenzen['max']);
    }

    /** Null heisst "keine angegeben", false heisst "unbrauchbar". */
    private function mail(): string|false|null
    {
        $mail = $this->option('mail');

        if ($mail === null || $mail === '') {
            return null;
        }

        if (Validator::make(['mail' => $mail], ['mail' => 'email'])->fails()) {
            $this->error('"'.$mail.'" ist keine Adresse.');

            return false;
        }

        return (string) $mail;
    }

    /** Null heisst "nicht angegeben", false heisst "gibt es nicht". */
    private function erfasser(): User|false|null
    {
        $pseudonym = $this->option('erfasser');

        if ($pseudonym === null || $pseudonym === '') {
            return null;
        }

        $konto = User::firstWhere('pseudonym', $pseudonym);

        if ($konto === null) {
            $this->error('Kein Konto mit dem Pseudonym "'.$pseudonym.'".');

            return false;
        }

        return $konto;
    }

    private function zeigen(string $art, string $text): void
    {
        $this->newLine();
        $this->comment($art.': '.mb_strimwidth($text, 0, 90, '...'));
    }
}
