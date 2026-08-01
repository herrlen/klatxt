<x-layouts.app>
    {{-- Der Claim steht hier und nicht im Kopf: an dieser Stelle erklaert
         er, warum "umstritten" die Standardsortierung ist. --}}
    <p class="claim">was strittig ist, steht oben.</p>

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

            <x-contest-bar :agree="$post->agree_count" :dissent="$post->dissent_count"/>
        </article>
    @empty
        <p class="empty-note">noch keine beitr&auml;ge.</p>
    @endforelse

    {{ $posts->links() }}
</x-layouts.app>
