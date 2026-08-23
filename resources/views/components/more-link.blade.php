@props(['href', 'titel'])

{{--
    Der Weg in den Beitrag, am Ende eines Blocks in der Liste.

    Das aria-label trägt den Titel, der sichtbare Text nicht: eine Liste mit
    zwanzig Links, die alle "mehr" heißen, ist für eine Sprachausgabe eine
    Liste ohne Ziele. Sichtbar bleibt es bei einem Wort - der Titel steht
    zwei Zeilen darüber und muss nicht zweimal dastehen.

    Kein Pfeil, kein Zeichen davor: die Oberfläche kennt keine Emojis, und
    ein "|" wie in fremden Vorbildern wäre ein Trennstrich ohne etwas, das
    er trennt.
--}}
<a href="{{ $href }}"
   class="more plain"
   aria-label="{{ __('klatxt.home.more_about', ['titel' => $titel]) }}">{{ __('klatxt.home.more') }}</a>
