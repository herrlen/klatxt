<x-layouts.app title="neues passwort">
    <h1 class="page-title">neues passwort</h1>

    <form method="POST" action="{{ route('password.update') }}" class="card">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-field
            name="email"
            label="{{ __('klatxt.auth.email') }}"
            type="email"
            :value="$email"
            autocomplete="email"
        />

        <x-field
            name="password"
            label="{{ __('klatxt.auth.password') }}"
            type="password"
            autocomplete="new-password"
            hint="mindestens 10 zeichen."
        />

        <x-field
            name="password_confirmation"
            label="{{ __('klatxt.auth.password_repeat') }}"
            type="password"
            autocomplete="new-password"
        />

        <div class="form-actions">
            <button type="submit" class="button">passwort setzen</button>
        </div>
    </form>
</x-layouts.app>
