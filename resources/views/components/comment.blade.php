@props(['comment', 'canReply' => false, 'post' => null, 'deleted' => false, 'eigeneStimme' => null])

@php
    use App\Models\Comment;

    // Ab der Grenztiefe nicht weiter einrücken - sonst bleibt auf einem
    // schmalen Viewport kein Text mehr übrig. Die Position trägt die
    // Verschachtelung dann allein.
    $grenze = (int) config('klatxt.max_visual_depth');
    $stufen = min($comment->depth, $grenze) - 1;

    // Die Haltung, die beim Schreiben gewählt wurde. Gegenrede wird als
    // Badge markiert; Zustimmung und Nachfrage stehen als Wort in der
    // Metazeile, damit die Richtung nicht allein an einer Farbe hängt.
    $haltung = match ($comment->stance) {
        Comment::STANCE_AGREE => [__('klatxt.stance.agree'), false],
        Comment::STANCE_DISSENT => [__('klatxt.stance.badge'), true],
        Comment::STANCE_QUESTION => [__('klatxt.stance.question'), false],
        default => null,
    };
@endphp

<div style="margin-left: calc(var(--rail) * {{ $stufen }})">
    <div class="{{ $comment->is_visually_nested ? 'rail' : 'rail--flat' }}"
         id="k{{ $comment->id }}"
         style="margin-bottom: var(--space-md)">

        {{-- Die Position steht dort, wo andere Plattformen ein Bild setzen.
             Sie kodiert die tatsächliche Antwortkette, deshalb ist die
             Nummerierung hier gerechtfertigt: die Reihenfolge trägt
             Information. --}}
        <p class="meta" style="margin-bottom: var(--space-xs)">
            <span class="position">{{ $comment->position }}</span> &middot;
            @if ($comment->user)
                <a href="{{ route('profiles.show', $comment->user) }}"
                   class="plain pseudonym">{{ $comment->author_name }}</a>
            @else
                <span class="pseudonym">{{ $comment->author_name }}</span>
            @endif
            &middot;
            <span>{{ $comment->created_at->diffForHumans() }}</span>

            @if ($haltung)
                &middot;
                @if ($haltung[1])
                    <span class="badge">{{ $haltung[0] }}</span>
                @else
                    <span>{{ $haltung[0] }}</span>
                @endif
            @endif
        </p>

        @if ($deleted)
            {{-- Ein entfernter Kommentar bleibt als Notiz stehen, damit die
                 Antworten darunter nachvollziehbar bleiben. Gesetzt wird
                 das erst von der Moderation. --}}
            <p class="deleted-note">dieser kommentar wurde entfernt.</p>
        @else
            <x-body-text :text="$comment->body" class="body-text--comment"/>

            <div style="margin-top: var(--space-sm)">
                <x-contest-bar :agree="$comment->agree_count" :dissent="$comment->dissent_count"/>
            </div>

            <x-vote-buttons
                :votable="$comment"
                :route="route('votes.comment', $comment)"
                :eigene="$eigeneStimme"
            />
        @endif

        @if ($canReply && $post && ! $deleted)
            <div class="actions">
                <x-act-button :href="route('comments.create', ['post' => $post, 'parent' => $comment])">
                    antworten
                </x-act-button>
            </div>
        @endif
    </div>
</div>
