@props([
    'href' => null,
    'symbol' => null,
    'variant' => null,
    'pressed' => null,
])

@php
    // Als Link, wenn es ein Ziel gibt, sonst als Schaltfläche. Ein <a>
    // ohne href ist für die Tastatur nicht erreichbar, ein <button> mit
    // Ziel lügt über das, was passiert.
    $tag = $href ? 'a' : 'button';

    $classes = 'action'.($variant ? ' action--'.$variant : '');
@endphp

{{-- Die Aktion an einem Beitrag oder Kommentar. Trefferfläche mindestens
     44px, auch wenn der Text mit 11px klein gesetzt ist.

     Das Symbol steht vor der Beschriftung und ist für die Sprachausgabe
     ausgeblendet: es wiederholt nur, was der Text ohnehin sagt. Sichtbar
     ist es trotzdem nötig - Zustimmung und Widerspruch dürfen nie allein
     an der Farbe hängen. --}}
<{{ $tag }}
    @if ($href) href="{{ $href }}" @else type="{{ $attributes->get('type', 'submit') }}" @endif
    @if ($pressed !== null) aria-pressed="{{ $pressed ? 'true' : 'false' }}" @endif
    {{ $attributes->except('type')->merge(['class' => $classes]) }}
>
    @if ($symbol)
        <span class="action__symbol" aria-hidden="true">{{ $symbol }}</span>
    @endif
    {{ $slot }}
</{{ $tag }}>
