<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Post;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Auskunft nach Art. 15 und Datenuebertragbarkeit nach Art. 20 DSGVO in
 * einem Aufruf.
 *
 * Art. 20 verlangt ein "strukturiertes, gaengiges und maschinenlesbares
 * Format" - JSON erfuellt das. Art. 15 verlangt daneben Angaben zu Zwecken,
 * Empfaengern und Speicherdauer; die stehen deshalb als Klartext mit im
 * Export und nicht nur in der Datenschutzerklaerung. Wer seine Daten
 * herunterlaedt, soll nicht zusaetzlich ein Rechtsdokument lesen muessen,
 * um zu verstehen, was er da vor sich hat.
 *
 * Was hier NICHT drin steht: der IP-Hash aus dem Consent-Log. Er ist
 * Nachweismaterial gegen die betroffene Person selbst und laesst sich ihr
 * ohne den Pepper ohnehin nicht zuordnen - ihn auszuliefern wuerde die
 * Auskunft nicht vollstaendiger, sondern nur den Pepper angreifbarer machen.
 */
class ExportUserData
{
    /**
     * @return array<string, mixed>
     */
    public function __invoke(User $user): array
    {
        return [
            'hinweis' => $this->explanation(),
            'erstellt_am' => now()->toAtomString(),

            'konto' => [
                'pseudonym' => $user->pseudonym,
                'email' => $user->email,
                'email_bestaetigt_am' => $user->email_verified_at?->toAtomString(),
                'registriert_am' => $user->created_at?->toAtomString(),
            ],

            /*
             * Die eigenen Abos - wem dieses Konto folgt.
             *
             * Bewusst nur diese Richtung. Wer diesem Konto folgt, ist eine
             * Angabe ueber die anderen Konten und gehoert nicht in einen
             * Export, den diese Person anfordert (Art. 15 Abs. 4 DSGVO:
             * die Rechte anderer bleiben unberuehrt).
             */
            'ich_folge' => DB::table('follows')
                ->join('users', 'follows.followed_id', '=', 'users.id')
                ->where('follows.follower_id', $user->id)
                ->orderBy('follows.created_at')
                ->pluck('users.pseudonym')
                ->all(),

            /*
             * Die eigenen Blockaden - wen dieses Konto blockiert hat.
             *
             * Bewusst nur diese Richtung, aus demselben Grund wie beim
             * Folgen: wer dieses Konto blockiert hat, ist eine Angabe ueber
             * die anderen Konten (Art. 15 Abs. 4 DSGVO). Sie hier zu nennen
             * wuerde ausserdem das stille Blockieren aufheben - jede Person
             * koennte per Export herausfinden, wer sie blockiert hat.
             */
            'ich_blockiere' => DB::table('blocks')
                ->join('users', 'blocks.blocked_id', '=', 'users.id')
                ->where('blocks.blocker_id', $user->id)
                ->orderBy('blocks.created_at')
                ->pluck('users.pseudonym')
                ->all(),

            /*
             * Die abonnierten Themen samt Zeitpunkt. Der Zeitstempel ist
             * der Einwilligungsnachweis nach Art. 7 Abs. 1 DSGVO und
             * gehoert damit in die Auskunft nach Art. 15 - eine Auskunft,
             * die verschweigt, seit wann jemand eine Mail bekommt, ist
             * unvollstaendig.
             */
            'abonnierte_themen' => DB::table('topic_subscriptions')
                ->join('topics', 'topic_subscriptions.topic_id', '=', 'topics.id')
                ->where('topic_subscriptions.user_id', $user->id)
                ->orderBy('topics.name')
                ->get(['topics.name', 'topic_subscriptions.created_at'])
                ->map(fn ($zeile): array => [
                    'thema' => $zeile->name,
                    'abonniert_am' => Carbon::parse($zeile->created_at)->toAtomString(),
                ])->all(),

            'einwilligungen' => $user->consents()
                ->orderBy('accepted_at')
                ->get()
                ->map(fn ($consent): array => [
                    'dokument' => $consent->document_type,
                    'fassung' => $consent->document_version,
                    'akzeptiert_am' => $consent->accepted_at->toAtomString(),
                ])->all(),

            'beitraege' => $user->posts()
                ->with('topic:id,name')
                ->orderBy('created_at')
                ->get()
                ->map(fn ($post): array => [
                    'titel' => $post->title,
                    'text' => $post->body,
                    'thema' => $post->topic?->name,
                    'status' => $post->isDraft() ? 'entwurf' : 'veroeffentlicht',
                    // Die eigene Angabe zur Entstehung gehoert zur Auskunft:
                    // sie stammt von der betroffenen Person und haengt an
                    // ihrem Beitrag. null heisst, dass nichts gesagt wurde.
                    'entstehung' => $post->digital_source_type,
                    'veroeffentlicht_am' => $post->published_at?->toAtomString(),
                    'erstellt_am' => $post->created_at?->toAtomString(),
                    'zustimmung' => $post->agree_count,
                    'widerspruch' => $post->dissent_count,
                ])->all(),

            'kommentare' => $user->comments()
                ->with('post:id,title')
                ->orderBy('created_at')
                ->get()
                ->map(fn ($comment): array => [
                    'text' => $comment->body,
                    'zu_beitrag' => $comment->post?->title,
                    'position' => $comment->position,
                    'erstellt_am' => $comment->created_at?->toAtomString(),
                    'zustimmung' => $comment->agree_count,
                    'widerspruch' => $comment->dissent_count,
                ])->all(),

            'stimmen' => $user->votes()
                ->with('votable')
                ->orderBy('created_at')
                ->get()
                ->map(fn ($vote): array => [
                    /*
                     * Gegen die Konstante vergleichen, nicht gegen ein
                     * Literal: die gespeicherten Werte hiessen bis zum
                     * 1. August 2026 agree und dissent und heissen seither
                     * like und dislike. Ein Vergleich gegen 'agree' hat die
                     * Umbenennung ueberlebt und jede Zustimmung als
                     * Widerspruch ausgewiesen - eine falsche Auskunft nach
                     * Art. 15 DSGVO ueber die Meinungsaeusserung der
                     * betroffenen Person.
                     */
                    'richtung' => $vote->value === Vote::LIKE ? 'zustimmung' : 'widerspruch',
                    'auf' => $vote->votable_type === Post::class ? 'beitrag' : 'kommentar',
                    'titel' => $vote->votable?->title ?? $vote->votable?->post?->title,
                    'abgegeben_am' => $vote->created_at?->toAtomString(),
                ])->all(),
        ];
    }

    /**
     * @return array<string, string|list<string>>
     */
    private function explanation(): array
    {
        return [
            'was_ist_das' => 'Alle personenbezogenen Daten, die klatxt zu diesem Konto gespeichert hat. Auskunft nach Art. 15 DSGVO, Datenuebertragbarkeit nach Art. 20 DSGVO.',
            'zwecke' => [
                'Konto: Anmeldung und Zuordnung eigener Inhalte.',
                'Einwilligungen: Nachweis nach Art. 7 Abs. 1 DSGVO, welche Fassung der Texte akzeptiert wurde.',
                'Beitraege, Kommentare, Stimmen: Betrieb der Plattform.',
            ],
            'empfaenger' => 'Keine Weitergabe an Dritte. Gehostet bei der Mittwald CM Service GmbH & Co. KG als Auftragsverarbeiter nach Art. 28 DSGVO.',
            'speicherdauer' => 'Bis zur Loeschung des Kontos. Danach bleiben Beitraege und Kommentare ohne Personenbezug bestehen, Stimmen werden geloescht.',
            'nicht_enthalten' => 'Der gehashte IP-Wert aus dem Einwilligungsnachweis. Er ist ohne den geheimen Pepper keiner Person zuzuordnen und wird nach sieben Tagen geleert.',
            'rechte' => 'Berichtigung (Art. 16), Loeschung (Art. 17), Einschraenkung (Art. 18), Widerspruch (Art. 21) und Beschwerde bei einer Aufsichtsbehoerde (Art. 77).',
        ];
    }
}
