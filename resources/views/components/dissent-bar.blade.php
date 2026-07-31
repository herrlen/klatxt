@props(['agree' => 0, 'dissent' => 0])
@php
    $agree = (int) $agree;
    $dissent = (int) $dissent;
    $total = $agree + $dissent;
    // Anteile nur berechnen, wenn ueberhaupt jemand abgestimmt hat.
    $agreeShare = $total > 0 ? round($agree / $total * 100, 2) : 0;
    $dissentShare = $total > 0 ? round($dissent / $total * 100, 2) : 0;
@endphp
{{--
    Der Widerspruchsbalken - kein Like-Zaehler.

    Gezeigt wird das Verhaeltnis, nicht eine Summe. Ein Beitrag mit 40 zu 60
    sieht sichtbar anders aus als einer mit 100 zu 0, auch wenn beide
    hundert Stimmen haben.
--}}
<div {{ $attributes->merge(['class' => 'dissent-bar']) }}>
    <div class="bar @if ($total === 0) bar--empty @endif"
         role="img"
         aria-label="{{ $total === 0
            ? 'Noch keine Stimmen'
            : $agree.' Zustimmung, '.$dissent.' Widerspruch' }}">
        @if ($total > 0)
            <div class="bar__agree" style="width: {{ $agreeShare }}%"></div>
            <div class="bar__dissent" style="width: {{ $dissentShare }}%"></div>
        @endif
    </div>

    @if ($total > 0)
        <div class="bar-legend" aria-hidden="true">
            <span class="bar-legend__agree">{{ $agree }} zustimmung</span>
            <span class="bar-legend__dissent">{{ $dissent }} widerspruch</span>
        </div>
    @endif
</div>
