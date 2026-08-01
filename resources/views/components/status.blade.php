{{--
    Kurzmeldung nach einer Aktion.

    Zwei Fälle, zwei Rollen. Eine gelungene Bewertung berichtet nur: role
    "status", höflich eingereiht, unterbricht niemanden. Ein Fehlschlag muss
    ankommen, bevor jemand denselben Knopf noch einmal drückt: role "alert".

    Der Fehlerzweig ist kein Beiwerk. Ohne ihn schlüge eine abgewiesene
    Bewertung lautlos fehl - der Balken bliebe stehen, und niemand erführe,
    warum (E2: kein stiller Abbruch).
--}}
@if (session('status'))
    <p class="notice" role="status" aria-live="polite">{{ session('status') }}</p>
@endif

@if ($errors->any())
    <div class="notice notice--warning" role="alert" aria-live="assertive">
        @foreach ($errors->all() as $fehler)
            <p>{{ $fehler }}</p>
        @endforeach
    </div>
@endif
