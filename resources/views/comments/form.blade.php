@php
    use App\Validation\ContentRules;

    $grenzen = ContentRules::bounds('comment');
@endphp

<x-layouts.app title="antwort">
    <x-appbar title="antwort"
              :back="route('posts.show', $post)"
              back-label="zurueck"/>

    {{-- Worauf geantwortet wird. Bei einer Antwort auf den Beitrag selbst
         steht hier der Beitrag, sonst der Elternkommentar - in beiden
         Faellen gekuerzt, damit die eigene Antwort die Seite fuellt und
         nicht das Zitat. --}}
    <div class="parent">
        @if ($parent)
            <p class="meta">
                <span class="position">{{ $parent->position }}</span> &middot;
                <span>{{ $parent->author_name }}</span> &middot;
                <span>{{ $parent->created_at->diffForHumans() }}</span>
            </p>
            <p class="parent__text">{{ Str::limit($parent->body, 240) }}</p>
        @else
            <p class="meta">
                <span>beitrag</span> &middot;
                <span>{{ $post->author_name }}</span>
            </p>
            <p class="parent__text">{{ $post->title }}</p>
        @endif
    </div>

    {{-- Die Position steht vor dem Schreiben da, nicht erst danach: sie
         zeigt, wo die Antwort im Strang landet. --}}
    <p class="newpos">deine antwort steht dann an <strong>{{ $position }}</strong></p>

    <form method="POST"
          action="{{ route('comments.store', ['post' => $post, 'parent' => $parent]) }}"
          data-form="antwort">
        @csrf

        @if (config('klatxt.features.stance_selector'))
            {{-- Haltung zur Entscheidung. Liegt hinter einem Schalter in
                 config/klatxt.php und ist standardmaessig aus: eine
                 Festlegung vor dem Formulieren ist eine Produktentscheidung,
                 die noch aussteht. --}}
            <fieldset class="write">
                <legend class="write__label">Haltung &mdash; zur Entscheidung</legend>

                <div class="stance">
                    @foreach (['agree' => 'zustimmung', 'dissent' => 'widerspruch', 'question' => 'nachfrage'] as $wert => $beschriftung)
                        <span style="display: contents">
                            <input class="stance__input visually-hidden"
                                   type="radio"
                                   name="stance"
                                   id="stance-{{ $wert }}"
                                   value="{{ $wert }}"
                                   @checked(old('stance') === $wert)>
                            <label class="stance__label stance__label--{{ $wert }}"
                                   for="stance-{{ $wert }}">{{ $beschriftung }}</label>
                        </span>
                    @endforeach
                </div>
            </fieldset>
        @endif

        <div class="write">
            <x-write-label for="body" label="Kommentar" :max="$grenzen['max']"/>

            <textarea class="write__body"
                      id="body"
                      name="body"
                      style="min-height: calc(var(--touch) * 4)"
                      placeholder="Antworte auf das Argument, nicht auf die Person."
                      data-write-body
                      data-min="{{ $grenzen['min'] }}"
                      data-max="{{ $grenzen['max'] }}"
                      aria-invalid="{{ $errors->has('body') ? 'true' : 'false' }}">{{ old('body') }}</textarea>

            @error('body')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>

        <p class="empty-note">
            kurze zustimmung ist erlaubt &mdash; ab {{ $grenzen['min'] }} zeichen.
            die {{ config('klatxt.lengths.post.min') }}-zeichen-regel gilt nur fuer beitraege.
        </p>

        <div class="dock">
            <span class="dock__state">position {{ $position }}</span>
            <button type="submit" class="button" data-publish>antworten</button>
        </div>
    </form>
</x-layouts.app>
