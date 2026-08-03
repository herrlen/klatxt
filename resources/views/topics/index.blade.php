@php
    $eintraege = [];
    $position = 0;

    foreach ($topics as $thema) {
        if ($thema->posts_count > 0) {
            $eintraege[] = [
                '@type' => 'ListItem',
                'position' => ++$position,
                'url' => route('topics.show', $thema),
                'name' => $thema->name,
            ];
        }
    }
@endphp

<x-layouts.app
    title="Themen"
    description="Alle Themen auf klatxt: kuratierte Bereiche, in denen strittige Thesen zusammenlaufen. Kein Freitext, keine Hashtags, ein Thema je Beitrag."
    :schema="[[
        '@type' => 'CollectionPage',
        'url' => route('topics.index'),
        'name' => 'Themen — klatxt',
        'inLanguage' => 'de-DE',
        'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $eintraege],
    ]]"
>
    <h1 class="title-thread" style="margin-bottom: var(--space-md)">themen</h1>

    {{-- Betreibertext, kein Nutzertext: die Umbrüche in dieser Datei sind
         Quelltext und keine Absicht, deshalb bricht hier der Browser um. --}}
    <p class="body-text body-text--static prose" style="margin-bottom: var(--space-lg)">
        die themen sind kuratiert und stehen fest. es gibt keinen freitext und
        keine hashtags - ein beitrag gehört zu genau einem thema.
    </p>

    <ul class="plain-list">
        @foreach ($topics as $thema)
            <li>
                <a href="{{ route('topics.show', $thema) }}" class="plain">{{ $thema->name }}</a>
                <span class="meta">{{ $thema->posts_count }} beiträge</span>
            </li>
        @endforeach
    </ul>
</x-layouts.app>
