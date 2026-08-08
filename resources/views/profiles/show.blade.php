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
    {{-- Die Zahlen im Kopf sind zugleich die Reiter: wer eine Zahl liest,
         kommt mit demselben Klick zu der Liste, aus der sie besteht. Eine
         zweite Zeile mit denselben Wörtern stand bis zum 5. August 2026
         darunter. --}}
    <x-status/>

    <x-profile-head :user="$user" :statistik="$statistik" :aktiv="$reiter"/>

    {{-- Folgen und Entfolgen (A3, seit dem 8. August 2026).

         Nur für angemeldete Konten und nur an fremden Profilen - das eigene
         leitet ohnehin auf "mein konto" um.

         Was hier bewusst nicht steht: eine Zahl. Weder wie vielen dieses
         Konto folgt noch wie viele ihm folgen. Eine sichtbare Followerzahl
         ist ein Punktestand, und Punktestände schließt A3 aus. Der Knopf
         sagt nur, was für dich gilt. --}}
    @auth
        <form method="POST"
              action="{{ route($folgeIch ? 'follows.destroy' : 'follows.store', $user) }}"
              class="actions">
            @csrf
            @if ($folgeIch)
                @method('DELETE')
            @endif

            <x-act-button type="submit">
                {{ $folgeIch ? __('klatxt.follow.unfollow') : __('klatxt.follow.follow') }}
            </x-act-button>

            @if ($folgeIch)
                <span class="meta">{{ __('klatxt.follow.following') }}</span>
            @endif
        </form>
    @endauth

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
