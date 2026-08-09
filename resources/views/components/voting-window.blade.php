@props(['closesAt' => null, 'closed' => false, 'seite' => null])

{{--
    Wann die Bewertung schließt - oder dass sie geschlossen ist.

    Die Grundlage ist immer ein serverseitig gerendertes <time> mit dem
    Endzeitpunkt aus der Datenbank. Ohne JavaScript steht dort eine
    vollständige, lesbare Angabe; die Anzeige wartet nie auf ein Skript und
    ist nie leer.

    Nach E7 in der Fassung vom 8. August 2026: die Frist ist echt,
    serverseitig gesetzt, für alle Betrachter identisch und startet pro
    Besucher nicht neu. Deshalb nennt der Server einen Zeitpunkt und keine
    Restdauer - eine Restdauer im HTML wäre schon nach einer Sekunde falsch,
    und im Cache erst recht. Erst das Modul in app.js macht daraus eine
    laufende Angabe, sekündlich.

    Keine aria-live-Region: eine Sprachausgabe, die jede Minute die
    Restzeit ansagt, ist unbenutzbar (E6). Vorlesbar ist die Angabe
    trotzdem, sie steht als echter Text da.
--}}
@if ($closed)
    {{-- Der abgeschlossene Stand trägt die Farbe der Seite, die gewonnen
         hat - dieselbe, die der Satz unter dem Balken trägt. Ohne Stimmen
         gibt es keine Seite; dann bleibt es bei der Farbe der Metazeile. --}}
    <span @class([
        'meta',
        'voting-window',
        'voting-window--closed',
        'voting-window--'.$seite => $seite !== null,
    ])>{{ __('klatxt.vote.closed') }}</span>
@elseif ($closesAt !== null)
    <time @class([
              'meta',
              'voting-window',
              // Steht schon jetzt da, obwohl sie erst nach Ablauf greift:
              // das Modul ersetzt nur den Text, die Farbe wechselt dann
              // über die Klasse "voting-window--closed" von selbst.
              'voting-window--'.$seite => $seite !== null,
          ])
          datetime="{{ $closesAt->toAtomString() }}"
          data-votes-close="{{ $closesAt->toAtomString() }}"
          data-closed-text="{{ __('klatxt.vote.closed') }}"
          data-remaining-text="{{ __('klatxt.vote.remaining', ['dauer' => '%s']) }}"
          data-unit-day="{{ __('klatxt.vote.units.day') }}"
          data-unit-hour="{{ __('klatxt.vote.units.hour') }}"
          data-unit-minute="{{ __('klatxt.vote.units.minute') }}"
          data-unit-second="{{ __('klatxt.vote.units.second') }}"
    >{{ __('klatxt.vote.closes_at', [
        // Kleingeschrieben wie alles in der Oberfläche (A2) - der
        // Monatsname kommt von Carbon groß zurück.
        'zeitpunkt' => Str::lower($closesAt->translatedFormat('j. F, H:i')),
    ]) }}</time>
@endif
