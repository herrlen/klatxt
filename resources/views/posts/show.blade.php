@php
    use App\Support\Contest;
    use App\Support\Schema;
    use App\Support\Seo;

    // Antworten darf nur, wer angemeldet und bestätigt ist - und nicht auf
    // einen Entwurf. Einmal berechnet statt bei jedem Kommentar erneut.
    $darfAntworten = auth()->check()
        && auth()->user()->hasVerifiedEmail()
        && ! $post->isDraft();

    // Korrigieren darf nur das eigene Konto - dieselbe Prüfung wie in
    // PostPolicy, plus die bestätigte Adresse, die hinter der Route steht.
    // Ein Link, der auf die Bestätigungsseite umleitet, ist kein Angebot.
    $darfBearbeiten = auth()->check()
        && auth()->user()->hasVerifiedEmail()
        && auth()->user()->can('update', $post);

    /*
     * Die Krume endet beim Thema, nicht beim Beitragstitel.
     *
     * Der Titel steht als Überschrift unmittelbar darunter - ihn eine Zeile
     * vorher zu wiederholen sagt nichts Neues und schiebt bei einem langen
     * Titel den Balken nach unten. Das Thema dagegen ist der einzige Weg
     * nach oben, den es gibt: ohne Folgen, Hashtags und klickbare Links
     * entsteht die interne Verlinkung ausschließlich hier.
     *
     * Ohne Thema bleibt eine einstufige Kette übrig - die zeigt die
     * Komponente nicht an, und dann steht auch kein BreadcrumbList im Kopf.
     */
    $stationen = [['name' => 'klatxt', 'url' => url('/')]];

    if ($post->topic) {
        $stationen[] = ['name' => $post->topic->name, 'url' => route('topics.show', $post->topic)];
    }
@endphp

<x-layouts.app listing
    {{-- Ab Seite 2 mit Zusatz. Zwei Seiten mit demselben Titel sind für eine
         Trefferliste dieselbe Seite. --}}
    :title="$seite > 1 ? $post->title.' — seite '.$seite : $post->title"
    {{-- Der Text eines entfernten Beitrags darf auch nicht in der
         Meta-Description stehen. Sonst wäre er über die Vorschau in jeder
         Trefferliste weiter lesbar - entfernt wäre er dann nur dort, wo
         ohnehin niemand hinsieht. --}}
    :description="$post->isRemoved() || $post->isWithdrawn()
        ? __('klatxt.removed.post')
        : Seo::description($post->body)"
    {{-- Selbst-kanonisch: Seite 2 zeigt auf sich, nicht auf Seite 1. Ein
         Canonical auf Seite 1 nähme den Antworten auf Seite 2 jede Chance,
         je zitiert zu werden — und genau die sind der Inhalt. --}}
    :canonical="$post->pageUrl($seite)"
    :indexable="$post->isIndexable()"
    og-type="article"
    {{-- Die Balkengrafik. Kein Bild für einen entfernten oder
         zurückgezogenen Beitrag: dort gibt es keine These mehr, die sich
         zeigen ließe, und eine Kachel dafür wäre eine Vorschau auf nichts.

         Der Versionsparameter kommt aus Titel und Stimmen. Ändert sich der
         Stand, ändert sich die Adresse - sonst zeigten die Messenger
         monatelang den Balken vom Tag des ersten Teilens. --}}
    :og-image="$post->isRemoved() || $post->isWithdrawn() || $post->isDraft()
        ? null
        : route('posts.og', $post).'?v='.App\Support\OgImage::fingerprint($post)"
    :schema="count($stationen) > 1 ? [Schema::breadcrumb($stationen)] : []"
>
    <x-status/>

    {{-- Dieselbe Liste, die oben als BreadcrumbList im Kopf steht. Die
         letzte Station ist hier das Thema und damit ein Link - die Seite,
         auf der man steht, kommt in der Kette nicht mehr vor. --}}
    <x-breadcrumb :stationen="$stationen" :aktuell="false"/>

    {{--
        Ab hier Microdata, nicht JSON-LD.

        Google empfiehlt das für DiscussionForumPosting ausdrücklich, und für
        klatxt ist es eine Budgetfrage: ein Beitrag darf 5.000 Zeichen haben,
        ein Kommentar 2.000. Als JSON-LD dupliziert stünde derselbe Text zweimal
        im Dokument - bei einem normalen Thread reicht das allein, um das
        60-KB-Budget für das HTML zu reißen. Microdata schreibt dieselben
        Aussagen ohne Verdopplung.

        Kein digitalSourceType: ohne Angabe wird menschliche Urheberschaft
        angenommen, und das ist hier der Normalfall. Sobald irgendwo maschinell
        erzeugte Inhalte entstehen - Moderationsantworten, automatische Hinweise
        - muss der Wert gesetzt werden. Ihn jetzt pauschal zu behaupten wäre
        dasselbe wie eine erfundene Zahl.

        Der KI-Faktencheck stand hier bis zum 9. August 2026 als drittes
        Beispiel. Er ist aus dem Projekt genommen (A3) und taugt deshalb nicht
        mehr als Begründung - die Regel darüber gilt unverändert weiter.
    --}}
    <article class="thread-post"
             itemscope
             itemtype="https://schema.org/DiscussionForumPosting"
             itemid="{{ $post->canonicalUrl() }}">
        <meta itemprop="url" content="{{ $post->canonicalUrl() }}">
        <meta itemprop="headline" content="{{ $post->title }}">
        <meta itemprop="commentCount" content="{{ $post->comment_count }}">
        <meta itemprop="inLanguage" content="de-DE">

        @if ($post->topic)
            <link itemprop="isPartOf" href="{{ route('topics.show', $post->topic) }}">
        @endif

        <p class="meta" style="margin-bottom: var(--space-xs)">
            @if ($post->topic)
                <a href="{{ route('topics.show', $post->topic) }}" class="plain">{{ $post->topic->name }}</a>
                &middot;
            @endif

            {{-- Anonymisierte Beiträge haben kein Profil mehr, auf das der
                 Name zeigen könnte. --}}
            <span itemprop="author" itemscope itemtype="https://schema.org/Person">
                <meta itemprop="name" content="{{ $post->author_name }}">
                @if ($post->user)
                    <link itemprop="url" href="{{ route('profiles.show', $post->user) }}">
                    <a href="{{ route('profiles.show', $post->user) }}"
                       class="plain pseudonym">{{ $post->author_name }}</a>
                @else
                    <span class="pseudonym">{{ $post->author_name }}</span>
                @endif
            </span>
            &middot;

            {{-- Sichtbar als "vor drei Tagen", maschinenlesbar als Datum.
                 Eine relative Angabe allein lässt sich nicht einordnen. --}}
            <time itemprop="datePublished"
                  datetime="{{ ($post->published_at ?? $post->created_at)->toAtomString() }}">
                {{ $post->created_at->diffForHumans() }}
            </time>

            {{-- Eine Korrektur bleibt sichtbar. Sie ist der Preis dafür, dass
                 ein veröffentlichter Beitrag überhaupt geändert werden darf:
                 wer eine Antwort liest, die neben einem geänderten Satz
                 steht, soll erkennen, dass der Satz geändert wurde. --}}
            @if ($post->edited_at !== null)
                &middot;
                <time itemprop="dateModified" datetime="{{ $post->edited_at->toAtomString() }}">
                    {{ __('klatxt.post.edited') }} {{ $post->edited_at->diffForHumans() }}
                </time>
            @endif

            @if ($post->isDraft())
                &middot; <span style="color: var(--dissent)">entwurf</span>
            @endif

            {{-- Das Bewertungsfenster. Am Entwurf steht nichts: er hat
                 keins, und "bewertung abgeschlossen" wäre dort eine falsche
                 Angabe. --}}
            @unless ($post->isDraft())
                &middot;
                <x-voting-window :closes-at="$post->votesCloseAt()"
                                 :closed="$post->votingClosed()"
                                 :seite="Contest::namedSide($post->agree_count, $post->dissent_count)"/>
            @endunless
        </p>

        <h1 class="title-thread" style="margin-bottom: var(--space-md)">{{ $post->title }}</h1>

        {{--
            Skala, Bewertungen, Satz - in dieser Reihenfolge und noch vor dem
            Fließtext.

            Der Balken steht oben, weil er das Signaturelement ist: man sieht
            die Spannung, bevor man die Position liest. Der Satz darunter ist
            zugleich das Textäquivalent für die Sprachausgabe (E6) und die
            zitierfähige Aussage für Antwortmaschinen (F7) - und deshalb muss
            er weit oben im Dokument stehen, nicht am Ende der Karte.
        --}}
        <div style="margin-bottom: var(--space-lg)">
            <x-contest-bar :agree="$post->agree_count"
                           :dissent="$post->dissent_count"
                           :closed="$post->votingClosed() && ! $post->isDraft()">
                {{-- Bewerten, ohne etwas schreiben zu müssen. Nach Ablauf
                     stehen dieselben Zahlen still da - dieselbe Zeile,
                     dieselbe Höhe, kein Sprung. --}}
                @unless ($post->isDraft() || $post->isRemoved() || $post->isWithdrawn())
                    <x-vote-buttons
                        :votable="$post"
                        :route="route('votes.post', $post)"
                        :eigene="$eigeneBeitragsstimme"
                        :closed="$post->votingClosed()"
                    />
                @endunless
            </x-contest-bar>
        </div>

        <x-interaction-counter type="LikeAction" :count="$post->agree_count"/>
        <x-interaction-counter type="DislikeAction" :count="$post->dissent_count"/>
        <x-interaction-counter type="ReplyAction" :count="$post->comment_count"/>

        {{-- Ein entfernter Beitrag bleibt erreichbar, sein Text nicht. Der
             Strang darunter gehört anderen und würde sonst im Nichts
             hängen - dieselbe Regel wie bei der entfernten Antwort.

             creativeWorkStatus statt eines Platzhaltertexts: im Markup
             steht dann "gelöscht" und nicht der Satz, den die Oberfläche
             an die Stelle setzt. --}}
        @if ($post->isRemoved())
            <meta itemprop="creativeWorkStatus" content="Deleted">
            <p class="deleted-note">{{ __('klatxt.removed.post') }}</p>
        @elseif ($post->isWithdrawn())
            {{-- Selbst gelöscht, nicht moderiert. Derselbe Effekt, ein
                 anderer Satz: wer das liest, soll nicht raten müssen, ob
                 hier jemand eingegriffen hat. --}}
            <meta itemprop="creativeWorkStatus" content="Deleted">
            <p class="deleted-note">{{ __('klatxt.post.withdrawn_note') }}</p>
        @else
            <x-body-text :text="$post->body" itemprop="text"/>

            {{-- Die Selbstauskunft, wie der Text entstanden ist. Unter dem
                 Text und nicht darüber: sie gehört zu ihm, ersetzt ihn aber
                 nicht, und niemand soll erst an einem Etikett vorbei.

                 Ohne Angabe steht hier nichts - weder ein Hinweis noch ein
                 Platzhalter. "Nicht gesagt" ist nicht dasselbe wie "selbst
                 geschrieben", und die Oberfläche behauptet keins von beidem.

                 An einem entfernten oder zurückgezogenen Beitrag fehlt der
                 Hinweis mit dem Text: eine Angabe zur Entstehung eines
                 Textes, den es nicht mehr gibt, sagt nichts. --}}
            @if ($post->digital_source_type !== null)
                <p class="meta" style="margin-top: var(--space-sm)">
                    {{ __('klatxt.post.source.notice.'.$post->digital_source_type) }}
                </p>
            @endif
        @endif

        {{-- Antworten steht allen offen, bearbeiten nur dem eigenen Konto.
             Der Weg dorthin gehört an den Beitrag: das Konto listet nur
             Entwürfe, ein veröffentlichter Beitrag wird dort gelesen, wo er
             steht. --}}
        {{-- An einem entfernten Beitrag gibt es nichts mehr zu tun: nicht
             antworten, nicht bearbeiten, und melden schon gar nicht. --}}
        @if (! $post->isRemoved() && ! $post->isWithdrawn() && ($darfAntworten || $darfBearbeiten || ! $post->isDraft()))
            <div class="actions">
                @if ($darfBearbeiten)
                    <x-act-button :href="route('posts.edit', $post)">
                        {{ __('klatxt.post.edit') }}
                    </x-act-button>

                    {{-- Löschen steht zwischen Bearbeiten und Antworten:
                         beides links sind Handlungen am eigenen Beitrag,
                         rechts steht die Handlung für alle anderen.

                         Die Rückfrage nennt vorher, welcher der beiden
                         Fälle eintritt - ohne Antworten verschwindet der
                         Beitrag, mit Antworten bleibt der Strang stehen
                         und nur der eigene Text geht. Hinterher wäre die
                         Auskunft wertlos. --}}
                    <form method="POST"
                          action="{{ route('posts.destroy', $post) }}"
                          data-confirm="{{ $post->comment_count === 0
                              ? __('klatxt.post.confirm_delete')
                              : __('klatxt.post.confirm_withdraw') }}">
                        @csrf
                        @method('DELETE')
                        <x-act-button type="submit" variant="delete">
                            {{ __('klatxt.post.delete') }}
                        </x-act-button>
                    </form>
                @endif

                {{-- Melden steht auch Gästen offen: die Pflicht aus Art. 16
                     DSA hängt nicht daran, ob jemand hier ein Konto hat. Am
                     Entwurf fehlt der Weg, weil ihn außer dem eigenen Konto
                     niemand sieht.

                     Vor "antworten" und nicht dahinter: der rechte Platz in
                     der Reihe gehört der Handlung, die man ständig braucht,
                     nicht der, die man selten braucht. --}}
                @unless ($post->isDraft())
                    <x-act-button variant="report"
                                  :href="route('reports.create', ['art' => 'beitrag', 'id' => $post->id])">
                        {{ __('klatxt.report.link') }}
                    </x-act-button>
                @endunless

                @if ($darfAntworten)
                    <x-act-button :href="route('comments.create', $post)">antworten</x-act-button>
                @endif
            </div>
        @endif

        {{--
            Die Kommentare stehen innerhalb des Beitrags-Elements, weil sie im
            Markup seine comment-Eigenschaft sind. Verschachtelt, nicht flach:
            die Antwortkette ist die Aussage.
        --}}
        <section style="margin-top: var(--space-lg)" aria-label="Kommentare">
            @foreach ($comments as $comment)
                <x-comment
                    :comment="$comment"
                    :post="$post"
                    :can-reply="$darfAntworten"
                    :eigene-stimmen="$eigeneStimmen"
                    :blockiert="$blockiert"
                />
            @endforeach
        </section>

        {{--
            Die Blätterleiste. Steht nur da, wenn es etwas zu blättern gibt.

            Echte Links, kein Nachladen: die Antworten müssen im ersten HTML
            stehen, sonst sind sie für Antwortmaschinen nicht vorhanden. Und
            weil Nutzer-URLs nicht klickbar sind (A3), sind diese hier mit
            den verwandten Thesen zusammen die einzige interne Verlinkung,
            die es überhaupt gibt.
        --}}
        @if ($seiten > 1)
            <nav class="pagination" aria-label="{{ __('klatxt.comments.pagination') }}"
                 style="margin-top: var(--space-lg)">
                @if ($seite > 1)
                    <a href="{{ $post->pageUrl($seite - 1) }}" rel="prev" class="plain">{{ __('klatxt.comments.previous') }}</a>
                @endif

                <span class="pagination__state">{{ __('klatxt.comments.page_of', ['seite' => $seite, 'seiten' => $seiten]) }}</span>

                @if ($seite < $seiten)
                    <a href="{{ $post->pageUrl($seite + 1) }}" rel="next" class="plain">{{ __('klatxt.comments.next') }}</a>
                @endif
            </nav>
        @endif
    </article>

    {{--
        Verwandte strittige Thesen.

        Keine Empfehlung und keine Personalisierung: gleiches Thema, sortiert
        nach Umstrittenheit, für alle Lesenden identisch. Sie stehen hier, weil
        sie die interne Verlinkung überhaupt erst herstellen - ohne sie bliebe
        jeder Thread ein Blatt ohne Ast.
    --}}
    @if ($verwandte->isNotEmpty())
        {{-- Ein Block, keine Zeilen auf dem Grund: das hier ist Inhalt und
             steht unter dem Thread, nicht neben ihm. --}}
        <section class="block" style="margin-top: var(--space-sm)" aria-labelledby="verwandte">
            <h2 id="verwandte" class="eyebrow">verwandte strittige thesen</h2>
            <ul class="plain-list">
                @foreach ($verwandte as $andere)
                    <li>
                        <a href="{{ $andere->canonicalUrl() }}" class="plain">{{ $andere->title }}</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
