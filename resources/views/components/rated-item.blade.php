@props(['zeile'])

@php
    use App\Support\ThreadPath;
    use Illuminate\Support\Carbon;

    $istBeitrag = $zeile->art === 'post';
    $ziel = url('/'.$zeile->slug).($istBeitrag ? '' : '#k'.$zeile->id);
@endphp

{{--
    Eine bewertete Zeile - Beitrag oder Kommentar.

    Die Liste kommt aus einer UNION-Abfrage und liefert deshalb rohe Zeilen
    und keine Modelle: der Pfad ist noch der gespeicherte, nullgefüllte, und
    das Datum eine Zeichenkette. Beides wird hier umgerechnet und nicht in
    der Abfrage - die Datenbank soll sortieren, nicht formatieren.
--}}
<article class="item">
    <p class="item__top">
        <span>{{ $istBeitrag ? 'beitrag' : 'kommentar' }}</span>

        @unless ($istBeitrag)
            <span class="position">{{ ThreadPath::toPosition($zeile->pfad) }}</span>
        @endunless

        <span>{{ Carbon::parse($zeile->created_at)->diffForHumans() }}</span>
    </p>

    @if ($istBeitrag)
        <h2 class="item__title">
            <a href="{{ $ziel }}" class="plain">{{ $zeile->titel }}</a>
        </h2>
    @endif

    <p class="item__excerpt">{{ Str::limit($zeile->text, $istBeitrag ? 140 : 200) }}</p>

    <x-contest-bar :agree="$zeile->agree_count" :dissent="$zeile->dissent_count"/>

    @unless ($istBeitrag)
        <p class="item__top" style="margin-top: 6px">
            <a href="{{ $ziel }}" class="plain item__ref">
                zu &bdquo;{{ Str::limit($zeile->beitrag_titel, 60) }}&ldquo;
            </a>
        </p>
    @endunless
</article>
