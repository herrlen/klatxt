@props(['user', 'statistik', 'eigenes' => false])

@php
    // Die Beschriftungen stehen in der Einzahl: "beitrag", nicht "beiträge".
    // Sie benennen, was gezählt wurde, und die Menge steht als Zahl schon
    // darüber - die Mehrzahl sagt dasselbe ein zweites Mal und kostet die
    // Zeichen, an denen die Zeile auf 430px umbrach.
    $zahlen = $eigenes
        ? [
            // Dieselben vier wie auf einem fremden Profil, plus die
            // Entwürfe - die sieht nur das eigene Konto. Weniger zu zeigen
            // als jedem Fremden wäre die falsche Sparsamkeit.
            'beitrag' => $statistik['posts'],
            'kommentar' => $statistik['comments'],
            'antwort' => $statistik['replies_received'],
            'bewertung' => $statistik['ratings_received'],
            'entwurf' => $statistik['drafts'],
        ]
        : [
            // Vier Zahlen, vier Reiter darunter - jede Zahl führt zu der
            // Liste, aus der sie stammt. "antwort" statt "antworten
            // erhalten": auf einem fremden Profil sind es ohnehin nur die
            // erhaltenen, und die Zeile brach auf 430px um.
            'beitrag' => $statistik['posts'],
            'kommentar' => $statistik['comments'],
            'antwort' => $statistik['replies_received'],
            'bewertung' => $statistik['ratings_received'],
        ];

    $stimmen = $statistik['agree'] + $statistik['dissent'];
@endphp

<div class="phead">
    <h1 class="phead__name">{{ $user->pseudonym }}</h1>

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

    <div class="pnum">
        @foreach ($zahlen as $schluessel => $wert)
            <div>
                <b class="pnum__value">{{ $wert }}</b>
                <x-eyebrow class="pnum__key">{{ $schluessel }}</x-eyebrow>
            </div>
        @endforeach
    </div>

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
