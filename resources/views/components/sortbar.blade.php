@props(['aktiv', 'action' => null, 'themen' => null, 'thema' => null])

{{--
    Zwei Pulldowns in einer Zeile: links das Thema, rechts die Sortierung.

    Native <select>, keine nachgebaute Liste: bedienbar per Tastatur, mit dem
    Fokusring des Systems, auf dem Telefon mit dem Systemrad - und ohne ein
    Byte JavaScript.

    Ohne JS bleibt der Knopf daneben stehen und schickt das Formular ab. Mit
    JS verschwindet er, und jede Auswahl schickt sich selbst - deshalb steht
    er im Markup und wird nicht per JS hinzugefügt: ein Knopf, der ohne
    Skript fehlt, ist eine Sackgasse.

    Die beiden tun nicht dasselbe. Rechts wird sortiert, links wird
    ausgeschnitten - deshalb tragen sie verschiedene Farben: das Thema in
    --agree, die Sortierung in --dissent.

    Das Formular geht an die Startseite, auch auf einer Themenseite. Ein
    Thema hat seine eigene Adresse (/thema/{slug}); die Startseite beantwortet
    ?thema= deshalb nicht selbst, sondern leitet dorthin weiter. Dieselbe
    Liste unter zwei Adressen auszuliefern wäre eine Dublette (F6).

    "umstritten" und "alle themen" sind die Ausgangszustände und bewusst die
    einzigen Einträge ohne Parameter in der URL: die kanonische Adresse der
    Liste ist die unsortierte und ungefilterte.
--}}
<form method="GET"
      action="{{ $action ?? route('posts.index') }}"
      class="sortbar"
      data-sortbar>
    {{-- Die Beschriftungen sind nur optisch weg, nicht aus dem Markup: ein
         Auswahlfeld ohne Namen kündigt eine Sprachausgabe als "Auswahl" an,
         und mehr erfährt man nicht. Sichtbar sagt der gewählte Eintrag
         ohnehin, worum es geht. --}}
    @if ($themen !== null)
        <label class="visually-hidden" for="thema">{{ __('klatxt.sort.topic_label') }}</label>

        <select name="thema" id="thema" class="sortbar__select sortbar__select--topic">
            <option value="">{{ __('klatxt.sort.all_topics') }}</option>

            @foreach ($themen as $eintrag)
                <option value="{{ $eintrag->slug }}" @selected($eintrag->slug === $thema)>
                    {{ $eintrag->name }}
                </option>
            @endforeach
        </select>
    @endif

    <label class="visually-hidden" for="sort">{{ __('klatxt.sort.label') }}</label>

    <select name="sort" id="sort" class="sortbar__select">
        @foreach (config('klatxt.sorts.available') as $option)
            <option value="{{ $option }}" @selected($option === $aktiv)>
                {{ __('klatxt.sort.'.$option) }}
            </option>
        @endforeach
    </select>

    <button type="submit" class="action sortbar__submit" data-sortbar-submit>
        {{ __('klatxt.sort.apply') }}
    </button>
</form>
