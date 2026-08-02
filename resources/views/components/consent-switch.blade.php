@php
    use App\Support\AnalyticsConsent;

    $zustand = AnalyticsConsent::state(request());
    $eingeschaltet = $zustand === AnalyticsConsent::GRANTED;
@endphp

@if (AnalyticsConsent::featureEnabled())
    {{--
        Der Widerruf - im Fuß jeder Seite und auf der Kontoseite.

        Art. 7 Abs. 3 DSGVO verlangt, dass der Widerruf so einfach ist wie
        die Erteilung. Deshalb steht er dort, wo man ihn ohne Suchen findet,
        und ist derselbe Klick wie die Zustimmung: ein Formular, ein Knopf,
        kein Zwischenschritt, keine Nachfrage.

        Die Aufschrift benennt, was der Klick tut, und nicht den Zustand -
        den sagt der Text daneben. Ein Schalter, dessen Aufschrift mit
        seinem Zustand wandert, sagt einer Sprachausgabe zwei Dinge
        gleichzeitig und keins davon eindeutig.
    --}}
    <form method="POST" action="{{ route('analytics.consent') }}" {{ $attributes }}>
        @csrf
        <input type="hidden"
               name="entscheidung"
               value="{{ $eingeschaltet ? AnalyticsConsent::DENIED : AnalyticsConsent::GRANTED }}">

        <button type="submit" class="plain consent__link">
            {{ $eingeschaltet ? __('klatxt.analytics.revoke') : __('klatxt.analytics.allow') }}
        </button>
    </form>
@endif
