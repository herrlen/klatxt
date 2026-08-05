{{--
    Das Menü im Kopf.

    Als <details>/<summary> und nicht als Knopf mit Skript: Enter und Space
    öffnen und schließen es nativ, der Zustand steht im [open]-Attribut, und
    ohne JavaScript bleibt es bedienbar. Anmelden, abmelden, das eigene Konto
    und der Umschalter der Darstellung sind die Wege, ohne die man auf dieser
    Seite nicht weiterkommt - sie an ein Skript zu hängen wäre dieselbe
    Sackgasse wie ein Knopf, den erst JavaScript einfügt.

    Deshalb steht hier auch kein aria-expanded: Browser melden ein <summary>
    von sich aus als aufgeklappt oder zugeklappt. Ein zusätzliches Attribut
    wäre eine zweite Wahrheit, die beim ersten Umbau von der ersten abweicht.

    ESC schließt und gibt den Fokus zurück - das ergänzt resources/js/app.js,
    weil es das einzige Stück ist, das <details> nicht selbst mitbringt.

    Kein Bild, keine Initialen, kein Kreis (A3). Nur Text.
--}}
<details class="menu" data-menu>
    <summary class="menu__toggle">
        <span aria-hidden="true">&#8801;</span>
        <span class="visually-hidden">{{ __('klatxt.nav.menu') }}</span>
    </summary>

    <div class="menu__panel">
        {{-- Die Suche steht als erster Eintrag im Menue und nicht mehr im
             Kopf. Bewusst ohne autofocus: auf einem Telefon faehrt sonst
             beim Aufklappen die Tastatur hoch und verdeckt genau die
             Eintraege, wegen derer das Menue geoeffnet wurde. --}}
        <x-search-form :begriff="request()->query('q', '')" class="menu__search"/>

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="menu__item">{{ __('klatxt.auth.logout') }}</button>
            </form>

            <a href="{{ route('account.show') }}" class="menu__item">{{ __('klatxt.nav.profile') }}</a>

            {{-- Das Konto stand bis zum 5. August 2026 als sechster Reiter
                 über den eigenen Listen. Dort war es der einzige Reiter, der
                 keine Liste zeigt, sondern Einstellungen - und der sechste,
                 der die Reiterzeile auf einem schmalen Gerät in eine dritte
                 Reihe schob.

                 Es erscheint hier unter denselben Bedingungen wie "profil":
                 angemeldet, sonst gar nicht. Eine bestätigte Adresse
                 verlangt es nicht - Export und Löschung müssen auch einem
                 unbestätigten Konto offenstehen. --}}
            <a href="{{ route('account.show', ['reiter' => 'konto']) }}"
               class="menu__item">{{ __('klatxt.nav.account') }}</a>

            {{-- Schreiben erscheint erst mit bestätigter Adresse. Ein Link,
                 der nur zu einer Sperre führt, ist kein Angebot. --}}
            @if (auth()->user()->hasVerifiedEmail())
                <a href="{{ route('posts.create') }}" class="menu__item">{{ __('klatxt.nav.write') }}</a>
            @endif
        @else
            <a href="{{ route('login') }}" class="menu__item">{{ __('klatxt.auth.login') }}</a>
        @endauth

        <x-theme-switch/>
    </div>
</details>
