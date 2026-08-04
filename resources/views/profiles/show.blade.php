@php
    use App\Support\Schema;
    use App\Support\ThreadPath;
    use Illuminate\Support\Carbon;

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

    {{-- Ein Reiter je Zahl im Kopf. Wer eine Zahl liest, soll sehen können,
         woraus sie besteht - eine Kennzahl ohne Liste dahinter ist eine
         Behauptung. --}}
    <x-tabs :aktiv="$reiter" :reiter="[
        'beitraege' => 'beiträge',
        'kommentare' => 'kommentare',
        'antworten' => 'antworten',
        'bewertungen' => 'bewertungen',
    ]"/>

    @if ($reiter === 'beitraege')
        @forelse ($posts as $post)
            <x-post-item :post="$post"/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine veröffentlichten beiträge.
            </p>
        @endforelse

        {{ $posts->links() }}

    @elseif ($reiter === 'antworten')
        {{-- Was auf den Thesen dieses Kontos gelandet ist. Die Antwort
             gehört der Person, die sie geschrieben hat - deshalb steht ihr
             Pseudonym dabei und nicht nur der Text. --}}
        @forelse ($antworten as $antwort)
            <article class="item">
                <p class="item__top">
                    <span class="position">{{ $antwort->position }}</span>
                    <span class="pseudonym">{{ $antwort->author_name }}</span>
                    <span>{{ $antwort->created_at->diffForHumans() }}</span>
                </p>

                <p class="item__excerpt">{{ Str::limit($antwort->body, 200) }}</p>

                <p class="item__top" style="margin-top: 6px">
                    <a href="{{ route('posts.show', $antwort->post) }}#k{{ $antwort->id }}" class="plain">
                        zu &bdquo;{{ Str::limit($antwort->post->title, 60) }}&ldquo;
                    </a>
                </p>
            </article>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch keine antworten auf die beiträge dieses kontos.
            </p>
        @endforelse

        {{ $antworten->links() }}

    @elseif ($reiter === 'bewertungen')
        {{-- Beiträge und Kommentare, die Stimmen bekommen haben - das
             Strittigste zuerst, wie im Feed. Nicht nach der Menge der
             Stimmen sortiert: das wäre eine persönliche Bestenliste (A3). --}}
        @forelse ($bewertet as $zeile)
            @php
                $istBeitrag = $zeile->art === 'post';
                $ziel = url('/'.$zeile->slug).($istBeitrag ? '' : '#k'.$zeile->id);
            @endphp

            <article class="item">
                <p class="item__top">
                    <span>{{ $istBeitrag ? 'beitrag' : 'kommentar' }}</span>
                    @unless ($istBeitrag)
                        <span class="position">{{ ThreadPath::toPosition($zeile->pfad) }}</span>
                    @endunless
                    <span>{{ Carbon::parse($zeile->created_at)->diffForHumans() }}</span>
                </p>

                @if ($istBeitrag)
                    <h2 class="item__title">
                        <a href="{{ $ziel }}" class="plain">{{ $zeile->titel }}</a>
                    </h2>
                @endif

                <p class="item__excerpt">{{ Str::limit($zeile->text, $istBeitrag ? 140 : 200) }}</p>

                <x-contest-bar :agree="$zeile->agree_count" :dissent="$zeile->dissent_count"/>

                @unless ($istBeitrag)
                    <p class="item__top" style="margin-top: 6px">
                        <a href="{{ $ziel }}" class="plain">
                            zu &bdquo;{{ Str::limit($zeile->beitrag_titel, 60) }}&ldquo;
                        </a>
                    </p>
                @endunless
            </article>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch nichts bewertet.
            </p>
        @endforelse

        {{ $bewertet->links() }}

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
