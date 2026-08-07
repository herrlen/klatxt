{{--
    Die eigene Sperre.

    Grund und Dauer stehen hier im Wortlaut und nicht nur in einer Mail: wer
    die Mail nicht mehr hat, stünde sonst vor einer Tür ohne Schild.

    Der Satz über das, was weiterhin geht, ist kein Trost, sondern eine
    Tatsache - eine Sperre nimmt das Schreibrecht, nicht die
    Betroffenenrechte.
--}}
<x-layouts.app title="{{ __('klatxt.suspension.title') }}">
    <h1 class="page-title">{{ __('klatxt.suspension.title') }}</h1>

    <div class="card">
        <h2 class="eyebrow">{{ __('klatxt.suspension.reason') }}</h2>
        <x-body-text :text="$grund"/>

        <p class="meta" style="margin-top: var(--space-md)">
            {{ $bis === null
                ? __('klatxt.suspension.permanent')
                : __('klatxt.suspension.until', ['datum' => $bis->format('d.m.Y')]) }}
        </p>
    </div>

    <p class="body-text">{{ __('klatxt.suspension.still_possible') }}</p>

    <p class="body-text">
        {{ __('klatxt.suspension.appeal') }}
    </p>

    <p class="body-text">
        <a href="{{ route('account.show') }}" class="plain">{{ __('klatxt.auth.account') }}</a>
        &middot;
        <a href="{{ route('legal.kontakt') }}" class="plain">kontakt</a>
        &middot;
        <a href="{{ route('legal.guidelines') }}" class="plain">richtlinien</a>
    </p>
</x-layouts.app>
