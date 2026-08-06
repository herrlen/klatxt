@php
    // Die Grenzen kommen aus config/klatxt.php, damit Hinweistext und
    // Validierung nicht auseinanderlaufen können.
    $min = config('klatxt.account.pseudonym.min');
    $max = config('klatxt.account.pseudonym.max');
    $minAge = config('klatxt.account.min_age');
@endphp

<x-layouts.app title="konto anlegen">
    <h1 class="page-title">konto anlegen</h1>

    {{-- Abgelaufener oder verbrauchter Einladungslink: sagt es und lässt
         den normalen Weg offen, statt lautlos hier zu landen. --}}
    @if (session('status'))
        <p class="notice" role="status" aria-live="polite">{{ session('status') }}</p>
    @endif

    @if ($eingeladen)
        <p class="notice" role="status">{{ __('klatxt.invitation.welcome') }}</p>
    @endif

    <p class="page-intro">
        klatxt kennt nur ein pseudonym. kein klarname, kein geburtsdatum,
        keine adresse, kein profilbild - wir fragen nichts ab, was wir
        nicht brauchen.
    </p>

    <form method="POST" action="{{ route('register') }}" class="card">
        @csrf

        <x-field
            name="pseudonym"
            label="{{ __('klatxt.auth.pseudonym') }}"
            autocomplete="username"
            hint="{{ $min }} bis {{ $max }} zeichen, kleinbuchstaben, ziffern, binde- und unterstrich. steht unter jedem deiner beiträge."
        />

        <x-field
            name="email"
            label="{{ __('klatxt.auth.email') }}"
            type="email"
            autocomplete="email"
            hint="nur für anmeldung, benachrichtigungen und passwort-reset. nie öffentlich sichtbar."
        />

        <x-field
            name="password"
            label="{{ __('klatxt.auth.password') }}"
            type="password"
            autocomplete="new-password"
            hint="mindestens 10 zeichen. länge hilft mehr als sonderzeichen."
        />

        <x-field
            name="password_confirmation"
            label="{{ __('klatxt.auth.password_repeat') }}"
            type="password"
            autocomplete="new-password"
        />

        <x-checkbox-field name="age_confirmed">
            ich bin mindestens {{ $minAge }} jahre alt.
        </x-checkbox-field>

        {{-- Beide Dokumente sind jetzt verlinkt. Eine Zustimmung zu einem
             Text, den man nicht aufrufen kann, ist keine informierte
             Einwilligung - und die Fassung, die hier akzeptiert wird, wird
             festgehalten. --}}
        <x-checkbox-field name="terms_accepted">
            ich habe die
            <a href="{{ route('legal.terms') }}" class="plain">nutzungsbedingungen</a>
            und die
            <a href="{{ route('legal.datenschutz') }}" class="plain">datenschutzerklärung</a>
            gelesen und stimme ihnen zu.
        </x-checkbox-field>

        <div class="form-actions">
            <button type="submit" class="button">konto anlegen</button>
            <a href="{{ route('login') }}" class="plain meta">ich habe schon ein konto</a>
        </div>
    </form>
</x-layouts.app>
