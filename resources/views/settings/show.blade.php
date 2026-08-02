<x-layouts.app :title="__('klatxt.settings.title')" :indexable="false">
    <x-status/>

    <x-breadcrumb :stationen="[
        ['name' => 'klatxt', 'url' => url('/')],
        ['name' => __('klatxt.settings.title'), 'url' => url()->current()],
    ]" :aktuell="false"/>

    <article class="legal">
        <h1 class="title-thread">{{ __('klatxt.settings.title') }}</h1>

        @if ($messungMoeglich)
            {{-- Ein Widerspruch, keine Einwilligung: gemessen wird cookiefrei
                 und serverseitig, und wer das nicht will, schaltet es hier
                 ab. Ein Formular, kein Skript - der Weg muss auch ohne
                 JavaScript offenstehen. --}}
            <h2 class="eyebrow">{{ __('klatxt.settings.measurement') }}</h2>

            <p class="body-text">{{ __('klatxt.settings.measurement_body') }}</p>

            <p class="meta">
                {{ $widerspruch
                    ? __('klatxt.settings.measurement_is_off')
                    : __('klatxt.settings.measurement_is_on') }}
            </p>

            <form method="POST" action="{{ route('settings.update') }}" style="margin-top: var(--space-sm)">
                @csrf
                <input type="hidden" name="messung" value="{{ $widerspruch ? 'an' : 'aus' }}">

                <button type="submit" class="button button--quiet">
                    {{ $widerspruch
                        ? __('klatxt.settings.measurement_allow')
                        : __('klatxt.settings.measurement_deny') }}
                </button>
            </form>

            <p class="body-text" style="margin-top: var(--space-md)">
                <a href="{{ route('legal.datenschutz') }}" class="plain">
                    {{ __('klatxt.settings.measurement_details') }}
                </a>
            </p>
        @else
            <h2 class="eyebrow">{{ __('klatxt.settings.measurement') }}</h2>
            <p class="body-text">{{ __('klatxt.settings.measurement_none') }}</p>
        @endif

        <h2 class="eyebrow">{{ __('klatxt.settings.account') }}</h2>
        <p class="body-text">
            {{ __('klatxt.settings.account_body') }}
            <a href="{{ route('account.show') }}" class="plain">{{ __('klatxt.auth.account') }}</a>
        </p>
    </article>
</x-layouts.app>
