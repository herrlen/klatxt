@props(['votable', 'route', 'eigene' => null])

@php
    use App\Models\Vote;

    $agree = (int) $votable->agree_count;
    $dissent = (int) $votable->dissent_count;

    // Zeichen, Zahl, Beschriftung, Farbvariante je Richtung. Die Farbvariante
    // heißt weiter agree/dissent - das sind die Namen der Gestaltungstoken
    // aus A4, nicht die der Stimmwerte.
    $richtungen = [
        Vote::LIKE => ['▲', $agree, __('klatxt.vote.like'), 'agree'],
        Vote::DISLIKE => ['▼', $dissent, __('klatxt.vote.dislike'), 'dissent'],
    ];

    $angemeldet = auth()->check();
    $darfBewerten = $angemeldet && auth()->user()->hasVerifiedEmail();
@endphp

{{-- Zustimmung und Widerspruch - die Zahlen selbst.

     Es gibt keine zweite Bewertungsfläche mehr: die Zahl mit ihrem Pfeil ist
     der Knopf. Ein Kasten daneben, der dasselbe tut, verdoppelt nur die
     Frage, was gerade gilt.

     Die Richtung hängt nie allein an der Farbe: das Dreieck zeigt sie, die
     Seite im Balken wiederholt sie, aria-pressed sagt den eigenen Stand an,
     und die ausgeblendete Beschriftung nennt ihn ausgeschrieben - vorgelesen
     wird "zustimmung 32", nicht "32".

     Die Reihenfolge im Markup ist auf beiden Seiten dieselbe, damit sie
     vorgelesen gleich klingt. Dass die Zahl beim Widerspruch links vom Pfeil
     steht, macht das CSS.

     Für Gäste steht hier ein Weg zur Anmeldung statt eines Knopfes, der
     ohnehin abgewiesen würde. --}}
@foreach ($richtungen as $richtung => [$zeichen, $zahl, $beschriftung, $variante])
        @if ($darfBewerten)
            <form method="POST" action="{{ $route }}" class="tally-slot--{{ $variante }}">
                @csrf
                <input type="hidden" name="richtung" value="{{ $richtung }}">

                <button type="submit"
                        class="tally tally--{{ $variante }}"
                        aria-pressed="{{ $eigene === $richtung ? 'true' : 'false' }}"
                        title="{{ $eigene === $richtung ? $beschriftung.' '.__('klatxt.vote.withdraw') : $beschriftung }}">
                    <span class="visually-hidden">{{ $beschriftung }}</span>
                    <span class="tally__symbol" aria-hidden="true">{{ $zeichen }}</span>
                    <span class="tally__count">{{ $zahl }}</span>
                </button>
            </form>
        @elseif ($angemeldet)
            {{-- Angemeldet, aber ohne bestätigte Adresse: die Zahlen bleiben
                 stehen, nur ohne Handlung. Vorgelesen wird stattdessen der
                 Satz unter dem Balken, deshalb aria-hidden. --}}
            <span class="tally tally--{{ $variante }} tally--still tally-slot--{{ $variante }}"
                  aria-hidden="true">
                <span class="tally__symbol">{{ $zeichen }}</span>
                <span class="tally__count">{{ $zahl }}</span>
            </span>
        @else
            <a href="{{ route('login') }}"
               class="tally tally--{{ $variante }} tally-slot--{{ $variante }}">
                <span class="visually-hidden">{{ $beschriftung }}</span>
                <span class="tally__symbol" aria-hidden="true">{{ $zeichen }}</span>
                <span class="tally__count">{{ $zahl }}</span>
            </a>
        @endif
    @endforeach

{{-- Was fehlt, um bewerten zu dürfen. Bekommt in der Zeile eine eigene
     Reihe unter den Zahlen, weil es sich auf sie bezieht - und bleibt
     stehen, auch wenn die Zahlen anklickbar aussehen. --}}
@if (! $darfBewerten)
    <p class="meta vote-hint">
        @if ($angemeldet)
            {{ __('klatxt.vote.verify_hint') }}
        @else
            {{ __('klatxt.vote.login_hint') }}
        @endif
    </p>
@endif
