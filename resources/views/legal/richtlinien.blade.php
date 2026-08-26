{{--
    Community-Richtlinien.

    Kein zweiter Regelsatz neben den Nutzungsbedingungen, sondern dieselben
    Regeln in verständlicher Sprache. Wo beide etwas sagen, gelten die
    Nutzungsbedingungen - das steht unten auch so da.

    Die Zahlen kommen aus config/klatxt.php, nicht aus dem Fließtext: eine
    Grenze, die hier anders steht als die Validierung durchsetzt, wäre eine
    falsche Zusicherung.

    TODO(entscheidung): Die Abschnitte "was hier gut ankommt" und die Folgen
    eines Verstoßes sind Produktentscheidungen und gehören dir. Was hier
    steht, ist aus den bestehenden Regeln abgeleitet und erfindet nichts
    dazu - insbesondere keine Sanktionsstufen, die es im Code nicht gibt.
--}}
<x-legal-page title="richtlinien"
              description="Wie auf klatxt diskutiert wird - dieselben Regeln wie in den Nutzungsbedingungen, nur in kurz."
              :stand="'fassung '.$fassung">
    <h2 class="eyebrow">worum es hier geht</h2>
    <p class="body-text">
        klatxt zeigt, was strittig ist. der widerspruchsbalken misst
        umstrittenheit, nicht beliebtheit - ein beitrag, bei dem sich
        zustimmung und widerspruch die waage halten, steht deshalb oben und
        nicht unten. das ist der punkt der ganzen seite.
    </p>
    <p class="body-text">
        daraus folgt das meiste von selbst: widerspruch ist erwünscht,
        herabwürdigung nicht. der unterschied liegt nicht in der schärfe,
        sondern darin, ob du die aussage angreifst oder die person.
    </p>

    <h2 class="eyebrow">was hier gut ankommt</h2>
    <p class="body-text">
        eine these, die sich prüfen lässt. wer schreibt, woran seine aussage
        scheitern würde, bekommt bessere gegenrede als wer nur behauptet.
    </p>
    <p class="body-text">
        widerspruch mit begründung. „falsch" ist keine antwort, „falsch,
        weil" ist eine.
    </p>
    <p class="body-text">
        die eigene meinung ändern. das kostet hier nichts - es gibt keinen
        punktestand, keine ränge und keine bestenliste, die man dabei
        verlieren könnte.
    </p>

    <h2 class="eyebrow">was nicht geht</h2>
    <p class="body-text">
        rechtswidrige inhalte, beleidigungen und herabwürdigungen, aufrufe zu
        gewalt, das veröffentlichen fremder personenbezogener daten, werbung
        und automatisiert erzeugte massenbeiträge.
    </p>
    <p class="body-text">
        <strong>bewertungen manipulieren.</strong> mehrfachkonten, skripte,
        abgesprochene stimmen. der balken ist das einzige element, das diese
        plattform von anderen unterscheidet - wer ihn fälscht, nimmt allen
        anderen den grund, hier zu sein.
    </p>

    <h2 class="eyebrow">was klatxt nicht tut</h2>
    <p class="body-text">
        es gibt kein folgen von personen. abonnieren kannst du themen und
        diskussionen, nicht menschen. es gibt kein profilbild, keine punkte
        und keine ränge. an der stelle, an der andere plattformen ein bild
        setzen, steht hier die position im strang.
    </p>
    <p class="body-text">
        adressen im text bleiben roher text und werden nicht anklickbar.
        themen sind kuratiert, hashtags gibt es nicht.
    </p>

    <h2 class="eyebrow">wenn dir etwas auffällt</h2>
    <p class="body-text">
        rechtswidrige inhalte meldest du über „melden" unter dem beitrag
        oder der antwort - oder an die adresse im
        <a href="{{ route('legal.kontakt') }}" class="plain">kontakt</a>.
        das ist für inhalte gedacht, die gegen geltendes recht verstoßen -
        nicht für inhalte, denen du widersprichst. für widerspruch gibt es
        den balken und das antwortfeld.
    </p>
    <p class="body-text">
        wie eine meldung geprüft wird und was danach passiert, steht in den
        <a href="{{ route('legal.terms') }}" class="plain">nutzungsbedingungen</a>
        unter „moderation".
    </p>

    <h2 class="eyebrow">verhältnis zu den nutzungsbedingungen</h2>
    <p class="body-text">
        diese seite fasst zusammen und ist keine eigene rechtsgrundlage. wo
        sie und die
        <a href="{{ route('legal.terms') }}" class="plain">nutzungsbedingungen</a>
        etwas unterschiedlich sagen, gelten die nutzungsbedingungen.
    </p>
</x-legal-page>
