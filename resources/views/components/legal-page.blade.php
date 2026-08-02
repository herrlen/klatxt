@props(['title', 'description', 'stand' => null])

@php
    use App\Support\Schema;
@endphp

{{--
    Die gemeinsame Form aller Rechtstexte.

    Als WebPage ausgezeichnet und ausdrücklich nicht als
    DiscussionForumPosting: das sind Betreibertexte, keine nutzergenerierten
    Beiträge. Die Unterscheidung steht in F5.1 und ist keine Feinheit -
    Google nennt einen vom Websitebetreiber verfassten Text als ungültigen
    Anwendungsfall für Forum-Markup.

    Die Krume führt zurück zur Startseite. Ohne sie wäre eine Rechtstextseite
    eine Sackgasse: sie ist von jeder Seite aus erreichbar, verlinkt aber
    selbst nichts.
--}}
<x-layouts.app :title="$title" :description="$description" :schema="[Schema::webPage($title, $description)]">
    <x-breadcrumb :stationen="[
        ['name' => 'klatxt', 'url' => url('/')],
        ['name' => $title, 'url' => url()->current()],
    ]"/>

    <article class="legal">
        <h1 class="title-thread">{{ $title }}</h1>

        {{ $slot }}

        @if ($stand)
            {{-- Welche Fassung gilt. Beim Registrieren wird festgehalten,
                 welche akzeptiert wurde - ohne sichtbare Nummer ließe sich
                 der Nachweis nicht nachvollziehen. --}}
            <p class="meta legal__version">{{ $stand }}</p>
        @endif
    </article>
</x-layouts.app>
