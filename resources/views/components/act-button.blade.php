@props([
    'href' => null,
    'symbol' => null,
    'variant' => null,
    'pressed' => null,
])

@php
    // Als Link, wenn es ein Ziel gibt, sonst als Schaltflaeche. Ein <a>
    // ohne href ist fuer die Tastatur nicht erreichbar, ein <button> mit
    // Ziel luegt ueber das, was passiert.
    $tag = $href ? 'a' : 'button';

    $classes = 'action'.($variant ? ' action--'.$variant : '');
@endphp

{{-- Die Aktion an einem Beitrag oder Kommentar. Trefferflaeche mindestens
     44px, auch wenn der Text mit 11px klein gesetzt ist.

     Das Symbol steht vor der Beschriftung und ist fuer die Sprachausgabe
     ausgeblendet: es wiederholt nur, was der Text ohnehin sagt. Sichtbar
     ist es trotzdem noetig - Zustimmung und Widerspruch duerfen nie allein
     an der Farbe haengen. --}}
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
