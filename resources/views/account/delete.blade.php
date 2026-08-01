<x-layouts.app title="konto loeschen">
    <h1 class="page-title">konto loeschen</h1>

    {{-- Was passiert, steht vor dem Formular und nicht im Kleingedruckten:
         die Anonymisierung stuetzt sich auf ein berechtigtes Interesse und
         muss deshalb transparent sein - nicht erst hinterher. --}}
    <div class="notice notice--warning" role="note">
        <p class="notice__title">was dabei passiert</p>
        <ul style="display: grid; gap: var(--space-sm)">
            <li>&mdash; konto, pseudonym und e-mail-adresse werden geloescht.</li>
            <li>&mdash; alle deine stimmen werden geloescht.</li>
            <li>&mdash; deine beitraege und kommentare bleiben ohne autorenangabe stehen.
                statt deines pseudonyms steht dort
                <span class="mono">{{ __('klatxt.deleted_author') }}</span>.</li>
            <li>&mdash; das laesst sich nicht rueckgaengig machen. auch nicht von uns.</li>
        </ul>
    </div>

    <p class="page-intro">
        beitraege bleiben stehen, weil sonst jeder strang zerfaellt, an dem
        du beteiligt warst - antworten anderer leute wuerden zusammenhanglos.
        moechtest du auch die texte weg haben, loesche sie einzeln, bevor du
        das konto loeschst.
    </p>

    <form method="POST" action="{{ route('account.destroy') }}" class="card">
        @csrf
        @method('DELETE')

        <x-field
            name="password"
            label="{{ __('klatxt.auth.password_current') }}"
            type="password"
            autocomplete="current-password"
            hint="zur sicherheit - damit ein offener browser nicht genuegt."
        />

        <div class="form-actions">
            <button type="submit" class="button button--destructive">
                konto endgueltig loeschen
            </button>
            <a href="{{ route('account.show') }}" class="plain meta">abbrechen</a>
        </div>
    </form>
</x-layouts.app>
