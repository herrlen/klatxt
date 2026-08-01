@props(['for', 'label', 'max' => null])

{{-- Beschriftung eines Schreibfelds, rechts davon der Zeichenzaehler.

     Der Zaehler steht im Markup, ist aber unsichtbar, bis JavaScript ihn
     fuellt und die Schwelle aus counter_reveal_at ueberschritten ist.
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
