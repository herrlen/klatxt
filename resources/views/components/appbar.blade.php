@props(['title', 'back' => null, 'backLabel' => 'abbrechen'])

{{-- Kopfzeile der Schreibansichten. Der Rueckweg steht links, weil dort
     auf einem Telefon der Daumen der Haltehand liegt. --}}
<header class="appbar">
    @if ($back)
        <a href="{{ $back }}" class="appbar__action">{{ $backLabel }}</a>
    @else
        <span class="appbar__action" aria-hidden="true">&nbsp;</span>
    @endif

    <h1 class="appbar__title">{{ $title }}</h1>

    <span class="appbar__action">{{ $slot }}</span>
</header>
