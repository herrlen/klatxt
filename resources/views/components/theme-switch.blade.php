@php
    use App\Http\Controllers\ThemeController;

    $gewaehlt = ThemeController::current(request());
    $istDunkel = $gewaehlt === ThemeController::DUNKEL;
@endphp

{{--
    Der Umschalter für die Darstellung.

    Ein echtes Formular: ohne JavaScript genauso bedienbar wie mit. Die Wahl
    landet in einem Cookie, der Server schreibt sie beim nächsten Aufruf ins
    html-Element - deshalb blitzt nie die falsche Darstellung auf, und es
    braucht kein Inline-Skript, für das die CSP eine Nonce ausstellen müsste.

    aria-pressed statt zweier Knöpfe: es ist ein Zustand, kein Menü. Die
    Beschriftung bleibt dabei gleich - ein Schalter, dessen Aufschrift sich
    mit seinem Zustand ändert, sagt einer Sprachausgabe zwei Dinge
    gleichzeitig und keins davon eindeutig.
--}}
<form method="POST" action="{{ route('theme') }}" class="themeswitch">
    @csrf

    <input type="hidden"
           name="darstellung"
           value="{{ $istDunkel ? ThemeController::HELL : ThemeController::DUNKEL }}">

    <button type="submit"
            class="themeswitch__button"
            aria-pressed="{{ $istDunkel ? 'true' : 'false' }}">
        {{ __('klatxt.theme.dark') }}
    </button>
</form>
