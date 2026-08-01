<x-layouts.app title="mein konto">
    <h1 class="page-title">mein konto</h1>

    <x-status/>

    <section class="card" aria-label="Kontodaten">
        <dl class="data-list">
            <dt>pseudonym</dt>
            <dd>{{ $user->pseudonym }}</dd>

            <dt>e-mail</dt>
            <dd>{{ $user->email }}</dd>

            <dt>bestaetigt</dt>
            <dd>
                @if ($user->hasVerifiedEmail())
                    ja
                @else
                    nein &middot;
                    <a href="{{ route('verification.notice') }}" class="plain">jetzt bestaetigen</a>
                @endif
            </dd>

            <dt>dabei seit</dt>
            <dd>{{ $user->joinedAt() }}</dd>

            <dt>beitraege</dt>
            <dd>{{ $user->posts()->count() }}</dd>

            <dt>kommentare</dt>
            <dd>{{ $user->comments()->count() }}</dd>
        </dl>
    </section>

    <section style="margin-top: var(--space-lg)" aria-label="Datenexport">
        <h2 class="page-title" style="font-size: 19px">meine daten</h2>

        <p class="page-intro">
            alles, was klatxt zu diesem konto gespeichert hat, als
            json-datei. auskunft nach art. 15 dsgvo und
            datenuebertragbarkeit nach art. 20 dsgvo in einem download.
        </p>

        <a href="{{ route('account.export') }}" class="button">daten herunterladen</a>
    </section>

    <section style="margin-top: var(--space-lg)" aria-label="Konto loeschen">
        <h2 class="page-title" style="font-size: 19px">konto loeschen</h2>

        <p class="page-intro">
            das konto verschwindet mitsamt e-mail-adresse und pseudonym.
            beitraege und kommentare bleiben ohne autorenangabe stehen,
            damit die diskussionen anderer nicht zerfallen.
        </p>

        <a href="{{ route('account.delete') }}" class="button button--quiet">
            konto loeschen
        </a>
    </section>

    <form method="POST" action="{{ route('logout') }}" style="margin-top: var(--space-xl)">
        @csrf
        <button type="submit" class="button button--quiet">abmelden</button>
    </form>
</x-layouts.app>
