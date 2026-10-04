@php
    $vollstaendig = ($betreiber['name'] ?? '') !== ''
        && ($betreiber['address'] ?? '') !== ''
        && ($betreiber['email'] ?? '') !== '';
@endphp

{{--
    Anbieterkennzeichnung nach § 5 DDG.

    Die Angaben kommen aus config/klatxt.php und stehen nicht im Template.
    Erfunden wird hier nichts: fehlt eine Pflichtangabe, sagt die Seite das,
    statt eine Adresse zu zeigen, die niemand geprüft hat. Ein Impressum mit
    Platzhaltern ist nicht unvollständig, sondern falsch.

    Die Sätze zur Streitbeilegung (§ 36 VSBG) sind der Wortlaut des
    Betreibers und stehen deshalb hier und nicht in der Konfiguration.
    Die Adresse der OS-Plattform ist roher Text, nicht anklickbar - wie
    jede Adresse bei klatxt.
--}}
<x-legal-page title="impressum"
              description="Anbieterkennzeichnung nach § 5 DDG für klatxt.">
    @unless ($vollstaendig)
        <div class="notice notice--warning" role="status">
            <p class="notice__title">angaben fehlen</p>
            <p>
                die pflichtangaben nach § 5 ddg sind noch nicht hinterlegt.
                sie stehen in <span class="mono">config/klatxt.php</span>
                unter <span class="mono">legal.operator</span>.
            </p>
        </div>
    @endunless

    <h2 class="eyebrow">angaben gemäß § 5 ddg</h2>
    @if (($betreiber['name'] ?? '') !== '')
        <p class="body-text">{{ $betreiber['name'] }}</p>
    @endif
    @if (($betreiber['address'] ?? '') !== '')
        {{-- Zeilenumbrüche kommen aus dem CSS und nicht aus nl2br: dafür
             gäbe es sonst ein {!! !!} auf einem Wert von außen. --}}
        <p class="body-text legal__address">{{ $betreiber['address'] }}</p>
    @endif
    @if (($betreiber['representative'] ?? '') !== '')
        <p class="body-text">Vertretungsberechtigte Geschäftsführerin: {{ $betreiber['representative'] }}</p>
    @endif

    @if (($betreiber['email'] ?? '') !== '')
        <h2 class="eyebrow">kontakt</h2>
        {{-- Roher Text, nicht anklickbar - wie jede Adresse bei klatxt. --}}
        <p class="body-text">{{ $betreiber['email'] }}</p>
    @endif

    @if (($betreiber['register_number'] ?? '') !== '')
        <h2 class="eyebrow">eintragung im handelsregister</h2>
        @if (($betreiber['register_court'] ?? '') !== '')
            <p class="body-text">Registergericht: {{ $betreiber['register_court'] }}</p>
        @endif
        <p class="body-text">Registernummer: {{ $betreiber['register_number'] }}</p>
    @endif

    @if (($betreiber['vat_id'] ?? '') !== '')
        <h2 class="eyebrow">umsatzsteuer-identifikationsnummer</h2>
        <p class="body-text">Umsatzsteuer-Identifikationsnummer gemäß § 27 a Umsatzsteuergesetz:</p>
        <p class="body-text">{{ $betreiber['vat_id'] }}</p>
    @endif

    <h2 class="eyebrow">eu-streitschlichtung</h2>
    <p class="body-text">
        Die Europäische Kommission stellt eine Plattform zur Online-Streitbeilegung
        (OS) bereit: https://ec.europa.eu/consumers/odr/.
    </p>

    <h2 class="eyebrow">verbraucherstreitbeilegung / universalschlichtungsstelle</h2>
    <p class="body-text">
        Zur Teilnahme an einem Streitbeilegungsverfahren vor einer
        Verbraucherschlichtungsstelle sind wir nicht verpflichtet und nicht bereit.
    </p>

    <h2 class="eyebrow">verantwortlich für den inhalt</h2>
    <p class="body-text">
        für die eigenen inhalte dieser seite ist der oben genannte anbieter
        verantwortlich. beiträge und antworten stammen von den jeweiligen
        konten und geben deren meinung wieder, nicht die des anbieters.
    </p>

    <h2 class="eyebrow">weiteres</h2>
    <p class="body-text">
        wie klatxt mit personenbezogenen daten umgeht, steht in der
        <a href="{{ route('legal.datenschutz') }}" class="plain">datenschutzerklärung</a>.
        was beim mitschreiben gilt, steht in den
        <a href="{{ route('legal.terms') }}" class="plain">nutzungsbedingungen</a>.
    </p>
</x-legal-page>
