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
                <a href="{{ route('profiles.show', $post->user) }}" class="plain">{{ $post->author_name }}</a>
            @else
                <span>{{ $post->author_name }}</span>
            @endif
            &middot;
            <span>{{ $post->created_at->diffForHumans() }}</span>
            @if ($post->isDraft())
                &middot; <span style="color: var(--dissent)">entwurf</span>
            @endif
        </p>

        <h1 style="font-size: 23px; line-height: 1.25; margin-bottom: var(--space-md)">
            {{ $post->title }}
        </h1>

        <x-body-text :text="$post->body"/>

        <div style="margin-top: var(--space-md)">
            <x-dissent-bar :agree="$post->agree_count" :dissent="$post->dissent_count"/>
        </div>

        @if ($darfAntworten)
            <div class="actions">
                <a href="{{ route('comments.create', $post) }}" class="action">antworten</a>
            </div>
        @endif
    </article>

    <section style="margin-top: var(--space-lg)" aria-label="Kommentare">
        @foreach ($comments as $comment)
            @php
                // Ab der Grenztiefe nicht weiter einruecken - sonst bleibt
                // auf 320px kein Text mehr uebrig. Die Thread-Position
                // traegt die Verschachtelung dann allein.
                $indentSteps = min($comment->depth, (int) config('klatxt.max_visual_depth')) - 1;
            @endphp

            <div style="margin-left: calc(var(--rail) * {{ $indentSteps }})">
                <div class="{{ $comment->is_visually_nested ? 'rail' : 'rail--flat' }}"
                     id="k{{ $comment->id }}"
                     style="margin-bottom: var(--space-md)">
                    {{-- Die Position steht dort, wo andere Plattformen ein Bild setzen. --}}
                    <p class="meta" style="margin-bottom: var(--space-xs)">
                        <span class="position">{{ $comment->position }}</span> &middot;
                        @if ($comment->user)
                            <a href="{{ route('profiles.show', $comment->user) }}" class="plain">{{ $comment->author_name }}</a>
                        @else
                            <span>{{ $comment->author_name }}</span>
                        @endif
                        &middot;
                        <span>{{ $comment->created_at->diffForHumans() }}</span>
                    </p>

                    <x-body-text :text="$comment->body"/>

                    <div style="margin-top: var(--space-sm)">
                        <x-dissent-bar :agree="$comment->agree_count" :dissent="$comment->dissent_count"/>
                    </div>

                    @if ($darfAntworten)
                        <div class="actions">
                            <a href="{{ route('comments.create', ['post' => $post, 'parent' => $comment]) }}"
                               class="action">antworten</a>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </section>
</x-layouts.app>
