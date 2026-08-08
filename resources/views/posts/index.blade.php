{{--
    Die Startseite.

    Canonical zeigt auf die parameterlose Adresse: eine andere Sortierung ist
    dieselbe Liste in anderer Reihenfolge, keine eigene Seite. Ohne das
    entstünden aus einer Liste so viele Dokumente, wie es Sortierungen gibt.
--}}
<x-layouts.app
    description="klatxt ist eine Meinungsplattform. Nutzerinnen und Nutzer veröffentlichen eine These, andere antworten in Threads und bewerten mit Zustimmung oder Widerspruch. Was strittig ist, steht oben."
    :canonical="url('/')"
>
    <x-sortbar :aktiv="$sort" :themen="$themen"/>

    {{-- Zurzeit steht nichts zur Bewertung offen. Statt einer leeren Seite
         stehen hier die fertigen Stände - mit einem Satz, der sagt, was man
         gerade sieht. Ohne den Satz sähe das Archiv aus wie der Feed. --}}
    @if ($archiv ?? false)
        <p class="empty-note">{{ __('klatxt.archive.home_fallback') }}</p>
    @endif

    @forelse ($posts as $post)
        <article class="card" style="margin-bottom: var(--space-md)">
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
            </p>

            <h2 class="title-feed" style="margin-bottom: var(--space-sm)">
                <a href="{{ route('posts.show', $post) }}" class="plain">{{ $post->title }}</a>
            </h2>

            {{-- Bewertet wird im Beitrag, nicht in der Liste: ein Urteil
                 über einen Titel ist kein Urteil über eine Position. --}}
            <x-contest-bar :agree="$post->agree_count" :dissent="$post->dissent_count"/>
        </article>
    @empty
        <p class="empty-note">noch keine beiträge.</p>
    @endforelse

    {{ $posts->links() }}
</x-layouts.app>
