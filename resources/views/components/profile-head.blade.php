@props(['user', 'statistik', 'aktiv', 'eigenes' => false, 'folgeIch' => null, 'blockiereIch' => null])

@php
    /*
     * Die Zahlen sind die Navigation.
     *
     * Bis zum 5. August 2026 stand unter dieser Zeile eine zweite mit
     * denselben Wörtern noch einmal - oben die Menge, darunter der Reiter.
     * Zwei Zeilen, die dasselbe benennen, und nur eine davon war anfassbar;
     * welche, sah man ihr nicht an. Jetzt führt die Zahl selbst zu der
     * Liste, aus der sie stammt: eine Kennzahl ohne die Liste dahinter ist
     * eine Behauptung, und der Weg dorthin ist die Zahl.
     *
     * Die Beschriftungen stehen in der Einzahl: "beitrag", nicht "beiträge".
     * Sie benennen, was gezählt wurde, und die Menge steht als Zahl schon
     * darüber - die Mehrzahl sagt dasselbe ein zweites Mal und kostet die
     * Zeichen, an denen die Zeile auf 430px umbrach.
     *
     * Beschriftung => [Menge, Reiter in der Adresse]. Der Schlüssel in der
     * Adresse bleibt in der Mehrzahl: er ist verlinkbar, und ihn zu ändern,
     * um ein Wort zu kürzen, bricht jeden Verweis darauf.
     */
    $zahlen = $eigenes
        ? [
            // Dieselben vier wie auf einem fremden Profil, plus die
            // Entwürfe - die sieht nur das eigene Konto. Weniger zu zeigen
            // als jedem Fremden wäre die falsche Sparsamkeit.
            'beitrag' => [$statistik['posts'], 'beitraege'],
            'kommentar' => [$statistik['comments'], 'kommentare'],
            'antwort' => [$statistik['replies_received'], 'antworten'],
            'bewertung' => [$statistik['ratings_received'], 'bewertungen'],
            'entwurf' => [$statistik['drafts'], 'entwuerfe'],
        ]
        : [
            // "antwort" statt "antworten erhalten": auf einem fremden Profil
            // sind es ohnehin nur die erhaltenen, und die Zeile brach auf
            // 430px um.
            'beitrag' => [$statistik['posts'], 'beitraege'],
            'kommentar' => [$statistik['comments'], 'kommentare'],
            'antwort' => [$statistik['replies_received'], 'antworten'],
            'bewertung' => [$statistik['ratings_received'], 'bewertungen'],
        ];

    $stimmen = $statistik['agree'] + $statistik['dissent'];
@endphp

<div class="phead">
    <div class="phead__top">
        <h1 class="phead__name">{{ $user->pseudonym }}</h1>

        {{-- Folgen und Entfolgen (A3, seit dem 8. August 2026).

             Ein Knopf, der die Beschriftung wechselt - kein zweiter Text
             daneben. Was gilt, steht auf dem Knopf: "folgen" heisst, du
             folgst nicht, "nicht mehr folgen" heisst, du folgst. Eine
             zusätzliche Zeile daneben sagte dasselbe ein zweites Mal.

             Und weiterhin keine Zahl - weder hier noch sonstwo. Eine
             sichtbare Followerzahl ist ein Punktestand (A3). --}}
        @if ($folgeIch !== null)
            <form method="POST"
                  action="{{ route($folgeIch ? 'follows.destroy' : 'follows.store', $user) }}">
                @csrf
                @if ($folgeIch)
                    @method('DELETE')
                @endif

                <x-act-button type="submit">
                    {{ $folgeIch ? __('klatxt.follow.unfollow') : __('klatxt.follow.follow') }}
                </x-act-button>
            </form>
        @endif

        {{-- Blockieren (A3, seit dem 26. August 2026).

             Derselbe Bauplan wie beim Folgen: ein Knopf, der die
             Beschriftung wechselt, und weiterhin keine Zahl - weder wie oft
             dieses Konto blockiert wurde noch wen es blockiert hat.

             Die Rückfrage nennt vorher, was passiert: Beiträge werden
             ausgeblendet, das Antworten ist zu, und das andere Konto
             erfährt nichts. Hinterher wäre die Auskunft wertlos. --}}
        @if ($blockiereIch !== null)
            <form method="POST"
                  action="{{ route($blockiereIch ? 'blocks.destroy' : 'blocks.store', $user) }}"
                  @if (! $blockiereIch) data-confirm="{{ __('klatxt.blocked.confirm') }}" @endif>
                @csrf
                @if ($blockiereIch)
                    @method('DELETE')
                @endif

                <x-act-button type="submit" variant="report">
                    {{ $blockiereIch ? __('klatxt.blocked.undo') : __('klatxt.blocked.action') }}
                </x-act-button>
            </form>
        @endif
    </div>

    {{-- Der Monat des Beitritts, nicht der Tag. Genauer muss es nicht sein,
         und je genauer, desto besser lässt sich ein Konto wiedererkennen. --}}
    <p class="phead__meta">
        dabei seit {{ $user->joinedAt() }}
        @if ($eigenes)
            &middot; nur du siehst diese ansicht
        @elseif ($statistik['topics'] !== [])
            &middot; themen: {{ implode(', ', $statistik['topics']) }}
        @endif
    </p>

    {{-- Links, keine Schaltflächen: jede Ansicht hat ihre eigene Adresse,
         lässt sich teilen und überlebt den Zurück-Knopf. Der Preis ist ein
         Seitenwechsel pro Klick - auf einer Textplattform ist das der
         günstigere Tausch. --}}
    <nav class="pnum" aria-label="Ansicht">
        @foreach ($zahlen as $schluessel => [$wert, $reiter])
            <a href="{{ request()->fullUrlWithQuery(['reiter' => $reiter, 'seite' => null]) }}"
               class="pnum__link"
               aria-current="{{ $reiter === $aktiv ? 'true' : 'false' }}">
                <b class="pnum__value">{{ $wert }}</b>
                <x-eyebrow class="pnum__key">{{ $schluessel }}</x-eyebrow>
            </a>
        @endforeach
    </nav>

    {{-- Widerspruchsschnitt über alle Beiträge dieses Kontos.

         Steht hinter dem Schalter profile_dissent_average und ist
         standardmäßig aus: es ist zwar kein Punktestand und begründet
         keine Rangliste, bleibt aber eine Kennzahl an einer Person. Die
         Produktentscheidung darüber steht aus - deshalb gebaut, aber
         nicht eingeschaltet. --}}
    @if (config('klatxt.features.profile_dissent_average') && $stimmen > 0)
        @php
            $zustimmung = round($statistik['agree'] / $stimmen * 100);
        @endphp

        <div class="wb">
            <p class="wb__top">
                <span>widerspruchsschnitt</span>
                <span>über {{ $statistik['posts'] }} beiträge</span>
            </p>

            <div class="wb__bar"
                 role="img"
                 aria-label="{{ $zustimmung }} prozent zustimmung, {{ 100 - $zustimmung }} prozent widerspruch">
                <span class="bar__agree" style="width: {{ $zustimmung }}%"></span>
                <span class="bar__dissent" style="width: {{ 100 - $zustimmung }}%"></span>
                <span class="wb__mid"></span>
            </div>

            {{-- Symbol vor der Zahl: die Richtung darf nicht allein an der
                 Farbe hängen. --}}
            <p class="bar-legend" aria-hidden="true">
                <span class="bar-legend__agree">&#9650; {{ $zustimmung }}%</span>
                <span class="bar-legend__dissent">{{ 100 - $zustimmung }}% &#9660;</span>
            </p>

            <p class="wb__note">
                kein punktestand und keine rangliste &mdash; nur, wie strittig
                die beiträge dieses kontos ausfallen. nahe 50/50 heisst: hier
                wird gestritten.
            </p>
        </div>
    @endif
</div>
