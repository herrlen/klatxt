@php
    use App\Models\Comment;
    use App\Models\Post;
    use App\Models\Report;

    $grenzen = config('klatxt.reporting.decision');
    $istBeitrag = $inhalt instanceof Post;
@endphp

{{--
    Ein Vorgang.

    Der gemeldete Text steht im Wortlaut da, escaped wie jeder Nutzertext.
    Verkürzt wäre er nicht zu beurteilen - eine Beleidigung und ein Zitat
    derselben Beleidigung unterscheiden sich manchmal im letzten Satz.
--}}
<x-layouts.app title="{{ __('klatxt.moderation.title') }} {{ $report->reference }}">
    <h1 class="page-title">{{ $report->reference }}</h1>

    <x-status/>

    <div class="card">
        <p class="meta">
            {{ __('klatxt.moderation.category') }}:
            {{ __('klatxt.report.categories.'.$report->category) }}
            &middot;
            {{ __('klatxt.moderation.reported_at') }}
            {{ $report->created_at->diffForHumans() }}
        </p>

        <h2 class="eyebrow">{{ __('klatxt.moderation.reason') }}</h2>
        <x-body-text :text="$report->reason"/>

        <p class="meta">
            {{ __('klatxt.moderation.reporter') }}:
            @if ($report->reporter)
                {{ __('klatxt.moderation.reporter_account') }}
                <span class="pseudonym">{{ $report->reporter->pseudonym }}</span>
            @elseif ($report->reporter_email)
                {{ __('klatxt.moderation.reporter_anonymous') }}
            @else
                {{ __('klatxt.moderation.reporter_no_contact') }}
            @endif
        </p>
    </div>

    <h2 class="eyebrow">{{ __('klatxt.moderation.content') }}</h2>

    @if ($inhalt === null)
        <div class="notice notice--warning" role="status">
            <p>{{ __('klatxt.moderation.content_gone') }}</p>
        </div>
    @else
        <div class="card">
            @if ($inhalt->isRemoved())
                <p class="notice">{{ __('klatxt.moderation.already_removed') }}</p>
            @endif

            @if ($istBeitrag)
                <h3 class="title-thread">{{ $inhalt->title }}</h3>
            @else
                <p class="meta"><span class="position">{{ $inhalt->position }}</span></p>
            @endif

            <x-body-text :text="$inhalt->body"/>

            @if ($kontext?->slug)
                <p class="meta" style="margin-top: var(--space-md)">
                    <a href="{{ route('posts.show', ['post' => $kontext->slug]) }}@if (! $istBeitrag)#k{{ $inhalt->id }}@endif"
                       class="plain">{{ __('klatxt.moderation.context') }}</a>
                </p>
            @endif
        </div>
    @endif

    @if ($report->isDecided())
        <div class="card">
            <p class="meta">
                {{ $report->status === Report::STATUS_UPHELD
                    ? __('klatxt.moderation.outcome_upheld')
                    : __('klatxt.moderation.outcome_rejected') }}
                &middot;
                {{ __('klatxt.moderation.decided_at') }} {{ $report->decided_at?->diffForHumans() }}
                @if ($report->decidedBy)
                    &middot; {{ __('klatxt.moderation.decided_by') }}
                    <span class="pseudonym">{{ $report->decidedBy->pseudonym }}</span>
                @endif
            </p>

            <x-body-text :text="$report->decision_reason"/>
        </div>
    @else
        <form method="POST" action="{{ route('moderation.decide', $report) }}" class="card">
            @csrf

            <label class="field" for="begruendung">
                <span class="field__label">{{ __('klatxt.moderation.reason_label') }}</span>
                <span class="field__hint" id="begruendung-hint">
                    {{ __('klatxt.moderation.reason_hint', ['min' => $grenzen['min']]) }}
                </span>

                <textarea class="field__input"
                          id="begruendung"
                          name="begruendung"
                          rows="6"
                          required
                          minlength="{{ $grenzen['min'] }}"
                          maxlength="{{ $grenzen['max'] }}"
                          aria-describedby="begruendung-hint"
                          aria-invalid="{{ $errors->has('begruendung') ? 'true' : 'false' }}">{{ old('begruendung') }}</textarea>

                @error('begruendung')
                    <span class="field__error">{{ $message }}</span>
                @enderror
            </label>

            {{-- Zwei Knöpfe, ein Formular: die Begründung ist für beide
                 Richtungen Pflicht, und ein zweites Formular hätte sie
                 zweimal. --}}
            <div class="form-actions">
                <button type="submit" name="entscheidung" value="entfernen" class="button">
                    {{ __('klatxt.moderation.remove') }}
                </button>
                <button type="submit" name="entscheidung" value="abweisen" class="plain meta">
                    {{ __('klatxt.moderation.reject') }}
                </button>
            </div>
        </form>
    @endif
</x-layouts.app>
