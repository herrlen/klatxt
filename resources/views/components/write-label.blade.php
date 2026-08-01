@props(['for', 'label', 'max' => null])

{{-- Beschriftung eines Schreibfelds, rechts davon der Zeichenzähler.

     Der Zähler steht im Markup, ist aber unsichtbar, bis JavaScript ihn
     füllt und die Schwelle aus counter_reveal_at überschritten ist.
     Ohne JavaScript bleibt er leer statt falsch. --}}
<span class="write__label">
    <label for="{{ $for }}">{{ $label }}</label>

    @if ($max)
        <span class="counter mono"
              data-counter-for="{{ $for }}"
              data-max="{{ $max }}"
              data-reveal-at="{{ config('klatxt.counter_reveal_at') }}"
              aria-hidden="true"></span>
    @endif
</span>
