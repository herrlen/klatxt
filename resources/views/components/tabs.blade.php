@props(['reiter', 'aktiv'])

{{-- Reiter als Links, nicht als Schaltflaechen: jeder Reiter hat eine
     eigene URL, laesst sich teilen und ueberlebt den Zurueck-Knopf.
     Der Preis ist ein Seitenwechsel pro Klick - auf einer Textplattform
     ist das der guenstigere Tausch. --}}
<nav class="tabs" aria-label="Ansicht">
    @foreach ($reiter as $schluessel => $beschriftung)
        <a href="{{ request()->fullUrlWithQuery(['reiter' => $schluessel, 'seite' => null]) }}"
           class="tabs__tab"
           aria-current="{{ $schluessel === $aktiv ? 'true' : 'false' }}">{{ $beschriftung }}</a>
    @endforeach
</nav>
