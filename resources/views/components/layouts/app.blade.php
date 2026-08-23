@props([
    'title' => null,
    'description' => null,
    'canonical' => null,
    'indexable' => true,
    'ogType' => 'website',
    'ogImage' => null,
    'schema' => null,

    /*
     * Rendert die Seite eine Liste eigener Bloecke - Beitraege, Kommentare,
     * bewertete Zeilen? Dann traegt der graue Grund zwischen ihnen, und der
     * Inhaltsbereich bekommt keine eigene Flaeche. Jede andere Seite ist
     * genau ein Block.
     */
    'listing' => false,
])

@php
    use App\Http\Controllers\ThemeController;
    use App\Support\Schema;
    use App\Support\Seo;

    /*
     * Die gewählte Darstellung kommt aus dem Cookie und steht damit im
     * html-Element, bevor die erste Zeile das Haus verlässt. Kein
     * Inline-Skript, keine Nonce, kein Aufblitzen der falschen Fassung.
     *
     * Ohne Wahl bleibt das Attribut weg - dann entscheidet
     * prefers-color-scheme in tokens.css.
     */
    $darstellung = ThemeController::current(request());

    $seitentitel = Seo::title($title);
    $kanonisch = $canonical ?? Seo::canonical();

    // Organisation und Website stehen auf jeder Seite, nicht nur auf der
    // Startseite. Der Name ist ein kleingeschriebenes Kunstwort dicht an
    // einem gebräuchlichen deutschen Wort - ohne wiederholtes Entitätssignal
    // ordnen Suchsysteme Aussagen der falschen Sache zu.
    $knoten = array_merge([Schema::organization(), Schema::website()], (array) $schema);
@endphp
        <!DOCTYPE html>
<html lang="de" @if ($darstellung) data-theme="{{ $darstellung }}" @endif>
<head>
    <meta charset="utf-8">
    {{-- interactive-widget: die Bildschirmtastatur soll den sichtbaren
         Bereich verkleinern, statt sich darueberzulegen. Ohne das steht das
         fokussierte Feld rechnerisch im Viewport und ist trotzdem verdeckt -
         scrollIntoView scrollt dann an die falsche Stelle. --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Beide Fassungen gibt es; welche gilt, steht in tokens.css am
         :root beziehungsweise am data-theme. --}}
    <meta name="color-scheme" content="light dark">

    {{-- Die Marke wird immer klein geschrieben. --}}
    <title>{{ $seitentitel }}</title>

    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif

    {{--
        Genau eine kanonische Adresse je Seite. Sortier- und Seitenparameter
        erzeugen keine eigene Seite, sondern dieselbe Liste in anderer
        Reihenfolge - ihr Canonical zeigt deshalb auf die parameterlose Form.
    --}}
    <link rel="canonical" href="{{ $kanonisch }}">

    {{--
        Kein nosnippet und kein enges max-snippet: eine Seite muss indexiert
        UND snippet-fähig sein, um in generativen Suchfunktionen überhaupt
        auftauchen zu können. "noindex, follow" statt "nofollow", damit eine
        dünne Seite kein Sackgassen-Knoten wird.
    --}}
    <meta name="robots" content="{{ Seo::robots((bool) $indexable) }}">

    {{-- Der 400er-Schnitt trägt den Fließtext und steht im kritischen Pfad.
         Die anderen beiden holt der Browser erst, wenn er sie braucht. --}}
    <link rel="preload" href="{{ asset('fonts/ibm-plex-mono-400.woff2') }}"
          as="font" type="font/woff2" crossorigin>

    {{--
        Nachweise für Google Search Console und Bing Webmaster Tools.

        Ohne hinterlegten Wert steht hier nichts: ein leeres
        verification-Tag behauptet einen Nachweis, den niemand führen kann.
        Der Weg über ein Meta-Tag ist der einzige, der ohne Zugriff auf die
        DNS-Zone auskommt und ein Deployment überlebt.
    --}}
    @if (config('seo.verification.google'))
        <meta name="google-site-verification" content="{{ config('seo.verification.google') }}">
    @endif
    @if (config('seo.verification.bing'))
        <meta name="msvalidate.01" content="{{ config('seo.verification.bing') }}">
    @endif

    {{--
        Open Graph. Bei einer Plattform ohne klickbare Links ist die geteilte
        Vorschau das einzige Verbreitungsmittel, das es gibt.

        Seit dem 16. August 2026 trägt ein Beitrag eine serverseitig
        gezeichnete Balkengrafik. Sie kommt aus derselben Schrift und
        denselben Farbtoken wie die Seite und enthält bewusst kein
        Pseudonym: ein OG-Bild wird von Messengern dauerhaft
        zwischengespeichert, außerhalb jeder Löschfrist, die klatxt zusagen
        kann.

        Ohne Bild bleibt die Karte "summary" - eine große Karte ohne Bild
        sieht kaputt aus.
    --}}
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:site_name" content="klatxt">
    <meta property="og:locale" content="de_DE">
    <meta property="og:title" content="{{ $title ?? 'klatxt' }}">
    <meta property="og:url" content="{{ $kanonisch }}">
    @if ($description)
        <meta property="og:description" content="{{ $description }}">
    @endif
    @if ($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
        <meta property="og:image:width" content="{{ \App\Support\OgImage::WIDTH }}">
        <meta property="og:image:height" content="{{ \App\Support\OgImage::HEIGHT }}">
        <meta name="twitter:card" content="summary_large_image">
    @else
        <meta name="twitter:card" content="summary">
    @endif

    {{--
        Keine externen Ressourcen: keine Web-Fonts, kein CDN, kein
        Remote-Assets. Alles kommt aus dem eigenen Build.
    --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Nonce, weil die CSP kein 'unsafe-inline' für Skripte kennt. Ein
         ld+json-Block ist für den Browser ein Skriptelement wie jedes
         andere und würde ohne sie verworfen. --}}
    <script type="application/ld+json"
            nonce="{{ \App\Support\Nonce::value() }}">{!! Schema::graph($knoten) !!}</script>
</head>
<body>
<header class="masthead">
    <div class="masthead__inner">
        <a href="{{ route('posts.index') }}" class="plain">
            <x-wordmark/>
        </a>

        <nav class="meta" aria-label="Konto">
            <x-account-menu/>
        </nav>
    </div>

    {{--
        Die Anrede unter der Wortmarke. Steht auf jeder Seite.

        Auf der Startseite als h1: dort ist sie die einzige Überschrift, die
        es gibt. Überall sonst als Absatz - eine Beitragsseite hat ihre
        erste Überschrift bereits, und das ist die These. Zwei h1 wären
        keine Betonung, sondern ein Gleichstand zwischen der Anrede und dem,
        worum es geht.
    --}}
    <div class="hero">
        @if (request()->routeIs('posts.index'))
            <h1 class="hero__subline">{{ __('klatxt.home.subline') }}</h1>
        @else
            <p class="hero__subline">{{ __('klatxt.home.subline') }}</p>
        @endif
    </div>
</header>

<main class="shell {{ $listing ? 'shell--listing' : 'shell--card' }}">
    {{-- Die Bestätigung einer Kontolöschung. Sie erscheint auf der
         Startseite, weil das Konto in dem Moment schon weg ist und es
         keine Kontoseite mehr gibt, auf der sie stehen könnte. --}}
    @if (session('deletion_reference'))
        <div class="notice" role="status">
            <p class="notice__title">konto gelöscht</p>
            <p>
                vorgangsnummer
                <span class="mono">{{ session('deletion_reference') }}</span>.
                notiere sie, falls du dich auf die löschung beziehen willst -
                wir können sie dir nicht mehr zuordnen.
            </p>
        </div>
    @endif

    @auth
        {{-- Solange die Adresse nicht bestätigt ist, bleibt das Konto stumm.
             Der Hinweis steht auf jeder Seite, nicht nur einmal nach der
             Registrierung - sonst geht er im ersten Klick unter. --}}
        @if (! auth()->user()->hasVerifiedEmail() && ! request()->routeIs('verification.*'))
            <div class="notice notice--warning" role="status">
                <p>
                    deine adresse ist noch nicht bestätigt - bis dahin kannst du
                    lesen, aber nicht schreiben.
                    <a href="{{ route('verification.notice') }}" class="plain">
                        jetzt bestätigen
                    </a>
                </p>
            </div>
        @endif
    @endauth

    {{ $slot }}
</main>

{{--
    Der Fuß trägt die interne Struktur.

    Das ist kein Ziergriff: weil Nutzer-URLs nicht klickbar sind und es weder
    Folgen noch Hashtags gibt, entstehen interne Links ausschließlich durch
    die Plattform selbst. Ohne die Themenübersicht wäre die Domain eine flache
    Liste und jeder Thread nach ein paar Tagen nur noch über die Sitemap
    erreichbar.
--}}
<footer class="masthead" style="margin-top: var(--space-xl)">
    {{-- Themen zuerst: das ist der Weg weiter in den Bestand. Die
         Rechtstexte stehen dahinter, weil sie gesucht werden, wenn man sie
         braucht, und sonst nicht. Umbruch statt Quetschung - auf 430 px
         passen fünf Einträge nicht in eine Zeile. --}}
    <nav class="meta shell footer-nav" aria-label="Übersicht">
        <a href="{{ route('topics.index') }}" class="plain">themen</a>
        <a href="{{ route('legal.guidelines') }}" class="plain">richtlinien</a>
        <a href="{{ route('legal.datenschutz') }}" class="plain">datenschutz</a>
        <a href="{{ route('legal.terms') }}" class="plain">nutzungsbedingungen</a>
        <a href="{{ route('legal.impressum') }}" class="plain">impressum</a>
        <a href="{{ route('legal.kontakt') }}" class="plain">kontakt</a>
        <a href="{{ route('settings.show') }}" class="plain">{{ __('klatxt.settings.title') }}</a>
    </nav>
</footer>
</body>
</html>
