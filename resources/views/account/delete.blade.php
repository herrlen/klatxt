<x-layouts.app title="konto löschen">
    <h1 class="page-title">konto löschen</h1>

    {{-- Was passiert, steht vor dem Formular und nicht im Kleingedruckten:
         die Anonymisierung stützt sich auf ein berechtigtes Interesse und
         muss deshalb transparent sein - nicht erst hinterher. --}}
    <div class="notice notice--warning" role="note">
        <p class="notice__title">was dabei passiert</p>
        <ul style="display: grid; gap: var(--space-sm)">
            <li>&mdash; konto, pseudonym und e-mail-adresse werden gelöscht.</li>
            <li>&mdash; alle deine stimmen werden gelöscht.</li>
            <li>&mdash; deine beiträge und kommentare bleiben ohne autorenangabe stehen.
                statt deines pseudonyms steht dort
                <span class="mono">{{ __('klatxt.deleted_author') }}</span>.</li>
            <li>&mdash; das lässt sich nicht rückgängig machen. auch nicht von uns.</li>
        </ul>
    </div>

    <p class="page-intro">
        beiträge bleiben stehen, weil sonst jeder strang zerfällt, an dem
        du beteiligt warst - antworten anderer leute würden zusammenhanglos.
        möchtest du auch die texte weg haben, lösche sie einzeln, bevor du
        das konto löschst.
    </p>

    <form method="POST" action="{{ route('account.destroy') }}" class="card">
        @csrf
        @method('DELETE')

        <x-field
            name="password"
            label="{{ __('klatxt.auth.password_current') }}"
            type="password"
            autocomplete="current-password"
            hint="zur sicherheit - damit ein offener browser nicht genügt."
        />

        <div class="form-actions">
            <button type="submit" class="button button--destructive">
                konto endgültig löschen
            </button>
            <a href="{{ route('account.show') }}" class="plain meta">abbrechen</a>
        </div>
    </form>
</x-layouts.app>
