<x-layouts.app title="passwort vergessen">
    <h1 class="page-title">passwort vergessen</h1>

    <x-status/>

    <p class="page-intro">
        gib die adresse an, mit der du dich registriert hast. wir schicken
        einen link, mit dem du ein neues passwort setzen kannst.
    </p>

    <form method="POST" action="{{ route('password.email') }}" class="card">
        @csrf

        <x-field
            name="email"
            label="{{ __('klatxt.auth.email') }}"
            type="email"
            autocomplete="email"
        />

        <div class="form-actions">
            <button type="submit" class="button">link schicken</button>
            <a href="{{ route('login') }}" class="plain meta">zurueck zur anmeldung</a>
        </div>
    </form>
</x-layouts.app>
