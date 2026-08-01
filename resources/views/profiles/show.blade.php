<x-layouts.app :title="$user->pseudonym">
    <x-profile-head :user="$user" :statistik="$statistik"/>

    <x-tabs :aktiv="$reiter" :reiter="['beitraege' => 'beitraege', 'kommentare' => 'kommentare']"/>

    @if ($reiter === 'beitraege')
        @forelse ($posts as $post)
            <x-post-item :post="$post"/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine veroeffentlichten beitraege.
            </p>
        @endforelse

        {{ $posts->links() }}
    @else
        @forelse ($comments as $comment)
            <article class="item">
                <p class="item__top">
                    <span class="position">{{ $comment->position }}</span>
                    <span>{{ $comment->created_at->diffForHumans() }}</span>
                </p>

                <p class="item__excerpt">{{ Str::limit($comment->body, 200) }}</p>

                <p class="item__top" style="margin-top: 6px">
                    <a href="{{ route('posts.show', $comment->post) }}" class="plain">
                        zu &bdquo;{{ Str::limit($comment->post->title, 60) }}&ldquo;
                    </a>
                </p>
            </article>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine kommentare.
            </p>
        @endforelse

        {{ $comments->links() }}
    @endif
</x-layouts.app>
