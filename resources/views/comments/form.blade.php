@php
    use App\Support\Emoticons;
    use App\Validation\ContentRules;

    $grenzen = ContentRules::bounds('comment');
@endphp

<x-layouts.app title="antwort">
    <x-appbar title="antwort"
              :back="route('posts.show', $post)"
              back-label="zurück"/>

{{-- Die Antwortansicht steht in ink.

     Sonst trägt bei klatxt --muted alles Sekundäre - Metazeilen,
     Abschnittslabels, Hinweise. Hier ist nichts davon sekundär: die Seite
     tut genau eine Sache, und wer sie geöffnet hat, liest jede Zeile
     darauf. Ein durchgehend graues Formular sieht aus wie eins, das
     abgeschaltet ist.

     Gedreht wird das Verhältnis, nicht aufgehoben: das Pseudonym im Zitat
     steht jetzt in --muted, weil es der einzige Teil ist, der wirklich
     Beiwerk ist - geantwortet wird auf das Argument, nicht auf die Person.

     Ausdrücklich nur auf dieser Seite. Die Klassen darunter sind geteilte
     Bausteine; sie global umzufärben wäre keine Änderung an der
     Antwortansicht, sondern an jeder Ansicht. --}}
<div class="reply">

    {{-- Worauf geantwortet wird. Bei einer Antwort auf den Beitrag selbst
         steht hier der Beitrag, sonst der Elternkommentar - in beiden
         Fällen gekürzt, damit die eigene Antwort die Seite füllt und
         nicht das Zitat. --}}
    <div class="parent">
        @if ($parent)
            <p class="meta">
                <span class="position">{{ $parent->position }}</span> &middot;
                <span class="pseudonym">{{ $parent->author_name }}</span> &middot;
                <span>{{ $parent->created_at->diffForHumans() }}</span>
            </p>
            <p class="parent__text">{{ Str::limit($parent->body, 240) }}</p>
        @else
            <p class="meta">
                <span>beitrag</span> &middot;
                <span class="pseudonym">{{ $post->author_name }}</span>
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
            {{-- Haltung zur Entscheidung, und zwar zuerst.

                 Die Auswahl ist Pflicht. Das ist bewusst eine Hürde: sie
                 verlangt, den eigenen Beitrag einzuordnen, bevor er
                 formuliert wird - und macht aus einer Antwort eine
                 Position statt eines Zurufs. --}}
            <fieldset class="write">
                <legend class="write__label">haltung &mdash; bitte zuerst wählen</legend>

                <div class="stance">
                    @foreach (['agree' => __('klatxt.stance.agree'), 'dissent' => __('klatxt.stance.dissent'), 'question' => __('klatxt.stance.question')] as $wert => $beschriftung)
                        <input class="stance__input visually-hidden"
                               type="radio"
                               name="stance"
                               id="stance-{{ $wert }}"
                               value="{{ $wert }}"
                               @checked(old('stance') === $wert)>
                        <label class="stance__label stance__label--{{ $wert }}"
                               for="stance-{{ $wert }}">{{ $beschriftung }}</label>
                    @endforeach
                </div>

                @error('stance')
                    <span class="field__error">{{ $message }}</span>
                @enderror
            </fieldset>
        @endif

        <div class="write">
            <x-write-label for="body" label="kommentar" :max="$grenzen['max']"/>

            <textarea class="write__body"
                      id="body"
                      name="body"
                      style="min-height: calc(var(--touch) * 4)"
                      placeholder="Antworte auf das Argument, nicht auf die Person."
                      data-write-body
                      data-autoscroll
                      data-min="{{ $grenzen['min'] }}"
                      data-max="{{ $grenzen['max'] }}"
                      aria-invalid="{{ $errors->has('body') ? 'true' : 'false' }}">{{ old('body') }}</textarea>

            @error('body')
                <span class="field__error">{{ $message }}</span>
            @enderror
        </div>

        <p class="empty-note">
            kurze zustimmung ist erlaubt &mdash; ab {{ $grenzen['min'] }} zeichen.
            die {{ config('klatxt.lengths.post.min') }}-zeichen-regel gilt nur für beiträge.
        </p>

        <p class="empty-note" style="margin-top: var(--space-sm)">
            emoji-kürzel werden umgewandelt:
            @foreach (Emoticons::examples() as $kuerzel => $emoji)
                <span class="mono">{{ $kuerzel }}</span> wird {{ $emoji }}@if (! $loop->last), @endif
            @endforeach
        </p>

        <div class="dock">
            <span class="dock__state">position {{ $position }}</span>
            <button type="submit" class="button" data-publish>antworten</button>
        </div>
    </form>
</div>
</x-layouts.app>
