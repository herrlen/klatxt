@php
    use App\Support\Schema;

    // Eine Themenseite ohne Beiträge ist eine leere Seite. Sie bleibt
    // erreichbar - das Thema existiert ja -, gehört aber nicht in den Index.
    $leer = $posts->isEmpty();

    $stationen = [
        ['name' => 'klatxt', 'url' => url('/')],
        ['name' => 'Themen', 'url' => route('topics.index')],
        ['name' => $topic->name, 'url' => route('topics.show', $topic)],
    ];
@endphp

<x-layouts.app
    :title="$topic->name"
    :description="'Strittige Thesen zum Thema '.$topic->name.' auf klatxt. Sortiert danach, wie umstritten sie sind - nicht danach, wie beliebt.'"
    :canonical="route('topics.show', $topic)"
    :indexable="! $leer"
    :schema="[Schema::breadcrumb($stationen), Schema::collectionPage($topic, $posts)]"
>
    <x-breadcrumb :stationen="$stationen"/>

    <h1 class="title-thread" style="margin-bottom: var(--space-md)">{{ $topic->name }}</h1>

    <div class="sortbar" role="navigation" aria-label="Sortierung">
        @foreach (config('klatxt.sorts.available') as $option)
            <a href="{{ route('topics.show', ['topic' => $topic, 'sort' => $option]) }}"
               class="sortbar__option"
               aria-current="{{ $option === $sort ? 'true' : 'false' }}">{{ $option }}</a>
        @endforeach
    </div>

    @forelse ($posts as $post)
        <x-post-item :post="$post"/>
    @empty
        <p class="empty-note">noch keine beiträge zu diesem thema.</p>
    @endforelse

    {{ $posts->links() }}
</x-layouts.app>
