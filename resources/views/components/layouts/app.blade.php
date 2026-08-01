@props(['title' => null])
        <!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light">

    {{-- Die Marke wird immer klein geschrieben. --}}
    <title>{{ $title ? $title.' - klatxt' : 'klatxt' }}</title>

    {{--
        Keine externen Ressourcen: keine Web-Fonts, kein CDN, keine
        Remote-Assets. Alles kommt aus dem eigenen Build.
    --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<header class="masthead">
    <div class="masthead__inner">
        <a href="{{ route('posts.index') }}" class="plain">
            <x-wordmark/>
        </a>
        <nav class="meta" aria-label="Konto" style="display: flex; gap: var(--space-md)">
            @auth
                {{-- Schreiben erscheint erst mit bestaetigter Adresse. Ein
                     Link, der nur zu einer Sperre fuehrt, ist kein Angebot. --}}
                @if (auth()->user()->hasVerifiedEmail())
                    <a href="{{ route('posts.create') }}" class="plain">schreiben</a>
                @endif
                <a href="{{ route('account.show') }}" class="plain">{{ auth()->user()->pseudonym }}</a>
            @else
                <a href="{{ route('login') }}" class="plain">{{ __('klatxt.auth.login') }}</a>
            @endauth
        </nav>
    </div>
</header>

<main class="shell" style="padding-top: var(--space-lg); padding-bottom: var(--space-xl)">
    {{-- Die Bestaetigung einer Kontoloeschung. Sie erscheint auf der
         Startseite, weil das Konto in dem Moment schon weg ist und es
         keine Kontoseite mehr gibt, auf der sie stehen koennte. --}}
    @if (session('deletion_reference'))
        <div class="notice" role="status">
            <p class="notice__title">konto geloescht</p>
            <p>
                vorgangsnummer
                <span class="mono">{{ session('deletion_reference') }}</span>.
                notiere sie, falls du dich auf die loeschung beziehen willst -
                wir koennen sie dir nicht mehr zuordnen.
            </p>
        </div>
    @endif

    @auth
        {{-- Solange die Adresse nicht bestaetigt ist, bleibt das Konto stumm.
             Der Hinweis steht auf jeder Seite, nicht nur einmal nach der
             Registrierung - sonst geht er im ersten Klick unter. --}}
        @if (! auth()->user()->hasVerifiedEmail() && ! request()->routeIs('verification.*'))
            <div class="notice notice--warning" role="status">
                <p>
                    deine adresse ist noch nicht bestaetigt - bis dahin kannst du
                    lesen, aber nicht schreiben.
                    <a href="{{ route('verification.notice') }}" class="plain">
                        jetzt bestaetigen
                    </a>
                </p>
            </div>
        @endif
    @endauth

    {{ $slot }}
</main>
</body>
</html>
