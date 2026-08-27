{{--
    Nutzungsbedingungen.

    Die Zahlen kommen aus config/klatxt.php - Mindestalter und
    Zeichengrenzen stehen dort einmal und gelten in Datenbank, Server und
    Oberfläche gleichermaßen (A7). Ein Rechtstext, der eine andere Grenze
    nennt als die Validierung durchsetzt, ist eine falsche Zusicherung.

    Der Nutzungsvorbehalt nach § 44b Abs. 3 UrhG steht hier und nicht nur in
    der robots.txt: maschinenlesbar erklärt werden muss er, aber die
    robots.txt allein ist keine rechtsgeschäftliche Erklärung.
--}}
<x-legal-page title="nutzungsbedingungen"
              description="Was beim Mitschreiben auf klatxt gilt: Konto, Inhalte, Rechte und Beendigung."
              :stand="'fassung '.$fassung">
    <h2 class="eyebrow">worum es geht</h2>
    <p class="body-text">
        klatxt ist eine meinungsplattform. jemand veröffentlicht eine these,
        andere antworten in strängen und bewerten mit zustimmung oder
        widerspruch. der widerspruchsbalken zeigt, wie umstritten etwas ist -
        nicht, wie beliebt.
    </p>

    <h2 class="eyebrow">konto</h2>
    <p class="body-text">
        du musst mindestens {{ $mindestalter }} jahre alt sein. art. 8 dsgvo
        setzt diese grenze; deutschland hat sie nicht abgesenkt. bestätigt
        wird das durch selbstauskunft beim registrieren.
    </p>
    <p class="body-text">
        du schreibst unter einem pseudonym. ein klarname wird nicht verlangt
        und soll auch nicht angegeben werden. dein zugang gehört dir allein -
        gib ihn nicht weiter.
    </p>

    <h2 class="eyebrow">was du schreibst</h2>
    <p class="body-text">
        ein beitrag hat einen titel zwischen {{ $grenzen['title']['min'] }}
        und {{ $grenzen['title']['max'] }} zeichen und einen text zwischen
        {{ $grenzen['post']['min'] }} und {{ $grenzen['post']['max'] }}
        zeichen. eine antwort liegt zwischen {{ $grenzen['comment']['min'] }}
        und {{ $grenzen['comment']['max'] }} zeichen. jeder beitrag gehört zu
        genau einem thema aus der kuratierten liste.
    </p>
    <p class="body-text">
        adressen im text bleiben roher text. klatxt macht daraus keinen link -
        sichtbar und kopierbar, aber nicht anklickbar.
    </p>
    <p class="body-text">
        nicht erlaubt sind: rechtswidrige inhalte, beleidigungen und
        herabwürdigungen, aufrufe zu gewalt, das veröffentlichen fremder
        personenbezogener daten, werbung und automatisiert erzeugte massen­
        beiträge. wer bewertungen manipuliert - durch mehrfachkonten oder
        skripte -, greift das einzige element an, das diese plattform
        ausmacht.
    </p>

    <h2 class="eyebrow">rechte an deinen texten</h2>
    <p class="body-text">
        deine texte gehören dir. damit klatxt sie anzeigen kann, räumst du
        dem anbieter ein einfaches, räumlich und zeitlich unbeschränktes
        recht ein, sie im rahmen der plattform zu speichern, anzuzeigen und
        über die suche auffindbar zu machen. eine übertragung darüber hinaus
        findet nicht statt.
    </p>
    <p class="body-text">
        <strong>nutzungsvorbehalt nach § 44b abs. 3 urhg.</strong> die
        nutzung der auf klatxt veröffentlichten inhalte für text- und
        data-mining zum training generativer modelle wird ausdrücklich
        vorbehalten. dieser vorbehalt gilt zusätzlich zu den angaben in der
        robots.txt.
    </p>

    <h2 class="eyebrow">bewerten</h2>
    <p class="body-text">
        pro konto und beitrag zählt genau eine stimme. dieselbe richtung
        erneut zu wählen nimmt sie zurück, die gegenrichtung wechselt sie.
        eine bewertung löst keine benachrichtigung aus, und es gibt keinen
        punktestand pro konto.
    </p>

    {{-- Art. 14 Abs. 1 DSA: die Angaben zu Moderation gehören in die
         Nutzungsbedingungen und nicht auf eine Unterseite. Was hier steht,
         beschreibt das Verfahren, das seit dem 6. August 2026 tatsächlich
         läuft - keine Absichtserklärung. --}}
    <h2 class="eyebrow">moderation</h2>
    <p class="body-text">
        rechtswidrige inhalte meldest du über „melden" unter dem beitrag
        oder der antwort - oder an die adresse, die im
        <a href="{{ route('legal.kontakt') }}" class="plain">kontakt</a>
        steht. das verfahren richtet sich nach art. 16 der verordnung (eu)
        2022/2065 (digital services act) und steht auch ohne konto offen.
        damit eine meldung geprüft werden kann, braucht sie die adresse des
        beitrags oder der antwort und eine begründung, was daran
        rechtswidrig ist. beim formular ist die fundstelle schon eingetragen.
    </p>
    <p class="body-text">
        du bekommst eine eingangsbestätigung mit einer vorgangsnummer und
        später die entscheidung mit begründung - so verlangt es art. 17 dsa.
    </p>
    <p class="body-text">
        geprüft wird von hand. es gibt keine automatisierte inhaltsprüfung
        und keine automatisierten entscheidungen. mögliche folgen sind das
        entfernen des inhalts oder die abweisung der meldung; jede
        entscheidung wird begründet und protokolliert.
    </p>
    <p class="body-text">
        gegen eine entscheidung kannst du dich an die im
        <a href="{{ route('legal.kontakt') }}" class="plain">kontakt</a>
        genannte adresse wenden. der weg zu den gerichten steht unabhängig
        davon offen. ein internes beschwerdemanagementsystem nach art. 20 dsa
        besteht nicht - kleinst- und kleinunternehmen sind davon nach art. 19
        dsa ausgenommen.
    </p>
    <p class="body-text">
        was im umgang miteinander gilt, steht kurz gefasst in den
        <a href="{{ route('legal.guidelines') }}" class="plain">richtlinien</a>.
    </p>

    <h2 class="eyebrow">beendigung</h2>
    <p class="body-text">
        du kannst dein konto jederzeit löschen; was dabei mit deinen texten
        geschieht, steht in der
        <a href="{{ route('legal.datenschutz') }}" class="plain">datenschutzerklärung</a>.
        der anbieter kann ein konto sperren oder inhalte entfernen, wenn
        gegen diese bedingungen verstoßen wird.
    </p>

    <h2 class="eyebrow">änderungen</h2>
    <p class="body-text">
        wird diese fassung geändert, wird beim nächsten anmelden erneut um
        zustimmung gebeten. welche fassung du akzeptiert hast, wird
        festgehalten.
    </p>
</x-legal-page>
