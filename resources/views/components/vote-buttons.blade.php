@props(['route', 'eigene' => null])

@php
    use App\Models\Vote;

    // Zeichen, Beschriftung, Farbvariante je Richtung.
    $richtungen = [
        Vote::AGREE => ['▲', __('klatxt.vote.agree'), 'agree'],
        Vote::DISSENT => ['▼', __('klatxt.vote.dissent'), 'dissent'],
    ];
@endphp

{{-- Zustimmung und Widerspruch als zwei Pfeile.

     Die Richtung hängt nie allein an der Farbe: das Dreieck zeigt sie,
     aria-pressed sagt sie an, und die Beschriftung nennt sie im Klartext.

     Für Gäste steht hier ein Hinweis statt eines Knopfes, der ohnehin
     abgewiesen würde. --}}
<div class="actions">
    @auth
        @if (auth()->user()->hasVerifiedEmail())
            @foreach ($richtungen as $richtung => [$zeichen, $beschriftung, $variante])
                <form method="POST" action="{{ $route }}">
                    @csrf
                    <input type="hidden" name="richtung" value="{{ $richtung }}">

                    <x-act-button
                        :variant="$variante"
                        :pressed="$eigene === $richtung"
                        :symbol="$zeichen"
                        type="submit"
                        title="{{ $eigene === $richtung ? $beschriftung.' '.__('klatxt.vote.withdraw') : $beschriftung }}"
                    >{{ $beschriftung }}</x-act-button>
                </form>
            @endforeach
        @else
            <span class="meta">{{ __('klatxt.vote.verify_hint') }}</span>
        @endif
    @else
        <a href="{{ route('login') }}" class="plain meta">{{ __('klatxt.vote.login_hint') }}</a>
    @endauth
</div>
