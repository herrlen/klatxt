@props(['agree' => 0, 'dissent' => 0, 'compact' => false, 'kleinerSatz' => false, 'closed' => false])

@php
    use App\Support\Contest;

    $agree = (int) $agree;
    $dissent = (int) $dissent;
    $share = Contest::agreeShare($agree, $dissent);
    $satz = Contest::statement($agree, $dissent);
    $einordnung = Contest::label($agree, $dissent);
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
    {{-- Der Endstand steht über der Skala, mittig.

         Er beschreibt nicht die Zahl darunter, sondern den Balken darüber:
         dieselbe Aufteilung bedeutet einmal Zwischenstand und einmal
         Ergebnis. Wer den Balken ansieht, soll das wissen, bevor er ihn
         liest - nicht danach. --}}
    @if ($closed && $share !== null)
        <p class="contest-final">{{ __('klatxt.vote.final') }}</p>
    @endif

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
        <div class="bar-legend">
            @if ($slot->isNotEmpty())
                {{ $slot }}
            @elseif ($share !== null)
                {{-- Symbol und Position tragen die Bedeutung mit, damit
                     Zustimmung und Widerspruch nicht allein an der Farbe
                     hängen. Vorgelesen wird stattdessen der Satz. --}}
                <span class="bar-legend__agree tally-slot--agree"
                      aria-hidden="true">&#9650; {{ $agree }}</span>
                <span class="bar-legend__dissent tally-slot--dissent"
                      aria-hidden="true">{{ $dissent }} &#9660;</span>
            @endif

            {{--
                Textäquivalent des Balkens (E6) und zitierfähige Aussage für
                Antwortmaschinen (F7) in einem Satz. Echter Text im ersten
                HTML, kein aria-label und kein Nachladen.

                Er steht in derselben Zeile wie die Zahlen und zwischen
                ihnen: unter der Skala, mittig, in der Lücke, die zwei
                Knöpfe an den Enden ohnehin lassen. Wird die Zeile zu
                schmal, bricht der Satz innerhalb seiner Spalte um - die
                Zahlen bleiben, wo sie sind.

                Am Kommentar steht er eine Stufe kleiner ("kleinerSatz") -
                wie der Antworttext selbst. In einem Thread mit dreißig
                Antworten wiederholt sich diese Zeile dreißigmal; sie soll
                lesbar sein, aber die Antwort nicht überstimmen.

                Am Beitrag steht er in voller Größe. Das ist die
                zitierfähige Aussage aus F7.
            --}}
            @if ($share !== null)
                {{--
                    Die Farbe folgt der Seite, die der Satz nennt.

                    Contest::namedSide() gibt genau die zurück - und nicht
                    Contest::state(). Beim ausgeglichenen Stand liegt zwar
                    niemand vorn, der Satz nennt dort aber weiterhin den
                    Widerspruchsanteil, und eine Zeile, die "widerspruch"
                    sagt und trotzdem schwarz ist, lässt offen, wofür die
                    Farbe steht.

                    Dass 47 zu 53 kein Vorsprung ist, sagt weiterhin die
                    Einordnung darunter ("stark umstritten") - und der
                    Balken selbst, der bei diesem Stand fast mittig geteilt
                    ist.
                --}}
                <p @class([
                       'contest-statement',
                       'contest-statement--small' => $kleinerSatz,
                       'contest-statement--'.Contest::namedSide($agree, $dissent),
                   ])>{{ $satz }}{{--
                    Die Einordnung. Sichtbar stand sie bis zum 3. August 2026
                    im selben Satz; zwischen zwei Bewertungsknöpfen brach die
                    Zeile damit auf schmalen Geräten um und schob den rechten
                    Knopf in eine eigene Zeile.

                    Aus dem Dokument verschwindet sie deshalb nicht: für eine
                    Sprachausgabe und für eine Antwortmaschine (F7) ist sie
                    die einzige Angabe, die sich zwischen zwei Beiträgen
                    vergleichen lässt - ein Prozentwert bezieht sich mal auf
                    die eine, mal auf die andere Seite.
                --}}<span class="visually-hidden"> &mdash; {{ $einordnung }}</span></p>
            @else
                <p @class(['contest-statement', 'contest-statement--small' => $kleinerSatz])>{{ __('klatxt.vote.none_yet') }}</p>
            @endif
        </div>
    @endunless
</div>
