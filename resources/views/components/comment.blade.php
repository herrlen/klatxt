@props(['comment', 'canReply' => false, 'post' => null, 'deleted' => false])

@php
    use App\Models\Comment;

    // Ab der Grenztiefe nicht weiter einruecken - sonst bleibt auf einem
    // schmalen Viewport kein Text mehr uebrig. Die Position traegt die
    // Verschachtelung dann allein.
    $grenze = (int) config('klatxt.max_visual_depth');
    $stufen = min($comment->depth, $grenze) - 1;

    // Gegenrede: ein Kommentar, der der uebergeordneten Position
    // widerspricht. Die Haltung wird nur erfasst, wenn der Umschalter an
    // ist - solange er aus ist, gibt es hier nichts zu markieren, und das
    // Badge erscheint von selbst nicht.
    $gegenrede = $comment->stance === Comment::STANCE_DISSENT;
@endphp

<div style="margin-left: calc(var(--rail) * {{ $stufen }})">
    <div class="{{ $comment->is_visually_nested ? 'rail' : 'rail--flat' }}"
         id="k{{ $comment->id }}"
         style="margin-bottom: var(--space-md)">

        {{-- Die Position steht dort, wo andere Plattformen ein Bild setzen.
             Sie kodiert die tatsaechliche Antwortkette, deshalb ist die
             Nummerierung hier gerechtfertigt: die Reihenfolge traegt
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

            @if ($gegenrede)
                &middot; <span class="badge">gegenrede</span>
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
        @endif

        @if ($canReply && $post && ! $deleted)
            <div class="actions">
                <x-act-button :href="route('comments.create', ['post' => $post, 'parent' => $comment])">
                    Antwort schreiben
                </x-act-button>
            </div>
        @endif
    </div>
</div>
