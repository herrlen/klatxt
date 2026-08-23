@php
    use App\Services\SearchService;
    use App\Support\Seo;
@endphp

{{--
    Suchergebnisse.

    Immer noindex: eine Suchergebnisseite ist der Musterfall dessen, was
    Suchmaschinen nicht im Index haben wollen - beliebig viele Adressen mit
    zusammengesetztem Fremdinhalt. Zusätzlich steht /suche in der
    robots.txt-Sperrliste; beides zusammen, weil robots.txt keine Indexierung
    verhindert, sondern nur das Crawlen.
--}}
<x-layouts.app listing
    :title="$begriff !== '' ? __('klatxt.search.title').': '.$begriff : __('klatxt.search.title')"
    :indexable="false"
    :canonical="route('search')"
>
    <h1 class="title-thread" style="margin-bottom: var(--space-md)">{{ __('klatxt.search.title') }}</h1>

    <x-search-form :begriff="$begriff" autofocus style="margin-bottom: var(--space-lg)"/>

    {{-- Die Trefferzahl wird angesagt, nicht nur angezeigt. Ohne aria-live
         erfährt eine Sprachausgabe nach dem Absenden nur, dass sich die
         Seite geändert hat - nicht, ob etwas gefunden wurde. --}}
    <p class="meta" role="status" aria-live="polite" style="margin-bottom: var(--space-lg)">
        @if ($zuKurz)
            {{ __('klatxt.search.too_short', ['min' => SearchService::MIN_LENGTH]) }}
        @elseif ($treffer === null)
            {{ __('klatxt.search.invite', ['min' => SearchService::MIN_LENGTH]) }}
        @else
            {{ trans_choice('klatxt.search.results', $treffer['total'], ['count' => $treffer['total']]) }}
        @endif
    </p>

    @if ($treffer !== null && $treffer['total'] === 0)
        {{-- Kein leerer Zustand ohne Handlungsoption (E2). Der Suchbegriff
             wird escaped ausgegeben wie jeder Nutzertext (A12). --}}
        <div class="empty-note">
            <p>{{ __('klatxt.search.none', ['begriff' => $begriff]) }}</p>
            <p style="margin-top: var(--space-sm)">
                {{ __('klatxt.search.none_hint') }}
                <a href="{{ route('topics.index') }}" class="plain">{{ __('klatxt.nav.topics') }}</a>
            </p>
        </div>
    @endif

    @if ($treffer !== null && $treffer['posts']->isNotEmpty())
        <section style="margin-bottom: var(--space-xl)">
            <h2 class="eyebrow">{{ __('klatxt.search.group_posts') }}</h2>

            @foreach ($treffer['posts'] as $post)
                <x-post-item :post="$post"/>
            @endforeach
        </section>
    @endif

    @if ($treffer !== null && $treffer['comments']->isNotEmpty())
        <section style="margin-bottom: var(--space-xl)">
            <h2 class="eyebrow">{{ __('klatxt.search.group_comments') }}</h2>

            <ul class="plain-list">
                @foreach ($treffer['comments'] as $comment)
                    <li>
                        {{-- Kommentare haben kein eigenes Dokument: der
                             Treffer verweist auf den Thread samt Fragment. --}}
                        <a href="{{ $comment->post->canonicalUrl() }}#k{{ $comment->id }}" class="plain">
                            {{ Seo::excerpt($comment->body, 120) }}
                        </a>
                        <span class="meta">{{ Str::limit($comment->post->title, 50) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($treffer !== null && $treffer['topics']->isNotEmpty())
        <section style="margin-bottom: var(--space-xl)">
            <h2 class="eyebrow">{{ __('klatxt.search.group_topics') }}</h2>

            <ul class="plain-list">
                @foreach ($treffer['topics'] as $topic)
                    <li>
                        <a href="{{ route('topics.show', $topic) }}" class="plain">{{ $topic->name }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($treffer !== null && $treffer['people']->isNotEmpty())
        <section style="margin-bottom: var(--space-xl)">
            <h2 class="eyebrow">{{ __('klatxt.search.group_people') }}</h2>

            {{-- Pseudonym und Verlinkung, sonst nichts. Keine Beitragszahl,
                 kein Rang, kein Bild - eine Trefferliste mit Kennzahlen
                 daneben wäre eine Bestenliste unter anderem Namen (A3). --}}
            <ul class="plain-list">
                @foreach ($treffer['people'] as $person)
                    <li>
                        <a href="{{ route('profiles.show', $person) }}"
                           class="plain pseudonym">{{ $person->pseudonym }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
