<x-layouts.app title="anmelden">
    <h1 class="page-title">anmelden</h1>

    <x-status/>

    <form method="POST" action="{{ route('login') }}" class="card">
        @csrf

        <x-field
            name="email"
            label="{{ __('klatxt.auth.email') }}"
            type="email"
            autocomplete="email"
        />

        <x-field
            name="password"
            label="{{ __('klatxt.auth.password') }}"
            type="password"
            autocomplete="current-password"
        />

        <x-checkbox-field name="remember">
            angemeldet bleiben
        </x-checkbox-field>

        <div class="form-actions">
            <button type="submit" class="button">anmelden</button>
            <a href="{{ route('password.request') }}" class="plain meta">
                {{ __('klatxt.auth.forgot') }}
            </a>
            <a href="{{ route('register') }}" class="plain meta">konto anlegen</a>
        </div>
    </form>
</x-layouts.app>
