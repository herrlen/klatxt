{{--
    Die Startseite.

    Canonical zeigt auf die parameterlose Adresse: eine andere Sortierung ist
    dieselbe Liste in anderer Reihenfolge, keine eigene Seite. Ohne das
    entstünden aus einer Liste so viele Dokumente, wie es Sortierungen gibt.
--}}
@php
    use App\Support\Contest;
@endphp

<x-layouts.app listing
    description="klatxt ist eine Meinungsplattform. Nutzerinnen und Nutzer veröffentlichen eine These, andere antworten in Threads und bewerten mit Zustimmung oder Widerspruch. Was strittig ist, steht oben."
    :canonical="url('/')"
>
    <x-sortbar :aktiv="$sort" :themen="$themen"/>

    @forelse ($posts as $post)
        <article class="feed-item">
            <p class="meta" style="margin-bottom: var(--space-xs)">
                @if ($post->topic)
                    <span>{{ $post->topic->name }}</span> &middot;
                @endif
                @if ($post->user)
                    <a href="{{ route('profiles.show', $post->user) }}"
                       class="plain pseudonym">{{ $post->author_name }}</a>
                @else
                    <span class="pseudonym">{{ $post->author_name }}</span>
                @endif
                &middot;
                <span>{{ $post->created_at->diffForHumans() }}</span> &middot;
                <span>{{ $post->comment_count }} kommentare</span>
                &middot;
                {{-- Das Bewertungsfenster steht auch in der Liste: läuft es
                     noch, ist die Restzeit grün und zählt mit; ist es
                     durch, trägt der Satz die Farbe der Seite, die vorn
                     liegt. Ohne die Angabe sieht ein abgeschlossener
                     Beitrag in der Liste aus wie ein offener. --}}
                <x-voting-window :closes-at="$post->votesCloseAt()"
                                 :closed="$post->votingClosed()"
                                 :seite="Contest::namedSide($post->agree_count, $post->dissent_count)"/>
            </p>

            <h2 class="title-feed" style="margin-bottom: var(--space-sm)">
                <a href="{{ route('posts.show', $post) }}" class="plain">{{ $post->title }}</a>
            </h2>

            {{--
                Drei Zeilen zum Anlesen, dann der Weg hinein.

                200 Zeichen sind in der 720er-Spalte gut zweieinhalb Zeilen -
                die dritte bleibt kurz genug, dass "mehr" dahinter passt und
                nicht allein in eine vierte rutscht. Auf schmalen Geräten
                werden es mehr Zeilen; das ist bei einem Anriss richtig so,
                die Zahl beschreibt die Menge Text, nicht die Höhe.

                An Wortgrenzen geschnitten: ein halbes Wort vor dem "..."
                liest sich wie ein Fehler.
            --}}
            <p class="feed-item__excerpt">{{ Str::limit($post->body, 200, preserveWords: true) }}
                <x-more-link :href="route('posts.show', $post)" :titel="$post->title"/>
            </p>

            {{-- Bewertet wird im Beitrag, nicht in der Liste: ein Urteil
                 über einen Titel ist kein Urteil über eine Position. Der
                 Endstand steht trotzdem hier - er sagt, ob die Zahlen
                 darunter noch wandern oder feststehen. --}}
            <x-contest-bar :agree="$post->agree_count"
                           :dissent="$post->dissent_count"
                           :closed="$post->votingClosed()"/>
        </article>
    @empty
        <p class="empty-note">noch keine beiträge.</p>
    @endforelse

    {{ $posts->links() }}
</x-layouts.app>
