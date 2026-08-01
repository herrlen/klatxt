@props(['user', 'statistik', 'eigenes' => false])

@php
    $zahlen = $eigenes
        ? [
            'beitraege' => $statistik['posts'],
            'kommentare' => $statistik['comments'],
            'entwuerfe' => $statistik['drafts'],
        ]
        : [
            'beitraege' => $statistik['posts'],
            'kommentare' => $statistik['comments'],
            'antworten erhalten' => $statistik['replies_received'],
        ];

    $stimmen = $statistik['agree'] + $statistik['dissent'];
@endphp

<div class="phead">
    <h1 class="phead__name">{{ $user->pseudonym }}</h1>

    {{-- Der Monat des Beitritts, nicht der Tag. Genauer muss es nicht sein,
         und je genauer, desto besser laesst sich ein Konto wiedererkennen. --}}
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

    {{-- Widerspruchsschnitt ueber alle Beitraege dieses Kontos.

         Steht hinter dem Schalter profile_dissent_average und ist
         standardmaessig aus: es ist zwar kein Punktestand und begruendet
         keine Rangliste, bleibt aber eine Kennzahl an einer Person. Die
         Produktentscheidung darueber steht aus - deshalb gebaut, aber
         nicht eingeschaltet. --}}
    @if (config('klatxt.features.profile_dissent_average') && $stimmen > 0)
        @php
            $zustimmung = round($statistik['agree'] / $stimmen * 100);
        @endphp

        <div class="wb">
            <p class="wb__top">
                <span>widerspruchsschnitt</span>
                <span>ueber {{ $statistik['posts'] }} beitraege</span>
            </p>

            <div class="wb__bar"
                 role="img"
                 aria-label="{{ $zustimmung }} prozent zustimmung, {{ 100 - $zustimmung }} prozent widerspruch">
                <span class="bar__agree" style="width: {{ $zustimmung }}%"></span>
                <span class="bar__dissent" style="width: {{ 100 - $zustimmung }}%"></span>
                <span class="wb__mid"></span>
            </div>

            {{-- Symbol vor der Zahl: die Richtung darf nicht allein an der
                 Farbe haengen. --}}
            <p class="bar-legend" aria-hidden="true">
                <span class="bar-legend__agree">&#9650; {{ $zustimmung }}%</span>
                <span class="bar-legend__dissent">{{ 100 - $zustimmung }}% &#9660;</span>
            </p>

            <p class="wb__note">
                kein punktestand und keine rangliste &mdash; nur, wie strittig
                die beitraege dieses kontos ausfallen. nahe 50/50 heisst: hier
                wird gestritten.
            </p>
        </div>
    @endif
</div>
