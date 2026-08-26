@props(['comment', 'canReply' => false, 'post' => null, 'deleted' => false, 'eigeneStimmen' => [], 'blockiert' => []])

@php
    use App\Models\Comment;

    // Ab der Grenztiefe nicht weiter einrücken - sonst bleibt auf einem
    // schmalen Viewport kein Text mehr übrig. Die Position trägt die
    // Verschachtelung dann allein.
    //
    // Die Einrückung ist relativ zur übergeordneten Antwort, weil dieses
    // Element im Markup innerhalb seiner Eltern steht. Aufaddiert ergibt das
    // denselben Versatz wie zuvor: min(tiefe, grenze) - 1 Schienen.
    $grenze = (int) config('klatxt.max_visual_depth');
    $einzug = $comment->depth > 1 && $comment->depth <= $grenze ? 1 : 0;

    // Von der Moderation entfernt. Hier abgeleitet und nicht an jeder
    // Aufrufstelle durchgereicht: die verschachtelten Antworten rendert
    // dieselbe Komponente rekursiv, und ein vergessenes Attribut an einer
    // Stelle würde einen entfernten Text wieder sichtbar machen.
    $deleted = $deleted || $comment->isRemoved();

    /*
     * Ausgeblendet, weil das lesende Konto den Autor blockiert hat (A3).
     *
     * Bewusst wie ein entfernter Kommentar behandelt und nicht
     * weggelassen: die Antworten darunter bleiben sichtbar und
     * nachvollziehbar. Ein Thread, aus dem einzelne Glieder spurlos
     * verschwinden, behauptet eine Kette, die es so nie gab.
     *
     * Die Zahlen des Kommentars bleiben unangetastet - sie stehen nur
     * nicht mehr unter diesem Text. Blockieren aendert die Anzeige, nie
     * den Stand.
     */
    $ausgeblendet = ! $deleted
        && $comment->user_id !== null
        && in_array($comment->user_id, $blockiert, true);

    $eigeneStimme = $eigeneStimmen[$comment->id] ?? null;
    $anker = ($post?->canonicalUrl() ?? '').'#k'.$comment->id;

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

{{--
    Ein Kommentar - und, verschachtelt darin, seine Antworten.

    Die Verschachtelung ist nicht nur Optik: im Foren-Markup ist eine Antwort
    die comment-Eigenschaft ihres Elternteils. Flach ausgegeben behauptete das
    Markup, alle Antworten stünden gleichrangig am Beitrag - die Materialized
    Path aus der Datenbank wird deshalb 1:1 in verschachtelte Elemente
    übersetzt.

    Kein eigenes Dokument je Kommentar: der Deep Link ist ein Fragment auf der
    Thread-URL, kanonisch bleibt der Thread.
--}}
<div style="margin-left: calc(var(--rail) * {{ $einzug }})"
     itemprop="comment"
     itemscope
     itemtype="https://schema.org/Comment"
     itemid="{{ $anker }}">
    <meta itemprop="url" content="{{ $anker }}">

    <div class="{{ $comment->is_visually_nested ? 'rail' : 'rail--flat' }}"
         id="k{{ $comment->id }}"
         style="margin-bottom: var(--space-md)">

        {{-- Die Position steht dort, wo andere Plattformen ein Bild setzen.
             Sie kodiert die tatsächliche Antwortkette, deshalb ist die
             Nummerierung hier gerechtfertigt: die Reihenfolge trägt
             Information. --}}
        <p class="meta" style="margin-bottom: var(--space-xs)">
            <span class="position">{{ $comment->position }}</span> &middot;

            <span itemprop="author" itemscope itemtype="https://schema.org/Person">
                <meta itemprop="name" content="{{ $comment->author_name }}">
                @if ($comment->user)
                    <link itemprop="url" href="{{ route('profiles.show', $comment->user) }}">
                    <a href="{{ route('profiles.show', $comment->user) }}"
                       class="plain pseudonym">{{ $comment->author_name }}</a>
                @else
                    <span class="pseudonym">{{ $comment->author_name }}</span>
                @endif
            </span>
            &middot;

            <time itemprop="datePublished" datetime="{{ $comment->created_at->toAtomString() }}">
                {{ $comment->created_at->diffForHumans() }}
            </time>

            @if ($haltung)
                &middot;
                @if ($haltung[1])
                    <span class="badge">{{ $haltung[0] }}</span>
                @else
                    <span>{{ $haltung[0] }}</span>
                @endif
            @endif
        </p>

        @if ($ausgeblendet)
            {{-- Vom lesenden Konto blockiert. Kein creativeWorkStatus und
                 kein Markup-Hinweis: der Kommentar ist nicht geloescht,
                 sondern nur fuer diese eine Person nicht sichtbar. Fuer
                 Crawler und fuer alle anderen steht er unveraendert da. --}}
            <p class="deleted-note">{{ __('klatxt.blocked.comment') }}</p>
        @elseif ($deleted)
            {{-- Ein entfernter Kommentar bleibt als Notiz stehen, damit die
                 Antworten darunter nachvollziehbar bleiben. Gesetzt wird
                 das erst von der Moderation.

                 creativeWorkStatus statt eines erfundenen Platzhaltertexts:
                 im Markup steht dann "gelöscht" und nicht der Satz, den die
                 Oberfläche an die Stelle setzt. --}}
            <meta itemprop="creativeWorkStatus" content="Deleted">
            <p class="deleted-note">{{ __('klatxt.removed.comment') }}</p>
        @else
            <x-body-text :text="$comment->body" class="body-text--comment" itemprop="text"/>

            <x-interaction-counter type="LikeAction" :count="$comment->agree_count"/>
            <x-interaction-counter type="DislikeAction" :count="$comment->dissent_count"/>

            {{-- Dieselbe Reihenfolge wie am Beitrag: Skala, Bewertungen,
                 Satz. Beim Kommentar steht der Block unter dem Text, weil
                 die Antwort selbst hier die Hauptsache ist - der Balken ist
                 die Reaktion darauf. --}}
            <div style="margin-top: var(--space-sm)">
                {{-- Kein eigener Countdown je Antwort: dreißig laufende
                     Uhren in einem Strang wären das zweite Signal, das E7
                     ausschließt. Der Zeitpunkt steht einmal oben am
                     Beitrag; hier zählt nur, ob noch bewertet werden
                     kann. --}}
                <x-contest-bar :agree="$comment->agree_count"
                               :dissent="$comment->dissent_count"
                               :closed="$comment->votingClosed()"
                               kleiner-satz>
                    <x-vote-buttons
                        :votable="$comment"
                        :route="route('votes.comment', $comment)"
                        :eigene="$eigeneStimme"
                        :closed="$comment->votingClosed()"
                    />
                </x-contest-bar>
            </div>
        @endif

        @unless ($deleted || $ausgeblendet)
            <div class="actions">
                {{-- Auch ohne Konto und auch ohne Antwortrecht: melden können
                     muss man jeden sichtbaren Inhalt (Art. 16 DSA). Am
                     entfernten Kommentar fehlt der Weg - da ist nichts mehr,
                     was gemeldet werden könnte.

                     Vor "antworten", damit der rechte Platz frei bleibt für
                     die Handlung, die man ständig braucht. --}}
                <x-act-button variant="report"
                              :href="route('reports.create', ['art' => 'antwort', 'id' => $comment->id])">
                    {{ __('klatxt.report.link') }}
                </x-act-button>

                @if ($canReply && $post)
                    <x-act-button :href="route('comments.create', ['post' => $post, 'parent' => $comment])">
                        antworten
                    </x-act-button>
                @endif
            </div>
        @endunless
    </div>

    @foreach ($comment->children ?? [] as $kind)
        <x-comment
            :comment="$kind"
            :post="$post"
            :can-reply="$canReply"
            :eigene-stimmen="$eigeneStimmen"
            :blockiert="$blockiert"
        />
    @endforeach
</div>
