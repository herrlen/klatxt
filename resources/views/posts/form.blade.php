@php
    use App\Validation\ContentRules;

    $titel = ContentRules::bounds('title');
    $text = ContentRules::bounds('post');
    $bearbeitet = $post !== null;

    // Drei Zustaende, ein Formular: neuer Beitrag, Entwurf, Korrektur eines
    // veroeffentlichten Beitrags. Nur der dritte kennt keinen Entwurfsknopf
    // und keine Loeschung - was oeffentlich ist, faellt nicht hinter die
    // Veroeffentlichung zurueck.
    $veroeffentlicht = $bearbeitet && ! $post->isDraft();

    $quellen = (array) config('klatxt.digital_source.available');

    $ueberschrift = match (true) {
        $veroeffentlicht => 'beitrag bearbeiten',
        $bearbeitet => 'entwurf',
        default => 'neuer beitrag',
    };
@endphp

<x-layouts.app :title="$ueberschrift">
    <x-appbar :title="$ueberschrift"
              :back="$veroeffentlicht
                  ? $post->canonicalUrl()
                  : route('account.show', ['reiter' => 'entwuerfe'])">
        @if ($bearbeitet)
            <span class="mono">zuletzt {{ $post->updated_at->diffForHumans() }}</span>
        @endif
    </x-appbar>

    <x-status/>

    <form method="POST"
          action="{{ $bearbeitet ? route('posts.update', $post) : route('posts.store') }}"
          data-form="beitrag">
        @csrf
        @if ($bearbeitet)
            @method('PUT')
        @endif

        <div class="write">
            <x-write-label for="title" label="Titel" :max="$titel['max']"/>

            <input class="write__title"
                   id="title"
                   name="title"
                   type="text"
                   value="{{ old('title', $post?->title) }}"
                   placeholder="Die These in einem Satz"
                   autocomplete="off"
                   data-write-title
                   data-autoscroll
                   data-min="{{ $titel['min'] }}"
                   data-max="{{ $titel['max'] }}"
                   aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}">

            @error('title')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>

        {{-- Erst der Text, dann das Thema.

             Die Themenwahl stand bis zum 3. August 2026 zwischen Titel und
             Textfeld und schob damit das eigentliche Schreibfeld unter die
             Falz: wer den Titel getippt hatte, sah als Nächstes zehn Kacheln
             statt der Zeile, in die er schreiben will. Das Thema lässt sich
             ohnehin leichter wählen, wenn der Text schon dasteht. --}}
        <div class="write">
            <x-write-label for="body" label="Text" :max="$text['max']"/>

            <textarea class="write__body"
                      id="body"
                      name="body"
                      placeholder="Was behauptest du &mdash; und woran lässt sich das prüfen?"
                      data-write-body
                      data-autoscroll
                      data-min="{{ $text['min'] }}"
                      data-max="{{ $text['max'] }}"
                      aria-invalid="{{ $errors->has('body') ? 'true' : 'false' }}">{{ old('body', $post?->body) }}</textarea>

            <div class="minrail" data-minrail data-min="{{ $text['min'] }}">
                <span class="minrail__fill"></span>
            </div>

            <p class="minnote">
                <span data-minlabel>mindestlänge {{ $text['min'] }} zeichen</span>
                <span data-minleft></span>
            </p>

            @error('body')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>

        {{-- Genau ein Thema, kuratiert. Radiobuttons statt Schaltflächen:
             so funktioniert die Auswahl ohne JavaScript, und die
             Sprachausgabe kündigt die Gruppe als das an, was sie ist. --}}
        <fieldset class="write">
            <legend class="write__label">Thema &mdash; genau eines</legend>

            <div class="topics">
                @foreach ($topics as $topic)
                    <span>
                        <input class="topic__input"
                               type="radio"
                               name="topic_id"
                               id="topic-{{ $topic->id }}"
                               value="{{ $topic->id }}"
                               data-name="{{ $topic->name }}"
                               @checked((int) old('topic_id', $post?->topic_id) === $topic->id)>
                        {{-- Die Farbe haengt am Slug und nicht an der
                             Reihenfolge: eine Liste, die sich umsortiert,
                             faerbt sonst die Themen um. --}}
                        <label class="topic__label topic__label--{{ $topic->slug }}"
                               for="topic-{{ $topic->id }}">{{ $topic->name }}</label>
                    </span>
                @endforeach
            </div>

            @error('topic_id')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </fieldset>

        {{-- Selbstauskunft zur Entstehung. Freiwillig, und "keine angabe"
             steht als erste Möglichkeit oben: sie ist der Ausgangszustand,
             und ein vorbelegtes "selbst geschrieben" wäre eine Behauptung,
             die niemand aufgestellt hat.

             Ein <select> und keine Radiobuttons wie beim Thema: die Angabe
             ist die seltene Ausnahme, nicht der Regelfall, und vier Zeilen
             Auswahl unter dem Textfeld nähmen dem Thema den Platz. --}}
        <div class="field write">
            <label class="field__label" for="digital_source_type">
                {{ __('klatxt.post.source.label') }}
            </label>

            <span class="field__hint" id="digital_source_type-hint">
                {{ __('klatxt.post.source.hint') }}
            </span>

            <select class="field__input"
                    id="digital_source_type"
                    name="digital_source_type"
                    aria-describedby="digital_source_type-hint">
                <option value="">{{ __('klatxt.post.source.none') }}</option>

                @foreach ($quellen as $quelle)
                    <option value="{{ $quelle }}"
                            @selected(old('digital_source_type', $post?->digital_source_type) === $quelle)>
                        {{ __('klatxt.post.source.option.'.$quelle) }}
                    </option>
                @endforeach
            </select>

            @error('digital_source_type')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>

        <p class="empty-note">
            @if ($veroeffentlicht)
                {{ __('klatxt.post.edit_hint') }}
            @else
                adressen bleiben roher text. klatxt macht daraus keinen link &mdash;
                sichtbar und kopierbar, aber nicht anklickbar.
            @endif
        </p>

        {{-- Die Daumenzone. Der Statustext wird von JavaScript gefüllt;
             ohne JavaScript steht dort, was ohnehin gilt. --}}
        <div class="dock">
            <span class="dock__state" data-dock-state aria-live="polite">
                mindestens {{ $text['min'] }} zeichen und ein thema
            </span>

            @unless ($veroeffentlicht)
                <button type="submit"
                        name="absicht"
                        value="entwurf"
                        class="button button--quiet">entwurf</button>
            @endunless

            {{-- Derselbe Wert "veroeffentlichen" auch bei der Korrektur: der
                 Beitrag ist veröffentlicht und bleibt es, es gelten die
                 vollen Regeln. Nur die Beschriftung sagt, was passiert. --}}
            <button type="submit"
                    name="absicht"
                    value="veroeffentlichen"
                    class="button"
                    data-publish>{{ $veroeffentlicht ? 'speichern' : 'veröffentlichen' }}</button>
        </div>
    </form>

    @if ($bearbeitet && ! $veroeffentlicht)
        <form method="POST"
              action="{{ route('posts.destroy', $post) }}"
              style="margin-top: var(--space-lg)"
              {{-- Die Rückfrage hängt an einem Attribut und nicht an einem
                   onsubmit im Markup: E6 verbietet Inline-Handler, und die
                   CSP lässt sie ohnehin nicht mehr zu - eine Nonce hilft da
                   nicht, sie gilt nur für Skriptblöcke. Ohne JavaScript
                   entfällt die Rückfrage; der Server fragt beim Löschen
                   ohnehin nicht nach dem Browser. --}}
              data-confirm="{{ __('klatxt.draft.confirm_delete') }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="appbar__action" style="color: var(--dissent)">
                entwurf löschen
            </button>
        </form>
    @endif
</x-layouts.app>
