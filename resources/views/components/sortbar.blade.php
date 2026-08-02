@props(['aktiv', 'action' => null])

{{--
    Die Sortierung als Pulldown.

    Ein natives <select>, keine nachgebaute Liste: es ist per Tastatur
    bedienbar, kennt den Fokusring des Systems, lässt sich auf einem Telefon
    mit dem Systemrad wählen und kostet kein Byte JavaScript.

    Ohne JS bleibt der Knopf daneben stehen und schickt das Formular ab. Mit
    JS verschwindet er, und die Auswahl schickt sich selbst - deshalb steht
    er im Markup und wird nicht per JS hinzugefügt: ein Knopf, der ohne
    Skript fehlt, ist eine Sackgasse.

    "umstritten" steht oben und ist der Ausgangszustand. Es ist bewusst der
    einzige Eintrag ohne Parameter in der URL: die kanonische Adresse der
    Liste ist die unsortierte.
--}}
<form method="GET"
      action="{{ $action ?? route('posts.index') }}"
      class="sortbar"
      data-sortbar>
    {{-- Die Beschriftung ist nur optisch weg, nicht aus dem Markup: ein
         Auswahlfeld ohne Namen kündigt eine Sprachausgabe als "Auswahl" an,
         und mehr erfährt man nicht. Sichtbar sagt der gewählte Eintrag
         ohnehin, worum es geht. --}}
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
