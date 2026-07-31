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
        <a href="{{ route('threads.index') }}" style="text-decoration: none">
            <x-wordmark/>
        </a>
        <nav class="meta">
            @auth
                <span>{{ auth()->user()->name }}</span>
            @endauth
        </nav>
    </div>
</header>

<main class="shell" style="padding-top: var(--space-lg); padding-bottom: var(--space-xl)">
    {{ $slot }}
</main>
</body>
</html>
