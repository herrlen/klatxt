@php
    use App\Validation\ContentRules;

    $titel = ContentRules::bounds('title');
    $text = ContentRules::bounds('post');
    $bearbeitet = $post !== null;
@endphp

<x-layouts.app :title="$bearbeitet ? 'entwurf' : 'neuer beitrag'">
    <x-appbar :title="$bearbeitet ? 'entwurf' : 'neuer beitrag'"
              :back="route('account.show', ['reiter' => 'entwuerfe'])">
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

        <div class="write">
            <x-write-label for="body" label="Position" :max="$text['max']"/>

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

        <p class="empty-note">
            adressen bleiben roher text. klatxt macht daraus keinen link &mdash;
            sichtbar und kopierbar, aber nicht anklickbar.
        </p>

        {{-- Die Daumenzone. Der Statustext wird von JavaScript gefüllt;
             ohne JavaScript steht dort, was ohnehin gilt. --}}
        <div class="dock">
            <span class="dock__state" data-dock-state aria-live="polite">
                mindestens {{ $text['min'] }} zeichen und ein thema
            </span>

            <button type="submit"
                    name="absicht"
                    value="entwurf"
                    class="button button--quiet">entwurf</button>

            <button type="submit"
                    name="absicht"
                    value="veroeffentlichen"
                    class="button"
                    data-publish>veröffentlichen</button>
        </div>
    </form>

    @if ($bearbeitet)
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
