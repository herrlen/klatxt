@props(['reiter', 'aktiv'])

{{-- Reiter als Links, nicht als Schaltflächen: jeder Reiter hat eine
     eigene URL, lässt sich teilen und überlebt den Zurück-Knopf.
     Der Preis ist ein Seitenwechsel pro Klick - auf einer Textplattform
     ist das der günstigere Tausch. --}}
<nav class="tabs" aria-label="Ansicht">
    @foreach ($reiter as $schluessel => $beschriftung)
        <a href="{{ request()->fullUrlWithQuery(['reiter' => $schluessel, 'seite' => null]) }}"
           class="tabs__tab"
           aria-current="{{ $schluessel === $aktiv ? 'true' : 'false' }}">{{ $beschriftung }}</a>
    @endforeach
</nav>
