@php
    use App\Support\AnalyticsConsent;
@endphp

@if (AnalyticsConsent::shouldAsk(request()))
    {{--
        Die Frage nach der Reichweitenmessung.

        Sie liegt nicht über dem Inhalt. Ein Layer, der das Lesen blockiert,
        erzwingt eine Antwort, statt sie einzuholen - und eine erzwungene
        Einwilligung ist keine. Die Leiste steht im normalen Fluss unter dem
        Kopf, verschiebt den Inhalt einmal nach unten und verschwindet nach
        der Entscheidung.

        Zwei Formulare statt eines mit zwei Knöpfen wären ein Weg mehr, sich
        zu verzählen. Es ist eines mit zwei gleichwertigen Schaltflächen:
        gleiche Klasse, gleiche Größe, gleiche Farbe, keine Vorauswahl. Was
        zuerst steht, ist das Ablehnen - wer nur den ersten Knopf sieht,
        soll den sehen, der nichts lädt.

        Kein Skript. Ohne JavaScript ist die Entscheidung genauso treffbar
        wie mit, und der Widerruf später ebenso (Art. 7 Abs. 3 DSGVO).
    --}}
    <aside class="consent" aria-labelledby="consent-title">
        <div class="shell consent__inner">
            <div>
                <p class="consent__title" id="consent-title">{{ __('klatxt.analytics.title') }}</p>
                <p class="consent__body">{{ __('klatxt.analytics.body') }}</p>
                <p class="consent__body">
                    <a href="{{ route('legal.datenschutz') }}" class="plain">
                        {{ __('klatxt.analytics.details') }}
                    </a>
                </p>
            </div>

            <form method="POST" action="{{ route('analytics.consent') }}" class="consent__choice">
                @csrf

                <button type="submit"
                        name="entscheidung"
                        value="{{ AnalyticsConsent::DENIED }}"
                        class="button button--quiet consent__button">
                    {{ __('klatxt.analytics.decline') }}
                </button>

                <button type="submit"
                        name="entscheidung"
                        value="{{ AnalyticsConsent::GRANTED }}"
                        class="button button--quiet consent__button">
                    {{ __('klatxt.analytics.accept') }}
                </button>
            </form>
        </div>
    </aside>
@endif
