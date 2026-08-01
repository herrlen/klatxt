<x-layouts.app title="mein konto">
    <x-status/>

    <x-profile-head :user="$user" :statistik="$statistik" eigenes/>

    <x-tabs :aktiv="$reiter"
            :reiter="['beitraege' => 'beitraege', 'entwuerfe' => 'entwuerfe', 'konto' => 'konto']"/>

    @if ($reiter === 'beitraege')
        @forelse ($posts as $post)
            <x-post-item :post="$post"/>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                noch nichts veroeffentlicht.
                <a href="{{ route('posts.create') }}" class="plain">jetzt schreiben</a>
            </p>
        @endforelse

        {{ $posts->links() }}

    @elseif ($reiter === 'entwuerfe')
        @forelse ($drafts as $draft)
            @php
                $laenge = mb_strlen((string) $draft->body);
                $min = config('klatxt.lengths.post.min');
            @endphp

            <article class="item">
                <p class="item__top">
                    <span>{{ $draft->topic?->name ?? 'ohne thema' }}</span>
                    <span>zuletzt bearbeitet {{ $draft->updated_at->diffForHumans() }}</span>
                </p>

                <h2 class="item__title">
                    <a href="{{ route('posts.edit', $draft) }}" class="plain">
                        {{ $draft->title !== '' ? $draft->title : 'ohne titel' }}
                    </a>
                </h2>

                {{-- Ein Entwurf soll sagen, was ihm noch fehlt, nicht nur
                     dass er ein Entwurf ist. --}}
                <p class="item__excerpt">
                    @if ($laenge >= $min)
                        {{ $laenge }} von mindestens {{ $min }} zeichen &mdash;
                        {{ $draft->topic_id === null ? 'es fehlt noch das thema.' : 'bereit zum veroeffentlichen.' }}
                    @else
                        {{ $laenge }} von mindestens {{ $min }} zeichen &mdash;
                        noch {{ $min - $laenge }} bis zur mindestlaenge.
                    @endif
                </p>
            </article>
        @empty
            <p class="empty-note" style="margin-top: var(--space-lg)">
                keine entwuerfe.
                <a href="{{ route('posts.create') }}" class="plain">neuen beitrag anfangen</a>
            </p>
        @endforelse

        {{ $drafts->links() }}

    @else
        <x-eyebrow class="sect">konto</x-eyebrow>
        <ul class="rowlist">
            <li>
                <span class="rowlist__key" style="display: flex; justify-content: space-between; padding: 12px 0">
                    pseudonym
                    <span class="rowlist__value">{{ $user->pseudonym }}</span>
                </span>
            </li>
            <li>
                <span class="rowlist__key" style="display: flex; justify-content: space-between; padding: 12px 0">
                    e-mail
                    <span class="rowlist__value">{{ $user->email }}</span>
                </span>
            </li>
            <li>
                <span class="rowlist__key" style="display: flex; justify-content: space-between; padding: 12px 0">
                    adresse bestaetigt
                    <span class="rowlist__value">
                        @if ($user->hasVerifiedEmail())
                            ja
                        @else
                            <a href="{{ route('verification.notice') }}" class="plain">jetzt bestaetigen</a>
                        @endif
                    </span>
                </span>
            </li>
        </ul>

        <p class="empty-note" style="margin-top: var(--space-md)">
            pseudonym, adresse und passwort lassen sich noch nicht aendern.
        </p>

        <x-eyebrow class="sect">daten</x-eyebrow>
        <ul class="rowlist">
            <li>
                <a href="{{ route('account.export') }}">
                    <span class="rowlist__key">alle daten exportieren</span>
                    <span class="rowlist__value">.json &rsaquo;</span>
                </a>
            </li>
            <li>
                <a href="{{ route('account.delete') }}">
                    <span class="rowlist__key rowlist__key--danger">konto loeschen</span>
                    <span class="rowlist__value">&rsaquo;</span>
                </a>
            </li>
        </ul>

        <p class="empty-note" style="margin-top: var(--space-md)">
            der export enthaelt alles, was klatxt zu diesem konto gespeichert
            hat &mdash; auskunft nach art. 15 dsgvo und
            datenuebertragbarkeit nach art. 20 dsgvo in einem download.
        </p>

        <form method="POST" action="{{ route('logout') }}" style="margin-top: var(--space-xl)">
            @csrf
            <button type="submit" class="button button--quiet">abmelden</button>
        </form>
    @endif
</x-layouts.app>
