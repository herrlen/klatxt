@props(['post'])

<article class="item">
    <p class="item__top">
        <span>{{ $post->topic?->name ?? 'ohne thema' }}</span>
        <span>{{ optional($post->published_at ?? $post->created_at)->format('d.m.Y') }}</span>
        <span>{{ $post->comment_count }} kommentare</span>
    </p>

    <h2 class="item__title">
        <a href="{{ route('posts.show', $post) }}" class="plain">{{ $post->title }}</a>
    </h2>

    <p class="item__excerpt">{{ Str::limit($post->body, 140) }}
        <x-more-link :href="route('posts.show', $post)" :titel="$post->title"/>
    </p>

    {{-- Verkleinerte Fassung des Widerspruchsbalkens. Ohne Stimmen bleibt
         die Zeile leer, statt bei null Einigkeit zu behaupten. --}}
    <x-contest-bar :agree="$post->agree_count" :dissent="$post->dissent_count" compact/>
</article>
