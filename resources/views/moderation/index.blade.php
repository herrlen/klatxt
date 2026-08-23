{{--
    Die Warteschlange.

    Älteste zuerst und ohne Filter: Art. 16 Abs. 6 DSA verlangt zügige
    Bearbeitung, und eine Liste, in der man sich die angenehmen Fälle
    heraussuchen kann, arbeitet dagegen.

    Kein Zähler an der Kopfzeile, keine Statistik. Die Zahl offener
    Meldungen ist keine Kennzahl, an der jemand etwas optimieren sollte.
--}}
<x-layouts.app listing title="{{ __('klatxt.moderation.title') }}">
    <h1 class="page-title">{{ __('klatxt.moderation.title') }}</h1>

    <x-status/>

    <h2 class="eyebrow">{{ __('klatxt.moderation.queue') }}</h2>

    @forelse ($offen as $meldung)
        <article class="item">
            <p class="item__top">
                <span class="position">{{ $meldung->reference }}</span>
                <span>{{ __('klatxt.report.categories.'.$meldung->category) }}</span>
                <span>{{ $meldung->created_at->diffForHumans() }}</span>
            </p>

            <p class="item__excerpt">{{ Str::limit($meldung->reason, 200) }}</p>

            <p class="item__top" style="margin-top: 6px">
                <a href="{{ route('moderation.show', $meldung) }}" class="plain item__ref">
                    {{ __('klatxt.moderation.decision') }}
                </a>
            </p>
        </article>
    @empty
        <p class="body-text">{{ __('klatxt.moderation.empty') }}</p>
    @endforelse

    <h2 class="eyebrow" style="margin-top: var(--space-xl)">{{ __('klatxt.moderation.decided') }}</h2>

    @forelse ($entschieden as $meldung)
        <article class="item">
            <p class="item__top">
                <span class="position">{{ $meldung->reference }}</span>
                <span>
                    {{ $meldung->status === App\Models\Report::STATUS_UPHELD
                        ? __('klatxt.moderation.outcome_upheld')
                        : __('klatxt.moderation.outcome_rejected') }}
                </span>
                <span>{{ $meldung->decided_at?->diffForHumans() }}</span>
                @if ($meldung->decidedBy)
                    <span class="pseudonym">{{ $meldung->decidedBy->pseudonym }}</span>
                @endif
            </p>

            <p class="item__excerpt">{{ Str::limit($meldung->decision_reason, 200) }}</p>
        </article>
    @empty
        <p class="body-text">{{ __('klatxt.moderation.none_decided') }}</p>
    @endforelse
</x-layouts.app>
