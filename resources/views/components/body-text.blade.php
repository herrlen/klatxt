@props(['text'])
{{--
    Fliesstext eines Beitrags.

    Der Text wird ausschliesslich escaped ausgegeben - niemals durch einen
    Linkifier, Markdown-Parser oder Hashtag-Erkenner geschickt. URLs stehen
    als roher Text da. Das ist eine Produktregel, keine Nachlaessigkeit.

    Zeilenumbrueche traegt white-space: pre-wrap aus dem CSS, deshalb hier
    kein nl2br (das wuerde HTML einschleusen).
--}}
<div {{ $attributes->merge(['class' => 'body-text prose']) }}>{{ $text }}</div>
