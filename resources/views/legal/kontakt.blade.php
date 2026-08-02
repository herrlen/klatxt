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

    <p class="body-text">
        wer klatxt betreibt, steht im
        <a href="{{ route('legal.impressum') }}" class="plain">impressum</a>.
    </p>
</x-legal-page>
