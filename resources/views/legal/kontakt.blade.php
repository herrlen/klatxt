{{--
    Kontakt.

    Bewusst kein Formular: ein Kontaktformular verarbeitet personenbezogene
    Daten, braucht Spam-Schutz und eine eigene Aufbewahrungsfrist. Eine
    Adresse tut dasselbe, ohne dass klatxt dafür etwas speichern muss.

    Die Adresse steht als roher Text, nicht als mailto-Link - wie jede
    Adresse auf dieser Seite (A3).
--}}
<x-legal-page title="kontakt"
              description="Wie du klatxt erreichst - und welcher Weg für welches Anliegen der richtige ist.">
    @if (($betreiber['email'] ?? '') !== '')
        <h2 class="eyebrow">e-mail</h2>
        <p class="body-text">{{ $betreiber['email'] }}</p>
    @else
        <div class="notice notice--warning" role="status">
            <p class="notice__title">adresse fehlt</p>
            <p>
                die kontaktadresse ist noch nicht hinterlegt. sie steht in
                <span class="mono">config/klatxt.php</span> unter
                <span class="mono">legal.operator</span>.
            </p>
        </div>
    @endif

    <h2 class="eyebrow">was ohne umweg geht</h2>
    <p class="body-text">
        <strong>auskunft über deine daten.</strong> unter „mein konto" liegt
        ein download mit allem, was zu deinem konto gespeichert ist - auskunft
        nach art. 15 und datenübertragbarkeit nach art. 20 dsgvo. dafür
        braucht es keine anfrage.
    </p>
    <p class="body-text">
        <strong>konto löschen.</strong> ebenfalls unter „mein konto", ohne
        rückfrage und ohne wartezeit.
    </p>
    <p class="body-text">
        <strong>passwort vergessen.</strong> über
        <a href="{{ route('password.request') }}" class="plain">passwort vergessen</a>
        auf der anmeldeseite.
    </p>

    <h2 class="eyebrow">wofür die adresse gedacht ist</h2>
    <p class="body-text">
        rechtliche anliegen, hinweise auf rechtswidrige inhalte, fragen zum
        datenschutz, die der export nicht beantwortet - und alles andere,
        wofür es in der oberfläche keinen weg gibt.
    </p>

    <h2 class="eyebrow">rechtswidrige inhalte melden</h2>
    <p class="body-text">
        das ist der weg nach art. 16 der verordnung (eu) 2022/2065 (digital
        services act). ein konto brauchst du dafür nicht. bis zum
        8. august 2026 stand dafür ein formular unter jedem beitrag; seitdem
        läuft es über diese adresse.
    </p>
    <p class="body-text">
        damit sich eine meldung prüfen lässt, gehören drei angaben hinein:
    </p>
    <p class="body-text">
        <strong>die adresse des beitrags</strong> oder der antwort - die
        vollständige web-adresse aus der adresszeile, damit die stelle
        eindeutig ist.
    </p>
    <p class="body-text">
        <strong>eine begründung</strong>, was daran rechtswidrig ist. nicht,
        was dir daran nicht passt: widerspruch gehört in den thread und auf
        den balken, nicht in eine meldung.
    </p>
    <p class="body-text">
        <strong>eine adresse für die rückmeldung</strong>. du bekommst eine
        eingangsbestätigung mit vorgangsnummer und danach die entscheidung
        mit begründung, wie art. 17 dsa es verlangt.
    </p>

    <p class="body-text">
        wer klatxt betreibt, steht im
        <a href="{{ route('legal.impressum') }}" class="plain">impressum</a>.
    </p>
</x-legal-page>
