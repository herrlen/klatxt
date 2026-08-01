@props(['agree' => 0, 'dissent' => 0, 'compact' => false])

@php
    use App\Support\Contest;

    $agree = (int) $agree;
    $dissent = (int) $dissent;
    $share = Contest::agreeShare($agree, $dissent);
    $label = Contest::label($agree, $dissent);
@endphp

{{--
    Der Widerspruchsbalken - kein Like-Zaehler.

    Gezeigt wird das Verhaeltnis, nicht eine Summe. Ein Beitrag mit 40 zu 60
    sieht sichtbar anders aus als einer mit 100 zu 0, auch wenn beide
    hundert Stimmen haben.

    Die Einordnung darunter kommt aus App\Support\Contest - Schwellenwerte
    gehoeren nicht ins Template.
--}}
<div {{ $attributes->merge(['class' => 'contest-bar']) }}>
    <div class="{{ $compact ? 'item__bar' : 'bar' }} @if ($share === null) bar--empty @endif"
         role="img"
         aria-label="{{ Contest::ariaLabel($agree, $dissent) }}">
        @if ($share !== null)
            <span class="bar__agree" style="width: {{ $share }}%"></span>
            <span class="bar__dissent" style="width: {{ 100 - $share }}%"></span>

            {{-- Bezugspunkt bei exakt 50 Prozent: dorthin schaut man. --}}
            <span class="bar__mid"></span>
        @endif
    </div>

    @unless ($compact)
        @if ($share !== null)
            {{-- Symbol und Position tragen die Bedeutung mit, damit
                 Zustimmung und Widerspruch nicht allein an der Farbe
                 haengen. --}}
            <p class="bar-legend" aria-hidden="true">
                <span class="bar-legend__agree">&#9650; {{ $agree }}</span>
                <span class="bar-legend__dissent">{{ $dissent }} &#9660;</span>
            </p>

            <p @class([
                   'contest-label',
                   'contest-label--contested' => Contest::isStronglyContested($agree, $dissent),
               ])
               aria-hidden="true">{{ $label }}</p>
        @endif
    @endunless
</div>
