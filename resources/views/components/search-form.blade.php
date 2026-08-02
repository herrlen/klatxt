@props(['begriff' => '', 'autofocus' => false, 'id' => null])

@php
    /*
     * Eigene ID je Vorkommen. Das Feld steht in der Kopfzeile jeder Seite -
     * auf der Trefferseite also zweimal. Zwei Elemente mit derselben ID sind
     * kein Schönheitsfehler: das <label for> zeigt dann auf das erste, und
     * eine Sprachausgabe beschriftet das falsche Feld.
     */
    $feldId = $id ?? 'q-'.substr(md5(uniqid('', true)), 0, 6);
@endphp

{{--
    Das Suchfeld in der Kopfzeile.

    Ein gewöhnliches GET-Formular. Kein Vorschlagsfeld, kein Request pro
    Tastenanschlag - das spart nicht nur Last, es hält auch die Suchbegriffe
    aus den Serverlogs heraus, die nie abgeschickt wurden. Wer sucht, sagt es
    einmal, nicht zwölfmal.

    type="search" statt text: das Telefon zeigt dann eine Lupentaste statt
    einer Eingabetaste, und der Browser bietet das Leeren an.
--}}
{{-- merge und nicht class="search" neben {{ $attributes }}: sonst stehen zwei
     class-Attribute im Tag, der Browser nimmt das erste, und die Klasse der
     aufrufenden Seite faellt still unter den Tisch. --}}
<form method="GET"
      action="{{ route('search') }}"
      role="search"
      {{ $attributes->merge(['class' => 'search']) }}>
    <label for="{{ $feldId }}" class="visually-hidden">{{ __('klatxt.search.label') }}</label>

    <input type="search"
           name="q"
           id="{{ $feldId }}"
           class="search__input"
           value="{{ $begriff }}"
           placeholder="{{ __('klatxt.search.placeholder') }}"
           minlength="{{ \App\Services\SearchService::MIN_LENGTH }}"
           enterkeyhint="search"
           autocomplete="off"
           @if ($autofocus) autofocus @endif>

    {{-- Abgeschickt wird mit der Eingabetaste. Der Knopf bleibt trotzdem im
         Markup und verschwindet nur optisch: per Schaltersteuerung oder mit
         einer Sprachausgabe ist die Eingabetaste kein verlässlicher Weg, und
         "visually-hidden" hält ihn in der Tabreihenfolge - anders als
         hidden oder display:none. --}}
    <button type="submit" class="visually-hidden">{{ __('klatxt.search.submit') }}</button>
</form>
