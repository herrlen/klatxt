@props(['text'])
{{--
    Fließtext eines Beitrags.

    Der Text wird escaped ausgegeben - niemals durch einen Linkifier,
    Markdown-Parser oder Hashtag-Erkenner geschickt. URLs stehen als roher
    Text da. Das ist eine Produktregel, keine Nachlässigkeit.

    Die einzige Umwandlung sind Emoji-Kürzel: aus :) wird 🙂. Sie geschieht
    NACH dem Escapen und fügt ausschließlich Zeichen ein, kein Markup - aus
    einem getippten <script> kann also weiterhin nichts entstehen. Der
    gespeicherte Text bleibt unverändert; die Umwandlung ist reine Anzeige.

    Zeilenumbrüche trägt white-space: pre-wrap aus dem CSS, deshalb hier
    kein nl2br (das würde HTML einschleusen).
--}}
<div {{ $attributes->merge(['class' => 'body-text prose']) }}>{!! \App\Support\Emoticons::render(e($text)) !!}</div>
