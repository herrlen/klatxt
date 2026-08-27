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

    {{--
        Die foermliche Benennung nach Art. 11 und 12 DSA.

        Sie fehlte bis zum 11. August 2026, obwohl die Oberflaeche das Wort
        "kontaktstelle" bereits benutzt - auf der Sperrseite und in den
        Bedingungen. Der Weg war nie verstellt, beide Stellen verlinken auf
        diese Seite; es fehlte der Begriff, auf den sie sich beziehen.

        Art. 11 Abs. 3 verlangt ausdruecklich die Angabe der Sprache. Ohne
        sie ist die Stelle benannt, aber nicht benutzbar.
    --}}
    <h2 class="eyebrow">kontaktstelle nach art. 11 und 12 dsa</h2>
    <p class="body-text">
        dieselbe adresse ist die zentrale kontaktstelle im sinne der
        verordnung (eu) 2022/2065 - für behörden nach art. 11 und für
        nutzerinnen und nutzer nach art. 12. es gibt keine zweite stelle
        und keinen anderen weg dorthin.
    </p>
    <p class="body-text">
        die verständigung läuft elektronisch und auf deutsch.
    </p>
    <p class="body-text">
        der anbieter ist in der union niedergelassen; ein vertreter nach
        art. 13 dsa ist deshalb nicht zu benennen. wer das prüfen will,
        findet die anschrift im
        <a href="{{ route('legal.impressum') }}" class="plain">impressum</a>.
    </p>

    <h2 class="eyebrow">rechtswidrige inhalte melden</h2>
    <p class="body-text">
        das ist der weg nach art. 16 der verordnung (eu) 2022/2065 (digital
        services act). ein konto brauchst du dafür nicht.
    </p>
    <p class="body-text">
        am schnellsten geht es über „melden" unter dem beitrag oder der
        antwort: dort ist die fundstelle schon eingetragen. wer lieber
        schreibt, nimmt die adresse oben - beide wege führen in dasselbe
        verfahren und werden gleich behandelt.
    </p>
    <p class="body-text">
        damit sich eine meldung per mail prüfen lässt, gehören drei angaben
        hinein:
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
