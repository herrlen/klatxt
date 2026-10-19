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
        <strong>folgen.</strong> wenn du einem konto folgst, wird gespeichert,
        wer wem folgt, und wann. sichtbar ist das ausschließlich für dich
        selbst - es gibt keine liste deiner abos, keine liste derer, die dir
        folgen, und keine zahl an einem profil. die angabe wird für nichts
        weiter verwendet: sie löst keine benachrichtigung aus, beeinflusst
        keine sortierung und keine empfehlung. mit der löschung eines der
        beiden konten verschwindet sie vollständig. rechtsgrundlage ist
        art. 6 abs. 1 lit. b dsgvo.
    </p>
    <p class="body-text">
        <strong>blockieren.</strong> wenn du ein konto blockierst, wird
        gespeichert, wer wen blockiert hat, und wann. sichtbar ist das
        ausschließlich für dich selbst: das blockierte konto erfährt nichts
        davon, und es gibt weder eine liste noch eine zahl. die angabe wird
        für nichts weiter verwendet - sie löst keine benachrichtigung aus,
        beeinflusst keine sortierung und keine empfehlung, und sie verändert
        keine bewertung: die stimme eines blockierten kontos zählt weiter.
        blockieren blendet für dich aus, es löscht nichts. mit der löschung
        eines der beiden konten verschwindet die angabe vollständig.
        rechtsgrundlage ist art. 6 abs. 1 lit. b dsgvo.
    </p>
    <p class="body-text">
        <strong>themen im abo.</strong> wenn du ein thema abonnierst, wird
        gespeichert, welches thema das ist und wann du das häkchen gesetzt
        hast. daraus entsteht einmal täglich eine mail mit den neuen
        beiträgen in diesen themen - gibt es nichts neues, kommt keine mail.
        rechtsgrundlage ist deine einwilligung nach art. 6 abs. 1 lit. a
        dsgvo; der zeitpunkt ist zugleich der nachweis nach art. 7 abs. 1.
        du kannst sie jederzeit widerrufen: über das häkchen in den
        einstellungen oder über den link am ende jeder dieser mails, ohne
        anmeldung und mit einem klick. mit dem widerruf verschwindet die
        angabe, mit der löschung deines kontos ebenfalls.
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

    @if (App\Support\AnalyticsOptOut::measurementConfigured())
        {{-- Beschreibt den Vorgang, nicht die Rechtslage. Ob cookiefreies,
             serverseitiges Zählen § 25 Abs. 1 TDDDG vollständig entgeht, ist
             nicht abschließend geklärt; das steht als TODO(entscheidung) in
             docs/matomo-betrieb.md und wird hier nicht behauptet. --}}
        <h2 class="eyebrow">reichweitenmessung</h2>
        <p class="body-text">
            klatxt zählt seitenaufrufe mit matomo. die instanz läuft auf einem
            eigenen server unter unserer kontrolle - <strong>es gibt keinen
            dritten anbieter, keine übermittlung in ein drittland und keinen
            auftragsverarbeiter für diese verarbeitung.</strong>
        </p>
        <p class="body-text">
            <strong>wie gezählt wird.</strong> die zählung passiert auf dem
            server, nicht in deinem browser. es wird <strong>kein cookie
            gesetzt</strong> und kein skript geladen; ohne javascript
            funktioniert sie genauso.
        </p>
        <p class="body-text">
            <strong>was gespeichert wird.</strong> die aufgerufene adresse,
            die verweisende seite, browser- und gerätekennung, spracheinstellung,
            zeitpunkt - und deine ip-adresse, deren hintere hälfte vorher auf
            null gesetzt wird. aus 198.51.100.42 wird 198.51.0.0, bevor der
            wert den server verlässt; bei ipv6 bleiben die ersten 48 bit
            stehen. das reicht, um das land grob zu bestimmen, aber nicht,
            um deinen anschluss zu erkennen.
        </p>
        <p class="body-text">
            <strong>was nicht gezählt wird.</strong> abrufe von
            suchmaschinen, überwachungsdiensten und skripten, seiten, die der
            browser nur vorab lädt, und aufrufe unter einer anderen adresse
            als klatxt.de. gezählt wird nur, was ein browser selbst als
            seitenaufruf kennzeichnet - sehr alte browser, die das nicht tun,
            zählen deshalb nicht mit.
        </p>
        <p class="body-text">
            <strong>was nicht gespeichert wird.</strong> keine verknüpfung mit
            deinem konto, keine nutzer-id, keine beitrags- oder
            kommentarinhalte und keine beitragstitel - übertragen wird der
            teil der adresse, der ohnehin in der adresszeile steht. keine
            heatmaps, keine sitzungsaufzeichnungen.
        </p>
        <p class="body-text">
            <strong>rechtsgrundlage</strong> ist unser berechtigtes interesse
            an einer groben reichweitenstatistik nach art. 6 abs. 1 lit. f
            dsgvo. dagegen kannst du jederzeit widersprechen.
        </p>
        <p class="body-text">
            <strong>widerspruch.</strong> unter
            <a href="{{ route('settings.show') }}" class="plain">einstellungen</a>
            schaltest du die zählung ab. das wirkt sofort und ohne konto; die
            entscheidung steht in einem cookie auf deinem gerät. wer
            „do not track" im browser gesetzt hat, wird ohnehin nicht gezählt.
        </p>
        <p class="body-text">
            <strong>speicherdauer</strong> und weitere betriebsangaben stehen
            in docs/matomo-betrieb.md im quelltext des projekts.
        </p>
    @endif

    <h2 class="eyebrow">was nicht passiert</h2>
    <p class="body-text">
        klatxt bindet keine externen ressourcen ein: keine schriften von
        einem fremden server, keine karten, keine videos, keine werbung.
        beim aufruf einer seite gehen anfragen ausschließlich an diese
        domain. es gibt kein nutzungsprofil über seiten hinweg und keine
        weitergabe zu werbezwecken.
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
