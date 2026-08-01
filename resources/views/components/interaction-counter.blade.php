@props(['type', 'count' => 0])

{{--
    Ein InteractionCounter für die strukturierten Daten.

    Das ist der maschinenlesbare Gegenpart des Widerspruchsbalkens - und
    ausdrücklich NICHT AggregateRating. Ein Balken bei 62/38 ist keine
    Bewertung einer Sache, sondern eine Auszählung von Zustimmung und
    Widerspruch zu einer Meinung: es gibt kein bewertetes Objekt und keine
    Skala. Als Rating ausgezeichnet wären das Sterne unter einer
    Meinungsäußerung - falsch im Markup und falsch im Produkt.

    LikeAction  = Zustimmung
    DislikeAction = Widerspruch
    ReplyAction = Antworten

    Die Zahlen hier müssen mit den sichtbaren übereinstimmen. Weichen sie ab,
    ist das nicht nur ein Markup-Fehler, sondern ein Verstoß gegen die
    Ehrlichkeitsregel.
--}}
<span itemprop="interactionStatistic" itemscope itemtype="https://schema.org/InteractionCounter">
    <meta itemprop="interactionType" content="https://schema.org/{{ $type }}">
    <meta itemprop="userInteractionCount" content="{{ (int) $count }}">
</span>
