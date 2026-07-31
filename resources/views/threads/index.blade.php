<x-layouts.app>
    <div class="sortbar" role="navigation" aria-label="Sortierung">
        @foreach (config('klatxt.sorts.available') as $option)
            <a href="{{ route('threads.index', ['sort' => $option]) }}"
               class="sortbar__option"
               aria-current="{{ $option === $sort ? 'true' : 'false' }}"
               style="text-decoration: none">{{ $option }}</a>
        @endforeach
    </div>

    @forelse ($threads as $thread)
        <article class="card" style="margin-bottom: var(--space-md)">
            <h2 style="font-size: 19px; line-height: 1.3; margin-bottom: var(--space-xs)">
                <a href="{{ route('threads.show', $thread) }}"
                   style="color: var(--ink); text-decoration: none">{{ $thread->title }}</a>
            </h2>

            <p class="meta" style="margin-bottom: var(--space-sm)">
                {{ $thread->user->name }} &middot;
                {{ $thread->created_at->diffForHumans() }} &middot;
                {{ $thread->comment_count }} beitr&auml;ge
            </p>

            <x-dissent-bar :agree="$thread->agree_count" :dissent="$thread->dissent_count"/>
        </article>
    @empty
        <p class="meta">noch keine themen.</p>
    @endforelse

    {{ $threads->links() }}
</x-layouts.app>
