@php
    use App\Support\Schema;

    /*
     * Profile werden nicht pauschal auf noindex gesetzt - die Autorenangabe im
     * Beitrags-Markup zeigt hierher, und ein Ziel, das selbst nicht indexiert
     * ist, entwertet die Verknüpfung.
     *
     * Aber auch nicht pauschal indexiert: ein frisch angelegtes Konto ohne
     * Beitrag ist eine leere Seite. Erst ab der Schwelle aus config/seo.php
     * geht das Profil in den Index. So entsteht kein Karteileichen-Index, und
     * die Autorenverknüpfung bleibt trotzdem intakt.
     */
    $beitraege = $statistik['posts'] + $statistik['comments'];
    $indexierbar = $beitraege >= (int) config('seo.index.min_contributions_for_profile', 3);
@endphp

<x-layouts.app
    :title="$user->pseudonym"
    :description="$user->pseudonym.' auf klatxt: '.$statistik['posts'].' veröffentlichte Thesen und '.$statistik['comments'].' Antworten. Kein Profilbild, kein Punktestand - nur Positionen.'"
    :canonical="route('profiles.show', $user)"
    :indexable="$indexierbar"
    og-type="profile"
    :schema="[Schema::profilePage($user)]"
>
    <x-profile-head :user="$user" :statistik="$statistik"/>

    {{-- Ein Reiter je Zahl im Kopf. Wer eine Zahl liest, soll sehen können,
         woraus sie besteht - eine Kennzahl ohne Liste dahinter ist eine
         Behauptung.

         Beschriftet wie die Zahlen darüber, also in der Einzahl. Die
         Schlüssel bleiben in der Mehrzahl: sie stehen in der Adresse
         (?reiter=), und eine Adresse zu ändern, um ein Wort zu kürzen,
         bricht jeden Verweis darauf. --}}
    <x-tabs :aktiv="$reiter" :reiter="[
        'beitraege' => 'beitrag',
        'kommentare' => 'kommentar',
        'antworten' => 'antwort',
        'bewertungen' => 'bewertung',
    ]"/>

    @if ($reiter === 'beitraege')
        @forelse ($posts as $post)
            <x-post-item :post="$post"/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine veröffentlichten beiträge.
            </p>
        @endforelse

        {{ $posts->links() }}

    @elseif ($reiter === 'antworten')
        {{-- Was auf den Thesen dieses Kontos gelandet ist. Die Antwort
             gehört der Person, die sie geschrieben hat - deshalb steht ihr
             Pseudonym dabei und nicht nur der Text. --}}
        @forelse ($antworten as $antwort)
            <x-comment-item :comment="$antwort" mit-autor anker/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine antworten auf die beiträge dieses kontos.
            </p>
        @endforelse

        {{ $antworten->links() }}

    @elseif ($reiter === 'bewertungen')
        {{-- Beiträge und Kommentare, die Stimmen bekommen haben - das
             Strittigste zuerst, wie im Feed. Nicht nach der Menge der
             Stimmen sortiert: das wäre eine persönliche Bestenliste (A3). --}}
        @forelse ($bewertet as $zeile)
            <x-rated-item :zeile="$zeile"/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch nichts bewertet.
            </p>
        @endforelse

        {{ $bewertet->links() }}

    @else
        @forelse ($comments as $comment)
            <x-comment-item :comment="$comment"/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine kommentare.
            </p>
        @endforelse

        {{ $comments->links() }}
    @endif
</x-layouts.app>
