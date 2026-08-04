@props(['comment', 'mitAutor' => false, 'anker' => false])

{{--
    Eine Antwort in einer Liste - im Profil, im eigenen Konto.

    Ein Baustein für beide Ansichten und nicht zweimal dasselbe Markup (E5):
    die Listen unterscheiden sich nur darin, ob das Pseudonym danebensteht.
    Beim eigenen Kommentar wäre es die Wiederholung dessen, was oben auf der
    Seite steht; bei einer erhaltenen Antwort gehört es dazu - sie gehört der
    Person, die sie geschrieben hat.

    Kein eigenes Dokument je Kommentar: der Weg führt auf den Thread, bei
    einer erhaltenen Antwort samt Fragment auf die Stelle.
--}}
<article class="item">
    <p class="item__top">
        <span class="position">{{ $comment->position }}</span>

        @if ($mitAutor)
            <span class="pseudonym">{{ $comment->author_name }}</span>
        @endif

        <span>{{ $comment->created_at->diffForHumans() }}</span>
    </p>

    <p class="item__excerpt">{{ Str::limit($comment->body, 200) }}</p>

    <p class="item__top" style="margin-top: 6px">
        <a href="{{ route('posts.show', $comment->post) }}@if ($anker)#k{{ $comment->id }}@endif"
           class="plain item__ref">
            zu &bdquo;{{ Str::limit($comment->post->title, 60) }}&ldquo;
        </a>
    </p>
</article>
