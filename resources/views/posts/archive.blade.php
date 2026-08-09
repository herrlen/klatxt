{{--
    Das Archiv.

    Beiträge, deren Stand feststeht - sortiert nach dem eingefrorenen
    Umstritten-Wert. Nach Abschluss rechnet ihn niemand mehr neu, also bleibt
    diese Reihenfolge, was sie ist: die Rangliste dessen, worüber am meisten
    gestritten wurde.

    Indexierbar. Das sind die fertigen Ergebnisse, und genau die werden
    zitiert (F7) - eine Zustandsseite wäre das Gegenteil.

    Der Balken steht kompakt darunter wie im Feed, ohne Knöpfe: hier ist
    nichts mehr zu bewerten.
--}}
@php
    use App\Support\Contest;
@endphp

<x-layouts.app
    :title="__('klatxt.archive.title')"
    :description="__('klatxt.archive.lead')"
    :canonical="route('archive')"
>
    <h1 class="page-title">{{ __('klatxt.archive.title') }}</h1>
    <p class="page-intro">{{ __('klatxt.archive.lead') }}</p>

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
                <span>{{ $post->comment_count }} kommentare</span>
                &middot;
                <x-voting-window :closed="true"
                                 :seite="Contest::namedSide($post->agree_count, $post->dissent_count)"/>
            </p>

            <h2 class="title-feed" style="margin-bottom: var(--space-sm)">
                <a href="{{ route('posts.show', $post) }}" class="plain">{{ $post->title }}</a>
            </h2>

            <x-contest-bar :agree="$post->agree_count"
                           :dissent="$post->dissent_count"
                           :closed="true"/>
        </article>
    @empty
        <p class="empty-note">{{ __('klatxt.archive.empty') }}</p>
    @endforelse

    {{ $posts->links() }}
</x-layouts.app>
