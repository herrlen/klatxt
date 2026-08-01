@php
    use App\Support\Schema;

    /*
     * Profile werden nicht pauschal auf noindex gesetzt - die Autorenangabe im
     * Beitrags-Markup zeigt hierher, und ein Ziel, das selbst nicht indexiert
     * ist, entwertet die Verknüpfung.
     *
     * Aber auch nicht pauschal indexiert: ein frisch angelegtes Konto ohne
     * Beitrag ist eine leere Seite. Erst ab der Schwelle aus config/seo.php
     * geht das Profil in den Index. So entsteht kein Karteileichen-Index, und
     * die Autorenverknüpfung bleibt trotzdem intakt.
     */
    $beitraege = $statistik['posts'] + $statistik['comments'];
    $indexierbar = $beitraege >= (int) config('seo.index.min_contributions_for_profile', 3);
@endphp

<x-layouts.app
    :title="$user->pseudonym"
    :description="$user->pseudonym.' auf klatxt: '.$statistik['posts'].' veröffentlichte Thesen und '.$statistik['comments'].' Antworten. Kein Profilbild, kein Punktestand - nur Positionen.'"
    :canonical="route('profiles.show', $user)"
    :indexable="$indexierbar"
    og-type="profile"
    :schema="[Schema::profilePage($user)]"
>
    <x-profile-head :user="$user" :statistik="$statistik"/>

    <x-tabs :aktiv="$reiter" :reiter="['beitraege' => 'beiträge', 'kommentare' => 'kommentare']"/>

    @if ($reiter === 'beitraege')
        @forelse ($posts as $post)
            <x-post-item :post="$post"/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine veröffentlichten beiträge.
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
