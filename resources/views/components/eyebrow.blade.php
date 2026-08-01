@props([])

{{-- Kleines Strukturlabel ueber einem Abschnitt. Versalien, gesperrt, in
     --muted: seit es nur noch eine Schriftfamilie gibt, traegt die
     Schreibweise die Unterscheidung zwischen Struktur und Inhalt. --}}
<span {{ $attributes->merge(['class' => 'eyebrow']) }}>{{ $slot }}</span>
