{{--
    Datenschutzerklärung.

    Jede Zahl und jede Frist hier stammt aus dem Code, nicht aus einer
    Vorlage: die sieben Tage kommen aus config/klatxt.php, die
    Anonymisierung beim Löschen aus App\Actions\DeleteUserAccount, der
    Umgang mit IP-Adressen aus App\Support\IpHash und
    App\Session\PseudonymousSessionHandler. Eine Erklärung, die etwas
    anderes zusichert als der Code tut, ist keine Formsache - sie ist eine
    falsche Zusicherung.

    Behauptet wird nichts, was nicht nachprüfbar ist. Deshalb steht hier
    kein Satz über einen Auftragsverarbeitungsvertrag: dass er geschlossen
    ist, geht aus dem Repo nicht hervor (docs/drittdienste.md führt ihn als
    offen). Genannt wird der Auftragsverarbeiter, nicht der Vertragsstand.

    TODO(entscheidung): AVV mit Mittwald abschließen und diesen Abschnitt
    danach ergänzen.
--}}
<x-legal-page title="datenschutz"
              description="Welche personenbezogenen Daten klatxt verarbeitet, wozu, wie lange und welche Rechte du hast."
              :stand="'fassung '.$fassung">
    <h2 class="eyebrow">verantwortlicher</h2>
    <p class="body-text">
        verantwortlich nach art. 4 nr. 7 dsgvo ist der anbieter, der im
        <a href="{{ route('legal.impressum') }}" class="plain">impressum</a>
        genannt ist.
    </p>

    <h2 class="eyebrow">was gespeichert wird</h2>
    <p class="body-text">
        <strong>konto.</strong> pseudonym, e-mail-adresse und ein
        passwort-hash. einen klarnamen verlangt klatxt nicht. die adresse
        dient der anmeldung, der bestätigung und dem zurücksetzen des
        passworts; ohne bestätigte adresse kannst du lesen und bewerten,
        aber nicht schreiben. rechtsgrundlage ist art. 6 abs. 1 lit. b dsgvo.
    </p>
    <p class="body-text">
        <strong>inhalte.</strong> beiträge, antworten und bewertungen samt
        zeitpunkt. sie sind öffentlich - das ist der zweck der plattform.
        rechtsgrundlage ist art. 6 abs. 1 lit. b dsgvo.
    </p>
    <p class="body-text">
        <strong>sitzung.</strong> ein sitzungs-cookie hält dich angemeldet.
        die darstellung - hell oder dunkel - steht in einem zweiten cookie
        (<span class="mono">{{ App\Http\Controllers\ThemeController::COOKIE }}</span>).
        beide sind technisch notwendig und brauchen keine einwilligung.
    </p>
    <p class="body-text">
        <strong>einwilligungen.</strong> beim registrieren wird festgehalten,
        welche fassung der nutzungsbedingungen und der datenschutzerklärung
        du akzeptiert hast. art. 7 abs. 1 dsgvo legt diese nachweispflicht
        beim anbieter ab.
    </p>

    <h2 class="eyebrow">ip-adressen</h2>
    <p class="body-text">
        ip-adressen werden nicht im wortlaut gespeichert. sie werden mit
        einem geheimen, anwendungsweiten schlüssel gehasht, bevor sie in die
        datenbank gelangen - das gilt für die sitzungstabelle ebenso wie für
        den nachweis einer einwilligung. der hash im einwilligungsnachweis
        wird nach {{ $ipTage }} tagen geleert; der nachweis selbst bleibt
        ohne ihn bestehen.
    </p>
    <p class="body-text">
        zweck ist die abwehr von missbrauch: gleiche herkunft bleibt
        erkennbar, ohne dass die herkunft selbst gespeichert wäre.
        rechtsgrundlage ist art. 6 abs. 1 lit. f dsgvo.
    </p>

    @if (App\Support\AnalyticsConsent::featureEnabled())
        {{-- Steht nur da, wenn die Messung eingeschaltet ist. Ein Abschnitt
             über eine Verarbeitung, die nicht stattfindet, ist keine
             Vorsicht, sondern eine falsche Angabe. --}}
        <h2 class="eyebrow">reichweitenmessung</h2>
        <p class="body-text">
            wenn du zustimmst, misst google analytics 4, welche seiten
            aufgerufen werden. ohne deine zustimmung wird kein google-skript
            geladen und keine verbindung zu google aufgebaut - nicht
            „geladen, aber stumm", sondern gar nicht.
        </p>
        <p class="body-text">
            <strong>anbieter.</strong> google ireland limited, gordon house,
            barrow street, dublin 4, irland. die daten werden auch in den usa
            verarbeitet. grundlage dafür ist das eu-us data privacy framework,
            ergänzt um standardvertragsklauseln.
        </p>
        <p class="body-text">
            <strong>was übermittelt wird.</strong> gekürzte ip-adresse, geräte-
            und browserkennung, verweisende seite, die aufgerufene adresse und
            der zeitpunkt. <strong>keine beitrags- oder kommentarinhalte</strong>
            und keine beitragstitel als freitext - übermittelt wird der teil
            der adresse, der ohnehin in der adresszeile steht.
        </p>
        <p class="body-text">
            <strong>was abgeschaltet ist.</strong> keine nutzer-id, keine
            zusammenführung über geräte hinweg, keine google-signale, keine
            werbefunktionen, keine demografie- oder interessenberichte. die
            werbebezogenen einwilligungsparameter stehen dauerhaft auf
            „abgelehnt".
        </p>
        <p class="body-text">
            <strong>rechtsgrundlage.</strong> deine einwilligung nach
            art. 6 abs. 1 lit. a dsgvo in verbindung mit § 25 abs. 1 tdddg.
        </p>
        <p class="body-text">
            <strong>widerruf.</strong> jederzeit über den link im fuß jeder
            seite oder unter „mein konto". der widerruf wirkt sofort für die
            zukunft; die rechtmäßigkeit der bis dahin erfolgten verarbeitung
            bleibt davon unberührt.
        </p>
        <p class="body-text">
            <strong>deine entscheidung</strong> steht in einem
            first-party-cookie mit zustand, zeitpunkt und der fassung des
            textes, dem du zugestimmt hast. ändert sich der text, wird neu
            gefragt. der cookie läuft nach
            {{ config('analytics.consent.lifetime_days') }} tagen ab.
        </p>
    @endif

    <h2 class="eyebrow">was nicht passiert</h2>
    <p class="body-text">
        klatxt bindet keine schriften von einem fremden server ein, keine
        karten, keine videos, keine werbung.
        @if (App\Support\AnalyticsConsent::featureEnabled())
            außer der oben genannten reichweitenmessung - und die nur mit
            deiner zustimmung - gehen beim aufruf einer seite alle anfragen
            ausschließlich an diese domain.
        @else
            beim aufruf einer seite gehen anfragen ausschließlich an diese
            domain.
        @endif
        es gibt kein nutzungsprofil über seiten hinweg und keine weitergabe
        zu werbezwecken.
    </p>

    <h2 class="eyebrow">auftragsverarbeiter</h2>
    <p class="body-text">
        die anwendung läuft bei der mittwald cm service gmbh &amp; co. kg in
        deutschland. dort liegen server, datenbank und mailversand. weitere
        auftragsverarbeiter gibt es nicht.
    </p>

    <h2 class="eyebrow">löschung deines kontos</h2>
    <p class="body-text">
        du kannst dein konto jederzeit selbst löschen. dabei werden
        e-mail-adresse, pseudonym und passwort entfernt, deine bewertungen
        werden gelöscht und die betroffenen zähler neu ausgezählt.
    </p>
    <p class="body-text">
        <strong>deine beiträge und antworten bleiben stehen, aber
        anonymisiert.</strong> die verknüpfung zu deinem konto wird
        aufgehoben und dein pseudonym nirgends aufbewahrt. der grund: eine
        antwort, die auf deinen text bezug nimmt, wäre ohne ihn nicht mehr
        verständlich - und die menschen, die geantwortet haben, wollen ihre
        eigenen texte behalten. das stützt sich auf das berechtigte
        interesse an der nachvollziehbarkeit öffentlicher diskussionen
        (art. 6 abs. 1 lit. f dsgvo).
    </p>
    <p class="body-text">
        zur löschung erhältst du eine vorgangsnummer. sie ist die einzige
        möglichkeit, dich später auf den vorgang zu beziehen - danach können
        wir dich nicht mehr zuordnen.
    </p>

    <h2 class="eyebrow">deine rechte</h2>
    <p class="body-text">
        auskunft (art. 15), berichtigung (art. 16), löschung (art. 17),
        einschränkung (art. 18), datenübertragbarkeit (art. 20) und
        widerspruch (art. 21) dsgvo. auskunft und datenübertragbarkeit
        bekommst du ohne umweg: unter „mein konto" liegt ein download mit
        allen daten, die zu deinem konto gespeichert sind.
    </p>
    <p class="body-text">
        außerdem steht dir eine beschwerde bei einer aufsichtsbehörde zu
        (art. 77 dsgvo). zuständig ist die behörde an deinem wohnsitz oder
        am sitz des anbieters.
    </p>
</x-legal-page>
