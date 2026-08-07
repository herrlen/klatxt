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

    {{-- Die interne Notiz. Steht bewusst zwischen Inhalt und Entscheidung:
         sie ist Arbeitsmaterial, kein Ergebnis. --}}
    <form method="POST" action="{{ route('moderation.note', $report) }}" class="card">
        @csrf

        <label class="field" for="notiz">
            <span class="field__label">{{ __('klatxt.moderation.note') }}</span>
            <span class="field__hint" id="notiz-hint">{{ __('klatxt.moderation.note_hint') }}</span>

            <textarea class="field__input"
                      id="notiz"
                      name="notiz"
                      rows="3"
                      maxlength="2000"
                      aria-describedby="notiz-hint">{{ old('notiz', $report->moderator_note) }}</textarea>
        </label>

        <div class="form-actions">
            <button type="submit" class="plain meta">{{ __('klatxt.moderation.note_save') }}</button>
        </div>
    </form>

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

    {{-- Die Sperre steht getrennt von der Entscheidung über die Meldung.
         Ein entfernter Beitrag heißt nicht, dass das Konto gesperrt gehört,
         und eine abgewiesene Meldung schließt eine Sperre aus anderem
         Anlass nicht aus. --}}
    @if ($autor !== null)
        <h2 class="eyebrow">{{ __('klatxt.moderation.suspend') }}</h2>

        <div class="card">
            <p class="meta">
                {{ __('klatxt.moderation.author') }}:
                <a href="{{ route('profiles.show', $autor) }}" class="plain pseudonym">{{ $autor->pseudonym }}</a>
            </p>

            @if ($autor->isSuspended())
                <p class="notice">
                    {{ $autor->suspendedUntil() === null
                        ? __('klatxt.moderation.already_suspended_permanent')
                        : __('klatxt.moderation.already_suspended', ['datum' => $autor->suspendedUntil()->format('d.m.Y')]) }}
                </p>
            @else
                <form method="POST" action="{{ route('moderation.suspend', $report) }}">
                    @csrf

                    <p class="field__hint">{{ __('klatxt.moderation.suspend_hint') }}</p>

                    <label class="field" for="sperr-begruendung">
                        <span class="field__label">{{ __('klatxt.moderation.suspend_reason') }}</span>

                        <textarea class="field__input"
                                  id="sperr-begruendung"
                                  name="begruendung"
                                  rows="4"
                                  required
                                  minlength="{{ $grenzen['min'] }}"
                                  maxlength="{{ $grenzen['max'] }}"
                                  aria-invalid="{{ $errors->has('begruendung') ? 'true' : 'false' }}">{{ old('begruendung') }}</textarea>
                    </label>

                    <label class="field" for="tage">
                        <span class="field__label">{{ __('klatxt.moderation.suspend_days') }}</span>
                        <span class="field__hint" id="tage-hint">{{ __('klatxt.moderation.suspend_days_hint') }}</span>

                        <input class="field__input"
                               id="tage"
                               name="tage"
                               type="number"
                               min="1"
                               max="3650"
                               value="{{ old('tage') }}"
                               aria-describedby="tage-hint">
                    </label>

                    <div class="form-actions">
                        <button type="submit" class="plain meta">{{ __('klatxt.moderation.suspend') }}</button>
                    </div>
                </form>
            @endif
        </div>
    @endif
</x-layouts.app>
