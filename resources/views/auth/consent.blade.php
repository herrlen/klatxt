@php
    // Welcher Text zu welcher Route gehört. Die Fassung steht auf der Seite
    // selbst - hier nur der Weg dorthin, damit niemand zustimmen muss, ohne
    // gelesen haben zu können.
    $wege = [
        'terms' => route('legal.terms'),
        'privacy' => route('legal.datenschutz'),
    ];
@endphp

<x-layouts.app title="{{ __('klatxt.consent.title') }}">
    <h1 class="page-title">{{ __('klatxt.consent.title') }}</h1>

    <p class="page-intro">{{ __('klatxt.consent.intro') }}</p>

    @if ($errors->any())
        <div class="notice notice--warning" role="alert" aria-live="assertive">
            @foreach ($errors->all() as $fehler)
                <p>{{ $fehler }}</p>
            @endforeach
        </div>
    @endif

    <div class="card">
        <h2 class="eyebrow">{{ __('klatxt.consent.changed') }}</h2>

        @foreach ($offen as $dokument)
            <p class="body-text">
                <a href="{{ $wege[$dokument] }}" class="plain">
                    {{ __('klatxt.consent.documents.'.$dokument) }}
                </a>
                &middot;
                <span class="mono">fassung {{ App\Actions\RecordConsent::versionOf($dokument) }}</span>
            </p>

            {{-- Der Änderungshinweis wird von Hand gepflegt. Ist keiner
                 hinterlegt, steht das da - besser als ein erfundener Satz
                 darüber, was sich geändert habe. --}}
            <p class="body-text">
                {{ $aenderungen[$dokument] ?? __('klatxt.consent.unspecified') }}
            </p>
        @endforeach
    </div>

    <form method="POST" action="{{ route('consent.store') }}" class="card">
        @csrf

        <x-checkbox-field name="accepted">
            {{ __('klatxt.consent.accept') }}
        </x-checkbox-field>

        <div class="form-actions">
            <button type="submit" class="button">{{ __('klatxt.consent.submit') }}</button>

            {{-- Der Ausgang steht neben der Zustimmung, nicht versteckt
                 darunter: eine Einwilligung, deren Verweigerung keinen Weg
                 lässt, ist nach Art. 7 Abs. 3 DSGVO keine freiwillige.

                 Über das form-Attribut, weil ein Formular im Formular kein
                 gültiges HTML ist - der Knopf steht hier, gesendet wird das
                 Abmeldeformular darunter. --}}
            <button type="submit" form="abmelden" class="plain meta">
                {{ __('klatxt.consent.leave') }}
            </button>
        </div>
    </form>

    <form method="POST" action="{{ route('logout') }}" id="abmelden">
        @csrf
    </form>
</x-layouts.app>
