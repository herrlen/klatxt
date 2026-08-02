@props(['agree' => 0, 'dissent' => 0, 'compact' => false, 'stillerSatz' => false])

@php
    use App\Support\Contest;

    $agree = (int) $agree;
    $dissent = (int) $dissent;
    $share = Contest::agreeShare($agree, $dissent);
    $satz = Contest::statement($agree, $dissent);
@endphp

{{--
    Der Widerspruchsbalken - kein Like-Zähler.

    Gezeigt wird das Verhältnis, nicht eine Summe. Ein Beitrag mit 40 zu 60
    sieht sichtbar anders aus als einer mit 100 zu 0, auch wenn beide
    hundert Stimmen haben.

    Reihenfolge von oben nach unten: Skala, Bewertungen, Satz. Der Satz steht
    unter den Zahlen, weil er sie zusammenfasst - und weil genau er das ist,
    was zitiert wird.

    Der Balken selbst ist für die Sprachausgabe ausgeblendet. Früher trug er
    ein aria-label mit denselben Angaben; jetzt steht der Satz sichtbar
    darunter und gilt für alle. Zwei Ansagen desselben Sachverhalts sind eine
    zu viel.

    Die Schwellen und Formulierungen kommen aus App\Support\Contest -
    Grenzwerte gehören nicht ins Template.
--}}
<div {{ $attributes->merge(['class' => 'contest-bar']) }}>
    <div class="{{ $compact ? 'item__bar' : 'bar' }} @if ($share === null) bar--empty @endif"
         aria-hidden="true">
        @if ($share !== null)
            <span class="bar__agree" style="width: {{ $share }}%"></span>
            <span class="bar__dissent" style="width: {{ 100 - $share }}%"></span>

            {{-- Bezugspunkt bei exakt 50 Prozent: dorthin schaut man. --}}
            <span class="bar__mid"></span>
        @endif
    </div>

    @unless ($compact)
        {{--
            Die Bewertungen.

            Wo bewertet werden kann, füllt der Slot diese Zeile: dann sind
            die Zahlen selbst die Knöpfe. Wo nicht - im Feed, an einem
            Entwurf -, stehen sie still da und sind für die Sprachausgabe
            ausgeblendet, weil der Satz darunter dasselbe sagt.

            Die Zeile steht auch ohne eine einzige Stimme. Vorher entfiel
            sie dann; jetzt hinge daran die einzige Möglichkeit zu bewerten,
            und ein Beitrag ohne Stimmen käme nie zu seiner ersten. Eine
            gezählte Null ist keine erfundene Zahl - im Gegensatz zu "0 %
            widerspruch", das weiterhin nicht behauptet wird.
        --}}
        @if ($slot->isNotEmpty())
            {{ $slot }}
        @elseif ($share !== null)
            {{-- Symbol und Position tragen die Bedeutung mit, damit
                 Zustimmung und Widerspruch nicht allein an der Farbe
                 hängen. Vorgelesen wird stattdessen der Satz darunter. --}}
            <p class="bar-legend" aria-hidden="true">
                <span class="bar-legend__agree">&#9650; {{ $agree }}</span>
                <span class="bar-legend__dissent">{{ $dissent }} &#9660;</span>
            </p>
        @endif

        {{--
            Textäquivalent des Balkens (E6) und zitierfähige Aussage für
            Antwortmaschinen (F7) in einem Satz. Echter Text im ersten HTML,
            kein aria-label und kein Nachladen.

            Am Kommentar steht er nur noch für die Sprachausgabe da
            ("stillerSatz"): in einem Thread mit dreißig Antworten wiederholt
            sich dieselbe Zeile dreißigmal und drängt die Antworten
            auseinander. Er verschwindet dabei nicht aus dem Dokument -
            weder für eine Sprachausgabe noch für einen Crawler -, sondern
            nur aus dem Bild.

            Am Beitrag bleibt er sichtbar. Das ist die zitierfähige Aussage
            aus F7 und wird nicht angefasst.
        --}}
        @if ($share !== null)
            <p @class([
                   'contest-statement',
                   'visually-hidden' => $stillerSatz,
                   'contest-statement--contested' => ! $stillerSatz && Contest::isStronglyContested($agree, $dissent),
               ])>{{ $satz }}</p>
        @else
            <p @class(['contest-statement', 'visually-hidden' => $stillerSatz])>{{ __('klatxt.vote.none_yet') }}</p>
        @endif
    @endunless
</div>
