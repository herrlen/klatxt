@php
    // Die Grenzen kommen aus config/klatxt.php, damit Hinweistext und
    // Server-Validierung nicht auseinanderlaufen können.
    $grenzen = config('klatxt.reporting.reason');
    $angemeldet = auth()->check();
@endphp

<x-layouts.app title="{{ __('klatxt.report.title') }}">
    <h1 class="page-title">{{ __('klatxt.report.title') }}</h1>

    {{-- Der Unterschied zwischen "rechtswidrig" und "gefällt mir nicht"
         gehört an den Anfang. Auf einer Plattform, deren Kernfunktion
         Widerspruch heißt, ist die Verwechslung sonst vorprogrammiert. --}}
    <p class="page-intro">{{ __('klatxt.report.intro') }}</p>

    @if ($errors->any())
        <div class="notice notice--warning" role="alert" aria-live="assertive">
            @foreach ($errors->all() as $fehler)
                <p>{{ $fehler }}</p>
            @endforeach
        </div>
    @endif

    <div class="card">
        <p class="meta">{{ __('klatxt.report.reported_content') }}</p>
        <p class="mono">{{ $auszug }}</p>
    </div>

    <form method="POST" action="{{ route('reports.store', ['art' => $art, 'id' => $inhalt->getKey()]) }}" class="card">
        @csrf

        <label class="field" for="category">
            <span class="field__label">{{ __('klatxt.report.category') }}</span>

            <select class="field__input" id="category" name="category" required>
                @foreach (App\Models\Report::categories() as $kategorie)
                    <option value="{{ $kategorie }}" @selected(old('category') === $kategorie)>
                        {{ __('klatxt.report.categories.'.$kategorie) }}
                    </option>
                @endforeach
            </select>

            @error('category')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </label>

        <label class="field" for="reason">
            <span class="field__label">{{ __('klatxt.report.reason') }}</span>
            <span class="field__hint" id="reason-hint">
                {{ __('klatxt.report.reason_hint', ['min' => $grenzen['min']]) }}
            </span>

            <textarea class="field__input"
                      id="reason"
                      name="reason"
                      rows="8"
                      required
                      minlength="{{ $grenzen['min'] }}"
                      maxlength="{{ $grenzen['max'] }}"
                      aria-describedby="reason-hint"
                      aria-invalid="{{ $errors->has('reason') ? 'true' : 'false' }}">{{ old('reason') }}</textarea>

            @error('reason')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </label>

        {{-- Angemeldete Konten bekommen kein Adressfeld: ihre bestätigte
             Adresse ist die richtige, ein zweites Feld wäre nur eine
             Fehlerquelle. --}}
        @if ($angemeldet)
            <p class="meta">{{ __('klatxt.report.email_account_note') }}</p>
        @else
            <x-field
                name="reporter_email"
                label="{{ __('klatxt.report.email') }}"
                type="email"
                autocomplete="email"
                :required="false"
                hint="{{ __('klatxt.report.email_hint') }}"
            />
        @endif

        <p class="meta">{{ __('klatxt.report.notice') }}</p>

        <div class="form-actions">
            <button type="submit" class="button">{{ __('klatxt.report.submit') }}</button>
            <a href="{{ route('posts.show', ['post' => $art === 'beitrag' ? $inhalt->slug : $inhalt->post->slug]) }}"
               class="plain meta">{{ __('klatxt.report.cancel') }}</a>
        </div>
    </form>
</x-layouts.app>
