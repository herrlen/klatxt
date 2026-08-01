<x-layouts.app>
    <div class="sortbar" role="navigation" aria-label="Sortierung">
        @foreach (config('klatxt.sorts.available') as $option)
            <a href="{{ route('posts.index', ['sort' => $option]) }}"
               class="sortbar__option"
               aria-current="{{ $option === $sort ? 'true' : 'false' }}">{{ $option }}</a>
        @endforeach
    </div>

    @forelse ($posts as $post)
        <article class="card" style="margin-bottom: var(--space-md)">
            <p class="meta" style="margin-bottom: var(--space-xs)">
                @if ($post->topic)
                    <span>{{ $post->topic->name }}</span> &middot;
                @endif
                @if ($post->user)
                    <a href="{{ route('profiles.show', $post->user) }}" class="plain">{{ $post->author_name }}</a>
                @else
                    <span>{{ $post->author_name }}</span>
                @endif
                &middot;
                <span>{{ $post->created_at->diffForHumans() }}</span> &middot;
                <span>{{ $post->comment_count }} kommentare</span>
            </p>

            <h2 style="font-size: 19px; line-height: 1.3; margin-bottom: var(--space-sm)">
                <a href="{{ route('posts.show', $post) }}" class="plain">{{ $post->title }}</a>
            </h2>

            <x-dissent-bar :agree="$post->agree_count" :dissent="$post->dissent_count"/>
        </article>
    @empty
        <p class="empty-note">noch keine beitr&auml;ge.</p>
    @endforelse

    {{ $posts->links() }}
</x-layouts.app>
