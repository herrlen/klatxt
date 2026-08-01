@php
    // Antworten darf nur, wer angemeldet und bestaetigt ist - und nicht auf
    // einen Entwurf. Einmal berechnet statt bei jedem Kommentar erneut.
    $darfAntworten = auth()->check()
        && auth()->user()->hasVerifiedEmail()
        && ! $post->isDraft();
@endphp

<x-layouts.app :title="$post->title">
    <x-status/>

    <article class="card">
        <p class="meta" style="margin-bottom: var(--space-xs)">
            @if ($post->topic)
                <span>{{ $post->topic->name }}</span> &middot;
            @endif
            {{-- Anonymisierte Beitraege haben kein Profil mehr, auf das der
                 Name zeigen koennte. --}}
            @if ($post->user)
                <a href="{{ route('profiles.show', $post->user) }}"
                   class="plain pseudonym">{{ $post->author_name }}</a>
            @else
                <span class="pseudonym">{{ $post->author_name }}</span>
            @endif
            &middot;
            <span>{{ $post->created_at->diffForHumans() }}</span>
            @if ($post->isDraft())
                &middot; <span style="color: var(--dissent)">entwurf</span>
            @endif
        </p>

        <h1 class="title-thread" style="margin-bottom: var(--space-md)">{{ $post->title }}</h1>

        <x-body-text :text="$post->body"/>

        <div style="margin-top: var(--space-md)">
            <x-contest-bar :agree="$post->agree_count" :dissent="$post->dissent_count"/>
        </div>

        @if ($darfAntworten)
            <div class="actions">
                <x-act-button :href="route('comments.create', $post)">Antwort schreiben</x-act-button>
            </div>
        @endif
    </article>

    <section style="margin-top: var(--space-lg)" aria-label="Kommentare">
        @foreach ($comments as $comment)
            <x-comment :comment="$comment" :post="$post" :can-reply="$darfAntworten"/>
        @endforeach
    </section>
</x-layouts.app>
