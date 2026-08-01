@props(['post'])

@php
    $stimmen = $post->agree_count + $post->dissent_count;
    $zustimmung = $stimmen > 0 ? round($post->agree_count / $stimmen * 100, 2) : 0;
@endphp

<article class="item">
    <p class="item__top">
        <span>{{ $post->topic?->name ?? 'ohne thema' }}</span>
        <span>{{ optional($post->published_at ?? $post->created_at)->format('d.m.Y') }}</span>
        <span>{{ $post->comment_count }} kommentare</span>
    </p>

    <h2 class="item__title">
        <a href="{{ route('posts.show', $post) }}" class="plain">{{ $post->title }}</a>
    </h2>

    <p class="item__excerpt">{{ Str::limit($post->body, 140) }}</p>

    {{-- Verkleinerter Widerspruchsbalken. Ohne Stimmen bleibt die Zeile
         leer statt bei null zu behaupten, es herrsche Einigkeit. --}}
    @if ($stimmen > 0)
        <div class="item__bar"
             role="img"
             aria-label="{{ $post->agree_count }} zustimmung, {{ $post->dissent_count }} widerspruch">
            <span class="bar__agree" style="width: {{ $zustimmung }}%"></span>
            <span class="bar__dissent" style="width: {{ 100 - $zustimmung }}%"></span>
        </div>
    @endif
</article>
