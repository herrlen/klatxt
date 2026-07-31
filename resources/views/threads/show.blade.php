<x-layouts.app :title="$thread->title">
    <article class="card">
        <h1 style="font-size: 23px; line-height: 1.25; margin-bottom: var(--space-xs)">
            {{ $thread->title }}
        </h1>

        <p class="meta" style="margin-bottom: var(--space-md)">
            {{ $thread->user->name }} &middot; {{ $thread->created_at->diffForHumans() }}
        </p>

        <x-body-text :text="$thread->body"/>

        <div style="margin-top: var(--space-md)">
            <x-dissent-bar :agree="$thread->agree_count" :dissent="$thread->dissent_count"/>
        </div>

        {{-- Aktionen am Fuss des Beitrags: Daumenzone, nicht Kopfzeile. --}}
        <div class="actions">
            <button type="button" class="action action--agree" aria-pressed="false">zustimmen</button>
            <button type="button" class="action action--dissent" aria-pressed="false">widersprechen</button>
        </div>
    </article>

    <section style="margin-top: var(--space-lg)" aria-label="Beitr&auml;ge">
        @foreach ($comments as $comment)
            @php
                // Ab der Grenztiefe nicht weiter einruecken - sonst bleibt
                // auf 320px kein Text mehr uebrig. Die Position traegt die
                // Verschachtelung dann allein.
                $indentSteps = min($comment->depth, (int) config('klatxt.max_visual_depth')) - 1;
            @endphp

            <div style="margin-left: calc(var(--rail) * {{ $indentSteps }})">
                <div class="{{ $comment->is_visually_nested ? 'rail' : 'rail--flat' }}"
                     style="margin-bottom: var(--space-md)">
                    <p class="position">{{ $comment->position }}</p>

                    <p class="meta" style="margin-bottom: var(--space-xs)">
                        {{ $comment->user->name }} &middot; {{ $comment->created_at->diffForHumans() }}
                    </p>

                    <x-body-text :text="$comment->body"/>

                    <div style="margin-top: var(--space-sm)">
                        <x-dissent-bar :agree="$comment->agree_count" :dissent="$comment->dissent_count"/>
                    </div>
                </div>
            </div>
        @endforeach
    </section>
</x-layouts.app>
