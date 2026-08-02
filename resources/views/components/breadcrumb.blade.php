@props(['stationen' => [], 'aktuell' => true])

{{--
    Der Navigationspfad.

    Speist sich aus derselben Liste wie das BreadcrumbList-Markup im Kopf der
    Seite - eine sichtbare Krume, die etwas anderes sagt als die
    maschinenlesbare, ist schlimmer als gar keine.

    Die letzte Station ist kein Link: sie ist die Seite, auf der man steht.
    aria-current sagt das an, statt es nur optisch zu behaupten.

    Ausnahme ist "aktuell => false". Der Beitrag zeigt in seiner Krume das
    Thema statt des eigenen Titels - dann endet die Kette vor der aktuellen
    Seite, und die letzte Station ist ein Weg, kein Standort. Ein
    aria-current darauf hieße, die Themenseite sei die geöffnete.

    Als <ol>, weil die Reihenfolge Information trägt. Der Schrägstrich kommt
    aus dem CSS und ist für die Sprachausgabe ausgeblendet - vorgelesen wäre
    er nur Geräusch.
--}}
@if (count($stationen) > 1)
    <nav class="breadcrumb" aria-label="{{ __('klatxt.nav.breadcrumb') }}">
        <ol class="breadcrumb__list">
            @foreach ($stationen as $i => $station)
                <li class="breadcrumb__item">
                    @if ($loop->last && $aktuell)
                        <span aria-current="page">{{ $station['name'] }}</span>
                    @else
                        <a href="{{ $station['url'] }}" class="plain">{{ $station['name'] }}</a>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
